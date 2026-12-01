<?php

namespace App\Services\Ai;

use App\Models\Challenge;
use App\Models\Course;
use App\Models\Document;
use Illuminate\Support\Str;

class AiGuardrailService
{
    public const REFUSAL_MESSAGE = 'Nội dung bạn hỏi không thuộc phạm vi của trang web Ctrl C+V LMS. Mình chỉ hỗ trợ giải đáp thông tin về các khóa học, giảng viên, lộ trình học tập và các tính năng trên hệ thống thôi nhé!';

    /**
     * Kiểm tra xem câu hỏi của người dùng có nằm ngoài phạm vi trang web LMS hay không.
     */
    public function isOffTopic(string $query): bool
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return false;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        $ascii = Str::ascii($lower);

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
     * Nhận diện lời chào, cảm ơn, hỏi danh tính trợ lý.
     */
    protected function isGreetingOrCourtesy(string $lower, string $ascii): bool
    {
        $patterns = [
            '/^(xin\s*chao[sp]?|chao[sp]?|hello+|helo+|hi+|hey+|alo+|halo+|h[eê]+\s*l[oô]+|h[eê]+\s*nh[oô]+|e\s+bot|bot\s+oi|ad\s+oi|ban\s+oi|good\s*(morning|afternoon|evening))/iu',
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
            'danh gia', 'đánh giá', 'review', 'rating',
            'hoc vien', 'học viên', 'dang ky', 'đăng ký', 'enroll', 'mua khoa', 'mua khóa',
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

            // Code Challenge (HackerRank) & Chấm bài tự động
            'challenge', 'challenges', 'thu thach', 'thử thách', 'hackerrank', 'thuat toan', 'thuật toán',
            'cham code', 'chấm code', 'test case', 'testcase', 'chay thu', 'chạy thử',
            'nop bai', 'nộp bài', 'luot pass', 'lượt pass', 'sample input', 'sample output',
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
            'em', 'anh', 'chi', 'giup', 'di', 'nha', 'nhe', 'a', 'uh', 'sao',
        ];

        $tokens = array_values(array_filter(
            preg_split('/[\s,\.\?\!\:\;\(\)\[\]\/\-]+/', $ascii) ?: [],
            fn (string $t) => strlen($t) >= 3 && ! in_array($t, $stopWords, true)
        ));

        if (empty($tokens)) {
            return false;
        }

        $titleCollections = [
            Course::where('status', 'approved')->pluck('title'),
            Document::pluck('title'),
            Challenge::where('is_active', true)->pluck('title'),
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

        return false;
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
