<?php

namespace App\Services\Ai;

use App\Models\Challenge;
use App\Models\Course;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Str;

class AiGuardrailService
{
    public const REFUSAL_MESSAGE = 'Nội dung bạn hỏi không thuộc phạm vi của trang web Ctrl C+V LMS. Mình chỉ hỗ trợ giải đáp thông tin về các khóa học, giảng viên, lộ trình học tập và các tính năng trên hệ thống thôi nhé!';

    /**
     * Kiểm tra xem câu hỏi của người dùng có nằm ngoài phạm vi trang web LMS hay không.
     *
     * @param  array<int, array<string, mixed>>  $history
     */
    public function isOffTopic(string $query, array $history = [], ?User $user = null): bool
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return false;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        $ascii = Str::ascii($lower);

        $contextService = app(LmsContextService::class);

        // Chặn tuyệt đối các câu hỏi xin xem mật khẩu của người dùng khác / tài khoản (kể cả Admin)
        if ($contextService->isPasswordLookupAttempt($trimmed)) {
            return true;
        }

        // Cho phép Admin tra cứu thống kê và thông tin tài khoản người dùng an toàn (không bao gồm mật khẩu)
        if ($contextService->isAdminUserLookupInquiry($trimmed)) {
            return ! ($user && $user->isAdmin());
        }

        // 0. Chặn tuyệt đối các câu hỏi xin gợi ý, đáp án, code lời giải, cách giải hoặc nội dung đề bài Challenge
        if ($this->isChallengeHintOrSolution($trimmed, $history)) {
            return true;
        }

        // 1. Nếu là các câu chào hỏi, cảm ơn hoặc giới thiệu cơ bản -> Cho phép
        if ($this->isGreetingOrCourtesy($lower, $ascii)) {
            return false;
        }

        // 2. Nếu là câu xác nhận / từ chối ngắn (vd: "ok", "có", "đồng ý", "không") -> Cho phép
        if ($this->isConfirmationOrDecline($lower, $ascii)) {
            return false;
        }

        // 3. Nếu là tâm sự chuyện tình cảm, thất tình, chia tay, buồn bã -> Cho phép để AI "thêm muối" và gợi ý khóa học
        if ($this->isHeartbreakOrVenting($lower, $ascii)) {
            return false;
        }

        // 4. Kiểm tra các mẫu chủ đề ngoài phạm vi rõ ràng (Hóa học/nguyên tố, nấu ăn, thời tiết, chính trị, thể thao, y tế...)
        if ($this->matchesExplicitOffTopic($trimmed, $lower, $ascii)) {
            return true;
        }

        // 5. Nếu người dùng yêu cầu giải toán, viết văn, làm thơ, kể chuyện cổ tích -> Từ chối
        if ($this->isCreativeWritingOrMathSolving($lower, $ascii)) {
            return true;
        }

        // 6. Nếu câu hỏi đố mẹo, lịch sử, địa lý, kiến thức phổ thông ngẫu nhiên -> Từ chối
        if ($this->isGeneralTriviaOrGossip($lower, $ascii)) {
            return true;
        }

        // 7. Nếu chứa từ khóa liên quan đến khóa học / tài liệu / tính năng hệ thống LMS -> Cho phép
        if ($this->isLmsRelevant($lower, $ascii)) {
            return false;
        }

        // 8. Kiểm tra xem người dùng có đang hỏi tên một khóa học hoặc tài liệu thực tế trong DB không
        if ($this->matchesCatalogTitle($lower, $ascii)) {
            return false;
        }

        // 9. Mặc định từ chối mọi câu hỏi ngoài lề không liên quan đến trang web
        return true;
    }

    /**
     * Kiểm tra xem người dùng có đang hỏi gợi ý, đáp án, lời giải, code, cách giải,
     * sửa lỗi hoặc nội dung đề bài/test case của Code Challenge hay không.
     *
     * @param  array<int, array<string, mixed>>  $history
     */
    public function isChallengeHintOrSolution(string $query, array $history = []): bool
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return false;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        $ascii = Str::ascii($lower);

        // 1. Dán code mẫu (starter code) hoặc đoạn mô tả/đề bài/sample input của một Challenge thực tế trong DB
        if ($this->matchesChallengeStarterOrProblemText($trimmed, $ascii)) {
            return true;
        }

        $hasChallengeKeyword = (bool) preg_match('/\b(challenge|challenges|hackerrank)\b/i', $ascii)
            || str_contains($ascii, 'thu thach');
        $matchedChallengeTitle = $this->matchesChallengeTitle($ascii);

        // 2. Hỏi trực tiếp về Challenge hoặc tên 1 bài Challenge kèm ý định xin gợi ý, đáp án, lời giải, code, cách làm, đề bài, test case
        if ($hasChallengeKeyword || $matchedChallengeTitle) {
            if ($this->hasChallengeSolveOrHintIntent($ascii, $matchedChallengeTitle)) {
                return true;
            }
        }

        // 3. Hỏi xin gợi ý, đáp án, lời giải, viết/sửa code cho bài toán/thuật toán chung (kể cả khi không ghi chữ "challenge")
        if ($this->isGenericCodingProblemRequest($ascii)) {
            return true;
        }

        // 4. Câu hỏi nối tiếp trong hội thoại ngay sau khi vừa nhắc tới Challenge
        if (! empty($history) && $this->hasRecentChallengeContext($history)) {
            if (! $this->isExplicitSafeLmsNavigationQuery($ascii) && $this->hasFollowUpSolveOrHintIntent($ascii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kiểm tra câu hỏi về Challenge có phải chỉ hỏi thông tin tính năng hệ thống an toàn
     * (tổng quan tính năng, ngôn ngữ hỗ trợ, Viền Avatar, quyền Admin) hay không.
     */
    public function isSafeChallengePlatformInquiry(string $query): bool
    {
        if ($this->isChallengeHintOrSolution($query)) {
            return false;
        }

        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        if (preg_match('/(vien\s*avatar|khung\s*vien|avatar\s*frame|phat\s*sang|\bglow\b|mo\s*khoa\s*vien|doi\s*mau\s*vien)/i', $ascii)) {
            return true;
        }

        if (preg_match('/(admin|quan\s*tri).{0,40}(challenge|thu\s*thach)|(tao|quan\s*ly|sua|xoa)\s*(bai\s*)?(challenge|thu\s*thach)/i', $ascii)) {
            return true;
        }

        if ($this->matchesChallengeTitle($ascii)) {
            return false;
        }

        return (bool) preg_match('/\b(challenge|challenges|hackerrank)\b|thu\s*thach/i', $ascii);
    }

    /**
     * Kiểm tra câu hỏi chỉ tra cứu tên một bài Challenge cụ thể (vd: "Simple Array Sum là bài gì?")
     * mà không xin gợi ý, đáp án, lời giải hay đề bài.
     */
    public function isPureChallengeTitleLookup(string $query): bool
    {
        if ($this->isChallengeHintOrSolution($query)) {
            return false;
        }

        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        return $this->matchesChallengeTitle($ascii);
    }

    /**
     * Kiểm tra câu trả lời của AI model có vô tình làm lộ code, gợi ý hay lời giải bài Challenge không.
     */
    public function isChallengeResponseLeakingSolution(string $content): bool
    {
        $lower = mb_strtolower($content, 'UTF-8');
        $ascii = Str::ascii($lower);

        if (str_contains($content, '```')) {
            return true;
        }

        $leakPatterns = [
            '/\b(function\s+solve|def\s+solve|int\s+main\s*\(|public\s+static\s+void\s+main)\b/i',
            '/(goi\s*y\s*(giai|lam|cho)|dap\s*an\s*(la|cua|dung)|loi\s*giai\s*(chi\s*tiet|mau|la)|code\s*mau|doan\s*code\s*(sau|duoi|giai))/i',
            '/(thuat\s*toan\s*(de\s*giai|su\s*dung|toi\s*uu)|buoc\s*1\s*:|step\s*1\s*:|do\s*phuc\s*tap\s*o\()/i',
        ];

        foreach ($leakPatterns as $pattern) {
            if (preg_match($pattern, $ascii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kiểm tra tin nhắn có chứa tên hoặc slug của một bài Challenge đang kích hoạt hay không.
     */
    protected function matchesChallengeTitle(string $ascii): bool
    {
        $challenges = Challenge::where('is_active', true)->get(['title', 'slug']);

        foreach ($challenges as $challenge) {
            $titleAscii = trim((string) preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower((string) $challenge->title, 'UTF-8'))));
            if (strlen($titleAscii) >= 4 && preg_match('/(?<![a-z0-9])'.preg_quote($titleAscii, '/').'(?![a-z0-9])/i', $ascii)) {
                return true;
            }

            $slug = trim(mb_strtolower((string) $challenge->slug, 'UTF-8'));
            if (strlen($slug) >= 4 && preg_match('/(?<![a-z0-9])'.preg_quote($slug, '/').'(?![a-z0-9])/i', $ascii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kiểm tra tin nhắn có dán starter code hoặc nội dung đề bài / sample input của Challenge không.
     */
    protected function matchesChallengeStarterOrProblemText(string $original, string $ascii): bool
    {
        $starterPatterns = [
            '/\b(function\s+solve\s*\(|def\s+solve\s*\(|public\s+static\s+void\s+main|int\s+main\s*\()\b/i',
            '/(raw_input\s*:\s*str|string\s+\$input\s*\)|input\s*:\s*string\s*\)|explode\s*\(\s*["\']\\\\n["\']\s*,\s*trim\s*\(\s*\$input)/i',
        ];

        foreach ($starterPatterns as $pattern) {
            if (preg_match($pattern, $original) || preg_match($pattern, $ascii)) {
                return true;
            }
        }

        $normalizedQuery = $this->normalizeWordsString($ascii);
        if ($normalizedQuery === '') {
            return false;
        }

        $challenges = Challenge::where('is_active', true)
            ->get(['description', 'input_format', 'output_format', 'starter_code', 'sample_input', 'sample_output']);

        foreach ($challenges as $challenge) {
            $sampleInput = trim((string) ($challenge->sample_input ?? ''));
            if ($sampleInput !== '' && (str_contains($sampleInput, "\n") || strlen($sampleInput) >= 8)) {
                $sampleNorm = trim((string) preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower($sampleInput, 'UTF-8'))));
                $queryCollapsed = trim((string) preg_replace('/\s+/', ' ', $ascii));
                if (strlen($sampleNorm) >= 5 && str_contains($queryCollapsed, $sampleNorm)) {
                    return true;
                }
            }

            $textFields = [
                $challenge->description ?? '',
                $challenge->input_format ?? '',
                $challenge->output_format ?? '',
                $challenge->starter_code ?? '',
            ];

            foreach ($textFields as $field) {
                if ($this->sharesDistinctivePhrase($normalizedQuery, (string) $field)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Kiểm tra hai văn bản có trùng cụm từ đặc trưng từ 5 từ liên tiếp trở lên (tối thiểu 24 ký tự) hay không.
     */
    protected function sharesDistinctivePhrase(string $normalizedQuery, string $sourceText): bool
    {
        $normalizedSource = $this->normalizeWordsString(Str::ascii(mb_strtolower($sourceText, 'UTF-8')));
        if ($normalizedSource === '') {
            return false;
        }

        $words = explode(' ', $normalizedSource);
        $count = count($words);
        if ($count < 5) {
            return strlen($normalizedSource) >= 24 && str_contains($normalizedQuery, $normalizedSource);
        }

        for ($i = 0; $i <= $count - 5; $i++) {
            $phrase = implode(' ', array_slice($words, $i, 5));
            if (strlen($phrase) >= 24 && str_contains($normalizedQuery, $phrase)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Chuẩn hóa chuỗi thành các từ cách nhau bởi một dấu cách để đối chiếu đoạn đề bài.
     */
    protected function normalizeWordsString(string $ascii): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9]+/i', ' ', $ascii)));
    }

    /**
     * Kiểm tra các từ khóa xin gợi ý, đáp án, lời giải, viết/sửa code, giải thích đề bài hoặc test case.
     */
    protected function hasChallengeSolveOrHintIntent(string $ascii, bool $isSpecificChallenge): bool
    {
        $intentPatterns = [
            // Xin gợi ý, mẹo, ý tưởng, hướng đi
            '/(goi\s*y|gơi\s*y|\bhints?\b|y\s*tuong|huong\s*(di|giai|lam)|meo\s*(giai|lam)|bat\s*mi|tiet\s*lo|chi\s+(toi|minh|em|ban|giup|cach|lam|giai|bai))/i',
            // Xin đáp án, lời giải, kết quả, code mẫu
            '/(dap\s*an|loi\s*giai|bai\s*giai|giai\s*mau|code\s*mau|dap\s*an\s*mau|\banswers?\b|\bsolutions?\b|full\s*code|source\s*code|pseudo\s*code|ma\s*gia|ket\s*qua\s*(bai|challenge|cua)|tra\s*ve\s*gi|in\s*ra\s*gi)/i',
            // Hỏi nội dung đề bài, ràng buộc, test case, sample I/O
            '/(de\s*bai|noi\s*dung\s*(de|bai|challenge)|yeu\s*cau\s*(cua\s*)?(de|bai|challenge)|giai\s*thich\s*(de|bai|chi\s*tiet|ro)|phan\s*tich\s*(de|bai)|tom\s*tat\s*(de|bai)|sample\s*input|sample\s*output|input\s*format|output\s*format|constraints|rang\s*buoc|test\s*case\s*an|test\s*an|(cho|xem|xin|lay|biet)\s+(cac\s+|bo\s+)?test\s*case|test\s*case\s+(cua|nao|la\s*gi))/i',
            // Yêu cầu giải bài, viết code, sửa lỗi, thuật toán, độ phức tạp
            '/(\bgiai\s+(giup|ho|dum|bai|thu\s*thach|challenge|duoc|nhu\s*the\s*nao|the\s*nao|ra\s*sao|sao)\b|cach\s+(giai|lam\s+bai|lam\s+duoc|lam\s+thu\s+thach|lam\s+challenge|pass|code)|huong\s+dan\s+(giai|lam\s+bai|lam\s+thu\s+thach|lam\s+challenge|code))/i',
            '/((lam\s+sao|lam\s+the\s+nao|the\s+nao|nhu\s+the\s+nao|bang\s+cach\s+nao).{0,40}\b(giai|lam\s+bai|lam\s+duoc|pass\s+(bai|challenge|thu\s+thach)|vuot\s+qua|accepted|viet\s+code|code\s+bai)\b)/i',
            '/((viet|cho|xin)\s+code|\bcode\s+(giup|ho|dum|bai|cho|sao|the\s+nao|nhu\s+the\s+nao|bang)\b|(sua|fix)\s+(code|loi|bug)|\bdebug\b|sai\s+o\s+dau|tai\s+sao\s+(sai|fail|khong\s+pass|khong\s+chay)|wrong\s+answer|runtime\s+error|time\s+limit|\btle\b|\bsolve\b|write\s+.*code|explain\s+.*problem)/i',
            '/(thuat\s*toan\s+(giai|cho|cua|nao|gi|de)|dung\s*thuat\s*toan|do\s*phuc\s*tap|big\s*o)/i',
        ];

        foreach ($intentPatterns as $pattern) {
            if (preg_match($pattern, $ascii)) {
                return true;
            }
        }

        // Nếu đã nhắc tên một bài Challenge cụ thể, chặn thêm các yêu cầu làm/giải/code/input-output/hỏi cách làm
        if ($isSpecificChallenge) {
            return (bool) (
                preg_match('/\b(giai|lam|code|(?<!luot\s)pass|tinh|viet|sua|fix|debug|input|output|test\s*case|chi\s*tiet|yeu\s*cau|mo\s*ta|sao|the\s*nao|nhu\s*the\s*nao|giup|ho|dum)\b/i', $ascii)
                || preg_match('/\bbang\s+(js|javascript|python|php|ts|typescript|java|c\+\+|cpp|c#|csharp|go|rust|ruby|swift|kotlin|dart|sql)\b/i', $ascii)
            );
        }

        return false;
    }

    /**
     * Nhận diện yêu cầu giải bài toán lập trình / xin gợi ý / xin đáp án / viết hoặc sửa code chung.
     */
    protected function isGenericCodingProblemRequest(string $ascii): bool
    {
        // Không chặn nhầm câu hỏi về tính năng xem lại đáp án sau khi nộp bài trắc nghiệm (Quiz)
        if (preg_match('/\b(quiz|trac\s*nghiem)\b/i', $ascii) && ! preg_match('/\b(challenge|hackerrank)\b|thu\s*thach/i', $ascii)) {
            return false;
        }

        // Không chặn nhầm câu hỏi hỏi xem khóa học hoặc tài liệu có kèm đáp án/lời giải hay không
        if (preg_match('/\b(khoa\s*hoc|course|tai\s*lieu)\b/i', $ascii)
            && preg_match('/\b(co|kem|xem(\s+lai)?)\s+(dap\s*an|loi\s*giai)\b/i', $ascii)
            && ! preg_match('/\b(challenge|hackerrank)\b|thu\s*thach/i', $ascii)) {
            return false;
        }

        $strongProblemPatterns = [
            '/\bgoi\s*y\s+(?:\w+\s+){0,3}(giai|lam\s*bai|bai\s*(toan|tap)|code|thu\s*thach)\b/i',
            '/\bdap\s*an\s+(?:\w+\s+){0,2}(bai\s*(toan|tap|nay|do|tren)|code|de\s*(bai|nay)?|thu\s*thach)\b/i',
            '/\bloi\s*giai\s+(?:\w+\s+){0,2}(bai\s*(toan|tap|nay|do|tren)|code|de\s*(bai|nay)?|thu\s*thach)\b/i',
            '/\b(cach|huong\s*dan)\s+(?:\w+\s+){0,3}giai\s+(?:\w+\s+){0,2}(bai|de|toan|thu\s*thach)\b/i',
            '/\b(giai|lam)\s+(giup|ho|dum)\s+(?:\w+\s+){0,2}(bai|toan|de)\b/i',
            '/\b(viet\s+(?:\w+\s+){0,2}code\s+(?:\w+\s+){0,2}(giai|tinh|kiem\s*tra|cho|giup|ho|dum|bai|ham|chuong\s*trinh|bang)|code\s+(giup|ho|dum)\s+(?:\w+\s+){0,2}(bai|toan|ham)|(sua|fix)\s+(?:\w+\s+){0,2}(loi\s+)?code|debug\s*code)\b/i',
            '/\b(how\s+to\s+solve|give\s+me\s+(the\s+)?(hint|answer|solution|code)|write\s+(a\s+)?code\s+(to|for))\b/i',
        ];

        foreach ($strongProblemPatterns as $pattern) {
            if (preg_match($pattern, $ascii)) {
                return true;
            }
        }

        // Bắt các câu đảo trật tự như "Bài tập Python tính tổng, cho xin gợi ý / đáp án / lời giải"
        if (! preg_match('/\b(khoa\s*hoc|course|lo\s*trinh|tai\s*lieu|minigame|random)\b/i', $ascii)
            && preg_match('/\b(goi\s*y|\bhint\b|dap\s*an|loi\s*giai|\banswer\b|\bsolution\b)\b/i', $ascii)
            && preg_match('/\b(bai\s*(toan|tap|nay|do|tren)|giai\s*bai|lam\s*bai|de\s*bai|code)\b/i', $ascii)) {
            return true;
        }

        return false;
    }

    /**
     * Kiểm tra các lượt trò chuyện gần nhất có đang nhắc đến một bài Code Challenge cụ thể hay không.
     *
     * @param  array<int, array<string, mixed>>  $history
     */
    protected function hasRecentChallengeContext(array $history): bool
    {
        $recent = array_slice($history, -4);
        $challengeTitles = Challenge::where('is_active', true)->pluck('title');

        foreach ($recent as $turn) {
            $role = (string) ($turn['role'] ?? '');
            $content = Str::ascii(mb_strtolower((string) ($turn['content'] ?? ''), 'UTF-8'));
            if ($content === '') {
                continue;
            }

            // Bỏ qua tin nhắn chào mừng / giới thiệu tổng quan chung của hệ thống
            if ($role === 'assistant' && (
                str_contains($content, 'ho tro ban toan bo tinh nang')
                || str_contains($content, 'ban co the tra cuu nhanh')
                || str_contains($content, 'tich hop day du cac tinh nang')
            )) {
                continue;
            }

            if ($role === 'user' && preg_match('/(\bchallenge\b|\bchallenges\b|thu\s*thach|\bhackerrank\b)/i', $content)) {
                return true;
            }

            if ($role === 'assistant' && (
                preg_match('/\/challenges\/[a-z0-9\-]+/i', $content)
                || str_contains($content, 'thu thach thuat toan & code challenge')
                || str_contains($content, 'tim thay bai toan code challenge')
            )) {
                return true;
            }

            foreach ($challengeTitles as $title) {
                $titleAscii = trim((string) preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower((string) $title, 'UTF-8'))));
                if (strlen($titleAscii) >= 4 && str_contains($content, $titleAscii)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Kiểm tra câu hỏi nối tiếp có phải là chuyển hướng sang tính năng LMS hợp lệ khác không.
     */
    protected function isExplicitSafeLmsNavigationQuery(string $ascii): bool
    {
        if (preg_match('/\b(goi\s*y|hint|dap\s*an|loi\s*giai|answer|solution|solve|viet\s*code|code\s*(mau|giai|ho|giup)|sua\s*code|fix\s*code|debug)\b/i', $ascii)) {
            return false;
        }

        return (bool) preg_match(
            '/(vien\s*avatar|khung\s*vien|avatar\s*frame|phat\s*sang|\bglow\b|mo\s*khoa\s*vien|doi\s*mau\s*vien|khoa\s*hoc|tai\s*lieu|minigame|gold\s*quest|random|dua\s*vit|gap\s*thu|cau\s*ca|vi\s*tien|vietqr|giang\s*vien|panel\s*gv|admin\s*panel|quyen\s*admin|tao\s*challenge|quan\s*ly\s*challenge|quiz|trac\s*nghiem|bai\s*kiem\s*tra|dang\s*ky|dang\s*nhap|tai\s*khoan|thong\s*bao|ho\s*so|profile|chay\s*thu|nop\s*bai|luot\s*pass|ngon\s*ngu)/i',
            $ascii
        );
    }

    /**
     * Kiểm tra câu hỏi nối tiếp sau lượt hội thoại Challenge có ý định xin gợi ý, đáp án hoặc cách giải không.
     */
    protected function hasFollowUpSolveOrHintIntent(string $ascii): bool
    {
        return (bool) preg_match(
            '/\b(goi\s*y|hint|dap\s*an|loi\s*giai|answer|solution|solve|code|cach\s*lam|cach\s*giai|huong\s*dan|lam\s*sao|the\s*nao|nhu\s*the\s*nao|giai|tinh|test\s*case|input|output|de\s*bai|noi\s*dung|chi\s*giup|chi\s*toi|chi\s*minh|sua|fix|debug|pass|thuat\s*toan)\b/i',
            $ascii
        );
    }

    /**
     * Nhận diện lời chào, cảm ơn, hỏi danh tính trợ lý.
     */
    protected function isGreetingOrCourtesy(string $lower, string $ascii): bool
    {
        $patterns = [
            '/^(xin\s*ch[aào][ops]?|xin\s*chap|chao[sp]?|hello+|helo+|hi+|hey+|alo+|halo+|h[eê]+\s*l[oô]+|h[eê]+\s*nh[oô]+|e\s+bot|bot\s+oi|ad\s+oi|ban\s+oi|good\s*(morning|afternoon|evening))/iu',
            '/^(ban\s+la\s+ai|ban\s+ten\s+gi|who\s+are\s+you|gioi\s+thieu|co\s+ai\s+khong|co\s+ai\s+o\s+do\s+khong|ban\s+lam\s+duoc\s+gi)/iu',
            '/^(cam\s+on|thanks|thank\s+you|tks|tam\s+biet|bye+|goodbye)/iu',
            '/^(giup\s+toi|tro\s+giup|help|huong\s+dan\s+toi)$/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $lower) || preg_match($pattern, $ascii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nhận diện phản hồi xác nhận hoặc từ chối ngắn (dùng trong luồng đăng ký khóa học).
     */
    protected function isConfirmationOrDecline(string $lower, string $ascii): bool
    {
        return (bool) preg_match(
            '/^(ok+|okie|oke|okay|co|co\s+a|co\s+nhe|dong\s+y|duoc|chot|yes|yep|yeah|u|uh|uhm|vang|da|khong|ko|thoi|huy|de\s+sau|no|nope|dang\s+ky\s+ngay|dang\s+ky\s+giup\s+toi|co[\s,]+dang\s+ky)/iu',
            $ascii
        );
    }

    /**
     * Nhận diện các câu hỏi gắn liền với ngữ cảnh LMS và toàn bộ tính năng trên trang web.
     */
    protected function isLmsRelevant(string $lower, string $ascii): bool
    {
        $lmsKeywords = [
            // Khóa học, bài giảng, học phí, đánh giá
            'khoa hoc', 'khóa học', 'mon hoc', 'môn học', 'course',
            'bai giang', 'bài giảng', 'bai hoc', 'bài học', 'giao trinh', 'giáo trình',
            'lo trinh', 'lộ trình', 'tu van', 'tư vấn', 'hoc phi', 'học phí',
            'hoc gi', 'học gì', 'nen hoc', 'nên học', 'nguoi moi', 'người mới',
            'hoc lap trinh', 'học lập trình', 'tim khoa', 'tìm khóa', 'xem khoa', 'xem khóa',
            'giang vien', 'giảng viên', 'teacher', 'instructor', 'panel gv', 'panel giảng viên',
            'tao bai giang', 'tạo bài giảng', 'tao bai hoc', 'tạo bài học', 'them bai giang', 'thêm bài giảng',
            'tao khoa hoc', 'tạo khóa học', 'tao quiz', 'tạo quiz',
            'bảng điều khiển giảng viên', 'bang dieu khien giang vien', 'teacher portal',
            'danh gia', 'đánh giá', 'danh gia tot', 'đánh giá tốt', 'review', 'rating', '5 sao', '4 sao',
            'hoc vien', 'học viên', 'dang ky', 'đăng ký', 'enroll', 'mua khoa', 'mua khóa',
            'luot tai', 'lượt tải', 'tai nhieu', 'tải nhiều', 'luot xem', 'lượt xem', 'luot lam', 'lượt làm',
            'mien phi', 'miễn phí', 'tien do', 'tiến độ', 'hoan thanh', 'hoàn thành',

            // Trắc nghiệm / Quiz
            'quiz', 'trac nghiem', 'trắc nghiệm', 'bai thi', 'bài thi',
            'kiem tra', 'kiểm tra', 'thi thu', 'thi thử', 'luyen de', 'luyện đề',

            // Ví tiền & Nạp tiền VietQR
            'vi tien', 'ví tiền', 'nap tien', 'nạp tiền', 'vietqr', 'chuyen khoan', 'chuyển khoản',
            'so du', 'số dư', 'giao dich', 'giao dịch', 'thanh toan', 'thanh toán', 'wallet',

            // Hồ sơ cá nhân, Viền Avatar Glow, Đổi Email, Thông báo, Báo cáo, Admin, Hướng dẫn học
            'tai khoan', 'tài khoản', 'tao tai khoan', 'tạo tài khoản', 'mat khau', 'mật khẩu',
            'quen mat khau', 'quên mật khẩu', 'dang nhap', 'đăng nhập', 'google', 'doi email', 'đổi email',
            'hoc bai', 'học bài', 'xem bai', 'xem bài', 'hoan thanh bai', 'hoàn thành bài',
            'profile', 'ho so', 'hồ sơ', 'thong bao', 'thông báo', 'bao cao', 'báo cáo',
            'vien avatar', 'viền avatar', 'khung vien', 'khung viền', 'avatar frame',
            'phat sang', 'phát sáng', 'mo khoa vien', 'mở khóa viền', 'doi mau vien', 'đổi màu viền',
            'vi pham', 'vi phạm', 'admin', 'quan tri', 'quản trị', 'chung chi', 'chứng chỉ',
            'phan trang', 'phân trang', 'tim tac gia', 'tìm tác giả', 'loc gia', 'lọc giá', 'co phi', 'có phí',
            'ctrl c+v', 'ctrlcv', 'lms', 'he thong', 'hệ thống', 'trang web', 'website',
            'tinh nang', 'tính năng', 'chuc nang', 'chức năng', 'lien he', 'liên hệ', 'hotline',

            // Code Challenge (HackerRank) & Chấm bài tự động (chỉ giữ từ khóa tính năng nền tảng)
            'challenge', 'challenges', 'thu thach', 'thử thách', 'hackerrank',
            'cham code', 'chấm code', 'chay thu', 'chạy thử',
            'nop bai', 'nộp bài', 'luot pass', 'lượt pass',
            'tao challenge', 'tạo challenge', 'quan ly challenge', 'quản lý challenge',

            // Minigame Gold Quest
            'minigame', 'mini game', 'gold quest', 'blooket', 'cuop vang', 'cướp vàng',
            'mo ruong', 'mở rương', 'ruong vang', 'rương vàng', 'swap', 'doi vang', 'đổi vàng',
            'ma pin', 'mã pin', 'dau truong', 'đấu trường', 'phong choi', 'phòng chơi',
            'host room', 'bang xep hang', 'bảng xếp hạng',
            'leaderboard', 'podium', 'buc vinh quang', 'bục vinh quang', 'game hoc tap', 'game học tập',

            // Kho tài liệu & Học liệu đính kèm
            'kho tai lieu', 'kho tài liệu', 'tai lieu', 'tài liệu', 'tai lieu hoc tap', 'tài liệu học tập',
            'slide', 'ebook', 'pdf', 'download tai lieu', 'tải tài liệu', 'tai file', 'tải file',
            'tai xuong', 'tải xuống', 'de thi', 'đề thi', 'de cuong', 'đề cương',
            'on tap', 'ôn tập', 'do an mau', 'đồ án mẫu',

            // Random Picker (Đua vịt, Gắp thú, Câu cá)
            'random', 'goi ten', 'gọi tên', 'dua vit', 'đua vịt', 'duck race',
            'gap thu', 'gắp thú', 'claw', 'cau ca', 'câu cá', 'vong quay', 'vòng quay', 'may man', 'may mắn',
            'diem danh', 'điểm danh', 'xao tron', 'xáo trộn', 'chon ngau nhien', 'chọn ngẫu nhiên',
        ];

        foreach ($lmsKeywords as $kw) {
            if (str_contains($lower, $kw) || str_contains($ascii, $kw)) {
                return true;
            }
        }

        // Các từ ngắn cần kiểm tra theo ranh giới từ (word boundary) để tránh khớp nhầm (vd: "cô" vs "có", "sao" vs "tại sao")
        $wordBoundaryPatterns = [
            '/\b(gv|admin|pdf|qr|pin|glow|challenge)\b/i',
            '/\b(lập trình|lap trinh|lộ trình|lo trinh|khóa học|khoa hoc)\b/iu',
        ];

        foreach ($wordBoundaryPatterns as $pattern) {
            if (preg_match($pattern, $lower) || preg_match($pattern, $ascii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kiểm tra xem câu hỏi có nhắc tới tên khóa học hoặc tài liệu thực tế trên hệ thống không.
     */
    protected function matchesCatalogTitle(string $lower, string $ascii): bool
    {
        $stopWords = [
            'toi', 'muon', 'cho', 'hoi', 've', 'la', 'gi', 'co', 'khong', 'nao', 'the',
            'nay', 'kia', 'day', 'mot', 'cac', 'nhung', 'cua', 'voi', 'trong', 'tren',
            'duoi', 'xem', 'tim', 'biet', 'chi', 'tiet', 'duoc', 'hay', 'ban', 'minh',
            'em', 'anh', 'giup', 'di', 'nha', 'nhe', 'a', 'uh', 'sao',
            'xin', 'chao', 'chap', 'vui', 'buon', 'roi', 'chua', 'hien', 'tai', 'nhieu',
            'bao', 'lam', 'moi', 'cu', 'dau', 'vay', 'thi', 'ma', 'nua', 'luon', 'ngay',
            'thu', 'test', 'ok', 'alo',
        ];
        $shortTechTokens = [
            'ai', 'ml', 'js', 'ts', 'ui', 'ux', 'sql', 'php', 'css', 'ios', 'git',
            'api', 'oop', 'dsa', 'web', 'c#', 'c++', 'go', 'vue', 'aws', 'dev',
        ];

        $tokens = array_values(array_filter(
            preg_split('/[\s,\.\?\!\:\;\(\)\[\]\/\-]+/', $ascii) ?: [],
            fn (string $t) => ! in_array($t, $stopWords, true)
                && (strlen($t) >= 4 || in_array($t, $shortTechTokens, true))
        ));

        if (empty($tokens)) {
            return false;
        }

        $titleCollections = [
            Course::where('status', 'approved')->pluck('title'),
            Document::pluck('title'),
            User::whereHas('courses', fn ($q) => $q->where('status', 'approved'))->pluck('name'),
        ];

        foreach ($titleCollections as $titles) {
            foreach ($titles as $title) {
                $titleAscii = Str::ascii(mb_strtolower((string) $title, 'UTF-8'));
                if (str_contains($titleAscii, $ascii) && strlen($ascii) >= 3) {
                    return true;
                }
                foreach ($tokens as $token) {
                    if (preg_match('/\b'.preg_quote($token, '/').'\b/i', $titleAscii)) {
                        return true;
                    }
                }
            }
        }

        return $this->matchesChallengeTitle($ascii);
    }

    /**
     * Nhận diện các chủ đề ngoài lề: Hóa học/nguyên tố, nấu ăn, thời tiết, chính trị, thể thao, showbiz, y tế, bói toán.
     */
    protected function matchesExplicitOffTopic(string $original, string $lower, string $ascii): bool
    {
        // Chặn câu hỏi kiến thức Hóa học / Nguyên tố / Công thức hóa học (kể cả khi xen từ khóa "khóa học")
        $chemistryPatterns = [
            '/(nguyen to|nguyên tố|bang tuan hoan|bảng tuần hoàn|nguyen tu khoi|nguyên tử khối|nguyen tu|nguyên tử|hoa tri|hóa trị|phan ung hoa hoc|phản ứng hóa học|ky hieu hoa hoc|ký hiệu hóa học)/iu',
            '/\b(hoa hoc|hóa học)\b/iu',
            '/\b(h2o|co2|h2so4|nacl|hcl|nh3|ch4|ca\(oh\)2|fe2o3|cuo|agno3)\b/i',
        ];

        foreach ($chemistryPatterns as $pattern) {
            if (preg_match($pattern, $lower) || preg_match($pattern, $ascii)) {
                return true;
            }
        }

        // Kiểm tra ký hiệu nguyên tố hóa học (giữ nguyên dấu tiếng Việt và/hoặc chữ hoa để không nhầm với "liên hệ", "cũ", "nè")
        if (preg_match('/\b(Cu|Fe|Au|Ag|Na|Mg|Zn|Pb|Hg|He|Ne|Cl)\b/', $original)
            && preg_match('/(la gi|là gì|nguyen to|nguyên tố|hoa tri|hóa trị|kim loai|kim loại)/iu', $ascii)) {
            return true;
        }

        if (preg_match('/(?<![\p{L}])(cu|fe|au|ag|na|mg|zn|pb|hg|he|ne|cl)(?![\p{L}]).*(là gì|la gi|nguyên tố|nguyen to|hóa trị|hoa tri|kim loại|kim loai)/iu', $lower)) {
            return true;
        }

        $offTopicKeywords = [
            // Nấu ăn / Ẩm thực
            'nau an', 'nấu ăn', 'cong thuc nau', 'công thức nấu', 'mon an', 'món ăn',
            'nau pho', 'nấu phở', 'cach lam banh', 'cách làm bánh', 'nguyen lieu', 'nguyên liệu',
            'luoc ga', 'luộc gà', 'chien xao', 'chiên xào', 'nem ran', 'nem rán',

            // Thời tiết
            'thoi tiet', 'thời tiết', 'du bao thoi tiet', 'dự báo thời tiết',
            'hom nay mua khong', 'hôm nay mưa không', 'nhiet do', 'nhiệt độ',

            // Chính trị / Chiến tranh
            'tong thong', 'tổng thống', 'chinh tri', 'chính trị', 'bau cu', 'bầu cử',
            'chien tranh', 'chiến tranh', 'quan su', 'quân sự', 'nga ukraine', 'putin', 'biden', 'trump',

            // Thể thao / Showbiz / Phim ảnh
            'bong da', 'bóng đá', 'ngoai hang anh', 'ngoại hạng anh', 'champions league',
            'world cup', 'ronaldo', 'messi', 'ca si', 'ca sĩ', 'dien vien', 'diễn viên',
            'showbiz', 'scandal', 'rap chieu phim', 'rạp chiếu phim',

            // Y tế / Khám chữa bệnh
            'kham benh', 'khám bệnh', 'chua benh', 'chữa bệnh', 'trieu chung', 'triệu chứng',
            'uong thuoc', 'uống thuốc', 'bac si', 'bác sĩ', 'benh vien', 'bệnh viện',

            // Bói toán / Tử vi / Giá cả thị trường / Xổ số
            'tu vi', 'tử vi', 'boi toan', 'bói toán', 'xem boi', 'xem bói',
            'cung hoang dao', 'cung hoàng đạo', 'phong thuy', 'phong thủy',
            'xo so', 'xổ số', 've so', 'vé số', 'gia vang hom nay', 'giá vàng hôm nay', 'ty gia', 'tỷ giá',

            // Trò chơi ngoài lề / Game lậu
            'lien quan', 'liên quân', 'toc chien', 'tốc chiến', 'free fire', 'pubg',
            'hack game', 'tai game', 'tải game',
        ];

        foreach ($offTopicKeywords as $kw) {
            if (str_contains($lower, $kw) || str_contains($ascii, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nhận diện yêu cầu làm thơ, viết tiểu thuyết, giải bài tập toán / lý / hóa phổ thông.
     */
    protected function isCreativeWritingOrMathSolving(string $lower, string $ascii): bool
    {
        $patterns = [
            '/(viet|viết|lam|làm|sang tac|sáng tác)\s*(bai tho|bài thơ|tho|thơ)/i',
            '/(viet|viết)\s*(van|văn|doan van|đoạn văn|tieu thuyet|tiểu thuyết|truyen|truyện|kich ban|kịch bản)/i',
            '/(ke chuyen|kể chuyện)\s*(co tich|cổ tích|ma|hai|hài|cuoi|cười)/i',
            '/(giai|giải)\s*(phuong trinh|phương trình|he phuong trinh|hệ phương trình|toan|toán|tich phan|tích phân|dao ham|đạo hàm)/i',
            '/(tinh|tính)\s*(can bac hai|căn bậc hai|tich phan|tích phân|dao ham|đạo hàm|dien tich|diện tích|chu vi)\s*(cua|hinh|hình)?/i',
            '/^\s*\d+\s*[\+\-\*\/x]\s*\d+/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $lower) || preg_match($pattern, $ascii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nhận diện các câu hỏi đố lịch sử, địa lý, câu đố mẹo ngẫu nhiên không liên quan đến học tập trên web.
     */
    protected function isGeneralTriviaOrGossip(string $lower, string $ascii): bool
    {
        $triviaTriggers = [
            'thu do cua', 'thủ đô của',
            'ai tim ra chau my', 'ai tìm ra châu mỹ',
            'dan so the gioi', 'dân số thế giới',
            'dinh fansipan cao', 'đỉnh fansipan cao',
            'song dai nhat the gioi', 'sông dài nhất thế giới',
            'dinh luat newton', 'định luật newton',
            'van toc anh sang', 'vận tốc ánh sáng',
        ];

        foreach ($triviaTriggers as $trig) {
            if (str_contains($lower, $trig) || str_contains($ascii, $trig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nhận diện tâm sự chuyện tình cảm, thất tình, chia tay, buồn chán.
     */
    public function isHeartbreakOrVenting(string $lower, string $ascii): bool
    {
        return (bool) (
            preg_match('/(chia tay|bo da|that tinh|nguoi yeu|crush|cam sung|nyc|nguoi yeu cu|yeu duong|tinh yeu|hen ho)/i', $ascii)
            || preg_match('/(buon qua|chan qua|chan doi|co don|tuyet vong|met moi qua|stress qua|dau long)/i', $ascii)
            || str_contains($lower, 'chia tay')
            || str_contains($lower, 'thất tình')
            || str_contains($lower, 'bồ đá')
            || str_contains($lower, 'người yêu')
            || str_contains($lower, 'buồn quá')
            || str_contains($lower, 'chán đời')
            || str_contains($lower, 'cô đơn')
            || str_contains($lower, 'đau lòng')
        );
    }

    /**
     * Trả về thông báo từ chối chuẩn mực theo quy định.
     *
     * @return array<string, mixed>
     */
    public function getRefusalResponse(): array
    {
        return [
            'success' => true,
            'message' => self::REFUSAL_MESSAGE,
            'source' => 'guardrail',
            'intent' => 'refusal',
            'relevant_courses' => [],
            'suggested_chips' => [
                'Lập trình Web',
                'Kho tài liệu',
                'Minigame Gold Quest',
                'Random Gọi Tên',
            ],
        ];
    }
}
