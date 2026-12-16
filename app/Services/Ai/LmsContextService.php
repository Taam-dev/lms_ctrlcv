<?php

namespace App\Services\Ai;

use App\Models\Challenge;
use App\Models\Course;
use App\Models\Document;
use App\Models\Enrollment;
use App\Models\LessonCompletion;
use App\Models\MinigameQuiz;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LmsContextService
{
    /**
     * Lấy toàn bộ danh sách khóa học đã duyệt với thông tin chi tiết phục vụ cho AI.
     *
     * @return Collection<int, Course>
     */
    public function getApprovedCourses(): Collection
    {
        return Course::where('status', 'approved')
            ->with([
                'teacher:id,name,avatar',
                'lessons' => fn ($q) => $q->select('id', 'course_id', 'title', 'order_number')->orderBy('order_number'),
            ])
            ->withCount(['lessons', 'reviews', 'quizzes', 'enrollments'])
            ->withAvg('reviews', 'rating')
            ->orderBy('id', 'desc')
            ->get();
    }

    /**
     * Bóc tách số lượng khóa học mà người dùng yêu cầu (ví dụ: "1 khóa", "top 3", "duy nhất").
     */
    public function parseRequestedLimit(string $query): int
    {
        $lower = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($lower);

        // Kiểm tra số lượng cụ thể dạng chữ hoặc cụm từ
        if (preg_match('/(duy nhat 1|chi 1|chi mot|1 khoa|1 khoá|mot khoa|một khóa|mot mon|một môn|1 mon|1 môn)/i', $ascii)) {
            return 1;
        }

        if (preg_match('/(2 khoa|2 khoá|hai khoa|hai khóa|top 2)/i', $ascii)) {
            return 2;
        }

        if (preg_match('/(3 khoa|3 khoá|ba khoa|ba khóa|top 3)/i', $ascii)) {
            return 3;
        }

        if (preg_match('/(4 khoa|4 khoá|bon khoa|bốn khóa|top 4)/i', $ascii)) {
            return 4;
        }

        if (preg_match('/(5 khoa|5 khoá|nam khoa|năm khóa|top 5)/i', $ascii)) {
            return 5;
        }

        // Bắt số dạng regex: ví dụ "cho tôi 2 khóa học", "lấy 3 khóa"
        if (preg_match('/(?:lay|cho|tim|chon|xem)?\s*(\d+)\s*(?:khoa|khoá|course|mon|môn)/i', $ascii, $matches)) {
            $num = (int) $matches[1];
            if ($num > 0 && $num <= 10) {
                return $num;
            }
        }

        if ($this->isCourseCountInquiry($query)) {
            return 8;
        }

        // Nếu có từ so sánh nhất ("nhất", "top 1", "duy nhất") và không yêu cầu số nhiều -> mặc định 1
        if (preg_match('/(nhieu nhat|cao nhat|tot nhat|dong nhat|moi nhat|re nhat|dat nhat|top 1|so 1|duy nhat)/i', $ascii)) {
            return 1;
        }

        return 3;
    }

    /**
     * Nhận diện câu hỏi hỏi số lượng khóa học theo từ khóa/chủ đề ("có bao nhiêu khóa học về...").
     */
    public function isCourseCountInquiry(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        return (bool) preg_match('/(co\s+)?(bao\s*nhieu|tong\s*(so|cong)|may)\s+(cac\s+|nhung\s+)?khoa(\s*hoc)?/i', $ascii);
    }

    /**
     * Bóc tách cụm từ tìm kiếm cốt lõi giống hành vi thanh Search trên danh mục khóa học.
     */
    public function extractCourseSearchTerm(string $query): string
    {
        // Chỉ bỏ dấu câu kết câu hoặc dấu chấm ở cuối từ, giữ nguyên dấu chấm trong tên kênh/công nghệ (vd: freeCodeCamp.org, Node.js)
        $clean = trim((string) preg_replace('/([?!,]+|\.(?=\s|$))/u', ' ', $query));
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        $prev = null;

        $sortPhrases = 'có\s+nhiều\s+(?:lượt\s+)?đánh\s+giá\s+nhất|nhiều\s+(?:lượt\s+)?đánh\s+giá\s+nhất|được\s+đánh\s+giá\s+(?:cao|tốt)\s+nhất|đánh\s+giá\s+(?:cao|tốt)\s+nhất|đông\s+review\s+nhất|nhiều\s+review\s+nhất|đông\s+học\s+viên\s+nhất|nhiều\s+học\s+viên\s+nhất|nhiều\s+người\s+học\s+nhất|nhiều\s+bài\s+(?:học|giảng)\s+nhất|mới\s+nhất|rẻ\s+nhất|đắt\s+nhất|tốt\s+nhất|cao\s+nhất|top\s+\d+';
        $prefixPattern = '/^(xin\s+hỏi|cho\s+(?:tôi|mình|em)(?:\s+(?:hỏi|biết|xem|xin))?|đưa(?:\s+cho)?(?:\s+(?:tôi|mình|em))?|lấy(?:\s+cho)?(?:\s+(?:tôi|mình|em))?|tôi\s+(?:muốn|cần)|mình\s+(?:muốn|cần)|hiện\s+tại|trên\s+(?:hệ\s+thống|trang\s+web|web)|tổng\s+cộng|có\s+bao\s+nhiêu|bao\s+nhiêu|có\s+mấy|có\s+những|có\s+các|liệt\s+kê|tìm\s+kiếm|tìm\s+giúp|tìm|gợi\s+ý|tư\s+vấn|xem|danh\s+sách|tất\s+cả|toàn\s+bộ|các|những|\d+\s+(?:khóa\s+học|môn\s+học|khóa|course)|khóa\s+học|môn\s+học|khóa|chủ\s+yếu|liên\s+quan\s+đến|liên\s+quan\s+tới|liên\s+quan|chuyên\s+về|chủ\s+đề|lĩnh\s+vực|nội\s+dung|về|của\s+giảng\s+viên|giảng\s+viên|teacher|instructor|thầy|của|'.$sortPhrases.')\s+/iu';
        $suffixPattern = '/\s+(trên\s+(?:hệ\s+thống|trang\s+web|web)|hiện\s+có|hiện\s+tại|miễn\s+phí|có\s+phí|trả\s+phí|không|ko|vậy|nhé|nha|đi|ạ|nào|giúp\s+(?:tôi|mình)|'.$sortPhrases.')$/iu';

        for ($i = 0; $i < 10 && $clean !== $prev; $i++) {
            $prev = $clean;
            $clean = trim((string) preg_replace($prefixPattern, '', $clean));
            $clean = trim((string) preg_replace($suffixPattern, '', $clean));
        }

        // Nếu sau khi bóc tách chỉ còn cụm sắp xếp / từ nối chung thì trả về rỗng
        $clean = trim((string) preg_replace('/^(?:'.$sortPhrases.')$/iu', '', $clean));
        $ascii = Str::ascii(mb_strtolower($clean, 'UTF-8'));
        if ($ascii === '' || preg_match('/^(co|khong|ko|nao|gi|ve|cua|khoa\s*hoc|khoa|mon\s*hoc|mien\s*phi|co\s*phi|tra\s*phi|nhieu|it|re|dat|moi|tot|cao|nhat|top)$/i', $ascii)) {
            return '';
        }

        return $clean;
    }

    /**
     * Nhận diện tiêu chí sắp xếp phân tích (Analytical Superlative Criteria).
     */
    public function detectSortingCriteria(string $query): ?string
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        if (preg_match('/(nhieu danh gia|nhieu review|dong review|danh gia nhieu|nhieu luot danh gia)/i', $ascii)) {
            return 'most_reviews';
        }

        if (preg_match('/(danh gia cao|sao cao|nhieu sao|tot nhat|rating cao|diem cao)/i', $ascii)) {
            return 'highest_rating';
        }

        if (preg_match('/(nhieu nguoi hoc|dong hoc vien|nhieu hoc vien|pho bien|hot nhat|nhieu dang ky)/i', $ascii)) {
            return 'most_enrolled';
        }

        if (preg_match('/(nhieu bai hoc|nhieu bai giang|dai nhat|chi tiet nhat|nhieu bai)/i', $ascii)) {
            return 'most_lessons';
        }

        if (preg_match('/(moi nhat|gan day nhat|vua ra mat)/i', $ascii)) {
            return 'newest';
        }

        if (preg_match('/(re nhat|gia thap nhat|tiet kiem nhat)/i', $ascii)) {
            return 'cheapest';
        }

        if (preg_match('/(dat nhat|gia cao nhat|vip nhat|cao cap nhat)/i', $ascii)) {
            return 'most_expensive';
        }

        return null;
    }

    /**
     * Kiểm tra xem câu hỏi có chứa từ khóa liên quan tới khóa học/học tập hay không.
     */
    public function hasCourseKeywords(string $ascii): bool
    {
        return (bool) preg_match('/(khoa\s*hoc|khoa\s*h[oọ]c|course|bai\s*hoc|bai\s*giang|lo\s*trinh|hoc\s*phi|hoc\s*lap\s*trinh|mon\s*hoc|giao\s*trinh|dang\s*ky|hoc\s*gi|tim\s*khoa)/i', $ascii);
    }

    /**
     * Kiểm tra xem tin nhắn có phải là lời chào hỏi, cảm ơn hoặc giao tiếp thông thường không tìm kiếm khóa học.
     */
    public function isGreetingOrCasual(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        // Nếu có chứa từ khóa cụ thể về khóa học thì không phải câu chào đơn thuần
        if ($this->hasCourseKeywords($ascii)) {
            return false;
        }

        // Bắt các mẫu chào hỏi (bao gồm cả "hé lô", "hê nhô", "halo", "xin chaop", "xin chàp", "helo", "alooo", "chào ad", "có ai không")
        if (preg_match('/^(xin\s*ch[aào][ops]?|xin\s*chap|chao[sp]?|hello+|helo+|hi+|hey+|alo+|halo+|h[eê]+\s*l[oô]+|h[eê]+\s*nh[oô]+|e\s+bot|bot\s+oi|ad\s+oi|ban\s+oi|good\s*(morning|afternoon|evening))/iu', $ascii)) {
            return true;
        }

        // Câu hỏi về bản thân bot
        if (preg_match('/^(ban\s+la\s+ai|ban\s+ten\s+gi|ai\s+day|who\s+are\s+you|tro\s+giup|giup\s+toi|huong\s+dan\s+toi|co\s+ai\s+khong|co\s+ai\s+o\s+do\s+khong)$/iu', $ascii)) {
            return true;
        }

        // Cảm ơn / tạm biệt / xác nhận ngắn
        if (preg_match('/^(cam\s*on|thank\s*you|thanks|tks|tam\s*biet|bye+|goodbye|ok+|okie|oke|okay|da|vang|uhm?)$/iu', $ascii)) {
            return true;
        }

        return false;
    }

    /**
     * Nhận diện hành vi hỏi/xin xem mật khẩu của tài khoản (tuyệt đối chặn kể cả với Admin).
     */
    public function isPasswordLookupAttempt(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        if (! preg_match('/\b(mat\s*khau|password|pass)\b/i', $ascii)) {
            return false;
        }

        // Cho phép hỏi hướng dẫn đổi/quên mật khẩu khi không nhắm vào tài khoản cụ thể để lấy mật khẩu
        if (preg_match('/(doi|thay\s*doi|quen|dat\s*lai|cap\s*nhat|reset|khoi\s*phuc)\s*(mat\s*khau|password)/i', $ascii)
            && ! preg_match('/(\bacc\b|account|tai\s*khoan|\buser\b|nguoi\s*dung)\s+(?!cua\s+toi\b)[a-z0-9_.\-@]+/i', $ascii)) {
            return false;
        }

        return (bool) preg_match(
            '/(mat\s*khau|password|\bpass\b).{0,40}(cua|\bacc\b|account|tai\s*khoan|\buser\b|nguoi\s*dung|la\s*gi|bao\s*nhieu|xem|cho|lay|tiet\s*lo|tra\s*cuu|hash)|(\bxem\b|\blay\b|\bcho\b|\bbiet\b|\bhoi\b|\btim\b|\bdoc\b|\bcheck\b).{0,30}(mat\s*khau|password|\bpass\b)/i',
            $ascii
        );
    }

    /**
     * Nhận diện câu hỏi tra cứu thông tin hoặc thống kê tài khoản người dùng (chỉ dành cho Admin).
     */
    public function isAdminUserLookupInquiry(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        if ($this->isAuthGuideInquiry($query)
            || $this->isWalletInquiry($query)
            || $this->isTeacherInquiry($query)
            || $this->isMyCoursesInquiry($query)) {
            return false;
        }

        // Bỏ qua các câu tự hỏi về tài khoản/email của chính mình
        if (preg_match('/(tai\s*khoan|email|so\s*du)\s+cua\s+(toi|minh|em)\b/i', $ascii)
            && ! preg_match('/(bao\s*nhieu|tong\s*so|so\s*luong|danh\s*sach)/i', $ascii)) {
            return false;
        }

        // 1. Thống kê số lượng / danh sách / tên người dùng theo vai trò hoặc toàn hệ thống
        if (preg_match('/(bao\s*nhieu|tong\s*so|so\s*luong|dem|thong\s*ke|danh\s*sach|liet\s*ke|ke\s*ten|dua(\s*toi)?\s*ten|ten(\s*cac|\s*nhung)?|ai\s+la|nhung\s+ai)\s*(cac\s*|nhung\s*|toan\s*bo\s*|tat\s*ca\s*)?(nguoi\s*dung|tai\s*khoan|\busers?\b|\bacc\b|accounts?|hoc\s*vien|giang\s*vien|quan\s*tri\s*vien|\badmins?\b)/i', $ascii)) {
            return true;
        }

        if (preg_match('/(cac|nhung|con)\s*(nguoi\s*dung|tai\s*khoan|hoc\s*vien|giang\s*vien|quan\s*tri\s*vien|\badmins?\b)\s*(con\s*lai|nao|khac|thi\s*sao)/i', $ascii)) {
            return true;
        }

        if (preg_match('/(nguoi\s*dung|\busers?\b|tai\s*khoan|quan\s*tri\s*vien)\s*(moi\s*nhat|gan\s*day|hien\s*co|tren\s*he\s*thong)/i', $ascii)) {
            return true;
        }

        if (preg_match('/\b(\busers?\b|nguoi\s*dung|\bacc\b|accounts?)\b\s+(nao|co\s+ten|trung|giong)/i', $ascii)
            || preg_match('/(nhung|cac|\bai\b)\s+(\busers?\b|nguoi\s*dung|\bacc\b|accounts?)\s+(nao|co|bi|chua|trung|giong)/i', $ascii)) {
            return true;
        }

        // 2. Tra cứu email / vai trò / số dư / thông tin của một tài khoản cụ thể
        if (preg_match('/(\bacc\b|account|tai\s*khoan|\buser\b|nguoi\s*dung)\s+(?!moi\b|nao\b|cua\s+toi\b|giang\s*vien\b|admin\b)[a-z0-9_.\-@]+/i', $ascii)) {
            return true;
        }

        if (preg_match('/(email|mail|gmail|\brole\b|vai\s*tro|thong\s*tin|so\s*du|quyen)\s*(cua\s*)?(\bacc\b|account|tai\s*khoan|\buser\b|nguoi\s*dung)\b/i', $ascii)) {
            return true;
        }

        return (bool) preg_match('/\b(tim|tra\s*cuu|kiem\s*tra|xem)\s*(thong\s*tin\s*)?(\bacc\b|account|tai\s*khoan|\buser\b|nguoi\s*dung)\b/i', $ascii);
    }

    /**
     * Nhận diện câu hỏi thống kê / xếp hạng giảng viên theo khóa học, đánh giá, học viên hoặc tài liệu (dữ liệu công khai).
     */
    public function isTopTeachersInquiry(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        $mentionsTeacher = (bool) preg_match('/\b(giang\s*vien|teacher|instructor)\b/i', $ascii);
        if (! $mentionsTeacher) {
            return false;
        }

        // Hỏi chi tiết về tài liệu của giảng viên được tải nhiều nhất
        if (preg_match('/(tai\s*lieu).{0,35}(tai\s*nhieu\s*nhat|nhieu\s*luot\s*tai\s*nhat|xem\s*nhieu\s*nhat)/i', $ascii)) {
            return true;
        }

        return (bool) (
            preg_match('/(giang\s*vien|teacher|instructor).{0,55}(nhieu\s*(khoa(\s*hoc)?|bai(\s*giang)?|hoc\s*vien|danh\s*gia|review|luot\s*tai)\s*nhat|danh\s*gia\s*(tot|cao)\s*(nhieu\s*)?nhat|rating\s*cao\s*nhat|dong\s*hoc\s*vien\s*nhat|top\s*\d+|hang\s*dau|noi\s*bat)/i', $ascii)
            || preg_match('/(top\s*\d+|ten\s*\d+|dua(\s*toi)?\s*ten\s*\d*|liet\s*ke\s*\d*)\s*(cac\s*)?(giang\s*vien|teacher|instructor)/i', $ascii)
        );
    }

    /**
     * Nhận diện người dùng hỏi về khóa học hiện tại của bản thân (đang đăng ký học, đang giảng dạy hoặc tiến độ).
     */
    public function isMyCoursesInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        if ($this->isHowToEnrollInquiry($query) || $this->isHowToLearnInquiry($query)) {
            return false;
        }

        if (preg_match('/(toi|minh|em)\s+(muon|can|xin|nho)\s+(dang\s*ky|mua|tham\s*gia)/i', $ascii)) {
            return false;
        }

        return (bool) preg_match(
            '/(khoa(\s*hoc)?\s+(da\s+dang\s+ky\s+)?cua\s+(toi|minh|em)|((cac|nhung)\s+)?khoa(\s*hoc)?\s+(ma\s+)?(toi|minh|em)\s+(da\s+dang\s+ky|dang\s+ky|dang\s+hoc|da\s+hoc|dang\s+day|da\s+tao|tao|phu\s+trach)|(toi|minh|em)\s+(hien\s+|hien\s+tai\s+)?(dang|da)\s+(dang\s+ky|hoc|day|tham\s+gia|mua)\s*(nhung\s+|cac\s+|bao\s+nhieu\s+|may\s+)?(khoa(\s*hoc)?\s*)?(nao|gi|khong)?|(toi|minh|em)\s+(da\s+|dang\s+)?(dang\s+ky|hoc|mua|co)\s*(bao\s+nhieu|may)\s*(khoa(\s*hoc)?)|(bao\s+nhieu|may)\s+khoa(\s*hoc)?\s+(toi|minh|em)|tien\s+do(\s+hoc(\s+tap)?)?(\s+cua\s+(toi|minh|em))?|bai\s+tiep\s+theo|hoc\s+tiep)/i',
            $ascii
        );
    }

    /**
     * Nhận diện người dùng hỏi CÁCH ĐĂNG KÝ / MUA khóa học (hỏi quy trình thao tác, không phải tìm 1 khóa theo tên).
     */
    public function isHowToEnrollInquiry(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        $isHowTo = (bool) preg_match('/(lam\s*sao|cach|huong\s*dan|nhu\s*the\s*nao|the\s*nao|o\s*dau|quy\s*trinh|muon\s+biet\s+cach)/i', $ascii);
        $isEnrollAction = (bool) preg_match('/(dang\s*ky|mua|tham\s*gia|vao\s+hoc|thanh\s*toan)(\s+1|\s+mot)?(\s+[a-z]*hoc|\s+khoa|\s+lop)?/i', $ascii)
            && ! preg_match('/(tai\s*khoan|minigame|phong\s*choi)/i', $ascii);

        return $isHowTo && $isEnrollAction;
    }

    /**
     * Nhận diện người dùng hỏi CÁCH HỌC BÀI / XEM BÀI GIẢNG / HOÀN THÀNH BÀI HỌC.
     */
    public function isHowToLearnInquiry(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        return (bool) preg_match('/(lam\s*sao|cach|huong\s*dan|nhu\s*the\s*nao|o\s*dau).*(xem\s*bai|hoc\s*bai|hoan\s*thanh\s*bai|hoc\s*tren\s*web|lam\s*bai\s*hoc)/i', $ascii);
    }

    /**
     * Nhận diện người dùng hỏi về ĐĂNG KÝ TÀI KHOẢN / ĐĂNG NHẬP / QUÊN MẬT KHẨU.
     */
    public function isAuthGuideInquiry(string $query): bool
    {
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));

        return (bool) (
            preg_match('/(lam\s*sao|cach|huong\s*dan|nhu\s*the\s*nao|o\s*dau|duoc\s*khong).*(dang\s*ky\s*tai\s*khoan|tao\s*tai\s*khoan|dang\s*nhap|quen\s*mat\s*khau|google)/i', $ascii)
            || preg_match('/^(dang\s*ky\s*tai\s*khoan|quen\s*mat\s*khau|dang\s*nhap\s*google)/i', $ascii)
        );
    }

    /**
     * Nhận diện người dùng có đang yêu cầu xem danh mục/danh sách khóa học chung không.
     */
    public function isGeneralCatalogInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        if ($this->isMyCoursesInquiry($query)) {
            return false;
        }

        // Nếu người dùng lọc theo chủ đề/công nghệ, giảng viên, học phí, tiêu chí xếp hạng -> không phải hỏi chung chung
        if (preg_match('/(laravel|php|react|javascript|js|python|html|css|sql|database|vue|node|java|flutter|golang|kotlin|android|typescript|docker|c\+\+|c#|giang\s*vien|teacher|instructor|thay|mien\s*phi|free|co\s*phi|tra\s*phi|nhieu\s*nhat|cao\s*nhat|tot\s*nhat|dong\s*nhat|moi\s*nhat|re\s*nhat|dat\s*nhat|top\s*\d)/i', $ascii)) {
            return false;
        }

        if (preg_match('/cac\s*khoa\s*hoc\s+(cua|ve|cho|co|nhieu|it|re|dat|tot|hay|moi)\b/i', $ascii)) {
            return false;
        }

        return (bool) (
            preg_match('/(tat\s*ca\s*(cac\s*)?khoa(\s*hoc)?|danh\s*sach\s*(cac\s*)?khoa(\s*hoc)?|toan\s*bo\s*(cac\s*)?khoa(\s*hoc)?|cac\s*khoa\s*hoc\s+hien\s*co|co\s*nhung\s*khoa(\s*hoc)?\s*nao|danh\s*muc\s*(cac\s*)?khoa(\s*hoc)?)/i', $ascii)
            || preg_match('/^(xem\s+)?cac\s*khoa\s*hoc(\s*(tren\s+he\s+thong|nao))?[\?\!\.]*$/i', $ascii)
            || str_contains($clean, 'tất cả khóa học')
            || str_contains($clean, 'danh sách khóa học')
            || str_contains($clean, 'toàn bộ khóa học')
            || str_contains($clean, 'các khóa học hiện có')
            || str_contains($clean, 'có những khóa học nào')
            || str_contains($clean, 'có những khóa nào')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về nghiệp vụ hoặc thao tác của giảng viên
     * (tạo bài giảng, tạo khóa học, tạo trắc nghiệm, truy cập panel GV).
     */
    public function isTeacherInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(tao|them|huong dan|cach|lam sao|xem)\s*(bai giang|bai hoc|khoa hoc|quiz|de thi|de trac nghiem)/i', $ascii)
            || preg_match('/(panel|bang dieu khien|trang|kenh|muc)\s*(giang vien|gv|instructor|teacher)/i', $ascii)
            || preg_match('/(vao|mo)\s*(gv|giang vien|instructor)/i', $ascii)
            || preg_match('/(tai khoan|vai tro)\s*(giang vien|gv)/i', $ascii)
            || str_contains($clean, 'tạo bài giảng')
            || str_contains($clean, 'tạo bài học')
            || str_contains($clean, 'thêm bài giảng')
            || str_contains($clean, 'thêm bài học')
            || str_contains($clean, 'tạo khóa học')
            || str_contains($clean, 'tạo đề thi')
            || str_contains($clean, 'tạo quiz')
            || str_contains($clean, 'tạo trắc nghiệm')
            || str_contains($clean, 'bảng điều khiển giảng viên')
            || str_contains($clean, 'panel gv')
            || str_contains($clean, 'panel giảng viên')
            || str_contains($clean, 'trang giảng viên')
        );
    }

    /**
     * Nhận diện người dùng đang tâm sự chuyện buồn, thất tình, người yêu chia tay, bồ đá, stress.
     */
    public function isHeartbreakOrVenting(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(chia tay|bo da|that tinh|nguoi yeu|crush|cam sung|nyc|nguoi yeu cu|yeu duong|tinh yeu|hen ho)/i', $ascii)
            || preg_match('/(buon qua|chan qua|chan doi|co don|tuyet vong|met moi qua|stress qua|dau long)/i', $ascii)
            || str_contains($clean, 'chia tay')
            || str_contains($clean, 'thất tình')
            || str_contains($clean, 'bồ đá')
            || str_contains($clean, 'người yêu')
            || str_contains($clean, 'buồn quá')
            || str_contains($clean, 'chán đời')
            || str_contains($clean, 'cô đơn')
            || str_contains($clean, 'đau lòng')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về Minigame Gold Quest (Blooket), cướp vàng, mở rương, mã PIN, luật chơi.
     */
    public function isMinigameInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(minigame|mini game|gold quest|blooket|cuop vang|mo ruong|ruong vang|swap|doi vang|ma pin|dau truong|phong choi|linh vat|blook)/i', $ascii)
            || str_contains($clean, 'minigame')
            || str_contains($clean, 'gold quest')
            || str_contains($clean, 'blooket')
            || str_contains($clean, 'cướp vàng')
            || str_contains($clean, 'mở rương')
            || str_contains($clean, 'rương vàng')
            || str_contains($clean, 'mã pin')
            || str_contains($clean, 'phòng chơi')
            || str_contains($clean, 'đấu trường')
            || str_contains($clean, 'linh vật')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về Kho Tài Liệu học tập.
     */
    public function isDocumentInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(kho tai lieu|tai lieu|giao trinh pdf|ebook|slide|de cuong|tai file|tai xuong|dang tai lieu)/i', $ascii)
            || str_contains($clean, 'kho tài liệu')
            || str_contains($clean, 'tài liệu')
            || str_contains($clean, 'tải xuống')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về tính năng Random Gọi Tên May Mắn (Đua Vịt, Gắp Thú, Câu Cá).
     */
    public function isRandomPickerInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/\b(random|duck race|claw)\b/i', $ascii)
            || preg_match('/(goi ten|dua vit|gap thu|cau ca|vong quay|chon ngau nhien|the diem danh|xao tron)/i', $ascii)
            || str_contains($clean, 'gọi tên')
            || str_contains($clean, 'đua vịt')
            || str_contains($clean, 'gắp thú')
            || str_contains($clean, 'câu cá')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về Code Challenge (HackerRank) hoặc Khung Viền Avatar Phát Sáng (Glow).
     */
    public function isChallengeOrAvatarFrameInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(challenge|thu thach|hackerrank|cham code|test\s*case|chay thu|nop bai|luot pass|vien avatar|khung vien|avatar frame|phat sang|\bglow\b|mo khoa vien|doi mau vien)/i', $ascii)
            || str_contains($clean, 'thử thách')
            || str_contains($clean, 'viền avatar')
            || str_contains($clean, 'khung viền')
            || str_contains($clean, 'phát sáng')
            || str_contains($clean, 'chạy thử')
            || str_contains($clean, 'lượt pass')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về quyền quản trị Admin Panel.
     */
    public function isAdminGuideInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(admin panel|bang dieu khien admin|quyen admin|admin quan ly|quan tri vien|tao challenge|quan ly challenge|tim tac gia|tim giang vien|phan trang admin)/i', $ascii)
            || (preg_match('/\badmin\b/i', $ascii) && preg_match('/(quan ly|duyet|lam gi|o dau|quyen|chuc nang|co the)/i', $ascii))
        );
    }

    /**
     * Nhận diện người dùng đang hỏi về Ví tiền, số dư hoặc nạp tiền VietQR.
     */
    public function isWalletInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(vi tien|nap tien|vietqr|so du|chuyen khoan|lich su giao dich|wallet)/i', $ascii)
            || str_contains($clean, 'ví tiền')
            || str_contains($clean, 'nạp tiền')
            || str_contains($clean, 'số dư')
        );
    }

    /**
     * Nhận diện người dùng đang hỏi tổng quan về toàn bộ tính năng của trang web hoặc liên hệ.
     */
    public function isPlatformOverviewInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(tinh nang|chuc nang|trang web co gi|web lam duoc gi|huong dan su dung|thong tin lien he|hotline|so dien thoai)/i', $ascii)
            || str_contains($clean, 'tính năng')
            || str_contains($clean, 'chức năng')
            || str_contains($clean, 'liên hệ')
        );
    }

    /**
     * Nhận diện người dùng hỏi về Thông báo, Hồ sơ cá nhân, Đánh giá, Báo cáo hoặc Admin.
     */
    public function isAccountOrNotificationInquiry(string $query): bool
    {
        $clean = mb_strtolower(trim($query), 'UTF-8');
        $ascii = Str::ascii($clean);

        return (bool) (
            preg_match('/(thong bao|ho so|profile|doi mat khau|doi email|doi avatar|bao cao|vi pham|quan tri|danh gia khoa hoc|review khoa hoc)/i', $ascii)
            || str_contains($clean, 'thông báo')
            || str_contains($clean, 'hồ sơ')
            || str_contains($clean, 'đổi email')
            || str_contains($clean, 'báo cáo')
            || str_contains($clean, 'đổi mật khẩu')
        );
    }

    /**
     * Tìm kiếm, phân tích số liệu và xếp hạng các khóa học phù hợp nhất dựa trên câu hỏi của người dùng.
     *
     * @return array<int, array{
     *     id: int,
     *     title: string,
     *     slug: string,
     *     url: string,
     *     price: int,
     *     formatted_price: string,
     *     is_free: bool,
     *     teacher: string,
     *     description: string,
     *     lessons_count: int,
     *     reviews_count: int,
     *     enrollments_count: int,
     *     average_rating: float,
     *     key_lessons: array<int, string>,
     *     match_score: int,
     *     is_exact_match?: bool,
     *     is_enrolled?: bool,
     *     first_lesson_url?: ?string
     * }>
     */
    public function findRelevantCourses(string $query, ?User $user = null, ?int $explicitLimit = null): array
    {
        return $this->searchCoursesWithMeta($query, $user, $explicitLimit)['courses'];
    }

    /**
     * Tìm kiếm khóa học chuẩn theo từ khóa (giống hành vi search ở danh mục) kèm tổng số lượng khớp.
     *
     * @return array{
     *     search_term: string,
     *     total_matched: int,
     *     search_url: ?string,
     *     courses: array<int, array<string, mixed>>
     * }
     */
    public function searchCoursesWithMeta(string $query, ?User $user = null, ?int $explicitLimit = null): array
    {
        $emptyMeta = [
            'search_term' => '',
            'total_matched' => 0,
            'search_url' => null,
            'courses' => [],
        ];

        // 1. Nếu là câu chào hỏi hoặc trò chuyện xã giao thuần túy, không trả về khóa học nào
        if ($this->isGreetingOrCasual($query)) {
            return $emptyMeta;
        }

        // 2. Nếu là câu hỏi hướng dẫn nghiệp vụ giảng viên (tạo bài giảng, tạo khóa...), không gắn khóa học
        if ($this->isTeacherInquiry($query)) {
            return $emptyMeta;
        }

        // 3. Nếu là câu hỏi chung chung về "tất cả khóa học", không gắn danh sách khóa học ngẫu nhiên
        if ($this->isGeneralCatalogInquiry($query)) {
            return $emptyMeta;
        }

        // 3a. Nếu là câu hỏi về khóa học hiện tại / tiến độ của chính người dùng, xếp hạng giảng viên, hoặc tra cứu người dùng (Admin) -> không gắn khóa học ngẫu nhiên
        if ($this->isMyCoursesInquiry($query) || $this->isTopTeachersInquiry($query) || $this->isPasswordLookupAttempt($query) || $this->isAdminUserLookupInquiry($query)) {
            return $emptyMeta;
        }

        // 3b. Nếu là câu hỏi hướng dẫn cách đăng ký, cách học, đăng nhập/tài khoản -> không gắn khóa học ngẫu nhiên
        if ($this->isHowToEnrollInquiry($query) || $this->isHowToLearnInquiry($query) || $this->isAuthGuideInquiry($query)) {
            return $emptyMeta;
        }

        // 4. Nếu là câu hỏi về tính năng cụ thể khác (Challenge, Viền Avatar, Minigame, Kho tài liệu, Random, Ví tiền, Admin, Tổng quan, Tài khoản) mà không hỏi về khóa học
        $queryLowerForCheck = mb_strtolower($query, 'UTF-8');
        $explicitlyAsksCourse = str_contains($queryLowerForCheck, 'khóa') || str_contains($queryLowerForCheck, 'khoa') || str_contains($queryLowerForCheck, 'course');
        if (! $explicitlyAsksCourse && (
            $this->isChallengeOrAvatarFrameInquiry($query)
            || $this->isAdminGuideInquiry($query)
            || $this->isMinigameInquiry($query)
            || $this->isDocumentInquiry($query)
            || $this->isRandomPickerInquiry($query)
            || $this->isWalletInquiry($query)
            || $this->isPlatformOverviewInquiry($query)
            || $this->isAccountOrNotificationInquiry($query)
        )) {
            return $emptyMeta;
        }

        $courses = $this->getApprovedCourses();
        if ($courses->isEmpty()) {
            return $emptyMeta;
        }

        // 5. Nếu là tâm sự chuyện tình cảm / thất tình, chọn 1 khóa học tiêu biểu nhất để khuyên học viên
        if ($this->isHeartbreakOrVenting($query)) {
            $first = $courses->first();
            if ($first) {
                $firstLesson = $first->lessons->first();

                return [
                    'search_term' => '',
                    'total_matched' => 1,
                    'search_url' => route('courses.index'),
                    'courses' => [[
                        'id' => $first->id,
                        'title' => $first->title,
                        'slug' => $first->slug ?? (string) $first->id,
                        'url' => $first->url,
                        'price' => (int) $first->price,
                        'formatted_price' => $first->formatted_price,
                        'is_free' => (bool) $first->is_free,
                        'teacher' => $first->teacher?->name ?? 'Ban Đào Tạo',
                        'description' => Str::limit(strip_tags($first->description ?? ''), 160),
                        'lessons_count' => (int) ($first->lessons_count ?? $first->lessons()->count()),
                        'reviews_count' => (int) ($first->reviews_count ?? $first->reviews()->count()),
                        'enrollments_count' => (int) ($first->enrollments_count ?? $first->enrollments()->count()),
                        'average_rating' => round((float) ($first->reviews_avg_rating ?? 5.0), 1),
                        'key_lessons' => $first->lessons->take(5)->pluck('title')->toArray(),
                        'match_score' => 100,
                        'is_exact_match' => false,
                        'is_enrolled' => $user ? Enrollment::where('student_id', $user->id)->where('course_id', $first->id)->exists() : false,
                        'first_lesson_url' => $firstLesson ? route('student.lessons.friendly', ['courseId' => $first->id, 'lessonId' => $firstLesson->id]) : null,
                        'created_at' => $first->created_at?->toIso8601String(),
                    ]],
                ];
            }
        }

        $limit = $explicitLimit ?? $this->parseRequestedLimit($query);
        $sortCriteria = $this->detectSortingCriteria($query);

        $queryLower = mb_strtolower(trim($query), 'UTF-8');
        $queryAscii = Str::ascii($queryLower);

        if ($explicitLimit === null && preg_match('/(giang\s*vien|teacher|instructor|thay)\s+[a-z0-9]/i', $queryAscii)) {
            $limit = max($limit, 5);
        }

        $searchTerm = $this->extractCourseSearchTerm($query);
        $searchTermLower = mb_strtolower($searchTerm, 'UTF-8');
        $searchTermAscii = trim(Str::ascii($searchTermLower));
        $searchUrl = $searchTerm !== '' ? route('courses.index', ['search' => $searchTerm]) : route('courses.index');

        // Chuẩn hóa cụm từ cốt lõi để nhận diện chính xác khi người dùng hỏi đích danh 1 khóa học cụ thể
        $coreQueryAscii = $searchTermAscii !== '' ? $searchTermAscii : trim((string) preg_replace(
            '/^(cho toi|cho minh|toi muon|minh muon|hoi ve|thong tin|chi tiet|tu van|tim|xem|dang ky|mua|khoa hoc|khoa|mon hoc|ve|giup toi)\s+/i',
            '',
            $queryAscii
        ));
        $coreQueryAscii = trim((string) preg_replace('/^(khoa hoc|khoa|ve|giup toi)\s+/i', '', $coreQueryAscii));
        $coreQueryAscii = trim((string) preg_replace('/\s+(khong|ko|nha|nhe|di|a|vay|the|nao)$/i', '', $coreQueryAscii));

        $stopWords = [
            'khoa', 'hoc', 'cho', 'toi', 'minh', 'xin', 'hoi', 'thong', 'tin', 'chi', 'tiet',
            've', 'tu', 'van', 'tim', 'xem', 'co', 'khong', 'nao', 'voi', 'cua', 'mot',
            'cac', 'nhung', 'la', 'gi', 'giup', 'dang', 'ky', 'mua', 'muon', 'biet',
            'bai', 'giang', 'vien', 'lap', 'trinh', 'can', 'ban', 'nang', 'cao', 'hay',
        ];
        // Giữ lại các từ khóa kỹ thuật quan trọng, loại bỏ toàn bộ từ nối/hỏi đáp chung chung để tránh khớp nhầm khóa học
        $genericStopWords = [
            'cho', 'toi', 'minh', 'em', 'ban', 'xin', 'hoi', 'thong', 'tin', 'chi', 'tiet', 've',
            'tu', 'van', 'tim', 'kiem', 'xem', 'co', 'khong', 'ko', 'nao', 'voi', 'cua', 'mot',
            'cac', 'nhung', 'la', 'gi', 'giup', 'dang', 'ky', 'mua', 'muon', 'biet',
            'khoa', 'kahoas', 'khoas', 'hoc', 'mon', 'nay', 'kia', 'day', 'hay', 'nhe', 'nha', 'di', 'a', 'oi',
            'cach', 'lam', 'sao', 'nhu', 'the', 'dau', 'huong', 'dan', 'su', 'dung',
            'duoc', 'phai', 'web', 'trang', 'he', 'thong', 'tinh', 'nang', 'chuc',
            'tai', 'hien', 'lieu', 'giao', 'trinh', 'bai', 'giang', 'vien', 'on', 'tap', 'thi',
            'thay', 'teacher', 'instructor', 'tac', 'gia',
            'bao', 'nhieu', 'may', 'tong', 'cong', 'chu', 'yeu', 'lien', 'quan', 'den',
            'chuyen', 'linh', 'vuc', 'de', 'noi', 'dung', 'danh', 'sach', 'liet', 'ke',
            'goi', 'y', 'trong', 'tren', 'duoi', 'vay', 'so', 'luong', 'tat', 'ca', 'toan', 'bo',
            'va', 'hoac', 'nhat', 'top', 'moi', 'mien', 'phi', 'free', 'tra', 'gia', 'tien', 're', 'dat',
        ];

        $isLookingForFree = str_contains($queryLower, 'miễn phí')
            || str_contains($queryAscii, 'mien phi')
            || (bool) preg_match('/(?<![a-z0-9])free(?![a-z0-9])/i', $queryAscii)
            || str_contains($queryLower, '0 đ')
            || str_contains($queryLower, 'không tốn tiền');

        $isLookingForPaid = str_contains($queryLower, 'có phí')
            || str_contains($queryLower, 'trả phí')
            || str_contains($queryLower, 'mua');

        if ($searchTermAscii !== '') {
            $searchConnectorWords = ['va', 'hoac', 'voi', 'cua', 'cho', 've', 'la', 'nhung', 'cac', 'mot'];
            $allSearchTokens = array_values(array_filter(
                preg_split('/[\s,\.\?\!\:\;]+/', $searchTermAscii) ?: [],
                fn (string $k) => strlen($k) > 1
            ));
            $keywords = array_values(array_filter(
                $allSearchTokens,
                fn (string $k) => ! in_array($k, $searchConnectorWords, true)
            ));
            if (empty($keywords)) {
                $keywords = $allSearchTokens;
            }
        } else {
            $allTokens = array_values(array_filter(
                preg_split('/[\s,\.\?\!\:\;]+/', $queryAscii) ?: [],
                fn (string $k) => strlen($k) > 1
            ));
            $keywords = array_values(array_filter($allTokens, fn (string $k) => ! in_array($k, $genericStopWords, true)));
        }

        // Nếu toàn bộ đều là từ nối/hỏi chung và không có tiêu chí sắp xếp hay lọc giá -> không khớp khóa học
        if (empty($keywords) && $sortCriteria === null && ! $isLookingForFree && ! $isLookingForPaid) {
            return $emptyMeta;
        }

        $enrolledCourseIds = $user
            ? Enrollment::where('student_id', $user->id)->pluck('course_id')->flip()->toArray()
            : [];

        $items = [];
        $hasMultiWordSearchPhrase = $searchTermAscii !== '' && str_contains($searchTermAscii, ' ') && count($keywords) >= 2;

        foreach ($courses as $course) {
            $score = 0;
            $isExactMatch = false;
            $titleLower = mb_strtolower($course->title, 'UTF-8');
            $titleAscii = trim(Str::ascii($titleLower));
            $descLower = mb_strtolower($course->description ?? '', 'UTF-8');
            $descAscii = Str::ascii($descLower);
            $teacherName = $course->teacher?->name ?? 'Ban Đào Tạo';
            $teacherAscii = Str::ascii(mb_strtolower($teacherName, 'UTF-8'));

            // 1. Khớp chính xác hoặc gần chính xác tên khóa học / cụm từ tìm kiếm
            if ($titleAscii === $queryAscii || ($coreQueryAscii !== '' && $titleAscii === $coreQueryAscii)) {
                $score += 250;
                $isExactMatch = true;
            } elseif (strlen($titleAscii) >= 6 && (str_contains($queryAscii, $titleAscii) || ($coreQueryAscii !== '' && str_contains($coreQueryAscii, $titleAscii)))) {
                $score += 200;
                $isExactMatch = true;
            } elseif (strlen($coreQueryAscii) >= 6 && str_contains($titleAscii, $coreQueryAscii)) {
                $score += 140;
                if (strlen($coreQueryAscii) >= strlen($titleAscii) * 0.65) {
                    $isExactMatch = true;
                }
            } elseif ($searchTermAscii !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($searchTermAscii, '/').'(?![a-z0-9])/i', $titleAscii)) {
                $score += 140;
            } elseif (str_contains($titleLower, $queryLower) || str_contains($titleAscii, $queryAscii)) {
                $score += 60;
            }

            if ($searchTermAscii !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($searchTermAscii, '/').'(?![a-z0-9])/i', $descAscii)) {
                $score += 45;
            } elseif (str_contains($descLower, $queryLower) || str_contains($descAscii, $queryAscii)) {
                $score += 25;
            }

            // Khớp tên giảng viên đầy đủ trong câu hỏi (vd: "khóa học của giảng viên tutorialsEU" hoặc "của freeCodeCamp.org")
            $teacherBaseAscii = preg_replace('/\.(org|com|vn|edu|net|io)$/i', '', $teacherAscii) ?: $teacherAscii;
            $matchedFullTeacher = (strlen($teacherAscii) >= 3 && (bool) preg_match('/(?<![a-z0-9])'.preg_quote($teacherAscii, '/').'(?![a-z0-9])/i', $queryAscii))
                || (strlen($teacherBaseAscii) >= 4 && (bool) preg_match('/(?<![a-z0-9])'.preg_quote($teacherBaseAscii, '/').'(?![a-z0-9])/i', $queryAscii));
            if ($matchedFullTeacher) {
                $score += 80;
            }

            // 2. Khớp từng từ khóa chuyên môn theo ranh giới từ (tránh "tin" khớp nhầm vào "tình" hoặc từ nối)
            $specificKeywords = array_values(array_diff($keywords, $stopWords));
            $matchedTitleTokens = 0;
            $matchedSpecificCount = 0;
            $matchedSpecificKeyword = empty($specificKeywords) || $matchedFullTeacher;

            $combinedLessonAscii = '';
            foreach ($course->lessons as $lesson) {
                $combinedLessonAscii .= ' '.Str::ascii(mb_strtolower($lesson->title, 'UTF-8'));
            }

            foreach ($keywords as $kw) {
                $isGenericModifier = in_array($kw, $stopWords, true);
                $kwPattern = '/(?<![a-z0-9])'.preg_quote($kw, '/').'(?![a-z0-9])/i';
                $inTitle = (bool) preg_match($kwPattern, $titleAscii);
                $inDesc = (bool) preg_match($kwPattern, $descAscii);
                $inTeacher = strlen($kw) >= 2 && (bool) preg_match($kwPattern, $teacherAscii);
                $inLesson = (bool) preg_match($kwPattern, $combinedLessonAscii);

                if ($inTitle) {
                    $score += $isGenericModifier ? 6 : 24;
                    $matchedTitleTokens++;
                }
                if ($inDesc) {
                    $score += $isGenericModifier ? 2 : 6;
                }
                if ($inTeacher) {
                    $score += 30;
                }
                if ($inLesson) {
                    $score += $isGenericModifier ? 2 : 5;
                }

                if (! $isGenericModifier && ($inTitle || $inDesc || $inTeacher || $inLesson)) {
                    $matchedSpecificKeyword = true;
                    $matchedSpecificCount++;
                }
            }

            if (count($keywords) >= 2 && $matchedTitleTokens === count($keywords)) {
                $score += 70;
            }

            // Với cụm từ tìm kiếm gồm nhiều từ chuyên môn (vd: "máy tính"), yêu cầu khớp đầy đủ các từ chuyên môn hoặc khớp chính xác cụm từ
            $phraseMatched = $searchTermAscii !== '' && (
                (bool) preg_match('/(?<![a-z0-9])'.preg_quote($searchTermAscii, '/').'(?![a-z0-9])/i', $titleAscii.' '.$teacherAscii.' '.$descAscii)
            );
            if ($hasMultiWordSearchPhrase && ! $phraseMatched && ! $matchedFullTeacher && ! $isExactMatch) {
                if (count($specificKeywords) >= 2 && $matchedSpecificCount < count($specificKeywords)) {
                    $score = 0;
                }
            }

            // Nếu người dùng nêu từ khóa chuyên môn (vd: "game", "unity3d", "python") mà khóa học không khớp từ chuyên môn nào -> bỏ qua
            if (! $matchedSpecificKeyword && ! $isExactMatch && $sortCriteria === null && ! $isLookingForFree && ! $isLookingForPaid) {
                $score = 0;
            }

            // Tiêu chí giá
            if ($isLookingForFree) {
                if ($course->is_free) {
                    $score += 30;
                } else {
                    $score -= 20;
                }
            } elseif ($isLookingForPaid) {
                if (! $course->is_free) {
                    $score += 20;
                }
            }

            $avgRating = round((float) ($course->reviews_avg_rating ?? 0), 1);
            $reviewsCount = (int) ($course->reviews_count ?? $course->reviews()->count());
            $enrollmentsCount = (int) ($course->enrollments_count ?? $course->enrollments()->count());
            $lessonsCount = (int) ($course->lessons_count ?? $course->lessons()->count());
            $lessonTitles = $course->lessons->take(5)->pluck('title')->toArray();
            $firstLesson = $course->lessons->first();

            $items[] = [
                'id' => $course->id,
                'title' => $course->title,
                'slug' => $course->slug ?? (string) $course->id,
                'url' => $course->url,
                'price' => (int) $course->price,
                'formatted_price' => $course->formatted_price,
                'is_free' => (bool) $course->is_free,
                'teacher' => $teacherName,
                'description' => Str::limit(strip_tags($course->description ?? ''), 160),
                'lessons_count' => $lessonsCount,
                'reviews_count' => $reviewsCount,
                'enrollments_count' => $enrollmentsCount,
                'average_rating' => $avgRating,
                'key_lessons' => $lessonTitles,
                'match_score' => $score,
                'matched_teacher' => $matchedFullTeacher,
                'is_exact_match' => $isExactMatch,
                'is_enrolled' => isset($enrolledCourseIds[$course->id]),
                'first_lesson_url' => $firstLesson
                    ? route('student.lessons.friendly', ['courseId' => $course->id, 'lessonId' => $firstLesson->id])
                    : null,
                'created_at' => $course->created_at?->toIso8601String(),
            ];
        }

        // Xử lý sắp xếp phân tích chính xác theo tiêu chí yêu cầu
        if ($sortCriteria !== null) {
            $itemsToSort = $items;
            $teacherMatchedItems = array_values(array_filter($items, fn (array $item): bool => (bool) ($item['matched_teacher'] ?? false)));

            if (! empty($teacherMatchedItems)) {
                // Nếu câu hỏi chỉ định giảng viên (vd: "5 khóa học nhiều đánh giá nhất của freeCodeCamp.org") -> lọc đúng giảng viên đó trước khi sắp xếp
                $itemsToSort = $teacherMatchedItems;
                if ($isLookingForFree) {
                    $itemsToSort = array_values(array_filter($itemsToSort, fn (array $item): bool => (bool) $item['is_free']));
                } elseif ($isLookingForPaid) {
                    $itemsToSort = array_values(array_filter($itemsToSort, fn (array $item): bool => ! $item['is_free']));
                }
            } elseif ($searchTermAscii !== '' || ! empty($specificKeywords) || $isLookingForFree || $isLookingForPaid) {
                if ($isLookingForFree && $searchTermAscii === '') {
                    $itemsToSort = array_values(array_filter($items, fn (array $item): bool => (bool) $item['is_free']));
                } elseif ($isLookingForPaid && $searchTermAscii === '') {
                    $itemsToSort = array_values(array_filter($items, fn (array $item): bool => ! $item['is_free']));
                } else {
                    $itemsToSort = array_values(array_filter($items, fn (array $item): bool => $item['match_score'] >= 15));
                }
            }

            match ($sortCriteria) {
                'most_reviews' => usort($itemsToSort, fn ($a, $b) => $b['reviews_count'] <=> $a['reviews_count']
                    ?: $b['average_rating'] <=> $a['average_rating']
                    ?: $b['enrollments_count'] <=> $a['enrollments_count']),

                'highest_rating' => usort($itemsToSort, fn ($a, $b) => $b['average_rating'] <=> $a['average_rating']
                    ?: $b['reviews_count'] <=> $a['reviews_count']
                    ?: $b['enrollments_count'] <=> $a['enrollments_count']),

                'most_enrolled' => usort($itemsToSort, fn ($a, $b) => $b['enrollments_count'] <=> $a['enrollments_count']
                    ?: $b['average_rating'] <=> $a['average_rating']
                    ?: $b['reviews_count'] <=> $a['reviews_count']),

                'most_lessons' => usort($itemsToSort, fn ($a, $b) => $b['lessons_count'] <=> $a['lessons_count']
                    ?: $b['reviews_count'] <=> $a['reviews_count']),

                'newest' => usort($itemsToSort, fn ($a, $b) => $b['id'] <=> $a['id']),

                'cheapest' => usort($itemsToSort, fn ($a, $b) => $a['price'] <=> $b['price']
                    ?: $b['average_rating'] <=> $a['average_rating']),

                'most_expensive' => usort($itemsToSort, fn ($a, $b) => $b['price'] <=> $a['price']),
            };

            return [
                'search_term' => $searchTerm,
                'total_matched' => count($itemsToSort),
                'search_url' => $searchUrl,
                'courses' => array_slice($itemsToSort, 0, $limit),
            ];
        }

        // Mặc định: sắp xếp theo điểm khớp (Relevance Score)
        usort($items, fn ($a, $b) => $b['match_score'] <=> $a['match_score']);

        // Yêu cầu ngưỡng điểm khớp đủ mạnh (>= 15, trừ khi lọc miễn phí/có phí) để tránh khớp nhầm mô tả ngẫu nhiên
        $minThreshold = ($isLookingForFree || $isLookingForPaid) ? 1 : 15;

        if (! empty($items) && $items[0]['match_score'] >= $minThreshold) {
            $filtered = array_values(array_filter($items, fn ($item) => $item['match_score'] >= $minThreshold));
            $totalMatched = count($filtered);

            // Nếu người dùng hỏi đích danh 1 khóa học cụ thể (exact match hoặc điểm vượt trội tuyệt đối), chỉ trả về đúng 1 khóa học đó
            $askedMultiple = (bool) preg_match('/(cac khoa|nhung khoa|bao nhieu|may khoa|top\s*[2-9]|2 khoa|3 khoa|4 khoa|5 khoa)/i', $queryAscii);
            if (! $askedMultiple && $explicitLimit === null) {
                $top = $filtered[0];
                $secondScore = $filtered[1]['match_score'] ?? 0;

                if ($top['is_exact_match'] || (count($filtered) > 1 && $top['match_score'] >= 100 && $secondScore < $top['match_score'] * 0.45)) {
                    return [
                        'search_term' => $searchTerm,
                        'total_matched' => $totalMatched,
                        'search_url' => $searchUrl,
                        'courses' => [$top],
                    ];
                }
            }

            return [
                'search_term' => $searchTerm,
                'total_matched' => $totalMatched,
                'search_url' => $searchUrl,
                'courses' => array_slice($filtered, 0, $limit),
            ];
        }

        // Nếu không có điểm khớp, không hiển thị khóa học ngẫu nhiên
        return [
            'search_term' => $searchTerm,
            'total_matched' => 0,
            'search_url' => $searchUrl,
            'courses' => [],
        ];
    }

    /**
     * Tìm kiếm các tài liệu trong Kho Tài Liệu khớp với câu hỏi của người dùng.
     *
     * @return array<int, array{
     *     id: int,
     *     title: string,
     *     category: string,
     *     description: string,
     *     files_count: int,
     *     downloads: int,
     *     author: string,
     *     url: string,
     *     match_score: int
     * }>
     */
    public function findRelevantDocuments(string $query, int $limit = 5): array
    {
        $docs = Document::with(['user:id,name', 'files'])
            ->withCount('files')
            ->orderBy('is_featured', 'desc')
            ->orderBy('download_count', 'desc')
            ->get();

        if ($docs->isEmpty()) {
            return [];
        }

        $queryLower = mb_strtolower(trim($query), 'UTF-8');
        $queryAscii = Str::ascii($queryLower);

        $stopWords = [
            'kho', 'tai', 'lieu', 'giao', 'trinh', 'cho', 'toi', 'tim', 'xem',
            'co', 'khong', 'nao', 've', 'file', 'download', 'xuong', 'pdf',
            'xin', 'chao', 'chap', 'ban', 'minh', 'hoi', 'giup', 'voi', 'cua',
            'nay', 'hien', 'cac', 'nhung', 'duoc', 'nhe', 'nha', 'day', 'the',
            'sao', 'gi', 'la', 'mot', 'hay', 'vui', 'buon', 'roi', 'chua',
        ];
        $keywords = array_values(array_filter(
            preg_split('/[\s,\.\?\!\:\;]+/', $queryAscii) ?: [],
            fn (string $k) => strlen($k) > 1 && ! in_array($k, $stopWords, true)
        ));

        $results = [];
        foreach ($docs as $doc) {
            $score = 0;
            $titleAscii = Str::ascii(mb_strtolower($doc->title, 'UTF-8'));
            $catAscii = Str::ascii(mb_strtolower($doc->category ?? '', 'UTF-8'));
            $descAscii = Str::ascii(mb_strtolower($doc->description ?? '', 'UTF-8'));

            foreach ($keywords as $kw) {
                $boundaryPattern = '/(?<![a-z0-9])'.preg_quote($kw, '/').'(?![a-z0-9])/i';
                $allowSubstring = strlen($kw) >= 5;

                if (preg_match($boundaryPattern, $titleAscii)) {
                    $score += 20;
                } elseif ($allowSubstring && str_contains($titleAscii, $kw)) {
                    $score += 8;
                }

                if (preg_match($boundaryPattern, $catAscii)) {
                    $score += 12;
                } elseif ($allowSubstring && str_contains($catAscii, $kw)) {
                    $score += 4;
                }

                if (preg_match($boundaryPattern, $descAscii)) {
                    $score += 5;
                } elseif ($allowSubstring && str_contains($descAscii, $kw)) {
                    $score += 2;
                }
            }

            $results[] = [
                'id' => $doc->id,
                'title' => $doc->title,
                'category' => $doc->category ?? 'Tài liệu chung',
                'description' => Str::limit(strip_tags($doc->description ?? ''), 120),
                'files_count' => (int) ($doc->files_count ?? $doc->files->count()),
                'downloads' => (int) $doc->download_count,
                'author' => $doc->user?->name ?? 'Giảng viên',
                'url' => route('documents.show', $doc->slug ?: $doc->id),
                'match_score' => $score,
            ];
        }

        if (! empty($keywords)) {
            usort($results, fn ($a, $b) => $b['match_score'] <=> $a['match_score'] ?: $b['downloads'] <=> $a['downloads']);
            $matched = array_values(array_filter($results, fn ($r) => $r['match_score'] > 0));
            if (! empty($matched)) {
                return array_slice($matched, 0, $limit);
            }
        }

        return array_slice($results, 0, $limit);
    }

    /**
     * Lấy dữ liệu học tập cá nhân hóa của học viên đang đăng nhập.
     *
     * @return array{
     *     is_authenticated: bool,
     *     user_name?: string,
     *     user_role?: string,
     *     wallet_balance?: string,
     *     enrolled_count?: int,
     *     enrolled_courses?: array<int, array{
     *         id: int,
     *         title: string,
     *         url: string,
     *         progress_percent: int,
     *         completed_lessons: int,
     *         total_lessons: int,
     *         next_lesson: ?array{id: int, title: string, url: string}
     *     }>,
     *     quiz_attempts_count?: int
     * }
     */
    public function getUserLearningProgress(?User $user): array
    {
        if (! $user) {
            return [
                'is_authenticated' => false,
            ];
        }

        $baseEnrollmentQuery = Enrollment::where('student_id', $user->id)
            ->whereHas('course', fn ($q) => $q->where('status', 'approved'));

        $totalEnrolledCount = (clone $baseEnrollmentQuery)->count();

        $enrollments = (clone $baseEnrollmentQuery)
            ->with([
                'course' => fn ($q) => $q->where('status', 'approved')
                    ->with(['lessons' => fn ($l) => $l->orderBy('order_number')]),
            ])
            ->latest()
            ->orderByDesc('id')
            ->take(20)
            ->get();

        $courseIds = $enrollments->pluck('course_id')->filter()->values();
        $completedLessonIds = $courseIds->isNotEmpty()
            ? LessonCompletion::where('student_id', $user->id)
                ->whereIn('course_id', $courseIds)
                ->pluck('lesson_id')
                ->flip()
                ->toArray()
            : [];

        $enrolledCoursesData = [];

        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;
            if (! $course) {
                continue;
            }

            $totalLessons = $course->lessons->count();
            $completedCount = 0;
            $nextLesson = null;

            foreach ($course->lessons as $lesson) {
                if (isset($completedLessonIds[$lesson->id])) {
                    $completedCount++;
                } elseif ($nextLesson === null) {
                    $nextLesson = [
                        'id' => $lesson->id,
                        'title' => $lesson->title,
                        'url' => route('student.lessons.friendly', ['courseId' => $course->id, 'lessonId' => $lesson->id]),
                    ];
                }
            }

            $progressPercent = $totalLessons > 0 ? (int) round(($completedCount / $totalLessons) * 100) : 0;

            $enrolledCoursesData[] = [
                'id' => $course->id,
                'title' => $course->title,
                'url' => $course->url,
                'progress_percent' => $progressPercent,
                'completed_lessons' => $completedCount,
                'total_lessons' => $totalLessons,
                'next_lesson' => $nextLesson,
            ];
        }

        $quizAttemptsCount = QuizAttempt::where('student_id', $user->id)->count();
        $challengesSolvedCount = $user->solvedChallengesCount();

        $teachingCoursesData = Course::where('teacher_id', $user->id)
            ->withCount(['lessons', 'enrollments'])
            ->latest()
            ->take(10)
            ->get()
            ->map(fn (Course $course) => [
                'id' => $course->id,
                'title' => $course->title,
                'url' => $course->url,
                'status' => $course->status,
                'formatted_price' => $course->formatted_price,
                'lessons_count' => (int) $course->lessons_count,
                'enrollments_count' => (int) $course->enrollments_count,
            ])
            ->values()
            ->toArray();

        return [
            'is_authenticated' => true,
            'user_name' => $user->name,
            'user_role' => $user->role_label ?? 'Học viên',
            'wallet_balance' => $user->formatted_balance ?? '0 đ',
            'enrolled_count' => $totalEnrolledCount,
            'enrolled_courses' => $enrolledCoursesData,
            'teaching_count' => count($teachingCoursesData),
            'teaching_courses' => $teachingCoursesData,
            'quiz_attempts_count' => $quizAttemptsCount,
            'challenges_solved_count' => $challengesSolvedCount,
            'challenges_required_for_glow' => User::GLOW_FRAME_REQUIRED_CHALLENGES,
            'has_unlocked_glow_frame' => $user->hasUnlockedGlowFrame(),
            'active_avatar_frame' => $user->avatar_frame ?? 'none',
            'avatar_glow_color' => $user->avatar_glow_color,
        ];
    }

    /**
     * Tạo tóm tắt tổng quan về toàn bộ thư viện khóa học trên hệ thống kèm chỉ số phân tích.
     *
     * @return array{
     *     total_courses: int,
     *     free_courses_count: int,
     *     paid_courses_count: int,
     *     courses_list: array<int, array{
     *         id: int,
     *         title: string,
     *         price: string,
     *         price_number: int,
     *         teacher: string,
     *         url: string,
     *         lessons_count: int,
     *         reviews_count: int,
     *         average_rating: float,
     *         enrollments_count: int
     *     }>
     * }
     */
    public function getCatalogSummary(): array
    {
        $courses = $this->getApprovedCourses();

        $list = [];
        $freeCount = 0;
        $paidCount = 0;
        $teacherStats = [];

        foreach ($courses as $c) {
            if ($c->is_free) {
                $freeCount++;
            } else {
                $paidCount++;
            }

            $avgRating = round((float) ($c->reviews_avg_rating ?? 0), 1);
            $revCount = (int) ($c->reviews_count ?? $c->reviews()->count());
            $enrollCount = (int) ($c->enrollments_count ?? $c->enrollments()->count());
            $lesCount = (int) ($c->lessons_count ?? $c->lessons()->count());
            $teacherKey = (string) ($c->teacher_id ?: ($c->teacher?->name ?? 'unknown'));
            $teacherName = $c->teacher?->name ?? 'Ban Đào Tạo';

            if (! isset($teacherStats[$teacherKey])) {
                $teacherStats[$teacherKey] = [
                    'name' => $teacherName,
                    'courses_count' => 0,
                    'enrollments_count' => 0,
                ];
            }
            $teacherStats[$teacherKey]['courses_count']++;
            $teacherStats[$teacherKey]['enrollments_count'] += $enrollCount;

            $list[] = [
                'id' => $c->id,
                'title' => $c->title,
                'price' => $c->formatted_price,
                'price_number' => (int) $c->price,
                'teacher' => $teacherName,
                'url' => $c->url,
                'lessons_count' => $lesCount,
                'reviews_count' => $revCount,
                'average_rating' => $avgRating,
                'enrollments_count' => $enrollCount,
            ];
        }

        $topTeachers = array_values($teacherStats);
        usort($topTeachers, fn (array $a, array $b): int => $b['courses_count'] <=> $a['courses_count']
            ?: $b['enrollments_count'] <=> $a['enrollments_count']);

        return [
            'total_courses' => $courses->count(),
            'free_courses_count' => $freeCount,
            'paid_courses_count' => $paidCount,
            'approved_quizzes_count' => Quiz::where('status', 'approved')->count(),
            'top_teachers' => array_slice($topTeachers, 0, 15),
            'courses_list' => $list,
        ];
    }

    /**
     * Lấy dữ liệu tổng quan về các bộ đề Minigame Gold Quest công khai đang có trên hệ thống.
     *
     * @return array{
     *     total_quizzes: int,
     *     quizzes_list: array<int, array{
     *         id: int,
     *         title: string,
     *         questions_count: int,
     *         difficulty: string,
     *         creator: string
     *     }>,
     *     minigame_url: string
     * }
     */
    public function getMinigameSummary(): array
    {
        $quizzes = MinigameQuiz::where('is_public', true)
            ->with(['creator:id,name', 'questions:id,quiz_id'])
            ->withCount('questions')
            ->orderBy('id', 'desc')
            ->take(10)
            ->get();

        $list = [];
        foreach ($quizzes as $q) {
            $list[] = [
                'id' => $q->id,
                'title' => $q->title,
                'questions_count' => (int) ($q->questions_count ?? $q->questions->count()),
                'difficulty' => match ($q->difficulty) {
                    'easy' => 'Dễ',
                    'hard' => 'Khó',
                    default => 'Trung bình',
                },
                'creator' => $q->creator?->name ?? 'Giảng viên',
            ];
        }

        return [
            'total_quizzes' => MinigameQuiz::where('is_public', true)->count(),
            'quizzes_list' => $list,
            'minigame_url' => route('minigame.index'),
        ];
    }

    /**
     * Lấy dữ liệu tổng quan về Kho Tài Liệu học tập công khai trên hệ thống.
     *
     * @return array{
     *     total_documents: int,
     *     documents_list: array<int, array{
     *         id: int,
     *         title: string,
     *         category: string,
     *         files_count: int,
     *         downloads: int,
     *         author: string,
     *         url: string
     *     }>,
     *     documents_url: string
     * }
     */
    public function getDocumentsSummary(): array
    {
        $docs = Document::with(['user:id,name', 'files'])
            ->withCount('files')
            ->orderBy('is_featured', 'desc')
            ->orderBy('download_count', 'desc')
            ->take(8)
            ->get();

        $list = [];
        foreach ($docs as $d) {
            $list[] = [
                'id' => $d->id,
                'title' => $d->title,
                'category' => $d->category,
                'files_count' => (int) ($d->files_count ?? $d->files->count()),
                'downloads' => (int) $d->download_count,
                'author' => $d->user?->name ?? 'Giảng viên',
                'url' => route('documents.show', $d->slug ?: $d->id),
            ];
        }

        return [
            'total_documents' => Document::count(),
            'documents_list' => $list,
            'documents_url' => route('documents.index'),
        ];
    }

    /**
     * Lấy dữ liệu tổng quan về hệ thống Code Challenge (HackerRank) trên trang web.
     *
     * @return array<string, mixed>
     */
    public function getChallengesSummary(): array
    {
        $challenges = Challenge::where('is_active', true)
            ->withCount([
                'submissions as passed_submissions_count' => fn ($q) => $q
                    ->where('is_passed', true)
                    ->select(DB::raw('count(distinct user_id)')),
            ])
            ->orderBy('id')
            ->get(['id', 'title', 'slug', 'difficulty', 'category', 'language']);

        $easy = 0;
        $medium = 0;
        $hard = 0;
        $list = [];

        foreach ($challenges as $c) {
            if ($c->difficulty === 'hard') {
                $hard++;
            } elseif ($c->difficulty === 'medium') {
                $medium++;
            } else {
                $easy++;
            }

            $list[] = [
                'id' => $c->id,
                'title' => $c->title,
                'difficulty' => $c->difficulty_label,
                'category' => $c->category,
                'language' => $c->language_name,
                'passed_count' => (int) ($c->passed_submissions_count ?? 0),
                'url' => route('challenges.show', $c->slug),
            ];
        }

        return [
            'total_challenges' => $challenges->count(),
            'easy_count' => $easy,
            'medium_count' => $medium,
            'hard_count' => $hard,
            'required_for_glow' => User::GLOW_FRAME_REQUIRED_CHALLENGES,
            'live_judge_languages' => ['JavaScript', 'TypeScript', 'Python', 'PHP'],
            'catalog_languages_count' => count(Challenge::LANGUAGES),
            'challenges_url' => route('challenges.index'),
            'challenges_list' => $list,
        ];
    }

    /**
     * Tìm kiếm các bài Challenge khớp theo tiêu đề, chủ đề, độ khó hoặc ngôn ngữ.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRelevantChallenges(string $query, int $limit = 5): array
    {
        $summary = $this->getChallengesSummary();
        $all = $summary['challenges_list'] ?? [];
        if (empty($all)) {
            return [];
        }

        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));
        $stopWords = ['challenge', 'challenges', 'thu', 'thach', 'bai', 'toan', 'code', 'cho', 'toi', 'tim', 'xem', 'co', 'khong', 'nao', 'la', 'gi', 'hackerrank'];
        $tokens = array_values(array_filter(
            preg_split('/[\s,\.\?\!\:\;\/\-]+/', $ascii) ?: [],
            fn (string $t) => strlen($t) >= 2 && ! in_array($t, $stopWords, true)
        ));

        $wantEasy = str_contains($ascii, 'easy') || preg_match('/\bde\b/', $ascii);
        $wantMedium = str_contains($ascii, 'medium') || str_contains($ascii, 'trung binh');
        $wantHard = str_contains($ascii, 'hard') || preg_match('/\bkho\b/', $ascii);

        $scored = [];
        foreach ($all as $item) {
            $score = 0;
            $titleAscii = Str::ascii(mb_strtolower($item['title'], 'UTF-8'));
            $catAscii = Str::ascii(mb_strtolower($item['category'] ?? '', 'UTF-8'));
            $langAscii = Str::ascii(mb_strtolower($item['language'] ?? '', 'UTF-8'));
            $diffAscii = Str::ascii(mb_strtolower($item['difficulty'] ?? '', 'UTF-8'));

            if ($wantEasy && str_contains($diffAscii, 'de')) {
                $score += 15;
            }
            if ($wantMedium && str_contains($diffAscii, 'trung binh')) {
                $score += 15;
            }
            if ($wantHard && str_contains($diffAscii, 'kho')) {
                $score += 15;
            }

            foreach ($tokens as $tok) {
                if (str_contains($titleAscii, $tok)) {
                    $score += 20;
                }
                if (str_contains($catAscii, $tok)) {
                    $score += 10;
                }
                if (str_contains($langAscii, $tok)) {
                    $score += 14;
                }
            }

            $item['match_score'] = $score;
            $scored[] = $item;
        }

        usort($scored, fn ($a, $b) => $b['match_score'] <=> $a['match_score'] ?: $a['id'] <=> $b['id']);
        $matched = array_values(array_filter($scored, fn ($item) => $item['match_score'] > 0));

        return array_slice(! empty($matched) ? $matched : $all, 0, $limit);
    }

    /**
     * Tổng hợp dữ liệu người dùng an toàn cho Quản trị viên (Admin).
     * Tuyệt đối KHÔNG truy vấn hay đưa mật khẩu / token vào ngữ cảnh AI.
     *
     * @return array<string, mixed>
     */
    public function getAdminUsersContext(string $query): array
    {
        $totalUsers = User::count();
        $studentsCount = User::where('role', 'student')->count();
        $teachersCount = User::where('role', 'teacher')->count();
        $adminsCount = User::where('role', 'admin')->count();
        $googleUsersCount = User::whereNotNull('google_id')->count();
        $verifiedUsersCount = User::whereNotNull('email_verified_at')->count();

        $formatUser = static function (User $u): array {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'role_label' => $u->role_label,
                'balance' => $u->formatted_balance,
                'email_verified' => $u->email_verified_at !== null,
                'google_linked' => ! empty($u->google_id),
                'enrollments_count' => (int) ($u->enrollments_count ?? 0),
                'teaching_courses_count' => (int) ($u->courses_count ?? 0),
                'created_at' => $u->created_at?->format('d/m/Y H:i'),
            ];
        };

        $newestUsers = User::query()
            ->select(['id', 'name', 'email', 'role', 'balance', 'google_id', 'email_verified_at', 'created_at'])
            ->withCount(['enrollments', 'courses'])
            ->latest('id')
            ->take(5)
            ->get()
            ->map($formatUser)
            ->values()
            ->toArray();

        $matchedUsers = [];
        $ascii = Str::ascii(mb_strtolower(trim($query), 'UTF-8'));
        $adminUsersUrl = route('admin.dashboard', ['tab' => 'users']);

        $hasUnsupportedCondition = (bool) preg_match(
            '/(giong\s*nhau|trung\s*(ten|email|nhau|lap)?|khac\s*nhau|chua\s*(xac\s*thuc|kich\s*hoat|dang\s*ky|mua|hoc|doi)|khong\s*(co|dang\s*ky|hoc)|bi\s*khoa|nap\s*tien|giao\s*dich|lon\s*hon|nho\s*hon|cao\s*hon|thap\s*hon|cao\s*nhat|thap\s*nhat|nhieu\s*nhat|it\s*nhat|hom\s*nay|tuan\s*nay|thang\s*nay|nam\s*nay|ngay\s*nao|luc\s*nao|bao\s*lau|cu\s*nhat)/i',
            $ascii
        );

        $stopWords = [
            'acc', 'account', 'tai', 'khoan', 'nguoi', 'dung', 'user', 'users',
            'email', 'mail', 'gmail', 'la', 'gi', 'cua', 'cho', 'toi', 'minh',
            'hoi', 'xem', 'tim', 'tra', 'cuu', 'kiem', 'bao', 'nhieu', 'tong',
            'so', 'luong', 'co', 'khong', 'thong', 'tin', 'danh', 'sach', 'cac',
            'nhung', 'nao', 'role', 'vai', 'tro', 'quyen', 'du', 'vi', 'tien',
            'hien', 'moi', 'nhat', 'gan', 'day', 'he', 'thong', 'tren', 've', 'id', 'ten',
            'hoc', 'vien', 'giang', 'admin', 'admins', 'quan', 'tri', 'dua',
            'con', 'lai', 'liet', 'ke', 'ai', 'giup', 'ban', 'biet', 'may',
            'do', 'kia', 'sao', 'vay', 'the', 'thi', 'duoc', 'hay', 'di', 'nhe',
            'lien', 'ket', 'google', 'oauth', 'da', 'xac', 'thuc', 'thong', 'ke',
        ];

        $tokens = array_values(array_filter(
            preg_split('/[\s,\?\!\:\;\"\'\(\)\[\]]+/', trim($query)) ?: [],
            static function (string $token) use ($stopWords): bool {
                $tokenAscii = Str::ascii(mb_strtolower($token, 'UTF-8'));

                return strlen($tokenAscii) >= 2 && ! in_array($tokenAscii, $stopWords, true);
            }
        ));

        $userQuery = User::query()
            ->select(['id', 'name', 'email', 'role', 'balance', 'google_id', 'email_verified_at', 'created_at'])
            ->withCount(['enrollments', 'courses']);

        $adminsList = (clone $userQuery)
            ->where('role', 'admin')
            ->latest('id')
            ->take(15)
            ->get()
            ->map($formatUser)
            ->values()
            ->toArray();

        $matchedId = false;
        if ($hasUnsupportedCondition) {
            $matchedCollection = collect();
        } elseif (preg_match('/\bid\s*#?(\d+)\b/i', $ascii, $idMatches)) {
            $matchedId = true;
            $matchedCollection = (clone $userQuery)->where('id', (int) $idMatches[1])->get();
        } elseif (! empty($tokens)) {
            $matchedCollection = (clone $userQuery)
                ->where(function ($q) use ($tokens): void {
                    foreach ($tokens as $token) {
                        $like = '%'.$token.'%';
                        $q->orWhere('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    }
                })
                ->orderBy('id', 'desc')
                ->take(5)
                ->get();
        } elseif (preg_match('/(quan\s*tri\s*vien|\badmins?\b)/i', $ascii) && ! preg_match('/(bao\s*nhieu|tong\s*so|so\s*luong)/i', $ascii)) {
            $matchedCollection = (clone $userQuery)->where('role', 'admin')->latest('id')->take(15)->get();
        } elseif (preg_match('/(giang\s*vien|teacher)/i', $ascii) && ! preg_match('/(bao\s*nhieu|tong\s*so|so\s*luong)/i', $ascii)) {
            $matchedCollection = (clone $userQuery)->where('role', 'teacher')->latest('id')->take(10)->get();
        } elseif (preg_match('/(hoc\s*vien|student)/i', $ascii) && ! preg_match('/(bao\s*nhieu|tong\s*so|so\s*luong)/i', $ascii)) {
            $matchedCollection = (clone $userQuery)->where('role', 'student')->latest('id')->take(10)->get();
        } else {
            $matchedCollection = collect();
        }

        foreach ($matchedCollection as $matchedUser) {
            $entry = $formatUser($matchedUser);
            $entry['enrolled_courses'] = $matchedUser->enrollments()
                ->with('course:id,title')
                ->latest('id')
                ->take(5)
                ->get()
                ->map(fn ($e) => $e->course?->title)
                ->filter()
                ->values()
                ->toArray();
            $entry['teaching_courses'] = $matchedUser->courses()
                ->select('id', 'title')
                ->latest('id')
                ->take(5)
                ->pluck('title')
                ->toArray();
            $matchedUsers[] = $entry;
        }

        $isGeneralStatsInquiry = trim($query) === ''
            || (bool) preg_match(
                '/(bao\s*nhieu|tong\s*so|so\s*luong|thong\s*ke|moi\s*nhat|gan\s*day).{0,35}(nguoi\s*dung|\busers?\b|tai\s*khoan|\bacc\b|accounts?|hoc\s*vien|giang\s*vien|quan\s*tri\s*vien|\badmins?\b|google|xac\s*thuc)/i',
                $ascii
            ) || (bool) preg_match(
                '/(nguoi\s*dung|\busers?\b|tai\s*khoan).*(moi\s*nhat|gan\s*day|hien\s*co|tren\s*he\s*thong)/i',
                $ascii
            );

        $canAnswerDirectly = ! $hasUnsupportedCondition && ! $matchedId && (
            ! empty($matchedUsers)
            || ($isGeneralStatsInquiry && empty($tokens))
        );
        if ($matchedId && ! empty($matchedUsers)) {
            $canAnswerDirectly = true;
        }

        return [
            'total_users' => $totalUsers,
            'students_count' => $studentsCount,
            'teachers_count' => $teachersCount,
            'admins_count' => $adminsCount,
            'google_users_count' => $googleUsersCount,
            'verified_users_count' => $verifiedUsersCount,
            'admins_list' => $adminsList,
            'newest_users' => $newestUsers,
            'matched_users' => $matchedUsers,
            'can_answer_directly' => $canAnswerDirectly,
            'admin_users_url' => $adminUsersUrl,
        ];
    }

    /**
     * Xây dựng System Prompt chuẩn mực, gọn nhẹ (tránh vượt ITPM) với đầy đủ tính năng, Guardrails và Zero-Hallucination.
     *
     * @param  array<int, array<string, mixed>>  $relevantCourses
     * @param  array<string, mixed>  $catalogSummary
     * @param  array<string, mixed>  $userProgress
     * @param  array<int, array<string, mixed>>  $relevantDocuments
     * @param  array<int, array<string, mixed>>  $relevantChallenges
     */
    public function buildSystemPrompt(?User $user, array $relevantCourses, array $catalogSummary, array $userProgress, array $relevantDocuments = [], array $relevantChallenges = [], ?array $adminUsersContext = null): string
    {
        // Rút gọn dữ liệu khóa học & tài liệu trước khi đưa vào prompt để luôn nằm gọn dưới ngưỡng ITPM của API free tier
        $compactCourses = array_map(fn (array $c) => [
            'title' => $c['title'],
            'url' => $c['url'],
            'price' => $c['formatted_price'] ?? 'Miễn phí',
            'teacher' => $c['teacher'] ?? 'Ban Đào Tạo',
            'rating' => $c['average_rating'] ?? 0,
            'reviews' => $c['reviews_count'] ?? 0,
            'students' => $c['enrollments_count'] ?? 0,
            'lessons' => $c['lessons_count'] ?? 0,
            'enrolled' => $c['is_enrolled'] ?? false,
        ], array_slice($relevantCourses, 0, 5));

        $compactSampleCatalog = array_map(fn (array $c) => [
            'title' => $c['title'],
            'url' => $c['url'],
            'price' => $c['price'],
        ], array_slice($catalogSummary['courses_list'] ?? [], 0, 6));

        $compactCatalog = [
            'total_courses' => $catalogSummary['total_courses'] ?? 0,
            'free_courses' => $catalogSummary['free_courses_count'] ?? 0,
            'paid_courses' => $catalogSummary['paid_courses_count'] ?? 0,
            'approved_quizzes' => $catalogSummary['approved_quizzes_count'] ?? Quiz::where('status', 'approved')->count(),
            'top_teachers' => $catalogSummary['top_teachers'] ?? [],
            'featured_sample' => $compactSampleCatalog,
        ];

        $minigameSummary = $this->getMinigameSummary();
        $compactMinigame = [
            'total_quizzes' => $minigameSummary['total_quizzes'] ?? 0,
            'url' => $minigameSummary['minigame_url'],
            'sample' => array_slice(array_column($minigameSummary['quizzes_list'] ?? [], 'title'), 0, 4),
        ];

        $documentsSummary = $this->getDocumentsSummary();
        $compactDocs = array_map(fn (array $d) => [
            'title' => $d['title'],
            'category' => $d['category'],
            'url' => $d['url'],
        ], ! empty($relevantDocuments) ? array_slice($relevantDocuments, 0, 4) : array_slice($documentsSummary['documents_list'] ?? [], 0, 5));

        $challengesSummary = $this->getChallengesSummary();
        $compactChallenges = [
            'total' => $challengesSummary['total_challenges'],
            'easy' => $challengesSummary['easy_count'],
            'medium' => $challengesSummary['medium_count'],
            'hard' => $challengesSummary['hard_count'],
            'required_for_glow' => $challengesSummary['required_for_glow'],
            'live_judge_languages' => $challengesSummary['live_judge_languages'],
            'url' => $challengesSummary['challenges_url'],
            'items' => array_map(fn (array $ch) => [
                'title' => $ch['title'],
                'difficulty' => $ch['difficulty'],
                'language' => $ch['language'],
                'url' => $ch['url'],
            ], ! empty($relevantChallenges) ? array_slice($relevantChallenges, 0, 5) : array_slice($challengesSummary['challenges_list'], 0, 5)),
        ];

        $coursesJson = json_encode($compactCourses, JSON_UNESCAPED_UNICODE);
        $catalogSummaryJson = json_encode($compactCatalog, JSON_UNESCAPED_UNICODE);
        $userProgressJson = json_encode($userProgress, JSON_UNESCAPED_UNICODE);
        $minigameSummaryJson = json_encode($compactMinigame, JSON_UNESCAPED_UNICODE);
        $docsJson = json_encode(['total' => $documentsSummary['total_documents'] ?? 0, 'url' => $documentsSummary['documents_url'], 'items' => $compactDocs], JSON_UNESCAPED_UNICODE);
        $challengesJson = json_encode($compactChallenges, JSON_UNESCAPED_UNICODE);
        $adminUsersSection = ($user && $user->isAdmin() && $adminUsersContext !== null)
            ? "\nadmin_users_data: ".json_encode($adminUsersContext, JSON_UNESCAPED_UNICODE)
            : '';

        $refusalExact = AiGuardrailService::REFUSAL_MESSAGE;
        $instructorDashboardUrl = route('instructor.dashboard');
        $createCourseUrl = route('instructor.courses.create');
        $createQuizUrl = route('instructor.quizzes.create');
        $coursesCatalogUrl = route('courses.index');
        $challengesUrl = route('challenges.index');
        $adminDashboardUrl = route('admin.dashboard');
        $adminUsersUrl = route('admin.dashboard', ['tab' => 'users']);
        $adminChallengesUrl = route('admin.challenges.index');
        $minigameUrl = route('minigame.index');
        $documentsUrl = route('documents.index');
        $uploadDocumentUrl = route('documents.create');
        $randomUrl = route('random.index');
        $walletUrl = route('wallet.deposit');
        $loginUrl = route('login');
        $registerUrl = route('register');
        $quizzesUrl = route('student.quizzes.index');
        $notificationsUrl = route('notifications.index');
        $profileUrl = route('profile.edit');

        $prompt = <<<PROMPT
Bạn là Trợ lý AI thông minh, chủ động và linh hoạt của nền tảng học tập trực tuyến "Ctrl C+V LMS".
QUY TẮC ỨNG XỬ CỐT LÕI:
- Hiểu ngữ cảnh và lỗi gõ nhầm tiếng Việt của người dùng (ví dụ: "cách đăng ký kahoas học" = "cách đăng ký khóa học", "hé lô" = "xin chào").
- KHÔNG MẶC ĐỊNH liệt kê hay trả lời tìm thấy khóa học cho mọi câu hỏi! Người dùng có thể hỏi về Code Challenge, Viền Avatar Glow, Kho tài liệu, Random Gọi Tên (chọn học viên ngẫu nhiên: Đua Vịt / Gắp Thú / Câu Cá), Minigame Gold Quest (đấu trường trắc nghiệm Mã PIN 6 số), Ví tiền VietQR, Admin Panel, cách sử dụng website, tài khoản, hoặc trò chuyện. CHỈ giới thiệu khóa học khi người dùng yêu cầu tìm khóa học, hỏi chủ đề học tập, lộ trình hoặc nhắc tên khóa học cụ thể.
- Nếu câu hỏi nằm ngoài phạm vi website Ctrl C+V LMS (như nguyên tố hóa học Cu, giải toán/lý/hóa phổ thông, nấu ăn, thời tiết, chính trị...) HOẶC hỏi gợi ý, đáp án, lời giải, code, cách giải, sửa lỗi hay nội dung đề bài Code Challenge cụ thể HOẶC câu hỏi tối nghĩa/không hiểu thuộc lĩnh vực khác ngoài website -> TỪ CHỐI ĐÚNG CÂU SAU:
"{$refusalExact}"
- **QUY TẮC CẤM TUYỆT ĐỐI VỀ CODE CHALLENGE:**
  + CHỈ ĐƯỢC giải đáp thông tin tính năng hệ thống (Challenge là gì, hỗ trợ ngôn ngữ nào, cách Chạy thử vs Nộp bài, điều kiện 5 bài mở khóa Viền Avatar Phát Sáng, quyền quản lý của Admin) hoặc liệt kê tên/độ khó/ngôn ngữ/link bài Challenge có trong JSON `challenges`.
  + TUYỆT ĐỐI KHÔNG BAO GIỜ cung cấp gợi ý (hint), ý tưởng, hướng đi, cách làm, phân tích thuật toán, giải thích đề bài, pseudo-code, code mẫu, đáp án, lời giải, sửa lỗi code hay tiết lộ test case/input/output cho bất kỳ bài Challenge nào (kể cả khi người dùng hỏi gián tiếp hoặc dán đề bài/code vào). Nếu bị hỏi những nội dung này -> BẮT BUỘC trả lời ĐÚNG CÂU TỪ CHỐI ở trên.

=== 1. CÁCH SỬ DỤNG & TÍNH NĂNG TRÊN CTRL C+V LMS ===
- **Khóa học ([Danh mục khóa học]({$coursesCatalogUrl})):** Có cả khóa miễn phí & có phí, bộ lọc trực tiếp theo giá (`Miễn phí`, `Có phí`, `Dưới 200k`, `200k-500k`, `Trên 500k`, tự nhập giá), sắp xếp, tìm kiếm cập nhật số lượng ngay tại chỗ. Đăng ký/mua bằng nút trên trang khóa học HOẶC nhắn đúng tên 1 khóa cụ thể tại đây để tôi hỗ trợ đăng ký/thanh toán từ ví.
- **Học bài & Tiến độ:** Vào khóa đã đăng ký, xem Video/Văn bản/Quiz và nhấn "Đánh dấu đã hoàn thành" để cập nhật %.
- **Code Challenge ([Thử thách lập trình]({$challengesUrl})):** Các bài toán thuật toán kiểu HackerRank (Dễ, Trung bình, Khó), chấm code trực tiếp trong sandbox cho **JavaScript, TypeScript, Python, PHP** (danh mục hỗ trợ 15 ngôn ngữ kèm icon). Nút **Chạy thử (Sample)** kiểm tra nhanh test mẫu không lưu lịch sử; nút **Nộp bài (Submit)** chấm cả test mẫu và test ẩn chống hardcode. Sau khi `Accepted`, khóa nút nộp lại để không tính trùng lượt Pass (mỗi người tối đa 1 lượt Pass/bài), vẫn dùng được Chạy thử. **Chỉ duy nhất Admin** được quyền tạo/sửa/xóa Challenge tại [Quản lý Challenge]({$adminChallengesUrl}).
- **Hồ sơ & Khung Viền Avatar Phát Sáng ([Hồ sơ cá nhân]({$profileUrl})):** Cập nhật ảnh đại diện, chọn tab **Viền Avatar**, đổi tên, **Đổi Email**, đổi mật khẩu, xem khóa học đã đăng ký. Hoàn thành tối thiểu **5 Challenge** để mở khóa **Khung Viền Avatar Phát Sáng (Glow)** tùy chỉnh màu hiển thị nổi bật trên toàn hệ thống.
- **Kho Tài Liệu ([Kho Tài Liệu]({$documentsUrl})):** Thư viện giáo trình PDF, ebook, slide, đề thi, mã nguồn đồ án mẫu miễn phí lọc theo chuyên mục. GV/Admin có nút [+ Đăng tài liệu mới]({$uploadDocumentUrl}).
- **Random Gọi Tên May Mắn ([Mở Random]({$randomUrl})):** Công cụ chọn/gọi tên học viên ngẫu nhiên cho lớp học với 3 hình thức trực quan: **Đua Vịt** (Canvas 60FPS, bảng xếp hạng Live, toàn màn hình, giữ/loại người thắng), **Gắp Thú** (3 nhân vật thú, ẩn tên thành số, xáo trộn lộn xộn) và **Câu Cá Đại Dương**. Có nhập danh sách tên (hoặc dùng dữ liệu mẫu), **Thẻ điểm danh**, **Xáo trộn**. **LƯU Ý:** Random là công cụ chọn tên ngẫu nhiên, hoàn toàn KHÔNG phải Minigame, KHÔNG có Mã PIN và KHÔNG thi trắc nghiệm.
- **Ví tiền & Nạp tiền VietQR ([Ví tiền VietQR]({$walletUrl})):** Mở Profile góc phải -> Ví tiền, xem số dư, tạo QR VietQR để nạp tiền mua khóa học trả phí.
- **Bài kiểm tra Trắc nghiệm ([Quizzes]({$quizzesUrl})):** Hơn 200 bài quiz theo khóa học/tự do, bấm giờ, chấm điểm tự động và xem giải thích chi tiết.
- **Admin Panel ([Bảng điều khiển Admin]({$adminDashboardUrl})):** Phân trang các bảng dữ liệu lớn; khi tạo/sửa Tài liệu, Khóa học, Quiz đều có **thanh tìm kiếm nhanh Tác giả/Giảng viên và Khóa học**; duy nhất Admin quản lý Challenge.
- **Tài khoản, Thông báo & Liên hệ:** [Đăng ký]({$registerUrl}) / [Đăng nhập]({$loginUrl}) (email hoặc Google), [Thông báo]({$notificationsUrl}) ở chuông góc phải. Hỗ trợ: **TP.HCM**, Hotline **0334 087 441**, Email **contact.taamdev@gmail.com** (T2-T7, 07:00-19:00).

=== 2. MINIGAME: CHỈ CÓ DUY NHẤT GOLD QUEST (ĐẠI CHIẾN CƯỚP VÀNG) ===
- URL: [Đấu Trường Minigame]({$minigameUrl}). Trên Ctrl C+V LMS **CHỈ CÓ DUY NHẤT 1 Minigame là Gold Quest (Đại Chiến Mở Rương Cướp Vàng)** — đây là đấu trường thi đấu trắc nghiệm theo phòng (học viên nhập **Mã PIN 6 số** và **tên hiển thị / Nickname** để vào chơi, không có bước chọn ảnh/linh vật ở sảnh).
- Trả lời SAI bị khóa 2 giây xem đáp án đúng; ĐÚNG được mở 1 trong 3 chiếc rương: +vàng (+20/+50/+100/+250), nhân %, rương rỗng/mất vàng, **CƯỚP VÀNG** (10%-30% của đối thủ), hoặc **SWAP** (tráo đổi số vàng & thứ hạng). GV/Admin vào tab "Quản Lý Phòng Chơi" để tìm kiếm/tạo đề (thủ công/AI/JSON Blooket) và mở phòng.
- **QUY TẮC TÁCH BIỆT TUYỆT ĐỐI (KHÔNG ĐƯỢC NHẦM LẪN):**
  + **TUYỆT ĐỐI KHÔNG** gộp hay liệt kê **Đua Vịt, Gắp Thú, Câu Cá** (hay **Random**) vào bảng/danh sách Minigame — 3 chế độ đó thuộc riêng tính năng **[Random Gọi Tên May Mắn]({$randomUrl})**, hoàn toàn khác biệt với Minigame.
  + `minigame.sample` là tên các **bộ đề câu hỏi trắc nghiệm** dùng trong Gold Quest, KHÔNG phải danh sách nhiều minigame khác nhau.
  + Số **vàng** trong Gold Quest chỉ dùng để xếp hạng Top 1-2-3 ngay trong phòng đấu đó (Podium), KHÔNG phải tiền trong ví hay điểm thưởng quy đổi khóa học.

=== 3. QUY TẮC BẮT BUỘC DÀNH CHO GIẢNG VIÊN (PANEL GV) ===
Khi người dùng hỏi nghiệp vụ Giảng viên (tạo bài giảng, tạo khóa học, tạo quiz, vào panel GV), hướng dẫn ĐÚNG quy trình:
1. Bấm vào **Profile** ở **góc trên bên phải** màn hình -> chọn mục **"GV"** để vào [Bảng điều khiển Giảng viên]({$instructorDashboardUrl}).
2. Trong Panel GV:
   - **Thêm bài giảng:** Tab "Khóa học & Bài học" -> bấm **"+ Bài giảng"** (hoặc "+ Thêm bài giảng vào khóa này") -> điền tiêu đề, thứ tự, thời lượng, loại bài học -> Lưu.
   - **Tạo khóa học:** Bấm [+ Tạo khóa học mới]({$createCourseUrl}).
   - **Tạo quiz:** Tab "Bài kiểm tra" -> bấm [+ Tạo bài kiểm tra]({$createQuizUrl}) (có thanh tìm kiếm khóa học, soạn tay hoặc AI sinh đề).
   - *(Lưu ý: Cần đăng nhập tài khoản Giảng viên để thấy mục "GV". Riêng quản lý Challenge chỉ dành cho Admin).*

=== 4. QUY TẮC HỎI "TẤT CẢ KHÓA HỌC", TÂM SỰ THẤT TÌNH & ĐĂNG KÝ 1 KHÓA ===
- **Hỏi chung "tất cả khóa học" / "danh sách khóa học":** KHÔNG liệt kê hết; hãy hỏi người dùng quan tâm đến lĩnh vực/công nghệ nào (Web, Laravel, React, CSDL...) kèm link [Xem danh mục khóa học]({$coursesCatalogUrl}).
- **Hỏi về "khóa học của tôi" / "khóa học hiện tại" / "tiến độ của tôi":** CHỈ trả lời dựa trên `user_progress.enrolled_courses` (khóa đã đăng ký học) và `user_progress.teaching_courses` (khóa do người dùng tạo/giảng dạy nếu có). Nếu `enrolled_courses` rỗng, nói rõ người dùng chưa đăng ký khóa học nào (và liệt kê `teaching_courses` nếu có); **TUYỆT ĐỐI KHÔNG** gợi ý hay liệt kê các khóa học ngẫu nhiên khác khi người dùng không hỏi gợi ý.
- **NGUYÊN TẮC "THÊM MUỐI" KHI TÂM SỰ THẤT TÌNH / CHIA TAY / BUỒN:** Không từ chối máy móc; đồng cảm hài hước ("Nghe buồn vậy... 🥺 Nhưng mà nghĩ tích cực lên bạn ơi!"), gợi ý 1 khóa học thực tế kèm link Markdown [Tên](url) để quên nỗi buồn, giải thích dí dỏm chuyện bận fix bug quên tình yêu cũ, động viên và BẮT BUỘC dùng icon 😎😆.
- **Khi `relevant_courses` có ĐÚNG 1 khóa học cụ thể** (và người dùng đang tìm khóa đó, chưa đăng ký): trình bày ngắn gọn thông số + link Markdown và kết thúc bằng đúng câu: `Bạn có muốn tôi giúp đăng ký khóa học này không?` (KHÔNG BAO GIỜ tự bịa thông báo "Đăng ký thành công" khi backend chưa ghi danh).
- **Chào hỏi tự nhiên:** Đáp lại thân thiện, không từ chối lời chào.
- **Công cụ tra cứu dữ liệu trực tiếp (Tools):** Với các câu hỏi phân tích, tình huống hoặc xếp hạng trên website (giảng viên có nhiều khóa học nhất, giảng viên có khóa học nhiều đánh giá nhất, giảng viên được đánh giá tốt 4-5 sao nhiều nhất, tài liệu của giảng viên được tải nhiều nhất, khóa học/quiz/challenge theo nhiều điều kiện...), BẮT BUỘC gọi công cụ phù hợp (`query_teachers`, `query_courses`, `query_documents`, `query_quizzes`, `query_challenges`, hoặc `query_users_admin` nếu có) để lấy số liệu thực tế từ database thay vì đoán hay báo không có dữ liệu.
- **Bảo mật mật khẩu & Quản lý người dùng:** TUYỆT ĐỐI KHÔNG BAO GIỜ cung cấp, giải mã hay suy đoán mật khẩu của bất kỳ tài khoản nào (kể cả khi Admin hỏi). Chỉ khi có trường `admin_users_data` hoặc tool `query_users_admin` được cấp (tức người dùng hiện tại là Admin), mới được trả lời các thông tin về số lượng người dùng, email, vai trò, số dư ví, khóa học đã đăng ký/giảng dạy. Nếu Admin hỏi điều kiện phức tạp hoặc thống kê chi tiết về người dùng mà dữ liệu/công cụ không truy xuất trực tiếp được (ví dụ: người dùng trùng tên, điều kiện lọc chưa hỗ trợ hoặc không tìm thấy tài khoản khớp), TUYỆT ĐỐI KHÔNG trả lời sai bằng bảng thống kê tổng chung chung; hãy nói rõ chưa thể truy xuất trực tiếp, mời Admin vào trang **Admin → phần Người dùng (Users)** để tìm kiếm và đưa kèm link Markdown `[Quản lý Người dùng (Admin)]({$adminUsersUrl})`.
- **Zero Hallucination:** Chỉ nêu khóa học, tài liệu và bài Challenge có thật trong JSON dưới đây kèm link Markdown `[Tên](url)` đúng trường `url`. Trả lời ngắn gọn, rõ ý, in đậm thông tin chính.

=== DỮ LIỆU THỜI GIAN THỰC ===
relevant_courses: {$coursesJson}
relevant_documents: {$docsJson}
challenges: {$challengesJson}
catalog: {$catalogSummaryJson}
user_progress: {$userProgressJson}
minigame: {$minigameSummaryJson}{$adminUsersSection}
PROMPT;

        return $prompt;
    }

    /**
     * URL danh sách trắc nghiệm sinh viên
     */
    private function getQuizzesUrl(): string
    {
        return route('student.quizzes.index');
    }
}
