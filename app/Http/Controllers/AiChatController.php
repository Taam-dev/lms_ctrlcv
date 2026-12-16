<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Ai\AiClientManager;
use App\Services\Ai\AiGuardrailService;
use App\Services\Ai\AiQueryToolbox;
use App\Services\Ai\LmsContextService;
use App\Services\Ai\SmartFallbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AiChatController extends Controller
{
    public function __construct(
        protected LmsContextService $contextService,
        protected AiClientManager $aiClient,
        protected SmartFallbackService $fallbackService,
        protected AiGuardrailService $guardrailService,
        protected AiQueryToolbox $toolbox
    ) {}

    /**
     * Xử lý gửi tin nhắn trò chuyện với Multi-API Key Failover hoặc Smart Fallback.
     */
    public function chat(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng đăng nhập để sử dụng Trợ lý AI.',
            ], 401);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
            'pending_course_id' => ['nullable', 'integer'],
        ]);

        $userMessage = trim($validated['message']);
        $rawHistory = $validated['history'] ?? [];

        // 0. Kiểm tra xem người dùng có đang xác nhận / từ chối đăng ký khóa học đang chờ hay không
        $pendingCourseId = $this->resolvePendingCourseId(
            isset($validated['pending_course_id']) ? (int) $validated['pending_course_id'] : null,
            $rawHistory
        );

        if ($pendingCourseId !== null) {
            if ($this->isEnrollmentConfirmation($userMessage)) {
                return response()->json($this->executeCourseEnrollment($user, $pendingCourseId));
            }

            if ($this->isEnrollmentDecline($userMessage)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Đã rõ! Nếu bạn muốn tìm hiểu thêm khóa học khác, xem Kho tài liệu hoặc trải nghiệm Minigame / Random trên hệ thống, cứ nhắn tôi nhé.',
                    'source' => 'smart_fallback',
                    'intent' => 'enrollment_declined',
                    'relevant_courses' => [],
                    'pending_enrollment' => null,
                    'action_buttons' => [],
                    'suggested_chips' => [
                        'Lập trình Web',
                        'Kho tài liệu',
                        'Minigame Gold Quest',
                        'Random Gọi Tên',
                    ],
                ]);
            }
        }

        // 1. Tầng 1: Bảo vệ mật khẩu tuyệt đối (kể cả Admin) & Kiểm tra quyền tra cứu người dùng
        if ($this->contextService->isPasswordLookupAttempt($userMessage)) {
            if (! ($user && $user->isAdmin())) {
                return response()->json($this->guardrailService->getRefusalResponse());
            }

            return response()->json([
                'success' => true,
                'message' => 'Vì lý do bảo mật, mật khẩu được mã hóa một chiều nên hệ thống **tuyệt đối không lưu trữ dạng đọc được và không thể cung cấp mật khẩu** của bất kỳ tài khoản nào.',
                'source' => 'guardrail',
                'relevant_courses' => [],
                'pending_enrollment' => null,
                'action_buttons' => [],
                'suggested_chips' => ['Lập trình Web', 'Kho tài liệu', 'Hồ sơ cá nhân'],
            ]);
        }

        $isAdminUserLookup = $this->contextService->isAdminUserLookupInquiry($userMessage);
        if ($isAdminUserLookup && ! ($user && $user->isAdmin())) {
            return response()->json($this->guardrailService->getRefusalResponse());
        }

        // 1b. Kiểm tra Scope Guardrail (Từ chối câu hỏi ngoài lề trang web hoặc xin gợi ý/đáp án Challenge)
        if ($this->guardrailService->isOffTopic($userMessage, $rawHistory, $user)) {
            return response()->json($this->guardrailService->getRefusalResponse());
        }

        try {
            // 2. Thu thập dữ liệu LMS thời gian thực với phân tích số liệu chính xác
            $isCasualOrMyCourses = $this->contextService->isGreetingOrCasual($userMessage)
                || $this->contextService->isMyCoursesInquiry($userMessage)
                || $this->contextService->isTopTeachersInquiry($userMessage)
                || $isAdminUserLookup;

            $adminUsersContext = ($isAdminUserLookup && $user && $user->isAdmin())
                ? $this->contextService->getAdminUsersContext($userMessage)
                : null;

            $catalogSummary = $this->contextService->getCatalogSummary();
            $userProgress = $this->contextService->getUserLearningProgress($user);

            // Nếu Admin hỏi truy vấn người dùng không thể truy xuất trực tiếp (vd: trùng tên, điều kiện phức tạp, acc không tồn tại),
            // hướng dẫn vào thẳng trang Admin -> phần Người dùng (Users) kèm link thay vì trả lời thống kê sai.
            if ($isAdminUserLookup && $user && $user->isAdmin() && $adminUsersContext !== null && ! ($adminUsersContext['can_answer_directly'] ?? true)) {
                $directAdminFallback = $this->fallbackService->generateResponse(
                    $userMessage,
                    $user,
                    [],
                    $catalogSummary,
                    $userProgress
                );

                return response()->json([
                    'success' => true,
                    'message' => $directAdminFallback['message'],
                    'source' => 'smart_fallback',
                    'intent' => $directAdminFallback['intent'] ?? 'admin_users',
                    'model' => 'Ctrl C+V LMS Intelligence',
                    'relevant_courses' => [],
                    'pending_enrollment' => null,
                    'action_buttons' => [],
                    'suggested_chips' => $directAdminFallback['suggested_chips'] ?? $this->generateSuggestedChips($userMessage, $user),
                ]);
            }

            // Trả lời trực tiếp bằng dữ liệu thật trong DB khi hỏi "tôi đang đăng ký khóa học nào / bao nhiêu khóa học"
            // để luôn cho số lượng chính xác, kèm tiến độ và tránh timeout khi người dùng có nhiều khóa học.
            if ($this->contextService->isMyCoursesInquiry($userMessage)) {
                $directMyCourses = $this->fallbackService->generateResponse(
                    $userMessage,
                    $user,
                    [],
                    $catalogSummary,
                    $userProgress
                );

                return response()->json([
                    'success' => true,
                    'message' => $directMyCourses['message'],
                    'source' => 'smart_fallback',
                    'intent' => $directMyCourses['intent'] ?? 'my_courses',
                    'model' => 'Ctrl C+V LMS Intelligence',
                    'relevant_courses' => [],
                    'pending_enrollment' => null,
                    'action_buttons' => [],
                    'suggested_chips' => $directMyCourses['suggested_chips'] ?? $this->generateSuggestedChips($userMessage, $user),
                ]);
            }

            $relevantCourses = $isCasualOrMyCourses
                ? []
                : $this->contextService->findRelevantCourses($userMessage, $user);

            // Khi người dùng hỏi số lượng khóa học theo từ khóa/chủ đề ("có bao nhiêu khóa học chủ yếu về máy tính"),
            // lọc trực tiếp giống trang tìm kiếm danh mục để đảm bảo đúng số lượng và đúng tên khóa học.
            if ($this->contextService->isCourseCountInquiry($userMessage)
                && ! $isCasualOrMyCourses
                && $this->contextService->detectSortingCriteria($userMessage) === null
                && ! $this->contextService->isGeneralCatalogInquiry($userMessage)) {
                $directCourseCount = $this->fallbackService->generateResponse(
                    $userMessage,
                    $user,
                    $relevantCourses,
                    $catalogSummary,
                    $userProgress
                );

                return response()->json([
                    'success' => true,
                    'message' => $directCourseCount['message'],
                    'source' => 'smart_fallback',
                    'intent' => $directCourseCount['intent'] ?? 'search',
                    'model' => 'Ctrl C+V LMS Intelligence',
                    'relevant_courses' => $relevantCourses,
                    'pending_enrollment' => null,
                    'action_buttons' => [],
                    'suggested_chips' => $directCourseCount['suggested_chips'] ?? $this->generateSuggestedChips($userMessage, $user),
                ]);
            }

            $relevantDocuments = $isCasualOrMyCourses
                ? []
                : ($this->contextService->isDocumentInquiry($userMessage)
                    ? $this->contextService->findRelevantDocuments($userMessage, 4)
                    : (empty($relevantCourses)
                        ? array_values(array_filter(
                            $this->contextService->findRelevantDocuments($userMessage, 4),
                            fn (array $d) => ($d['match_score'] ?? 0) >= 20
                        ))
                        : []));

            $relevantChallenges = $isCasualOrMyCourses
                ? []
                : ($this->contextService->isChallengeOrAvatarFrameInquiry($userMessage)
                    ? $this->contextService->findRelevantChallenges($userMessage, 5)
                    : (empty($relevantCourses)
                        ? array_values(array_filter(
                            $this->contextService->findRelevantChallenges($userMessage, 4),
                            fn (array $ch) => ($ch['match_score'] ?? 0) >= 14
                        ))
                        : []));

            // 3. Khử trùng lặp lịch sử trò chuyện (Anti-Duplicate Messages)
            $cleanedHistory = $this->deduplicateHistory($rawHistory);
            $maxTurns = (int) config('ai_chat.max_history_turns', 8);
            $recentHistory = array_slice($cleanedHistory, -$maxTurns);

            // 4. Chuẩn bị ngữ cảnh và System Prompt tuân thủ Guardrail
            $systemPrompt = $this->contextService->buildSystemPrompt(
                $user,
                $relevantCourses,
                $catalogSummary,
                $userProgress,
                $relevantDocuments,
                $relevantChallenges,
                $adminUsersContext
            );

            $messages = [
                ['role' => 'system', 'content' => $systemPrompt],
            ];

            foreach ($recentHistory as $turn) {
                $messages[] = [
                    'role' => $turn['role'],
                    'content' => (string) $turn['content'],
                ];
            }

            $messages[] = [
                'role' => 'user',
                'content' => $userMessage,
            ];

            // 5. Gửi yêu cầu qua hệ thống Multi-API Key Failover kèm Safe Read-Only Tools
            $tools = $this->toolbox->getToolDefinitions($user);
            $aiResponse = $this->aiClient->chat(
                $messages,
                $tools,
                fn (string $toolName, array $toolArgs): array => $this->toolbox->execute($toolName, $toolArgs, $user)
            );

            if ($aiResponse['success'] && ! empty($aiResponse['content'])) {
                $content = $aiResponse['content'];

                // Nếu người dùng chỉ chào hỏi mà model AI phản hồi nhầm câu từ chối, tự động chuyển về câu chào thân thiện
                if ($this->contextService->isGreetingOrCasual($userMessage) && trim($content) === AiGuardrailService::REFUSAL_MESSAGE) {
                    $userName = $user ? " **{$user->name}**" : '';
                    $content = "Xin chào{$userName}! Tôi là Trợ lý AI Cố vấn Học tập của **Ctrl C+V LMS**.\n\nBạn cần tìm khóa học, tra cứu Kho tài liệu, Minigame, Random hay thông tin nào trên hệ thống không?";
                }

                // Nếu người dùng hỏi nghiệp vụ giảng viên nhưng model AI chưa nêu rõ bước Profile góc phải -> GV
                if ($this->contextService->isTeacherInquiry($userMessage)) {
                    $contentLower = mb_strtolower($content);
                    $contentAscii = Str::ascii($contentLower);
                    $hasProfileRef = str_contains($contentLower, 'profile') || str_contains($contentLower, 'góc') || str_contains($contentAscii, 'goc');
                    $hasGvRef = str_contains($contentLower, 'gv') || str_contains($contentLower, 'giảng viên') || str_contains($contentAscii, 'giang vien');

                    if (! ($hasProfileRef && $hasGvRef)) {
                        $fallback = $this->fallbackService->generateResponse($userMessage, $user, [], $catalogSummary, $userProgress);
                        $content = $fallback['message'];
                    }
                }

                // Nếu người dùng hỏi chung chung về "tất cả khóa học", đảm bảo không liệt kê lan man mà hỏi về lĩnh vực quan tâm
                if ($this->contextService->isGeneralCatalogInquiry($userMessage)) {
                    $contentLower = mb_strtolower($content);
                    if (! str_contains($contentLower, 'lĩnh vực') && ! str_contains($contentLower, 'quan tâm')) {
                        $fallback = $this->fallbackService->generateResponse($userMessage, $user, [], $catalogSummary, $userProgress);
                        $content = $fallback['message'];
                    }
                }

                // Bảo vệ chống rò rỉ gợi ý/đáp án/nội dung Challenge từ LLM
                if ($this->guardrailService->isPureChallengeTitleLookup($userMessage)) {
                    $fallback = $this->fallbackService->generateResponse($userMessage, $user, $relevantCourses, $catalogSummary, $userProgress);
                    $content = $fallback['message'];
                } elseif (! $this->guardrailService->isSafeChallengePlatformInquiry($userMessage)
                    && ($this->contextService->isChallengeOrAvatarFrameInquiry($userMessage) || ! empty($relevantChallenges))
                    && $this->guardrailService->isChallengeResponseLeakingSolution($content)) {
                    return response()->json($this->guardrailService->getRefusalResponse());
                }

                // Nếu người dùng hỏi tính năng Challenge / Viền Avatar / Admin hợp lệ nhưng model trả lời nhầm câu từ chối -> dùng dữ liệu thật nội bộ
                if (str_contains(mb_strtolower($content, 'UTF-8'), 'không thuộc phạm vi')) {
                    if (($this->guardrailService->isSafeChallengePlatformInquiry($userMessage) || $this->contextService->isAdminGuideInquiry($userMessage))
                        && ! $this->guardrailService->isChallengeHintOrSolution($userMessage, $recentHistory)) {
                        $fallback = $this->fallbackService->generateResponse($userMessage, $user, $relevantCourses, $catalogSummary, $userProgress);
                        $content = $fallback['message'];
                    } elseif (! $this->contextService->isGreetingOrCasual($userMessage) && ! $this->contextService->isHeartbreakOrVenting($userMessage)) {
                        return response()->json($this->guardrailService->getRefusalResponse());
                    }
                }

                // Nếu người dùng tâm sự chuyện buồn/chia tay nhưng model AI phản hồi máy móc cứng nhắc
                if ($this->contextService->isHeartbreakOrVenting($userMessage)) {
                    $contentLower = mb_strtolower($content);
                    $isRobotic = str_contains($contentLower, 'không thể tham gia vào các vấn đề đời tư')
                        || str_contains($contentLower, 'đời tư hay tình cảm')
                        || str_contains($contentLower, 'không thể hỗ trợ về chuyện tình cảm')
                        || str_contains($contentLower, 'vấn đề tình cảm cá nhân')
                        || str_contains($contentLower, 'chỉ là trợ lý ai')
                        || (! str_contains($contentLower, '😎') && ! str_contains($contentLower, 'buồn'));

                    if ($isRobotic) {
                        $fallback = $this->fallbackService->generateResponse($userMessage, $user, $relevantCourses, $catalogSummary, $userProgress);
                        $content = $fallback['message'];
                    }
                }

                // Chống model AI nhầm lẫn giữa Minigame (Gold Quest) và Random (Đua Vịt, Gắp Thú, Câu Cá)
                $asksMinigame = $this->contextService->isMinigameInquiry($userMessage);
                $asksRandom = $this->contextService->isRandomPickerInquiry($userMessage);
                $contentAscii = Str::ascii(mb_strtolower($content, 'UTF-8'));

                if ($asksMinigame && ! $asksRandom) {
                    $mixedRandomIntoMinigame = preg_match('/\b(dua\s*vit|gap\s*thu|cau\s*ca|duck\s*race|claw)\b/i', $contentAscii)
                        || preg_match('/(cac\s+minigame\s+hien\s+co|ten\s+minigame|danh\s+sach\s+minigame)/i', $contentAscii);

                    if ($mixedRandomIntoMinigame || ! str_contains($contentAscii, 'gold quest')) {
                        $fallback = $this->fallbackService->generateResponse($userMessage, $user, [], $catalogSummary, $userProgress);
                        $content = $fallback['message'];
                    }
                } elseif ($asksRandom && ! $asksMinigame) {
                    $mixedMinigameIntoRandom = preg_match('/\b(gold\s*quest|cuop\s*vang|mo\s*ruong|ma\s*pin|blooket)\b/i', $contentAscii)
                        && ! str_contains($contentAscii, 'khong phai minigame')
                        && ! str_contains($contentAscii, 'tach biet');

                    if ($mixedMinigameIntoRandom) {
                        $fallback = $this->fallbackService->generateResponse($userMessage, $user, [], $catalogSummary, $userProgress);
                        $content = $fallback['message'];
                    }
                }

                $enrollmentOffer = $this->buildSingleCourseEnrollmentOffer($userMessage, $relevantCourses, $content, $user);

                // Bảo vệ chống AI tự bịa thông báo "đăng ký thành công" khi backend chưa thực sự ghi danh
                $offerAscii = Str::ascii(mb_strtolower($enrollmentOffer['message'], 'UTF-8'));
                if (str_contains($offerAscii, 'dang ky thanh cong') && ! $this->contextService->isHowToEnrollInquiry($userMessage)) {
                    $enrollmentOffer['message'] = 'Để đăng ký một khóa học, bạn vui lòng cho tôi biết tên khóa học cụ thể bạn muốn học hoặc nhấn nút **"Có, đăng ký ngay"** dưới thẻ khóa học nhé!';
                    $enrollmentOffer['pending_enrollment'] = null;
                    $enrollmentOffer['action_buttons'] = [];
                }

                return response()->json([
                    'success' => true,
                    'message' => $enrollmentOffer['message'],
                    'source' => $aiResponse['provider_id'] ?? 'ai_provider',
                    'model' => $aiResponse['model'],
                    'provider' => $aiResponse['provider'] ?? 'AI Provider',
                    'relevant_courses' => $relevantCourses,
                    'pending_enrollment' => $enrollmentOffer['pending_enrollment'],
                    'action_buttons' => $enrollmentOffer['action_buttons'],
                    'suggested_chips' => $this->generateSuggestedChips($userMessage, $user),
                ]);
            }

            // 6. Tự động kích hoạt Smart Offline Fallback nếu toàn bộ API Key lỗi/hết hạn
            Log::info('All AI API keys failed or are offline. Triggering SmartFallbackService.');

            $fallback = $this->fallbackService->generateResponse(
                $userMessage,
                $user,
                $relevantCourses,
                $catalogSummary,
                $userProgress
            );

            if (($fallback['intent'] ?? '') === 'refusal') {
                return response()->json($this->guardrailService->getRefusalResponse());
            }

            $allowOffer = ($fallback['intent'] ?? '') === 'search';
            $enrollmentOffer = $allowOffer
                ? $this->buildSingleCourseEnrollmentOffer($userMessage, $relevantCourses, $fallback['message'], $user)
                : ['message' => $fallback['message'], 'pending_enrollment' => null, 'action_buttons' => []];

            return response()->json([
                'success' => true,
                'message' => $enrollmentOffer['message'],
                'source' => 'smart_fallback',
                'intent' => $fallback['intent'],
                'model' => 'Ctrl C+V LMS Intelligence',
                'relevant_courses' => $relevantCourses,
                'pending_enrollment' => $enrollmentOffer['pending_enrollment'],
                'action_buttons' => $enrollmentOffer['action_buttons'],
                'suggested_chips' => $fallback['suggested_chips'],
                'offline_notice' => 'Đã kích hoạt cơ chế tra cứu dữ liệu nội bộ (Máy chủ AI tạm thời gián đoạn).',
            ]);
        } catch (Throwable $e) {
            Log::error('AI Chatbot critical error: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Hệ thống đang tạm thời xử lý dữ liệu. Bạn có thể xem danh sách khóa học tại [Tất cả khóa học]('.route('courses.index').') hoặc thử lại sau ít giây nhé!',
                'source' => 'safety_fallback',
                'relevant_courses' => [],
                'pending_enrollment' => null,
                'action_buttons' => [],
                'suggested_chips' => ['Tất cả khóa học', 'Lộ trình học'],
            ]);
        }
    }

    /**
     * Lấy trạng thái cấu hình và kiểm tra kết nối hệ thống AI.
     */
    public function status(Request $request): JsonResponse
    {
        if (! $request->user()) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng đăng nhập để sử dụng Trợ lý AI.',
            ], 401);
        }

        $ping = $this->aiClient->ping();
        $catalog = $this->contextService->getCatalogSummary();
        $challenges = $this->contextService->getChallengesSummary();
        $documents = $this->contextService->getDocumentsSummary();

        return response()->json([
            'success' => true,
            'enabled' => (bool) config('ai_chat.enabled', true),
            'provider' => $ping['provider'] ?? config('ai_chat.providers.0.name', 'Primary AI'),
            'model' => $ping['model'] ?? config('ai_chat.api_model', 'gpt-4o-mini'),
            'base_url' => $ping['base_url'] ?? '',
            'ai_health' => $ping,
            'catalog_summary' => [
                'total_courses' => $catalog['total_courses'],
                'free_courses' => $catalog['free_courses_count'],
                'paid_courses' => $catalog['paid_courses_count'],
                'approved_quizzes' => $catalog['approved_quizzes_count'] ?? 0,
                'total_challenges' => $challenges['total_challenges'] ?? 0,
                'total_documents' => $documents['total_documents'] ?? 0,
            ],
        ]);
    }

    /**
     * Xác định ID khóa học đang chờ xác nhận đăng ký từ request hoặc từ lịch sử hội thoại gần nhất.
     *
     * @param  array<int, array<string, mixed>>  $history
     */
    protected function resolvePendingCourseId(?int $explicitCourseId, array $history): ?int
    {
        if ($explicitCourseId !== null && $explicitCourseId > 0) {
            return Course::where('status', 'approved')->where('id', $explicitCourseId)->exists()
                ? $explicitCourseId
                : null;
        }

        // Tìm tin nhắn cuối cùng của trợ lý (ngay trước lượt nhắn hiện tại)
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $turn = $history[$i];
            if (($turn['role'] ?? '') !== 'assistant') {
                continue;
            }

            $content = (string) ($turn['content'] ?? '');
            if (! $this->hasEnrollmentOfferQuestion($content)) {
                return null;
            }

            // 1. Kiểm tra link hoặc tên khóa học ngay trong tin nhắn đề nghị đăng ký
            $course = $this->findCourseMentionedInText($content);
            if ($course) {
                return $course->id;
            }

            // 2. Nếu tin nhắn đề nghị dùng đại từ ("khóa học này"), dò ngược tối đa 4 lượt gần nhất để lấy khóa học
            $checked = 0;
            for ($j = $i - 1; $j >= 0 && $checked < 4; $j--) {
                $checked++;
                $prevContent = (string) ($history[$j]['content'] ?? '');
                $prevCourse = $this->findCourseMentionedInText($prevContent);
                if ($prevCourse) {
                    return $prevCourse->id;
                }
            }

            return null;
        }

        return null;
    }

    /**
     * Kiểm tra một đoạn văn bản có đang hỏi xác nhận đăng ký khóa học hay không (bỏ qua Markdown như **đăng ký**).
     */
    protected function hasEnrollmentOfferQuestion(string $content): bool
    {
        $plain = str_replace(['**', '*', '`', '_'], '', $content);
        $ascii = Str::ascii(mb_strtolower($plain, 'UTF-8'));

        return (bool) (
            preg_match('/(dang ky|mua|tham gia).{0,55}(khong|ko)\s*\?/i', $ascii)
            || preg_match('/(muon|co muon|san sang).{0,45}(dang ky|mua)\b/i', $ascii)
        );
    }

    /**
     * Trích xuất đúng khóa học đã duyệt được nhắc tới qua URL (/khoa-hoc/slug, /courses/id) hoặc tên khóa học trong văn bản.
     */
    protected function findCourseMentionedInText(string $text): ?Course
    {
        if (preg_match('/\/khoa-hoc\/([a-zA-Z0-9\-_]+)/', $text, $matches)) {
            $course = Course::where('status', 'approved')->where('slug', $matches[1])->first();
            if ($course) {
                return $course;
            }
        }

        if (preg_match('/\/courses\/(\d+)/', $text, $matches)) {
            $course = Course::where('status', 'approved')->where('id', (int) $matches[1])->first();
            if ($course) {
                return $course;
            }
        }

        $plainAscii = Str::ascii(mb_strtolower(str_replace(['**', '*', '`', '_'], '', $text), 'UTF-8'));
        $courses = Course::where('status', 'approved')->select('id', 'title', 'slug', 'price')->get()
            ->sortByDesc(fn (Course $c) => strlen($c->title));

        foreach ($courses as $course) {
            $titleAscii = Str::ascii(mb_strtolower($course->title, 'UTF-8'));
            if (strlen($titleAscii) >= 6 && str_contains($plainAscii, $titleAscii)) {
                return $course;
            }
        }

        return null;
    }

    /**
     * Kiểm tra tin nhắn có phải là xác nhận đồng ý đăng ký ("ok", "có", "đồng ý", "yes", "có, đăng ký giúp tôi"...) không.
     */
    protected function isEnrollmentConfirmation(string $message): bool
    {
        $ascii = trim(Str::ascii(mb_strtolower($message, 'UTF-8')));

        return (bool) preg_match(
            '/^(ok+|okie|oke|okay|co|co\s+a|co\s+nhe|dong\s+y|duoc|chot|yes|yep|yeah|u|uh|uhm|vang|da|dang\s+ky\s+ngay|dang\s+ky\s+di|dang\s+ky\s+luon|dang\s+ky\s+giup\s+toi|co[\s,]+dang\s+ky.*|ok[\s,]+dang\s+ky.*)$/i',
            $ascii
        );
    }

    /**
     * Kiểm tra tin nhắn có phải là từ chối đăng ký ("không", "thôi", "để sau", "hủy", "no"...) không.
     */
    protected function isEnrollmentDecline(string $message): bool
    {
        $ascii = trim(Str::ascii(mb_strtolower($message, 'UTF-8')));

        return (bool) preg_match(
            '/^(khong|ko|thoi|huy|de\s+sau|no|nope|khong[\s,]+cam\s+on|khong[\s,]+de\s+sau.*)$/i',
            $ascii
        );
    }

    /**
     * Gắn câu hỏi xác nhận đăng ký và 2 nút lựa chọn khi người dùng hỏi đúng 1 khóa học cụ thể.
     *
     * @param  array<int, array<string, mixed>>  $relevantCourses
     * @return array{
     *     message: string,
     *     pending_enrollment: ?array<string, mixed>,
     *     action_buttons: array<int, array<string, mixed>>
     * }
     */
    protected function buildSingleCourseEnrollmentOffer(string $userMessage, array $relevantCourses, string $content, ?User $user = null): array
    {
        if ($this->contextService->isHeartbreakOrVenting($userMessage)
            || $this->contextService->isGreetingOrCasual($userMessage)
            || $this->contextService->isTeacherInquiry($userMessage)
            || $this->contextService->isTopTeachersInquiry($userMessage)
            || $this->contextService->isMyCoursesInquiry($userMessage)
            || $this->contextService->isAdminUserLookupInquiry($userMessage)
            || $this->contextService->isPasswordLookupAttempt($userMessage)) {
            return [
                'message' => $content,
                'pending_enrollment' => null,
                'action_buttons' => [],
            ];
        }

        $course = count($relevantCourses) === 1 ? $relevantCourses[0] : null;

        // Fallback an toàn: nếu AI tự đề nghị đăng ký 1 khóa cụ thể trong câu trả lời, tự động gắn 2 nút xác nhận và pending_enrollment
        if ($course === null && $this->hasEnrollmentOfferQuestion($content)) {
            $detected = $this->findCourseMentionedInText($content);
            if ($detected) {
                $firstLesson = $detected->lessons()->orderBy('order_number')->first();
                $course = [
                    'id' => $detected->id,
                    'title' => $detected->title,
                    'url' => $detected->url,
                    'price' => (int) $detected->price,
                    'formatted_price' => $detected->formatted_price,
                    'is_free' => (bool) $detected->is_free,
                    'is_enrolled' => $user
                        ? Enrollment::where('student_id', $user->id)->where('course_id', $detected->id)->exists()
                        : false,
                    'first_lesson_url' => $firstLesson
                        ? route('student.lessons.friendly', ['courseId' => $detected->id, 'lessonId' => $firstLesson->id])
                        : null,
                ];
            }
        }

        if ($course === null) {
            return [
                'message' => $content,
                'pending_enrollment' => null,
                'action_buttons' => [],
            ];
        }

        $contentAscii = Str::ascii(mb_strtolower(str_replace(['**', '*', '`', '_'], '', $content), 'UTF-8'));

        if (! empty($course['is_enrolled'])) {
            $updatedMessage = $content;
            if (! str_contains($contentAscii, 'da dang ky')) {
                $learnUrl = $course['first_lesson_url'] ?: $course['url'];
                $updatedMessage .= "\n\nBạn **đã đăng ký** khóa học này rồi! Bạn có thể [Vào học ngay]({$learnUrl}).";
            }

            return [
                'message' => $updatedMessage,
                'pending_enrollment' => null,
                'action_buttons' => [],
            ];
        }

        $updatedMessage = $content;
        if (! $this->hasEnrollmentOfferQuestion($content)) {
            $priceText = $course['formatted_price'] ?? 'Miễn phí';
            $updatedMessage .= "\n\nBạn có muốn tôi giúp đăng ký khóa học **{$course['title']}** ({$priceText}) này không?";
        }

        return [
            'message' => $updatedMessage,
            'pending_enrollment' => [
                'course_id' => $course['id'],
                'course_title' => $course['title'],
                'course_url' => $course['url'],
                'price' => $course['price'],
                'formatted_price' => $course['formatted_price'],
                'is_free' => $course['is_free'],
            ],
            'action_buttons' => [
                [
                    'type' => 'enroll_confirm',
                    'label' => 'Có, đăng ký ngay',
                    'course_id' => $course['id'],
                ],
                [
                    'type' => 'enroll_decline',
                    'label' => 'Không, để sau',
                    'course_id' => $course['id'],
                ],
            ],
        ];
    }

    /**
     * Thực hiện đăng ký (hoặc mua bằng số dư ví) khóa học trực tiếp cho người dùng từ AI Chatbox.
     *
     * @return array<string, mixed>
     */
    protected function executeCourseEnrollment(?User $user, int $courseId): array
    {
        $course = Course::where('id', $courseId)
            ->where('status', 'approved')
            ->with(['lessons' => fn ($q) => $q->orderBy('order_number')])
            ->first();

        if (! $course) {
            return [
                'success' => true,
                'message' => 'Xin lỗi, khóa học bạn chọn hiện không khả dụng hoặc chưa được duyệt. Bạn có thể tìm khóa học khác tại [Tất cả khóa học]('.route('courses.index').').',
                'source' => 'smart_fallback',
                'intent' => 'enrollment_result',
                'relevant_courses' => [],
                'pending_enrollment' => null,
                'action_buttons' => [],
                'suggested_chips' => ['Lập trình Web', 'Khóa học miễn phí'],
            ];
        }

        if (! $user) {
            $loginUrl = route('login');
            $registerUrl = route('register');

            return [
                'success' => true,
                'message' => "Để tôi giúp bạn đăng ký khóa học **[{$course->title}]({$course->url})**, bạn vui lòng [Đăng nhập]({$loginUrl}) hoặc [Đăng ký tài khoản]({$registerUrl}) trước nhé. Sau khi đăng nhập xong, bạn nhắn lại để tôi thực hiện đăng ký ngay cho bạn!",
                'source' => 'smart_fallback',
                'intent' => 'enrollment_requires_auth',
                'relevant_courses' => [],
                'pending_enrollment' => null,
                'action_buttons' => [],
                'suggested_chips' => ['Lập trình Web', 'Kho tài liệu'],
            ];
        }

        $firstLesson = $course->lessons->first();
        $learnUrl = $firstLesson
            ? route('student.lessons.friendly', ['courseId' => $course->id, 'lessonId' => $firstLesson->id])
            : $course->url;

        $alreadyEnrolled = Enrollment::where('student_id', $user->id)
            ->where('course_id', $course->id)
            ->exists();

        if ($alreadyEnrolled) {
            return [
                'success' => true,
                'message' => "Bạn **đã đăng ký** khóa học [{$course->title}]({$course->url}) trước đó rồi! Bạn có thể [Vào học ngay]({$learnUrl}) nhé.",
                'source' => 'smart_fallback',
                'intent' => 'enrollment_result',
                'relevant_courses' => [],
                'pending_enrollment' => null,
                'action_buttons' => [],
                'suggested_chips' => ['Khóa học của tôi', 'Bài kiểm tra trắc nghiệm'],
            ];
        }

        if ($course->price > 0) {
            $result = DB::transaction(function () use ($user, $course) {
                /** @var User $lockedUser */
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

                $existsInTx = Enrollment::where('student_id', $lockedUser->id)
                    ->where('course_id', $course->id)
                    ->exists();

                if ($existsInTx) {
                    return ['status' => 'already_enrolled'];
                }

                $currentBalance = (int) ($lockedUser->balance ?? 0);
                if ($currentBalance < $course->price) {
                    return [
                        'status' => 'insufficient_balance',
                        'current_balance' => $currentBalance,
                        'shortage' => $course->price - $currentBalance,
                    ];
                }

                $lockedUser->decrement('balance', $course->price);
                $balanceAfter = (int) $lockedUser->fresh()->balance;

                WalletTransaction::create([
                    'user_id' => $lockedUser->id,
                    'code' => 'BUY'.$lockedUser->id.strtoupper(Str::random(4)),
                    'type' => 'course_purchase',
                    'amount' => $course->price,
                    'balance_before' => $currentBalance,
                    'balance_after' => $balanceAfter,
                    'status' => 'completed',
                    'description' => "Mua khóa học: {$course->title}",
                    'reference_id' => $course->id,
                    'payment_method' => 'wallet',
                ]);

                Enrollment::updateOrCreate(
                    [
                        'student_id' => $lockedUser->id,
                        'course_id' => $course->id,
                    ],
                    [
                        'price_paid' => $course->price,
                    ]
                );

                return [
                    'status' => 'enrolled',
                    'balance_after' => $balanceAfter,
                ];
            });

            if ($result['status'] === 'already_enrolled') {
                return [
                    'success' => true,
                    'message' => "Bạn **đã đăng ký** khóa học [{$course->title}]({$course->url}) trước đó rồi! [Vào học ngay]({$learnUrl}).",
                    'source' => 'smart_fallback',
                    'intent' => 'enrollment_result',
                    'relevant_courses' => [],
                    'pending_enrollment' => null,
                    'action_buttons' => [],
                    'suggested_chips' => ['Khóa học của tôi', 'Kho tài liệu'],
                ];
            }

            if ($result['status'] === 'insufficient_balance') {
                $walletUrl = route('wallet.deposit');
                $curFormatted = number_format($result['current_balance'], 0, ',', '.').' đ';
                $shortFormatted = number_format($result['shortage'], 0, ',', '.').' đ';

                return [
                    'success' => true,
                    'message' => "Số dư ví hiện tại của bạn (**{$curFormatted}**) chưa đủ để mua khóa học [{$course->title}]({$course->url}) (**{$course->formatted_price}**, còn thiếu **{$shortFormatted}**).\n\nBạn hãy nạp thêm tiền tại [Ví tiền & Nạp tiền VietQR]({$walletUrl}) rồi quay lại nhắn tôi xác nhận đăng ký nhé!",
                    'source' => 'smart_fallback',
                    'intent' => 'enrollment_insufficient_balance',
                    'relevant_courses' => [],
                    'pending_enrollment' => null,
                    'action_buttons' => [],
                    'suggested_chips' => ['Ví tiền VietQR', 'Khóa học miễn phí'],
                ];
            }

            $balanceAfterFormatted = number_format($result['balance_after'], 0, ',', '.').' đ';

            return [
                'success' => true,
                'message' => "Đăng ký và thanh toán khóa học **[{$course->title}]({$course->url})** thành công! Đã trừ **{$course->formatted_price}** từ ví của bạn (số dư còn lại: **{$balanceAfterFormatted}**).\n\nBắt đầu học ngay tại: [Vào học bài đầu tiên]({$learnUrl})",
                'source' => 'smart_fallback',
                'intent' => 'enrollment_success',
                'enrolled_course_id' => $course->id,
                'relevant_courses' => [],
                'pending_enrollment' => null,
                'action_buttons' => [],
                'suggested_chips' => ['Khóa học của tôi', 'Kho tài liệu', 'Luyện thi trắc nghiệm'],
            ];
        }

        Enrollment::updateOrCreate(
            [
                'student_id' => $user->id,
                'course_id' => $course->id,
            ],
            [
                'price_paid' => 0,
            ]
        );

        return [
            'success' => true,
            'message' => "Đã đăng ký khóa học miễn phí **[{$course->title}]({$course->url})** thành công cho bạn!\n\nChúc bạn học tập hiệu quả. Bắt đầu ngay tại: [Vào học bài đầu tiên]({$learnUrl})",
            'source' => 'smart_fallback',
            'intent' => 'enrollment_success',
            'enrolled_course_id' => $course->id,
            'relevant_courses' => [],
            'pending_enrollment' => null,
            'action_buttons' => [],
            'suggested_chips' => ['Khóa học của tôi', 'Kho tài liệu', 'Luyện thi trắc nghiệm'],
        ];
    }

    /**
     * Loại bỏ các tin nhắn trùng lặp liên tiếp trong lịch sử hội thoại (Anti-Duplicate Protection).
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    protected function deduplicateHistory(array $history): array
    {
        $cleaned = [];
        $lastRole = null;
        $lastContent = null;

        foreach ($history as $msg) {
            $role = (string) ($msg['role'] ?? '');
            $content = trim((string) ($msg['content'] ?? ''));

            if ($content === '') {
                continue;
            }

            if ($role === $lastRole && $content === $lastContent) {
                continue;
            }

            $cleaned[] = [
                'role' => $role,
                'content' => $content,
            ];

            $lastRole = $role;
            $lastContent = $content;
        }

        return $cleaned;
    }

    /**
     * Gợi ý các nút câu hỏi nhanh linh hoạt sau phản hồi của AI.
     *
     * @return array<int, string>
     */
    protected function generateSuggestedChips(string $query, $user): array
    {
        $lower = mb_strtolower($query);

        if ($this->contextService->isHeartbreakOrVenting($query)) {
            return [
                'Lập trình Web',
                'Lộ trình học',
                'Khóa học miễn phí',
                'Luyện thi trắc nghiệm',
            ];
        }

        if ($this->contextService->isChallengeOrAvatarFrameInquiry($query)) {
            return [
                'Mở khóa Viền Avatar',
                'Thử thách Challenge',
                'Bài Challenge khó',
                'Hồ sơ cá nhân',
            ];
        }

        if ($this->contextService->isAdminGuideInquiry($query)) {
            return [
                'Thử thách Challenge',
                'Bảng điều khiển Giảng viên',
                'Kho tài liệu',
            ];
        }

        if ($this->contextService->isTeacherInquiry($query)) {
            return [
                'Bảng điều khiển Giảng viên',
                'Tạo khóa học mới',
                'Tạo đề trắc nghiệm',
                'Khóa học của tôi',
            ];
        }

        if ($this->contextService->isDocumentInquiry($query)) {
            return [
                'Tài liệu Python',
                'Tài liệu JavaScript',
                'Lập trình Web',
                'Random Gọi Tên',
            ];
        }

        if ($this->contextService->isMinigameInquiry($query) && ! $this->contextService->isRandomPickerInquiry($query)) {
            return [
                'Luật chơi Gold Quest',
                'Cách mở rương & cướp vàng',
                'Thử thách Challenge',
                'Xem các khóa học hot',
            ];
        }

        if ($this->contextService->isRandomPickerInquiry($query)) {
            return [
                'Đua Vịt hoạt động thế nào?',
                'Gắp Thú là gì?',
                'Kho tài liệu',
                'Lập trình Web',
            ];
        }

        if ($this->contextService->isWalletInquiry($query)) {
            return [
                'Khóa học của tôi',
                'Khóa học miễn phí',
                'Kho tài liệu',
            ];
        }

        if ($this->contextService->isGeneralCatalogInquiry($query)) {
            return [
                'Lập trình Web',
                'Laravel & PHP',
                'Frontend & React',
                'Lộ trình học',
            ];
        }

        if (str_contains($lower, 'khóa học') || str_contains($lower, 'khoa hoc')) {
            return [
                'Lộ trình học',
                'Khóa học miễn phí',
                'Kho tài liệu',
            ];
        }

        if (str_contains($lower, 'lộ trình') || str_contains($lower, 'người mới')) {
            return [
                'Lập trình Web',
                'Khóa học của tôi',
                'Khóa học miễn phí',
            ];
        }

        return [
            'Lập trình Web',
            'Kho tài liệu',
            'Minigame Gold Quest',
            'Random Gọi Tên',
        ];
    }
}
