<?php

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Str;

class SmartFallbackService
{
    public function __construct(
        protected ?AiGuardrailService $guardrailService = null,
        protected ?LmsContextService $contextService = null,
        protected ?AiQueryToolbox $toolbox = null
    ) {
        $this->guardrailService = $guardrailService ?? app(AiGuardrailService::class);
        $this->contextService = $contextService ?? app(LmsContextService::class);
        $this->toolbox = $toolbox ?? app(AiQueryToolbox::class);
    }

    /**
     * Sinh câu trả lời thông minh, đúng phạm vi và phân tích dữ liệu database.
     *
     * @param  array<int, mixed>  $relevantCourses
     * @param  array<string, mixed>  $catalogSummary
     * @param  array<string, mixed>  $userProgress
     * @return array{
     *     message: string,
     *     intent: string,
     *     suggested_chips: array<int, string>
     * }
     */
    public function generateResponse(
        string $query,
        ?User $user,
        array $relevantCourses,
        array $catalogSummary,
        array $userProgress
    ): array {
        // Chặn tuyệt đối hỏi mật khẩu tài khoản (kể cả Admin)
        if ($this->contextService?->isPasswordLookupAttempt($query)) {
            if (! ($user && $user->isAdmin())) {
                return $this->guardrailService->getRefusalResponse();
            }

            return [
                'message' => 'Vì lý do bảo mật, mật khẩu được mã hóa một chiều nên hệ thống **tuyệt đối không lưu trữ dạng đọc được và không thể cung cấp mật khẩu** của bất kỳ tài khoản nào.',
                'intent' => 'refusal',
                'suggested_chips' => ['Quên mật khẩu', 'Quản lý người dùng'],
            ];
        }

        // Tầng 1: Kiểm tra Guardrail phạm vi website
        if ($this->guardrailService->isOffTopic($query, [], $user)) {
            return $this->guardrailService->getRefusalResponse();
        }

        $queryLower = mb_strtolower(trim($query), 'UTF-8');
        $queryAscii = Str::ascii($queryLower);

        // Phân tích intent của người dùng
        $intent = $this->detectIntent($queryLower, $queryAscii);

        return match ($intent) {
            'greeting' => $this->handleGreeting($user, $catalogSummary),
            'courtesy_ack' => $this->handleCourtesyAck($user),
            'heartbreak' => $this->handleHeartbreak($query, $relevantCourses, $catalogSummary),
            'how_to_enroll' => $this->handleHowToEnroll($user),
            'how_to_learn' => $this->handleHowToLearn($user),
            'auth_guide' => $this->handleAuthGuide($user),
            'top_teachers' => $this->handleTopTeachers($query, $catalogSummary),
            'teacher_guide' => $this->handleTeacherGuide($query, $user),
            'admin_users' => $this->handleAdminUsers($query, $user),
            'admin_guide' => $this->handleAdminGuide($query, $user),
            'challenge' => $this->handleChallengeAndAvatarFrame($query, $user, $userProgress),
            'minigame_vs_random' => $this->handleMinigameVsRandom($user),
            'minigame' => $this->handleMinigame($query, $user),
            'documents' => $this->handleDocuments($query, $user),
            'random_picker' => $this->handleRandomPicker($user),
            'wallet' => $this->handleWallet($user),
            'platform_overview' => $this->handlePlatformOverview($queryLower, $catalogSummary),
            'account_notifications' => $this->handleAccountNotifications($user),
            'my_courses' => $this->handleMyCourses($user, $userProgress, $catalogSummary),
            'all_courses' => $this->handleAllCourses($catalogSummary),
            'free_courses' => $this->handleFreeCourses($catalogSummary),
            'roadmap' => $this->handleRoadmap($catalogSummary, $relevantCourses),
            'quizzes' => $this->handleQuizzes($catalogSummary),
            default => $this->handleSearch($query, $relevantCourses, $catalogSummary),
        };
    }

    /**
     * Nhận diện ý định (Intent Detection) bằng heuristics.
     */
    protected function detectIntent(string $lower, string $ascii): string
    {
        if (preg_match('/^(cam\s*on|thanks|thank\s*you|tks|ok+|okie|oke|okay|co|vang|da|tam\s*biet|bye+|goodbye)$/i', $ascii)) {
            return 'courtesy_ack';
        }

        if ($this->contextService?->isGreetingOrCasual($lower)
            || preg_match('/^(xin\s*ch[aào][ops]?|xin\s*chap|chao[sp]?|hello+|helo+|hi+|hey+|alo+|halo+|h[eê]+\s*l[oô]+|h[eê]+\s*nh[oô]+|bạn là ai|giúp tôi|trợ giúp)/iu', $lower)
            || preg_match('/^(xin\s*chao[sp]?|xin\s*chap|chao[sp]?|hello+|helo+|hi+|hey+|alo+|halo+|h[eê]+\s*l[oô]+|h[eê]+\s*nh[oô]+|e\s+bot|bot\s+oi|ad\s+oi|ban\s+oi)/i', $ascii)
            || $lower === 'hi' || $lower === 'hello') {
            return 'greeting';
        }

        if ($this->contextService?->isHowToEnrollInquiry($lower)) {
            return 'how_to_enroll';
        }

        if ($this->contextService?->isHowToLearnInquiry($lower)) {
            return 'how_to_learn';
        }

        if ($this->contextService?->isAuthGuideInquiry($lower)) {
            return 'auth_guide';
        }

        if ($this->contextService?->isHeartbreakOrVenting($lower)
            || preg_match('/(chia tay|bo da|that tinh|nguoi yeu|cam sung|nyc|nguoi yeu cu|yeu duong|tinh yeu)/i', $ascii)
            || preg_match('/(buon qua|chan qua|chan doi|co don|dau long)/i', $ascii)
            || str_contains($lower, 'chia tay')
            || str_contains($lower, 'thất tình')
            || str_contains($lower, 'bồ đá')
            || str_contains($lower, 'người yêu')
            || str_contains($lower, 'buồn quá')
            || str_contains($lower, 'chán đời')) {
            return 'heartbreak';
        }

        if ($this->contextService?->isChallengeOrAvatarFrameInquiry($lower)) {
            return 'challenge';
        }

        if ($this->contextService?->isAdminUserLookupInquiry($lower)) {
            return 'admin_users';
        }

        if ($this->contextService?->isAdminGuideInquiry($lower)) {
            return 'admin_guide';
        }

        if ($this->contextService?->isTopTeachersInquiry($lower)) {
            return 'top_teachers';
        }

        if ($this->contextService?->isTeacherInquiry($lower)
            || preg_match('/(tao|them|huong dan|cach|lam sao|xem)\s*(bai giang|bai hoc|khoa hoc|quiz|de thi|de trac nghiem)/i', $ascii)
            || preg_match('/(panel|bang dieu khien|trang|kenh|muc)\s*(giang vien|gv|instructor|teacher)/i', $ascii)
            || preg_match('/(vao|mo)\s*(gv|giang vien|instructor)/i', $ascii)
            || str_contains($lower, 'tạo bài giảng')
            || str_contains($lower, 'tạo bài học')
            || str_contains($lower, 'thêm bài giảng')
            || str_contains($lower, 'thêm bài học')
            || str_contains($lower, 'tạo khóa học')
            || str_contains($lower, 'tạo đề thi')
            || str_contains($lower, 'tạo quiz')
            || str_contains($lower, 'tạo trắc nghiệm')
            || str_contains($lower, 'bảng điều khiển giảng viên')
            || str_contains($lower, 'panel gv')
            || str_contains($lower, 'panel giảng viên')
            || str_contains($lower, 'trang giảng viên')) {
            return 'teacher_guide';
        }

        $isMinigame = ($this->contextService?->isMinigameInquiry($lower) ?? false)
            || preg_match('/(minigame|mini game|gold quest|blooket|cuop vang|mo ruong|ruong vang|swap|doi vang|ma pin|dau truong|phong choi|linh vat|blook)/i', $ascii)
            || str_contains($lower, 'minigame')
            || str_contains($lower, 'gold quest')
            || str_contains($lower, 'cướp vàng')
            || str_contains($lower, 'mở rương')
            || str_contains($lower, 'blooket')
            || str_contains($lower, 'mã pin');

        $isRandom = $this->contextService?->isRandomPickerInquiry($lower) ?? false;

        if ($isMinigame && $isRandom) {
            return 'minigame_vs_random';
        }

        if ($isMinigame) {
            return 'minigame';
        }

        if ($isRandom) {
            return 'random_picker';
        }

        if ($this->contextService?->isDocumentInquiry($lower)) {
            return 'documents';
        }

        if ($this->contextService?->isWalletInquiry($lower)) {
            return 'wallet';
        }

        if ($this->contextService?->isPlatformOverviewInquiry($lower)) {
            return 'platform_overview';
        }

        if ($this->contextService?->isAccountOrNotificationInquiry($lower)) {
            return 'account_notifications';
        }

        if ($this->contextService?->isMyCoursesInquiry($lower)
            || str_contains($lower, 'khóa học của tôi')
            || str_contains($lower, 'khoa hoc cua toi')
            || str_contains($lower, 'tôi đang học')
            || str_contains($lower, 'toi dang hoc')
            || str_contains($lower, 'tiến độ')
            || str_contains($lower, 'tien do')
            || str_contains($lower, 'bài tiếp theo')
            || str_contains($lower, 'học tiếp')) {
            return 'my_courses';
        }

        if (str_contains($lower, 'các khóa học hiện có')
            || str_contains($lower, 'danh sách khóa học')
            || str_contains($lower, 'tất cả khóa học')
            || str_contains($lower, 'có những khóa nào')
            || str_contains($lower, 'toàn bộ khóa học')
            || str_contains($lower, 'khoa hoc hien co')) {
            return 'all_courses';
        }

        $hasSortOrSearchFilter = $this->contextService?->detectSortingCriteria($lower) !== null
            || ($this->contextService?->extractCourseSearchTerm($lower) ?? '') !== '';

        if (! $hasSortOrSearchFilter && (
            str_contains($lower, 'miễn phí')
            || str_contains($ascii, 'mien phi')
            || (bool) preg_match('/(?<![a-z0-9])free(?![a-z0-9])/i', $ascii)
        )) {
            return 'free_courses';
        }

        if (str_contains($lower, 'lộ trình')
            || str_contains($lower, 'lo trinh')
            || str_contains($lower, 'tư vấn')
            || str_contains($lower, 'tu van')
            || str_contains($lower, 'người mới')
            || str_contains($lower, 'nguoi moi')
            || str_contains($lower, 'mới bắt đầu')
            || str_contains($lower, 'nên học gì')) {
            return 'roadmap';
        }

        if (str_contains($lower, 'quiz')
            || str_contains($lower, 'trắc nghiệm')
            || str_contains($lower, 'trac nghiem')
            || str_contains($lower, 'thi thử')
            || str_contains($lower, 'bài kiểm tra')) {
            return 'quizzes';
        }

        return 'search';
    }

    /**
     * Chào hỏi ngắn gọn
     */
    protected function handleGreeting(?User $user, array $catalogSummary): array
    {
        $userName = $user ? " **{$user->name}**" : '';
        $totalCourses = $catalogSummary['total_courses'] ?? 0;
        $freeCount = $catalogSummary['free_courses_count'] ?? 0;
        $paidCount = $catalogSummary['paid_courses_count'] ?? 0;
        $docsSummary = $this->contextService?->getDocumentsSummary() ?? ['total_documents' => 0];
        $totalDocs = $docsSummary['total_documents'] ?? 0;
        $challengesSummary = $this->contextService?->getChallengesSummary() ?? ['total_challenges' => 0];
        $totalChallenges = $challengesSummary['total_challenges'] ?? 0;

        $msg = "Xin chào{$userName}! Tôi là **Trợ lý AI** của **Ctrl C+V LMS**.\n\n";
        $msg .= "Hệ thống hiện có **{$totalCourses} khóa học** (**{$freeCount} miễn phí**, **{$paidCount} có phí**), **{$totalChallenges} bài Challenge**, **{$totalDocs} tài liệu**, Bài kiểm tra trắc nghiệm, Minigame Gold Quest và Random Gọi Tên.\n\n";
        $msg .= "**Bạn có thể tra cứu nhanh:**\n";
        $msg .= "- Tìm & đăng ký khóa học (lọc giá miễn phí / có phí) ngay tại đây\n";
        $msg .= "- Luyện thuật toán **Code Challenge** & mở khóa **Viền Avatar Phát Sáng**\n";
        $msg .= "- Kho tài liệu học tập, Minigame Gold Quest & Random (Đua vịt, Gắp thú, Câu cá)\n";
        $msg .= "- Ví tiền VietQR, tiến độ học & hướng dẫn Giảng viên / Admin\n\n";
        $msg .= 'Bạn cần tìm khóa học hoặc hỗ trợ tính năng nào?';

        return [
            'message' => $msg,
            'intent' => 'greeting',
            'suggested_chips' => [
                'Lập trình Web',
                'Thử thách Challenge',
                'Mở khóa Viền Avatar',
                'Kho tài liệu',
            ],
        ];
    }

    /**
     * Phản hồi lịch sự cho lời cảm ơn hoặc xác nhận ngắn khi không có giao dịch chờ xác nhận.
     *
     * @return array{
     *     message: string,
     *     intent: string,
     *     suggested_chips: array<int, string>
     * }
     */
    protected function handleCourtesyAck(?User $user): array
    {
        $userName = $user ? " **{$user->name}**" : '';

        return [
            'message' => "Dạ vâng{$userName}! Nếu bạn cần tìm khóa học, tra cứu Kho tài liệu, chơi Minigame, Random gọi tên hay nạp Ví tiền VietQR trên Ctrl C+V LMS, cứ nhắn tôi nhé!",
            'intent' => 'courtesy_ack',
            'suggested_chips' => [
                'Lập trình Web',
                'Kho tài liệu',
                'Minigame Gold Quest',
                'Random Gọi Tên',
            ],
        ];
    }

    /**
     * Phản hồi hài hước "thêm muối" khi người dùng tâm sự thất tình, chia tay, buồn bã.
     *
     * @return array{
     *     message: string,
     *     intent: string,
     *     suggested_chips: array<int, string>
     * }
     */
    protected function handleHeartbreak(string $query, array $relevantCourses, array $catalogSummary): array
    {
        // Chọn một khóa học tốt nhất để gợi ý
        $course = ! empty($relevantCourses)
            ? $relevantCourses[0]
            : (! empty($catalogSummary['courses_list']) ? $catalogSummary['courses_list'][0] : null);

        if ($course) {
            $priceText = ! empty($course['price']) ? $course['price'] : ($course['formatted_price'] ?? 'Miễn phí');
            $courseLink = "[{$course['title']}]({$course['url']}) ({$priceText})";
        } else {
            $courseLink = '[Khóa học Lập trình Web]('.route('courses.index').')';
        }

        $msg = "Nghe buồn vậy... 🥺 Nhưng mà nghĩ tích cực lên bạn ơi!\n\n";
        $msg .= "Nếu vậy thì bạn có thể tham gia ngay khóa học {$courseLink} trên Ctrl C+V để quên đi nỗi buồn nhé! 😎😆\n\n";
        $msg .= "Vì khi bạn bắt đầu học, tâm trí và não bộ sẽ dồn hết 100% công lực vào tư duy, viết code và fix bug. Bận rộn và cuốn hút như thế thì đảm bảo bạn chẳng còn thời gian đâu mà bận tâm hay nhớ nhung đến tình yêu nữa!\n\n";
        $msg .= 'Người yêu có thể rời bỏ bạn, chứ kiến thức, kỹ năng và mức lương nghìn đô thì sẽ luôn ở bên bạn. Bắt đầu học ngay để nâng cấp bản thân nhé! 🚀✨';

        return [
            'message' => $msg,
            'intent' => 'heartbreak',
            'suggested_chips' => [
                'Lập trình Web',
                'Lộ trình học',
                'Khóa học miễn phí',
                'Luyện thi trắc nghiệm',
            ],
        ];
    }

    /**
     * Hướng dẫn chính xác thao tác trong Panel Giảng viên (tạo bài giảng, tạo khóa, tạo quiz).
     *
     * @return array{
     *     message: string,
     *     intent: string,
     *     suggested_chips: array<int, string>
     * }
     */
    protected function handleTeacherGuide(string $query, ?User $user): array
    {
        $dashboardUrl = route('instructor.dashboard');
        $createCourseUrl = route('instructor.courses.create');
        $createQuizUrl = route('instructor.quizzes.create');

        $ascii = Str::ascii(mb_strtolower($query, 'UTF-8'));
        $isCourseSpecific = (bool) preg_match('/(tao khoa|mo khoa|them khoa|lap khoa)/i', $ascii);
        $isQuizSpecific = (bool) preg_match('/(quiz|trac nghiem|de thi|tao trac nghiem)/i', $ascii);

        $msg = "Để thực hiện các thao tác quản lý và giảng dạy trên nền tảng **Ctrl C+V LMS**, bạn làm theo các bước chính xác sau:\n\n";
        $msg .= "### Bước 1: Vào Bảng điều khiển Giảng viên (Panel GV)\n";
        $msg .= "1. Bấm vào **ảnh đại diện / tên tài khoản (Profile)** ở **góc trên bên phải** màn hình để mở panel menu tùy chọn.\n";
        $msg .= "2. Trong menu vừa xuất hiện, chọn mục **\"GV\"** để truy cập vào [Bảng điều khiển Giảng viên]({$dashboardUrl}).\n\n";

        $msg .= "### Bước 2: Thao tác chức năng\n";
        if ($isCourseSpecific) {
            $msg .= "**Cách tạo khóa học mới:**\n";
            $msg .= "- Tại góc trên Bảng điều khiển Giảng viên, bấm nút [**+ Tạo khóa học mới**]({$createCourseUrl}).\n";
            $msg .= "- Nhập tiêu đề khóa học, tóm tắt mô tả, ảnh đại diện, cấu hình học phí (hoặc chọn Miễn phí) rồi gửi xét duyệt.\n\n";
        } elseif ($isQuizSpecific) {
            $msg .= "**Cách tạo đề kiểm tra trắc nghiệm (Quiz):**\n";
            $msg .= "- Chuyển sang tab **\"Bài kiểm tra\"** trong Bảng điều khiển Giảng viên.\n";
            $msg .= "- Bấm nút [**+ Tạo bài kiểm tra (quiz)**]({$createQuizUrl}).\n";
            $msg .= "- Bạn có thể thêm từng câu hỏi thủ công hoặc sử dụng tính năng **AI sinh đề thi tự động**.\n\n";
        } else {
            $msg .= "**Cách tạo / thêm bài giảng vào khóa học:**\n";
            $msg .= "- Tại tab **\"Khóa học & Bài học\"**, tìm khóa học bạn muốn thêm bài giảng.\n";
            $msg .= "- Bấm nút **\"+ Bài giảng\"** ở cột thao tác bên phải của khóa học đó (hoặc bấm vào dòng khóa học để mở rộng danh sách bài giảng rồi bấm **\"+ Thêm bài giảng vào khóa này\"**).\n";
            $msg .= "- Điền thông tin: **Tiêu đề bài học**, **Số thứ tự**, **Thời lượng (phút)**, chọn **Loại bài học** (Video / Văn bản / Trắc nghiệm) và bấm **\"Lưu bài giảng\"**.\n\n";
            $msg .= "**Các tính năng giảng viên khác:**\n";
            $msg .= "- **Tạo khóa học mới:** Bấm nút [**+ Tạo khóa học mới**]({$createCourseUrl}) ở góc trên bảng điều khiển.\n";
            $msg .= "- **Tạo bài kiểm tra:** Chuyển sang tab **\"Bài kiểm tra\"** -> bấm [**+ Tạo bài kiểm tra (quiz)**]({$createQuizUrl}).\n";
            $msg .= "- **Xem kết quả học viên:** Chuyển sang tab **\"Kết quả học viên\"** để theo dõi điểm số và lịch sử làm bài.\n\n";
        }

        $msg .= '*(Lưu ý: Bạn cần đăng nhập bằng tài khoản có vai trò Giảng viên để thấy mục "GV" trong panel menu profile góc phải).*';

        return [
            'message' => $msg,
            'intent' => 'teacher_guide',
            'suggested_chips' => [
                'Bảng điều khiển Giảng viên',
                'Tạo khóa học mới',
                'Tạo đề trắc nghiệm',
                'Khóa học của tôi',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi về Minigame Gold Quest (Blooket), cách chơi, luật chơi, mở rương, cướp vàng.
     */
    protected function handleMinigame(string $query, ?User $user): array
    {
        $minigameUrl = route('minigame.index');
        $minigameSummary = $this->contextService?->getMinigameSummary() ?? ['total_quizzes' => 0, 'quizzes_list' => []];
        $totalQuizzes = $minigameSummary['total_quizzes'] ?? 0;

        $msg = "🎮 Trên **Ctrl C+V LMS**, mục **Minigame** hiện chỉ có duy nhất 1 chế độ là **Minigame Gold Quest (Đại Chiến Mở Rương Cướp Vàng)** — đấu trường thi đấu trắc nghiệm tương tác thời gian thực theo phòng!\n\n";
        $msg .= "👉 **Truy cập ngay:** [Đấu Trường Minigame]({$minigameUrl})\n\n";
        $msg .= "🏆 **Cách tham gia & Luật chơi:**\n";
        $msg .= "1. **Vào phòng:** Nhập **Mã PIN 6 số** do Giảng viên cung cấp và đặt **Tên hiển thị (Nickname)** để tham gia ngay.\n";
        $msg .= "2. **Trả lời trắc nghiệm:** Làm bài theo tốc độ cá nhân độc lập. Trả lời **ĐÚNG** bạn sẽ được mở 1 trong **3 chiếc rương may mắn**; trả lời **SAI** bị dừng 2 giây xem đáp án đúng rồi tiếp tục.\n";
        $msg .= "3. **Mở Rương Bí Ẩn (xếp hạng ngay trong phòng đấu):**\n";
        $msg .= "   - 💰 **Cộng vàng:** +20, +50, +100 hoặc +250 vàng (vàng dùng để xếp hạng trong ván đấu, không phải tiền ví).\n";
        $msg .= "   - 📈 **Nhân hệ số:** Nhân thêm +10% hoặc +25% tổng số vàng.\n";
        $msg .= "   - ⚔️ **Cướp vàng (Steal):** Chọn 1 đối thủ bất kỳ trong phòng để **cướp 10% - 30% vàng** của họ!\n";
        $msg .= "   - 🔄 **Tráo đổi (Swap):** Đổi toàn bộ số vàng và thứ hạng hiện tại của bạn với 1 người chơi khác!\n";
        $msg .= "4. **Vinh danh:** Khi hết giờ, hệ thống khóa tương tác và vinh danh Top 1, Top 2, Top 3 trên Bục vinh quang (Podium).\n\n";

        if ($user && $user->canManageMinigames()) {
            $msg .= "👨‍🏫 **Dành riêng cho Giảng viên / Admin:** Bạn có thể vào tab **\"Quản Lý Phòng Chơi\"** để tìm kiếm bộ câu hỏi hoặc tạo đề mới (thủ công, AI tự động, hoặc dán JSON Blooket), bấm **\"Mở Phòng Ngay\"**, lấy mã PIN và chiếu cho cả lớp tranh tài!\n\n";
        }

        if ($totalQuizzes > 0) {
            $msg .= "Hiện hệ thống đang có **{$totalQuizzes} bộ đề câu hỏi Gold Quest** công khai sẵn sàng để tổ chức phòng đấu.\n\n";
        }

        $msg .= '*(Lưu ý: Các chế độ quay tên **Đua Vịt, Gắp Thú, Câu Cá** thuộc mục **Random Gọi Tên May Mắn**, không phải Minigame).*';

        return [
            'message' => $msg,
            'intent' => 'minigame',
            'suggested_chips' => [
                'Luật chơi Gold Quest',
                'Cách mở rương & cướp vàng',
                'Thử thách Challenge',
                'Xem các khóa học hot',
            ],
        ];
    }

    /**
     * Phân biệt rõ ràng 2 tính năng độc lập: Minigame Gold Quest vs Random Gọi Tên May Mắn.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleMinigameVsRandom(?User $user): array
    {
        $minigameUrl = route('minigame.index');
        $randomUrl = route('random.index');

        $msg = "Trên **Ctrl C+V LMS**, **Minigame** và **Random** là **2 tính năng hoàn toàn khác nhau**:\n\n";
        $msg .= "1. **[Minigame Gold Quest]({$minigameUrl}) (Đấu trường trắc nghiệm Cướp Vàng):**\n";
        $msg .= "   - Dùng để **thi đấu trả lời câu hỏi trắc nghiệm** theo phòng qua **Mã PIN 6 số**.\n";
        $msg .= "   - Trả lời đúng được mở 1 trong 3 rương (+vàng, nhân %, cướp vàng, swap) để tranh Top 1–2–3 trên Podium.\n\n";
        $msg .= "2. **[Random Gọi Tên May Mắn]({$randomUrl}) (Công cụ chọn/gọi tên học viên ngẫu nhiên):**\n";
        $msg .= "   - Dùng cho giảng viên/lớp học **chọn ngẫu nhiên 1 học viên** từ danh sách (có Thẻ điểm danh, Xáo trộn, tải danh sách lớp).\n";
        $msg .= '   - Gồm 3 hình thức trực quan: **Đua Vịt**, **Gắp Thú**, và **Câu Cá Đại Dương** — hoàn toàn **không phải Minigame Gold Quest**, không có mã PIN hay câu hỏi trắc nghiệm.';

        return [
            'message' => $msg,
            'intent' => 'minigame_vs_random',
            'suggested_chips' => [
                'Luật chơi Gold Quest',
                'Đua Vịt hoạt động thế nào?',
                'Kho tài liệu',
                'Lập trình Web',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi về Kho Tài Liệu học tập (tài liệu, giáo trình, mã nguồn, tải file, đăng tài liệu).
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleDocuments(string $query, ?User $user): array
    {
        $docsUrl = route('documents.index');
        $uploadUrl = route('documents.create');
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        // Nếu hỏi tài liệu được tải nhiều nhất / xem nhiều nhất -> dùng toolbox xếp hạng chính xác
        if (preg_match('/(tai\s*nhieu\s*nhat|luot\s*tai\s*cao\s*nhat|nhieu\s*luot\s*tai|xem\s*nhieu\s*nhat|top\s*\d*\s*tai\s*lieu)/i', $ascii)) {
            $sortBy = str_contains($ascii, 'xem') ? 'most_viewed' : 'most_downloaded';
            $docStats = $this->toolbox?->queryDocuments(['sort_by' => $sortBy, 'limit' => 5]) ?? ['documents' => []];
            $rankedDocs = $docStats['documents'] ?? [];

            if (! empty($rankedDocs)) {
                $heading = $sortBy === 'most_viewed'
                    ? '**Top tài liệu được xem nhiều nhất trong Kho Tài Liệu:**'
                    : '**Top tài liệu được tải nhiều nhất trong Kho Tài Liệu:**';
                $msg = "{$heading}\n\n";

                foreach ($rankedDocs as $idx => $doc) {
                    $num = $idx + 1;
                    $msg .= "{$num}. [{$doc['title']}]({$doc['url']}) — Tác giả: **{$doc['author']}** • Chuyên mục: **{$doc['category']}** • **{$doc['downloads']} lượt tải** • {$doc['views']} lượt xem\n";
                }

                $msg .= "\nXem toàn bộ tại: [Kho Tài Liệu]({$docsUrl})";

                return [
                    'message' => $msg,
                    'intent' => 'documents',
                    'suggested_chips' => ['Kho tài liệu', 'Giảng viên tải nhiều nhất', 'Lập trình Web'],
                ];
            }
        }

        $summary = $this->contextService?->getDocumentsSummary() ?? ['total_documents' => 0, 'documents_list' => []];
        $matched = $this->contextService?->findRelevantDocuments($query, 4) ?? [];
        $docsToShow = ! empty($matched) ? $matched : array_slice($summary['documents_list'] ?? [], 0, 4);
        $totalDocs = $summary['total_documents'] ?? count($docsToShow);

        $msg = "**Kho Tài Liệu Ctrl C+V** hiện có **{$totalDocs} bộ tài liệu học tập** miễn phí (giáo trình PDF, ebook, slide, đề thi, mã nguồn đồ án & tài nguyên lập trình tổng hợp).\n\n";
        $msg .= "**Truy cập:** [Kho Tài Liệu]({$docsUrl})\n\n";

        if (! empty($docsToShow)) {
            $msg .= "**Tài liệu phù hợp & nổi bật:**\n";
            foreach ($docsToShow as $doc) {
                $msg .= "- [{$doc['title']}]({$doc['url']}) — Tác giả: **{$doc['author']}** • Chuyên mục: **{$doc['category']}** • {$doc['files_count']} file • {$doc['downloads']} lượt tải\n";
            }
            $msg .= "\n";
        }

        $msg .= 'Bạn có thể bấm vào từng tài liệu để xem chi tiết và nhấn **Tải xuống** hoàn toàn miễn phí.';

        if ($user && $user->canManageDocuments()) {
            $msg .= "\n\n**Dành cho Giảng viên / Admin:** Bạn có thể chia sẻ thêm học liệu mới tại [+ Đăng tài liệu mới]({$uploadUrl}).";
        }

        return [
            'message' => $msg,
            'intent' => 'documents',
            'suggested_chips' => [
                'Tài liệu Python',
                'Tài liệu JavaScript',
                'Lập trình Web',
                'Random Gọi Tên',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi về tính năng Random Gọi Tên May Mắn (Đua Vịt & Gắp Thú).
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleRandomPicker(?User $user): array
    {
        $randomUrl = route('random.index');

        $msg = "**Random Gọi Tên May Mắn** là công cụ chọn tên học viên ngẫu nhiên dành cho lớp học và sự kiện trên **Ctrl C+V LMS** (tách biệt hoàn toàn với đấu trường trắc nghiệm **Minigame Gold Quest**).\n\n";
        $msg .= "**Truy cập ngay:** [Mở Random Gọi Tên May Mắn]({$randomUrl})\n\n";
        $msg .= "**3 chế độ chọn ngẫu nhiên trực quan:**\n";
        $msg .= "1. **Đua Vịt:** Đường đua Canvas 60FPS mượt mà, đếm ngược xuất phát, bảng xếp hạng Live, bật/tắt âm thanh, chế độ toàn màn hình và chọn giữ lại hoặc loại bỏ người vừa thắng.\n";
        $msg .= "2. **Gắp Thú:** Hiển thị danh sách học viên -> biến thành 3 nhân vật thú ngẫu nhiên kèm số thứ tự -> ẩn tên và xáo trộn lộn xộn trong lồng kính -> điều khiển cần gắp để gắp ngẫu nhiên 1 người may mắn.\n";
        $msg .= "3. **Câu Cá Đại Dương:** Chọn ngẫu nhiên người may mắn theo chủ đề câu cá sinh động.\n\n";
        $msg .= '**Tiện ích quản lý danh sách:** Nhập danh sách tên tùy ý (hoặc tải nhanh dữ liệu mẫu), dùng **Thẻ điểm danh** để tắt/bật học viên vắng mặt và nhấn **Xáo trộn**.';

        return [
            'message' => $msg,
            'intent' => 'random_picker',
            'suggested_chips' => [
                'Đua Vịt hoạt động thế nào?',
                'Gắp Thú là gì?',
                'Kho tài liệu',
                'Lập trình Web',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi về Ví tiền, số dư và Nạp tiền qua VietQR.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleWallet(?User $user): array
    {
        $walletUrl = route('wallet.deposit');

        if (! $user) {
            $msg = "**Ví tiền & Nạp tiền VietQR:**\n\n";
            $msg .= 'Vui lòng [Đăng nhập]('.route('login').") để kiểm tra số dư ví, nạp tiền qua mã QR ngân hàng (VietQR) và mua các khóa học có phí trên hệ thống.\n\n";
            $msg .= "Truy cập sau khi đăng nhập: [Ví tiền & Nạp tiền VietQR]({$walletUrl}).";

            return [
                'message' => $msg,
                'intent' => 'wallet',
                'suggested_chips' => ['Khóa học miễn phí', 'Lập trình Web'],
            ];
        }

        $balance = $user->formatted_balance ?? number_format($user->balance ?? 0, 0, ',', '.').' đ';
        $msg = "**Ví tiền của {$user->name}:**\n";
        $msg .= "- Số dư hiện tại: **{$balance}**\n\n";
        $msg .= "**Cách nạp tiền bằng VietQR:**\n";
        $msg .= "1. Mở menu **Profile** ở góc trên bên phải -> chọn **Ví tiền** (hoặc vào thẳng [Ví tiền & Nạp tiền VietQR]({$walletUrl})).\n";
        $msg .= "2. Chọn hoặc nhập số tiền muốn nạp -> bấm tạo giao dịch để hiển thị **mã QR VietQR**.\n";
        $msg .= '3. Quét mã chuyển khoản và bấm **Xác nhận** để cộng tiền vào ví dùng đăng ký các khóa học trả phí.';

        return [
            'message' => $msg,
            'intent' => 'wallet',
            'suggested_chips' => [
                'Khóa học của tôi',
                'Khóa học miễn phí',
                'Kho tài liệu',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi tổng quan toàn bộ tính năng trên website hoặc thông tin liên hệ.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handlePlatformOverview(string $queryLower, array $catalogSummary): array
    {
        $totalCourses = $catalogSummary['total_courses'] ?? 0;
        $freeCount = $catalogSummary['free_courses_count'] ?? 0;
        $paidCount = $catalogSummary['paid_courses_count'] ?? 0;
        $quizzesCount = $catalogSummary['approved_quizzes_count'] ?? 0;
        $challengesSummary = $this->contextService?->getChallengesSummary() ?? ['total_challenges' => 0];
        $docsSummary = $this->contextService?->getDocumentsSummary() ?? ['total_documents' => 0];

        if (str_contains($queryLower, 'liên hệ') || str_contains($queryLower, 'lien he') || str_contains($queryLower, 'hotline')) {
            $msg = "**Thông tin liên hệ hỗ trợ Ctrl C+V LMS:**\n\n";
            $msg .= "- **Địa chỉ:** TP.HCM\n";
            $msg .= "- **Hotline:** 0334 087 441\n";
            $msg .= "- **Email:** contact.taamdev@gmail.com\n";
            $msg .= '- **Thời gian hỗ trợ:** Thứ 2 - Thứ 7 (07:00 - 19:00)';

            return [
                'message' => $msg,
                'intent' => 'platform_overview',
                'suggested_chips' => ['Lập trình Web', 'Kho tài liệu', 'Ví tiền VietQR'],
            ];
        }

        $msg = "**Ctrl C+V LMS** tích hợp đầy đủ các tính năng học tập và thực hành:\n\n";
        $msg .= '- [Khóa học trực tuyến]('.route('courses.index')."): **{$totalCourses} khóa học** ({$freeCount} miễn phí, {$paidCount} có phí) với bộ lọc giá & tìm kiếm cập nhật trực tiếp.\n";
        $msg .= '- [Code Challenge]('.route('challenges.index').'): **'.($challengesSummary['total_challenges'] ?? 0)." thử thách thuật toán** (chấm code JavaScript, TypeScript, Python, PHP). Giải đủ **5 bài** để mở khóa **Viền Avatar Phát Sáng**.\n";
        $msg .= '- [Kho tài liệu]('.route('documents.index').'): **'.($docsSummary['total_documents'] ?? 0)." tài liệu** giáo trình PDF, slide, mã nguồn tải miễn phí.\n";
        $msg .= '- [Bài kiểm tra trắc nghiệm]('.route('student.quizzes.index')."): **{$quizzesCount} bài kiểm tra** bấm giờ, chấm điểm tự động và xem giải thích.\n";
        $msg .= '- [Minigame Gold Quest]('.route('minigame.index')."): Đấu trường trắc nghiệm cướp vàng & mở rương thời gian thực.\n";
        $msg .= '- [Random Gọi Tên May Mắn]('.route('random.index')."): Đua Vịt, Gắp Thú và Câu Cá Đại Dương.\n";
        $msg .= '- [Ví tiền & Nạp tiền VietQR]('.route('wallet.deposit')."): Nạp ví bằng mã QR và đăng ký khóa học nhanh (có thể nhờ tôi đăng ký trực tiếp khi hỏi về 1 khóa học cụ thể!).\n";
        $msg .= '- [Hồ sơ cá nhân]('.route('profile.edit')."): Đổi ảnh đại diện, chọn **Viền Avatar**, đổi Email, đổi mật khẩu.\n";
        $msg .= '- **Liên hệ:** TP.HCM • Hotline **0334 087 441** • Email **contact.taamdev@gmail.com**';

        return [
            'message' => $msg,
            'intent' => 'platform_overview',
            'suggested_chips' => [
                'Thử thách Challenge',
                'Mở khóa Viền Avatar',
                'Kho tài liệu',
                'Ví tiền VietQR',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi về Thông báo, Hồ sơ cá nhân, Đánh giá, Báo cáo hoặc Quản trị.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleAccountNotifications(?User $user): array
    {
        $notificationsUrl = route('notifications.index');
        $profileUrl = route('profile.edit');

        $msg = "**Quản lý Tài khoản, Hồ sơ & Thông báo trên Ctrl C+V LMS:**\n\n";
        $msg .= "- **Thông báo:** Nhấn biểu tượng **Chuông** ở góc trên bên phải (cạnh Profile) hoặc truy cập [Thông báo hệ thống]({$notificationsUrl}) để xem và đánh dấu đã đọc.\n";
        $msg .= "- **Hồ sơ cá nhân ([Mở Hồ sơ]({$profileUrl})):** Cập nhật ảnh đại diện, chuyển sang tab **Viền Avatar** để chọn viền mặc định hoặc **Khung Viền Phát Sáng (Glow)** tùy chỉnh màu (mở khóa sau 5 Challenge), cập nhật tên, **Đổi Email** hoặc đổi mật khẩu.\n";
        $msg .= '- **Đánh giá & Báo cáo:** Trong trang chi tiết mỗi khóa học, học viên có thể chấm điểm 1-5 sao, viết nhận xét hoặc báo cáo nội dung vi phạm.';

        if ($user && $user->isAdmin()) {
            $msg .= "\n- **Trang quản trị Admin:** Truy cập [Bảng điều khiển Admin](".route('admin.dashboard').') để duyệt khóa học/quiz, quản lý người dùng, ví tiền, báo cáo, kho tài liệu và quản lý Challenge.';
        }

        return [
            'message' => $msg,
            'intent' => 'account_notifications',
            'suggested_chips' => [
                'Mở khóa Viền Avatar',
                'Khóa học của tôi',
                'Ví tiền VietQR',
            ],
        ];
    }

    /**
     * Xử lý câu hỏi về Code Challenge (HackerRank) và Khung Viền Avatar Phát Sáng (Glow).
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleChallengeAndAvatarFrame(string $query, ?User $user, array $userProgress): array
    {
        $summary = $this->contextService?->getChallengesSummary() ?? [];
        $matched = $this->contextService?->findRelevantChallenges($query, 4) ?? [];
        $challengesUrl = $summary['challenges_url'] ?? route('challenges.index');
        $profileUrl = route('profile.edit');
        $required = (int) ($summary['required_for_glow'] ?? 5);
        $total = (int) ($summary['total_challenges'] ?? 0);
        $easy = (int) ($summary['easy_count'] ?? 0);
        $medium = (int) ($summary['medium_count'] ?? 0);
        $hard = (int) ($summary['hard_count'] ?? 0);

        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));
        $asksAdminCreate = (bool) preg_match('/(tao|quan ly|them|sua|xoa)\s*(bai\s*)?(challenge|thu thach)/i', $ascii);
        $asksAvatarFrame = (bool) preg_match('/(vien avatar|khung vien|avatar frame|phat sang|\bglow\b|mo khoa vien|doi mau vien)/i', $ascii);

        if ($asksAdminCreate) {
            $msg = "**Quyền quản lý Code Challenge trên Ctrl C+V LMS:**\n\n";
            $msg .= "- **Chỉ duy nhất Admin (Quản trị viên)** mới có quyền tạo, chỉnh sửa, ẩn/hiện hoặc xóa Challenge và bộ test case.\n";
            $msg .= "- Giảng viên và học viên chỉ tham gia giải bài và không thấy mục quản lý Challenge.\n";
            if ($user && $user->isAdmin()) {
                $msg .= '- Truy cập ngay trang quản trị: [Quản Lý Challenge (Admin)]('.route('admin.challenges.index').").\n";
            }
            $msg .= "\nHiện có **{$total} thử thách** (**{$easy} Dễ**, **{$medium} Trung bình**, **{$hard} Khó**) tại [Đấu Trường Challenge]({$challengesUrl}).";

            return [
                'message' => $msg,
                'intent' => 'challenge',
                'suggested_chips' => ['Thử thách Challenge', 'Mở khóa Viền Avatar', 'Quản trị Admin Panel'],
            ];
        }

        if ($asksAvatarFrame) {
            $msg = "**Khung Viền Avatar Phát Sáng (Glow Frame) trên Ctrl C+V LMS:**\n\n";
            $msg .= "- **Điều kiện mở khóa:** Hoàn thành tối thiểu **{$required} bài Challenge** (`Accepted`) trên hệ thống.\n";
            $msg .= "- **Cách bật & tùy chỉnh màu:** Vào [Hồ sơ cá nhân]({$profileUrl}) -> chuyển sang tab **Viền Avatar** (kế bên tab Ảnh đại diện), chọn **Khung Viền Phát Sáng (Glow)** và chọn màu sắc hiển thị nổi bật trên toàn bộ khóa học, bình luận và hồ sơ.\n";

            if ($user && ($userProgress['is_authenticated'] ?? false)) {
                $solved = (int) ($userProgress['challenges_solved_count'] ?? 0);
                $unlocked = (bool) ($userProgress['has_unlocked_glow_frame'] ?? false);
                $msg .= $unlocked
                    ? "- **Trạng thái của bạn:** Bạn đã hoàn thành **{$solved}/{$required} bài** và **đã mở khóa** thành công! Hãy vào tab Viền Avatar để tùy chỉnh màu ngay."
                    : "- **Tiến độ của bạn:** Đã hoàn thành **{$solved}/{$required} bài** (còn thiếu **".max(0, $required - $solved).' bài** nữa để mở khóa).';
            } else {
                $msg .= '- Hãy [Đăng nhập]('.route('login').') và chinh phục các thử thách tại [Trang Challenge]('.$challengesUrl.').';
            }

            return [
                'message' => $msg,
                'intent' => 'challenge',
                'suggested_chips' => ['Thử thách Challenge', 'Bài Challenge dễ', 'Hồ sơ cá nhân'],
            ];
        }

        $msg = "**Thử Thách Thuật Toán & Code Challenge ([Mở Challenge]({$challengesUrl})):**\n\n";
        $msg .= "- Tổng số bài hiện có: **{$total} bài** (**{$easy} Dễ**, **{$medium} Trung bình**, **{$hard} Khó**).\n";
        $msg .= "- **Ngôn ngữ chấm code trực tiếp:** **JavaScript, TypeScript, Python, PHP** (danh mục hỗ trợ 15 ngôn ngữ kèm icon chuẩn).\n";
        $msg .= "- **Chạy thử vs Nộp bài:**\n";
        $msg .= "  + **Chạy thử (Sample):** Chạy nhanh các test mẫu để kiểm tra logic, không lưu vào lịch sử nộp.\n";
        $msg .= "  + **Nộp bài (Submit):** Chấm cả test mẫu và các **test ẩn** (chống hardcode & kiểm tra dữ liệu biên). Khi đạt `Accepted`, nút nộp bài sẽ khóa thành **\"Đã hoàn thành ✓\"** (mỗi tài khoản chỉ tính 1 lượt Pass/bài), nhưng bạn vẫn dùng nút **Chạy thử** thoải mái.\n";
        $msg .= "- **Phần thưởng:** Hoàn thành **{$required} bài Challenge** để mở khóa **Khung Viền Avatar Phát Sáng** tại [Hồ sơ cá nhân]({$profileUrl}).\n";

        if (! empty($matched)) {
            $msg .= "\n**Các bài Challenge tiêu biểu:**\n";
            foreach ($matched as $ch) {
                $msg .= "- [{$ch['title']}]({$ch['url']}) — **{$ch['difficulty']}** • {$ch['language']} • {$ch['category']}\n";
            }
        }

        if ($user && ($userProgress['is_authenticated'] ?? false)) {
            $solved = (int) ($userProgress['challenges_solved_count'] ?? 0);
            $msg .= "\nTiến độ Challenge của bạn: **{$solved}/{$required} bài** hoàn thành.";
        }

        return [
            'message' => $msg,
            'intent' => 'challenge',
            'suggested_chips' => [
                'Mở khóa Viền Avatar',
                'Bài Challenge khó',
                'Lập trình Web',
                'Kho tài liệu',
            ],
        ];
    }

    /**
     * Trả lời linh hoạt các câu hỏi xếp hạng giảng viên theo khóa học, đánh giá, đánh giá tốt, học viên hoặc tài liệu tải nhiều nhất.
     *
     * @param  array<string, mixed>  $catalogSummary
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleTopTeachers(string $query, array $catalogSummary): array
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        $requestedCount = 10;
        if (preg_match('/\b(\d+)\b/', $ascii, $m)) {
            $n = (int) $m[1];
            if ($n > 0 && $n <= 15) {
                $requestedCount = $n;
            }
        } elseif (! preg_match('/(top|cac|nhung|danh\s*sach)/i', $ascii) && str_contains($ascii, 'nhat')) {
            $requestedCount = 3;
        }

        $sortBy = 'most_courses';

        if (str_contains($ascii, 'tai lieu') && preg_match('/(tai\s*nhieu|luot\s*tai)/i', $ascii)) {
            $sortBy = 'most_document_downloads';
            $headingLabel = 'có tài liệu được tải nhiều nhất';
        } elseif (preg_match('/(danh\s*gia\s*tot|5\s*sao|4\s*sao)/i', $ascii)) {
            $sortBy = 'most_good_reviews';
            $headingLabel = 'được đánh giá tốt (4-5 sao) nhiều nhất';
        } elseif (preg_match('/(danh\s*gia\s*cao|rating\s*cao|sao\s*cao)/i', $ascii)) {
            $sortBy = 'highest_rating';
            $headingLabel = 'có điểm đánh giá cao nhất';
        } elseif (preg_match('/(nhieu\s*(danh\s*gia|review)|dong\s*review)/i', $ascii)) {
            $sortBy = 'most_reviews';
            $headingLabel = 'có khóa học nhiều đánh giá nhất';
        } elseif (preg_match('/(dong\s*hoc\s*vien|nhieu\s*hoc\s*vien)/i', $ascii)) {
            $sortBy = 'most_students';
            $headingLabel = 'có nhiều học viên đăng ký nhất';
        } else {
            $headingLabel = 'có nhiều khóa học nhất';
        }

        $result = $this->toolbox?->queryTeachers([
            'sort_by' => $sortBy,
            'limit' => $requestedCount,
        ]) ?? ['teachers' => []];

        $slice = $result['teachers'] ?? [];

        if (empty($slice)) {
            return [
                'message' => 'Hiện tại hệ thống chưa có dữ liệu thống kê giảng viên phù hợp.',
                'intent' => 'top_teachers',
                'suggested_chips' => ['Tất cả khóa học', 'Khóa học miễn phí'],
            ];
        }

        $msg = '**Top '.count($slice)." giảng viên {$headingLabel} trên Ctrl C+V LMS:**\n\n";
        foreach ($slice as $idx => $t) {
            $num = $idx + 1;

            if ($sortBy === 'most_document_downloads') {
                $msg .= "{$num}. **{$t['name']}** — **{$t['document_downloads']} lượt tải** ({$t['documents_count']} tài liệu)";
                if (! empty($t['top_document'])) {
                    $doc = $t['top_document'];
                    $msg .= "\n   Tài liệu nổi bật: [{$doc['title']}]({$doc['url']}) (**{$doc['downloads']} lượt tải**)";
                }
                $msg .= "\n";
            } elseif (in_array($sortBy, ['most_reviews', 'most_good_reviews', 'highest_rating'], true)) {
                $msg .= "{$num}. **{$t['name']}** — ⭐ **{$t['average_rating']}/5.0** • **{$t['total_reviews']} đánh giá** (**{$t['good_reviews_count']} đánh giá tốt 4-5★**)";
                if (! empty($t['top_reviewed_course']) && $t['top_reviewed_course']['reviews_count'] > 0) {
                    $c = $t['top_reviewed_course'];
                    $msg .= "\n   Khóa nhiều đánh giá nhất: [{$c['title']}]({$c['url']}) (**{$c['reviews_count']} đánh giá**, ⭐ {$c['average_rating']}/5.0)";
                }
                $msg .= "\n";
            } elseif ($sortBy === 'most_students') {
                $msg .= "{$num}. **{$t['name']}** — **{$t['total_students']} học viên** ({$t['courses_count']} khóa học)\n";
            } else {
                $msg .= "{$num}. **{$t['name']}** — **{$t['courses_count']} khóa học** ({$t['total_students']} học viên • {$t['total_reviews']} đánh giá)\n";
            }
        }

        return [
            'message' => rtrim($msg),
            'intent' => 'top_teachers',
            'suggested_chips' => ['Tất cả khóa học', 'Khóa học miễn phí', 'Kho tài liệu'],
        ];
    }

    /**
     * Tra cứu thống kê & thông tin người dùng (chỉ dành cho Admin, không bao giờ trả mật khẩu).
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleAdminUsers(string $query, ?User $user): array
    {
        if (! $user || ! $user->isAdmin()) {
            return $this->guardrailService->getRefusalResponse();
        }

        $data = $this->contextService?->getAdminUsersContext($query) ?? [];

        if (! ($data['can_answer_directly'] ?? true)) {
            $adminUsersUrl = (string) ($data['admin_users_url'] ?? route('admin.dashboard', ['tab' => 'users']));
            $msg = "Hiện tại Trợ lý AI chưa thể truy xuất trực tiếp yêu cầu chi tiết này trong dữ liệu người dùng.\n\n";
            $msg .= "Với quyền **Admin**, bạn hãy vào trang **Admin → phần Người dùng (Users)** để tìm kiếm và kiểm tra chi tiết tại: [Quản lý Người dùng (Admin)]({$adminUsersUrl})";

            return [
                'message' => $msg,
                'intent' => 'admin_users',
                'suggested_chips' => ['Tổng số người dùng', 'Danh sách giảng viên', 'Danh sách học viên'],
            ];
        }

        $matched = $data['matched_users'] ?? [];

        if (! empty($matched)) {
            $msg = '**Kết quả tra cứu tài khoản người dùng** (Tìm thấy '.count($matched)." tài khoản):\n\n";
            foreach ($matched as $u) {
                $verifiedText = ! empty($u['email_verified']) ? 'Đã xác thực' : 'Chưa xác thực';
                $msg .= "- **{$u['name']}** (`#{$u['id']}` — **{$u['role_label']}**)\n";
                $msg .= "  Email: **{$u['email']}** ({$verifiedText})\n";
                $msg .= "  Số dư ví: **{$u['balance']}** • Đã đăng ký: **{$u['enrollments_count']}** khóa • Đang giảng dạy: **{$u['teaching_courses_count']}** khóa • Ngày tạo: {$u['created_at']}\n";

                if (! empty($u['enrolled_courses'])) {
                    $msg .= '  Khóa học đã đăng ký: '.implode(', ', $u['enrolled_courses'])."\n";
                }
                if (! empty($u['teaching_courses'])) {
                    $msg .= '  Khóa học giảng dạy: '.implode(', ', $u['teaching_courses'])."\n";
                }
            }

            return [
                'message' => rtrim($msg),
                'intent' => 'admin_users',
                'suggested_chips' => ['Tổng số người dùng', 'Danh sách giảng viên', 'Admin Panel'],
            ];
        }

        $total = $data['total_users'] ?? 0;
        $students = $data['students_count'] ?? 0;
        $teachers = $data['teachers_count'] ?? 0;
        $admins = $data['admins_count'] ?? 0;
        $googleCount = $data['google_users_count'] ?? 0;
        $newest = $data['newest_users'] ?? [];

        $msg = "**Thống kê tài khoản người dùng trên Ctrl C+V LMS:**\n\n";
        $msg .= "- Tổng số người dùng: **{$total}** tài khoản\n";
        $msg .= "- Học viên: **{$students}** • Giảng viên: **{$teachers}** • Quản trị viên (Admin): **{$admins}**\n";
        $msg .= "- Liên kết Google OAuth: **{$googleCount}** tài khoản\n";

        if (! empty($newest)) {
            $msg .= "\n**Người dùng đăng ký gần nhất:**\n";
            foreach ($newest as $u) {
                $msg .= "- **{$u['name']}** ({$u['role_label']}) — `{$u['email']}` • {$u['created_at']}\n";
            }
        }

        return [
            'message' => rtrim($msg),
            'intent' => 'admin_users',
            'suggested_chips' => ['Danh sách giảng viên', 'Danh sách học viên', 'Admin Panel'],
        ];
    }

    /**
     * Xử lý câu hỏi về các tính năng quản trị trong Admin Panel.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleAdminGuide(string $query, ?User $user): array
    {
        $adminUrl = route('admin.dashboard');
        $adminChallengesUrl = route('admin.challenges.index');
        $adminCoursesUrl = route('admin.courses.index');
        $adminQuizzesUrl = route('admin.quizzes.index');
        $adminDocsUrl = route('admin.documents.index');

        $msg = "**Hệ thống Quản trị Admin Panel trên Ctrl C+V LMS:**\n\n";
        $msg .= "- **Phân quyền:** Chỉ tài khoản có vai trò **Admin** mới truy cập được [Bảng điều khiển Admin]({$adminUrl}).\n";
        $msg .= "- **Quản lý nội dung & phân trang mượt mà:**\n";
        $msg .= "  + [Khóa học / Bài học]({$adminCoursesUrl}): Duyệt khóa học, tạo/sửa khóa học (ô chọn **Giảng viên phụ trách** có thanh tìm kiếm nhanh), phân trang gọn.\n";
        $msg .= "  + [Bài kiểm tra (Quizzes)]({$adminQuizzesUrl}): Duyệt đề, tạo đề thủ công/JSON/AI, ô chọn **Khóa học áp dụng** có thanh tìm kiếm nhanh trên toàn bộ khóa học.\n";
        $msg .= "  + [Kho Tài Liệu]({$adminDocsUrl}): Quản lý tài liệu, ô chọn **Tác giả / Người đăng tải** có thanh tìm kiếm nhanh theo tên hoặc email.\n";
        $msg .= "  + [Quản lý Challenge]({$adminChallengesUrl}): **Độc quyền Admin** tạo/sửa/xóa bài toán HackerRank, cấu hình ngôn ngữ & test case.\n";
        $msg .= '- **Quản lý hệ thống:** Điều chỉnh vai trò người dùng, cộng/trừ số dư ví, xử lý báo cáo vi phạm.';

        return [
            'message' => $msg,
            'intent' => 'admin_guide',
            'suggested_chips' => [
                'Thử thách Challenge',
                'Bảng điều khiển Giảng viên',
                'Kho tài liệu',
            ],
        ];
    }

    /**
     * Khóa học của tôi & tiến độ (gọn gàng, rõ ý)
     */
    protected function handleMyCourses(?User $user, array $userProgress, array $catalogSummary): array
    {
        if (! $user) {
            $msg = "**Bạn chưa đăng nhập**\n\n";
            $msg .= 'Vui lòng [Đăng nhập]('.route('login').') hoặc [Đăng ký]('.route('register').") để theo dõi tiến độ học tập và bài học tiếp theo.\n\n";
            $msg .= "**Khóa học tiêu biểu:**\n";

            $coursesList = array_slice($catalogSummary['courses_list'] ?? [], 0, 3);
            foreach ($coursesList as $c) {
                $msg .= "- [{$c['title']}]({$c['url']}) — Giảng viên: **{$c['teacher']}** • **{$c['price']}**\n";
            }

            return [
                'message' => $msg,
                'intent' => 'my_courses',
                'suggested_chips' => [
                    'Lập trình Web',
                    'Khóa học miễn phí',
                ],
            ];
        }

        $enrolledCourses = $userProgress['enrolled_courses'] ?? [];
        $totalEnrolled = (int) ($userProgress['enrolled_count'] ?? count($enrolledCourses));
        $teachingCourses = $userProgress['teaching_courses'] ?? [];

        if ($totalEnrolled === 0 && empty($teachingCourses)) {
            $msg = "Chào **{$user->name}**, hiện tại bạn chưa đăng ký khóa học nào trên hệ thống.\n\n";
            $msg .= 'Bạn có thể khám phá thêm tại [Danh mục khóa học]('.route('courses.index').') hoặc nhắn chủ đề bạn quan tâm để mình tìm giúp nhé!';

            return [
                'message' => $msg,
                'intent' => 'my_courses',
                'suggested_chips' => [
                    'Lập trình Web',
                    'Lộ trình học',
                    'Khóa học miễn phí',
                ],
            ];
        }

        $parts = [];

        if ($totalEnrolled > 0) {
            $enrolledMsg = "**Tiến độ học tập của {$user->name}** (**{$totalEnrolled} khóa học** đã đăng ký):\n\n";
            $displayedCourses = array_slice($enrolledCourses, 0, 15);

            foreach ($displayedCourses as $course) {
                $percent = $course['progress_percent'];
                $completed = $course['completed_lessons'];
                $total = $course['total_lessons'];

                $enrolledMsg .= "- [{$course['title']}]({$course['url']})\n";
                $enrolledMsg .= "  Tiến độ: **{$percent}%** ({$completed}/{$total} bài)\n";

                if (! empty($course['next_lesson'])) {
                    $next = $course['next_lesson'];
                    $enrolledMsg .= "  Bài tiếp theo: [{$next['title']}]({$next['url']})\n";
                } else {
                    $enrolledMsg .= "  Trạng thái: Đã hoàn thành toàn bộ bài học\n";
                }
            }

            if ($totalEnrolled > count($displayedCourses)) {
                $remaining = $totalEnrolled - count($displayedCourses);
                $profileUrl = route('profile.edit').'#enrolled-courses';
                $enrolledMsg .= "\n... và **{$remaining} khóa học khác**. Xem toàn bộ danh sách tại: [Hồ sơ cá nhân]({$profileUrl})";
            }

            $parts[] = rtrim($enrolledMsg);
        } elseif (! empty($teachingCourses)) {
            $parts[] = "Chào **{$user->name}**, hiện tại bạn **chưa đăng ký học** khóa học nào với vai trò học viên.";
        }

        if (! empty($teachingCourses)) {
            $statusLabels = [
                'approved' => 'Đã duyệt',
                'pending' => 'Chờ duyệt',
                'rejected' => 'Từ chối',
                'draft' => 'Nháp',
            ];
            $teachMsg = '**Khóa học bạn đang giảng dạy / đã tạo** ('.count($teachingCourses)." khóa):\n\n";

            foreach ($teachingCourses as $course) {
                $statusText = $statusLabels[$course['status'] ?? ''] ?? ($course['status'] ?? 'Đang cập nhật');
                $teachMsg .= "- [{$course['title']}]({$course['url']}) — **{$statusText}** • {$course['lessons_count']} bài • {$course['enrollments_count']} học viên • **{$course['formatted_price']}**\n";
            }

            $teachMsg .= "\nQuản lý khóa học tại: [Bảng điều khiển Giảng viên](".route('instructor.dashboard').')';
            $parts[] = rtrim($teachMsg);
        }

        return [
            'message' => implode("\n\n", $parts),
            'intent' => 'my_courses',
            'suggested_chips' => ! empty($teachingCourses)
                ? ['Tạo bài giảng', 'Tạo đề kiểm tra', 'Lộ trình học']
                : ['Lộ trình học', 'Luyện thi trắc nghiệm', 'Khóa học miễn phí'],
        ];
    }

    /**
     * Phản hồi khi người dùng hỏi chung chung về "tất cả khóa học" / "danh sách khóa học".
     */
    protected function handleAllCourses(array $catalogSummary): array
    {
        $total = $catalogSummary['total_courses'] ?? 0;
        $url = route('courses.index');

        $msg = "Hệ thống Ctrl C+V hiện có **{$total} khóa học** với rất nhiều lĩnh vực và chủ đề phong phú.\n\n";
        $msg .= "Nếu liệt kê toàn bộ thì như vậy sẽ có rất nhiều khóa học. Bạn có thể cho tôi biết bạn đang quan tâm đến lĩnh vực hay công nghệ nào (ví dụ: **Lập trình Web**, **Laravel & PHP**, **Frontend & React**, **Cơ sở dữ liệu**...) không để có thể dễ dàng tìm kiếm khóa học phù hợp hơn cho bạn?\n\n";
        $msg .= "*(Bạn cũng có thể xem trực tiếp toàn bộ danh mục trên web tại [Xem danh mục khóa học]({$url}))*.";

        return [
            'message' => $msg,
            'intent' => 'all_courses',
            'suggested_chips' => [
                'Lập trình Web',
                'Laravel & PHP',
                'Frontend & React',
                'Lộ trình học',
            ],
        ];
    }

    /**
     * Khóa học miễn phí
     */
    protected function handleFreeCourses(array $catalogSummary): array
    {
        $courses = $catalogSummary['courses_list'] ?? [];
        $freeCourses = array_values(array_filter(
            $courses,
            fn ($c) => $c['price'] === 'Miễn phí' || str_contains(mb_strtolower($c['price']), 'miễn phí')
        ));

        if (empty($freeCourses)) {
            $msg = 'Hiện tại các khóa học đang có mức học phí tượng trưng. Bạn có thể xem toàn bộ tại: [Danh mục khóa học]('.route('courses.index').').';

            return [
                'message' => $msg,
                'intent' => 'free_courses',
                'suggested_chips' => ['Lập trình Web', 'Lộ trình học'],
            ];
        }

        $totalFree = count($freeCourses);
        $topFree = array_slice($freeCourses, 0, 5);
        $msg = "**Khóa học miễn phí** (hiện có **{$totalFree} khóa**, nổi bật):\n\n";

        foreach ($topFree as $c) {
            $msg .= "- [{$c['title']}]({$c['url']})\n";
            $msg .= "  Giảng viên: **{$c['teacher']}** • {$c['lessons_count']} bài giảng\n";
        }

        if ($totalFree > 5) {
            $msg .= "\nXem toàn bộ danh sách: [Lọc tất cả khóa học miễn phí](".route('courses.index', ['price' => 'free']).')';
        }

        return [
            'message' => $msg,
            'intent' => 'free_courses',
            'suggested_chips' => [
                'Lộ trình học',
                'Lập trình Web',
                'Khóa học của tôi',
            ],
        ];
    }

    /**
     * Lộ trình học tập
     */
    protected function handleRoadmap(array $catalogSummary, array $relevantCourses): array
    {
        $courses = $catalogSummary['courses_list'] ?? [];

        $msg = "**Lộ trình học tập đề xuất (3 bước):**\n\n";

        $msg .= "1. **Nền tảng & Cú pháp:**\n";
        if (! empty($courses)) {
            $first = $courses[0];
            $msg .= "   - Học: [{$first['title']}]({$first['url']}) ({$first['price']})\n";
        } else {
            $msg .= "   - Nắm vững kiến thức cơ bản và tư duy logic.\n";
        }

        $msg .= "2. **Thực hành Dự án:**\n";
        if (count($courses) > 1) {
            $second = $courses[1];
            $msg .= "   - Học: [{$second['title']}]({$second['url']}) ({$second['price']})\n";
        } else {
            $msg .= "   - Xây dựng ứng dụng hoàn chỉnh và tương tác cơ sở dữ liệu.\n";
        }

        $msg .= "3. **Đánh giá Kiến thức:**\n";
        $msg .= '   - Làm bài kiểm tra tại [Thi Trắc Nghiệm / Quizzes]('.route('student.quizzes.index').") để củng cố phản xạ.\n";

        return [
            'message' => $msg,
            'intent' => 'roadmap',
            'suggested_chips' => [
                'Lập trình Web',
                'Khóa học miễn phí',
                'Luyện thi trắc nghiệm',
            ],
        ];
    }

    /**
     * Thi trắc nghiệm
     */
    protected function handleQuizzes(array $catalogSummary = []): array
    {
        $url = route('student.quizzes.index');
        $quizzesCount = (int) ($catalogSummary['approved_quizzes_count'] ?? 0);

        $msg = '**Hệ thống thi trắc nghiệm Ctrl C+V**'.($quizzesCount > 0 ? " (hiện có **{$quizzesCount} bài kiểm tra** đã duyệt)" : '').":\n\n";
        $msg .= "- Tự động bấm giờ và tính điểm tức thì\n";
        $msg .= "- Xem lại lời giải thích chi tiết sau khi nộp bài\n";
        $msg .= "- Luyện đề theo từng khóa học bạn đã đăng ký hoặc bài kiểm tra tự do\n\n";
        $msg .= "Truy cập ngay: [Vào Trang Thi Trắc Nghiệm]({$url})";

        return [
            'message' => $msg,
            'intent' => 'quizzes',
            'suggested_chips' => [
                'Thử thách Challenge',
                'Lập trình Web',
                'Lộ trình học',
            ],
        ];
    }

    /**
     * Hướng dẫn cách đăng ký / mua khóa học trên Ctrl C+V LMS.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleHowToEnroll(?User $user): array
    {
        $coursesUrl = route('courses.index');
        $walletUrl = route('wallet.deposit');

        $msg = "**Cách đăng ký khóa học trên Ctrl C+V LMS:**\n\n";
        $msg .= "**Cách 1: Đăng ký trực tiếp trên trang khóa học**\n";
        $msg .= "1. Truy cập [Danh mục khóa học]({$coursesUrl}) và bấm vào khóa học bạn muốn học.\n";
        $msg .= "2. Nhấn nút **\"Đăng ký học ngay\"** (với khóa miễn phí) hoặc **\"Mua khóa học\"** (với khóa có phí — trừ tự động từ số dư ví).\n\n";
        $msg .= "**Cách 2: Nhờ Trợ lý AI đăng ký giúp ngay tại đây**\n";
        $msg .= "- Bạn chỉ cần nhắn đúng tên 1 khóa học bạn muốn (ví dụ: `Làm quen với Gazebo`), tôi sẽ gửi thông tin chi tiết kèm 2 nút xác nhận để đăng ký ngay giúp bạn!\n\n";

        if (! $user) {
            $msg .= '*(Lưu ý: Bạn cần [Đăng nhập]('.route('login').') trước khi đăng ký và nhớ nạp tiền qua [Ví tiền VietQR]('.$walletUrl.') nếu chọn khóa có phí).*';
        } else {
            $balance = $user->formatted_balance ?? number_format($user->balance ?? 0, 0, ',', '.').' đ';
            $msg .= "Số dư ví hiện tại của bạn là **{$balance}** (có thể nạp thêm tại [Ví tiền VietQR]({$walletUrl})).";
        }

        return [
            'message' => $msg,
            'intent' => 'how_to_enroll',
            'suggested_chips' => [
                'Khóa học miễn phí',
                'Lập trình Web',
                'Ví tiền VietQR',
            ],
        ];
    }

    /**
     * Hướng dẫn cách xem bài giảng và theo dõi tiến độ học tập.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleHowToLearn(?User $user): array
    {
        $coursesUrl = route('courses.index');

        $msg = "**Cách học bài và theo dõi tiến độ trên Ctrl C+V LMS:**\n\n";
        $msg .= "1. Mở khóa học bạn đã đăng ký (từ [Danh mục khóa học]({$coursesUrl}) hoặc hỏi tôi **\"Khóa học của tôi\"** để lấy link học tiếp).\n";
        $msg .= "2. Chọn bài giảng theo thứ tự trong giáo trình (hỗ trợ **Video bài giảng**, **Văn bản kiến thức**, và **Bài tập trắc nghiệm**).\n";
        $msg .= '3. Sau khi học xong mỗi bài, bấm nút **"Đánh dấu đã hoàn thành"** để hệ thống tự động cộng % tiến độ hoàn thành khóa học.';

        return [
            'message' => $msg,
            'intent' => 'how_to_learn',
            'suggested_chips' => [
                'Khóa học của tôi',
                'Luyện thi trắc nghiệm',
                'Kho tài liệu',
            ],
        ];
    }

    /**
     * Hướng dẫn đăng ký tài khoản, đăng nhập, quên mật khẩu.
     *
     * @return array{message: string, intent: string, suggested_chips: array<int, string>}
     */
    protected function handleAuthGuide(?User $user): array
    {
        $loginUrl = route('login');
        $registerUrl = route('register');
        $profileUrl = route('profile.edit');

        $msg = "**Hướng dẫn Tài khoản & Đăng nhập Ctrl C+V LMS:**\n\n";
        $msg .= "- **Đăng ký mới:** Truy cập [Đăng ký tài khoản]({$registerUrl}), nhập họ tên, email và mật khẩu.\n";
        $msg .= "- **Đăng nhập:** Truy cập [Đăng nhập]({$loginUrl}) bằng email/mật khẩu hoặc nút **Đăng nhập với Google**.\n";
        $msg .= "- **Đổi / Quên mật khẩu:** Vào [Hồ sơ cá nhân]({$profileUrl}) để cập nhật mật khẩu hoặc sử dụng liên kết **Quên mật khẩu** trên màn hình đăng nhập.";

        if ($user) {
            $msg .= "\n\nBạn hiện đang đăng nhập với tài khoản **{$user->name}** ({$user->email}).";
        }

        return [
            'message' => $msg,
            'intent' => 'auth_guide',
            'suggested_chips' => [
                'Cách đăng ký khóa học',
                'Ví tiền VietQR',
                'Khóa học của tôi',
            ],
        ];
    }

    /**
     * Tìm kiếm và phân tích số liệu khóa học (Analytical Search Logic)
     */
    protected function handleSearch(string $query, array $relevantCourses, array $catalogSummary): array
    {
        if (empty($relevantCourses)) {
            $queryAscii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

            // Nếu khớp rõ ràng với tài liệu trong Kho Tài Liệu, ưu tiên hiển thị tài liệu thay vì báo không tìm thấy khóa học
            $matchedDocs = $this->contextService?->findRelevantDocuments($query, 3) ?? [];
            $matchedDocs = array_values(array_filter($matchedDocs, fn ($d) => ($d['match_score'] ?? 0) >= 20));
            if (! empty($matchedDocs)) {
                $msg = "**Tìm thấy tài liệu phù hợp trong Kho Tài Liệu:**\n\n";
                foreach ($matchedDocs as $doc) {
                    $msg .= "- [{$doc['title']}]({$doc['url']}) — Chuyên mục: **{$doc['category']}** • {$doc['files_count']} file • {$doc['downloads']} lượt tải\n";
                }
                $msg .= "\nXem thêm tại: [Kho Tài Liệu Ctrl C+V](".route('documents.index').')';

                return [
                    'message' => $msg,
                    'intent' => 'documents',
                    'suggested_chips' => ['Kho tài liệu', 'Lập trình Web', 'Random Gọi Tên'],
                ];
            }

            // Nếu khớp với bài toán Code Challenge, hiển thị trực tiếp thông tin bài Challenge đó
            $matchedChallenges = $this->contextService?->findRelevantChallenges($query, 3) ?? [];
            $matchedChallenges = array_values(array_filter($matchedChallenges, fn ($ch) => ($ch['match_score'] ?? 0) >= 20));
            if (! empty($matchedChallenges)) {
                $msg = "**Tìm thấy bài toán Code Challenge phù hợp:**\n\n";
                foreach ($matchedChallenges as $ch) {
                    $msg .= "- [{$ch['title']}]({$ch['url']}) — **{$ch['difficulty']}** • {$ch['language']} • {$ch['category']} • {$ch['passed_count']} lượt Pass\n";
                }
                $msg .= "\nXem toàn bộ thử thách tại: [Đấu Trường Challenge](".route('challenges.index').')';

                return [
                    'message' => $msg,
                    'intent' => 'challenge',
                    'suggested_chips' => ['Thử thách Challenge', 'Mở khóa Viền Avatar', 'Lập trình Web'],
                ];
            }

            // Nếu là câu hỏi "làm sao / cách / hướng dẫn / như thế nào..." mà chưa trúng ý cụ thể, trả lời hỗ trợ tổng quan thay vì "Không tìm thấy khóa học"
            $isQuestionOrHowTo = (bool) preg_match('/(lam\s*sao|cach|huong\s*dan|nhu\s*the\s*nao|the\s*nao|o\s*dau|tai\s*sao|co\s*the|giup|ho\s*tro)/i', $queryAscii)
                && ! preg_match('/(tim\s*khoa|khoa\s*hoc\s+[a-z0-9]+)/i', $queryAscii);

            if ($isQuestionOrHowTo) {
                $msg = "Tôi có thể hướng dẫn bạn thao tác trên **Ctrl C+V LMS**! Bạn đang muốn hỏi về mục nào?\n\n";
                $msg .= '- **Học tập & Thực hành:** Cách đăng ký khóa học, xem bài giảng, [Code Challenge]('.route('challenges.index').'), làm [Bài kiểm tra trắc nghiệm]('.route('student.quizzes.index').")\n";
                $msg .= '- **Tài liệu & Công cụ:** [Kho tài liệu]('.route('documents.index').'), [Minigame Gold Quest]('.route('minigame.index').'), [Random Gọi Tên]('.route('random.index').")\n";
                $msg .= '- **Tài khoản & Giao diện:** [Ví tiền VietQR]('.route('wallet.deposit').'), [Hồ sơ & Viền Avatar]('.route('profile.edit').')';

                return [
                    'message' => $msg,
                    'intent' => 'general_help',
                    'suggested_chips' => [
                        'Cách đăng ký khóa học',
                        'Thử thách Challenge',
                        'Mở khóa Viền Avatar',
                        'Kho tài liệu',
                    ],
                ];
            }

            // Nếu người dùng thực sự yêu cầu tìm khóa học nhưng không có khóa khớp -> gợi ý thay thế
            $explicitCourseSearch = (bool) preg_match('/(tim\s*khoa|khoa\s*hoc|muon\s*hoc|co\s*khoa|hoc\s*ve|mon\s*hoc)/i', $queryAscii);
            if (! $explicitCourseSearch) {
                return $this->guardrailService?->getRefusalResponse() ?? [
                    'message' => AiGuardrailService::REFUSAL_MESSAGE,
                    'intent' => 'refusal',
                    'suggested_chips' => ['Lập trình Web', 'Kho tài liệu', 'Minigame Gold Quest', 'Random Gọi Tên'],
                ];
            }

            $displayTerm = ($this->contextService?->extractCourseSearchTerm($query) ?: '') ?: $query;
            $msg = "Không tìm thấy khóa học khớp với từ khóa **\"{$displayTerm}\"**.\n\n";
            $msg .= "**Khóa học gợi ý:**\n";

            $popular = array_slice($catalogSummary['courses_list'] ?? [], 0, 3);
            foreach ($popular as $c) {
                $rating = number_format($c['average_rating'] ?? 5.0, 1);
                $revCount = (int) ($c['reviews_count'] ?? 0);
                $enrollCount = (int) ($c['enrollments_count'] ?? 0);
                $msg .= "- [{$c['title']}]({$c['url']}) — **{$c['teacher']}** • ⭐ {$rating} ({$revCount} đánh giá) • 👥 {$enrollCount} học viên • **{$c['price']}**\n";
            }

            $msg .= "\nXem danh mục đầy đủ: [Tất cả khóa học](".route('courses.index').')';

            return [
                'message' => $msg,
                'intent' => 'search',
                'suggested_chips' => [
                    'Lập trình Web',
                    'Lộ trình học',
                    'Khóa học miễn phí',
                ],
            ];
        }

        $count = count($relevantCourses);
        $sortCriteria = $this->contextService?->detectSortingCriteria($query);
        $searchMeta = $this->contextService?->searchCoursesWithMeta($query);
        $totalMatched = (int) ($searchMeta['total_matched'] ?? $count);
        $searchTerm = (string) ($searchMeta['search_term'] ?? '');
        $searchUrl = (string) ($searchMeta['search_url'] ?? route('courses.index'));
        $isCountInquiry = $this->contextService?->isCourseCountInquiry($query) ?? false;
        $scopeLabel = $searchTerm !== '' ? " (lọc theo **\"{$searchTerm}\"**)" : '';

        // Sinh tiêu đề tự nhiên theo đúng tiêu chí và số lượng yêu cầu
        $title = match ($sortCriteria) {
            'most_reviews' => ($count === 1) ? "**Khóa học có nhiều lượt đánh giá nhất trên Ctrl C+V{$scopeLabel}:**" : "**Top {$count} khóa học có nhiều lượt đánh giá nhất{$scopeLabel}:**",
            'highest_rating' => ($count === 1) ? "**Khóa học có điểm đánh giá cao nhất trên Ctrl C+V{$scopeLabel}:**" : "**Top {$count} khóa học được đánh giá cao nhất{$scopeLabel}:**",
            'most_enrolled' => ($count === 1) ? "**Khóa học có số lượng học viên đông nhất{$scopeLabel}:**" : "**Top {$count} khóa học đông học viên nhất{$scopeLabel}:**",
            'most_lessons' => ($count === 1) ? "**Khóa học có số lượng bài giảng nhiều nhất{$scopeLabel}:**" : "**Top {$count} khóa học nhiều bài giảng nhất{$scopeLabel}:**",
            'cheapest' => ($count === 1) ? "**Khóa học có mức học phí tiết kiệm nhất{$scopeLabel}:**" : "**Các khóa học có học phí tiết kiệm nhất{$scopeLabel}:**",
            'most_expensive' => ($count === 1) ? "**Khóa học cao cấp nhất trên hệ thống{$scopeLabel}:**" : "**Các khóa học tiêu biểu trên hệ thống{$scopeLabel}:**",
            'newest' => ($count === 1) ? "**Khóa học mới nhất trên Ctrl C+V{$scopeLabel}:**" : "**Các khóa học mới nhất trên Ctrl C+V{$scopeLabel}:**",
            default => ($isCountInquiry && $searchTerm !== '')
                ? "Tìm thấy **{$totalMatched} khóa học** khớp với từ khóa **\"{$searchTerm}\"** (lọc theo tên và nội dung khóa học):"
                : (($count === 1) ? '**Khóa học phù hợp nhất với yêu cầu của bạn:**' : ($totalMatched > $count && $searchTerm !== '' ? "Tìm thấy **{$totalMatched} khóa học** phù hợp với **\"{$searchTerm}\"** (hiển thị {$count} khóa tiêu biểu):" : "**Tìm thấy {$count} khóa học phù hợp:**")),
        };

        $msg = "{$title}\n\n";

        foreach ($relevantCourses as $index => $c) {
            $num = $index + 1;
            $rating = number_format($c['average_rating'] ?? 5.0, 1);
            $revCount = (int) ($c['reviews_count'] ?? 0);
            $enrollCount = (int) ($c['enrollments_count'] ?? 0);
            $lesCount = (int) ($c['lessons_count'] ?? 0);
            $priceStr = $c['formatted_price'] ?? ($c['price'] > 0 ? number_format($c['price']).' đ' : 'Miễn phí');

            if ($count === 1) {
                $msg .= "- [{$c['title']}]({$c['url']})\n";
                $msg .= "  Giảng viên: **{$c['teacher']}** • ⭐ **{$rating}/5.0** ({$revCount} đánh giá) • 👥 **{$enrollCount} học viên** • {$lesCount} bài • **{$priceStr}**\n";
                if (! empty($c['description'])) {
                    $msg .= "  Mô tả: {$c['description']}\n";
                }
            } else {
                $msg .= "{$num}. [{$c['title']}]({$c['url']})\n";
                $msg .= "   Giảng viên: **{$c['teacher']}** • ⭐ {$rating} ({$revCount} đánh giá) • 👥 {$enrollCount} học viên • {$lesCount} bài • **{$priceStr}**\n";
            }
        }

        if ($searchTerm !== '') {
            if ($totalMatched > $count) {
                $remaining = $totalMatched - $count;
                $msg .= "\n... và **{$remaining} khóa học khác**. [Xem toàn bộ {$totalMatched} khóa học \"{$searchTerm}\"]({$searchUrl})";
            } elseif ($isCountInquiry) {
                $msg .= "\n[Mở kết quả tìm kiếm \"{$searchTerm}\" trên danh mục]({$searchUrl})";
            }
        }

        return [
            'message' => $msg,
            'intent' => 'search',
            'suggested_chips' => [
                'Lộ trình học',
                'Lập trình Web',
                'Khóa học của tôi',
            ],
        ];
    }
}
