<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Quiz;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CourseQuizzesSeeder extends Seeder
{
    public const int TARGET_QUIZ_COUNT = 200;

    /**
     * Generate 200 approved course quizzes with 5 topic-matched multiple-choice questions each.
     */
    public function run(): void
    {
        $this->seedQuizzes(self::TARGET_QUIZ_COUNT);
    }

    /**
     * Create up to $targetCount topic-matched course quizzes idempotently.
     */
    public function seedQuizzes(int $targetCount = self::TARGET_QUIZ_COUNT): void
    {
        $existingCourseQuizIds = Quiz::whereNotNull('course_id')
            ->distinct()
            ->pluck('course_id')
            ->flip()
            ->toArray();

        $currentCount = Quiz::whereNotNull('course_id')->count();
        $needed = max(0, $targetCount - $currentCount);

        if ($needed === 0) {
            $this->command?->info("He thong da co san {$currentCount} bai kiem tra khoa hoc.");

            return;
        }

        $courses = Course::where('status', 'approved')
            ->whereNotIn('id', array_keys($existingCourseQuizIds))
            ->orderByDesc('id')
            ->take($needed)
            ->get(['id', 'teacher_id', 'title']);

        if ($courses->isEmpty()) {
            $courses = Course::where('status', 'approved')
                ->orderByDesc('id')
                ->take($needed)
                ->get(['id', 'teacher_id', 'title']);
        }

        if ($courses->isEmpty()) {
            return;
        }

        $banks = $this->questionBanks();
        $types = ['quiz', 'quiz', 'midterm', 'quiz', 'final'];
        $now = now()->format('Y-m-d H:i:s');

        foreach ($courses->chunk(50) as $chunkIndex => $courseChunk) {
            DB::transaction(function () use ($courseChunk, $chunkIndex, $banks, $types, $now): void {
                $optionsToInsert = [];

                foreach ($courseChunk->values() as $idx => $course) {
                    $globalIdx = ($chunkIndex * 50) + $idx;
                    $topicKey = $this->detectTopicKey((string) $course->title);
                    $topicQuestions = $banks[$topicKey] ?? $banks['general'];
                    $quizType = $types[$globalIdx % count($types)];

                    $prefix = match ($quizType) {
                        'midterm' => 'Kiểm tra giữa kỳ: ',
                        'final' => 'Kiểm tra cuối kỳ: ',
                        default => 'Bài kiểm tra kiến thức: ',
                    };

                    $quizId = DB::table('quizzes')->insertGetId([
                        'course_id' => $course->id,
                        'teacher_id' => $course->teacher_id,
                        'type' => $quizType,
                        'title' => mb_substr($prefix.$course->title, 0, 250),
                        'description' => 'Bài kiểm tra tổng hợp 5 câu hỏi trắc nghiệm giúp củng cố kiến thức trọng tâm trong khóa học '.$course->title.'.',
                        'duration_minutes' => match ($quizType) {
                            'final' => 30,
                            'midterm' => 20,
                            default => 15,
                        },
                        'passing_score' => 5,
                        'randomize_questions' => true,
                        'show_result_after_completion' => true,
                        'status' => 'approved',
                        'question_limit' => null,
                        'max_attempts' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    for ($qIdx = 0; $qIdx < 5; $qIdx++) {
                        $template = $topicQuestions[($globalIdx + $qIdx) % count($topicQuestions)];
                        $questionId = DB::table('quiz_questions')->insertGetId([
                            'quiz_id' => $quizId,
                            'question_text' => $template['q'],
                            'explanation' => $template['exp'],
                            'order_number' => $qIdx + 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);

                        foreach ($template['opts'] as $optIdx => $optText) {
                            $optionsToInsert[] = [
                                'quiz_question_id' => $questionId,
                                'option_text' => $optText,
                                'is_correct' => $optIdx === $template['ans'] ? 1 : 0,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }
                }

                if (! empty($optionsToInsert)) {
                    foreach (array_chunk($optionsToInsert, 400) as $optChunk) {
                        DB::table('quiz_options')->insert($optChunk);
                    }
                }
            });
        }
    }

    /**
     * Phân loại chủ đề câu hỏi phù hợp theo tiêu đề khóa học.
     */
    private function detectTopicKey(string $title): string
    {
        $t = mb_strtolower($title);

        if (preg_match('/python|django|flask|pandas|numpy|machine learning|deep learning|pytorch|tensorflow|ai/iu', $t)) {
            return 'python_ai';
        }
        if (preg_match('/html|css|javascript|react|vue|angular|next|tailwind|typescript|node|web|frontend/iu', $t)) {
            return 'web';
        }
        if (preg_match('/php|laravel|symfony|wordpress/iu', $t)) {
            return 'php';
        }
        if (preg_match('/sql|mysql|postgres|mongodb|redis|database|cơ sở dữ liệu/iu', $t)) {
            return 'database';
        }
        if (preg_match('/docker|kubernetes|linux|git|github|aws|devops|cloud|bảo mật|cyber|network/iu', $t)) {
            return 'devops';
        }
        if (preg_match('/java|c\+\+|c#|spring|\.net|flutter|kotlin|swift|android|unity|game|cấu trúc dữ liệu|giải thuật/iu', $t)) {
            return 'oop_algo';
        }
        if (preg_match('/figma|photoshop|blender|premiere|design|ui|ux|đồ họa/iu', $t)) {
            return 'design';
        }
        if (preg_match('/excel|power bi|word|powerpoint|ielts|tiếng anh|english|toán|giải tích|đại số/iu', $t)) {
            return 'general';
        }

        return 'general';
    }

    /**
     * Ngân hàng câu hỏi trắc nghiệm chuẩn xác theo từng nhóm lĩnh vực.
     *
     * @return array<string, array<int, array{q: string, opts: array<int, string>, ans: int, exp: string}>>
     */
    private function questionBanks(): array
    {
        return [
            'web' => [
                [
                    'q' => 'Trong HTML5, thẻ nào dùng để định nghĩa phần điều hướng chính của trang web?',
                    'opts' => ['<nav>', '<section>', '<aside>', '<header>'],
                    'ans' => 0,
                    'exp' => 'Thẻ ngữ nghĩa <nav> đại diện cho khối liên kết điều hướng chính.',
                ],
                [
                    'q' => 'Thuộc tính CSS nào giúp chuyển phần tử cha sang chế độ bố cục Flexbox?',
                    'opts' => ['position: flex;', 'display: flex;', 'float: flex;', 'layout: flex;'],
                    'ans' => 1,
                    'exp' => 'display: flex kích hoạt Flex Container cho phần tử.',
                ],
                [
                    'q' => 'Trong JavaScript hiện đại (ES6+), từ khóa nào khai báo biến không thể gán lại tham chiếu?',
                    'opts' => ['var', 'let', 'const', 'static'],
                    'ans' => 2,
                    'exp' => 'const tạo liên kết bất biến (không thể gán lại giá trị mới cho biến đó).',
                ],
                [
                    'q' => 'Phương thức Array nào trong JavaScript tạo ra mảng mới bằng cách biến đổi từng phần tử?',
                    'opts' => ['Array.prototype.forEach()', 'Array.prototype.map()', 'Array.prototype.push()', 'Array.prototype.find()'],
                    'ans' => 1,
                    'exp' => 'map() trả về mảng mới có cùng độ dài với các phần tử đã biến đổi.',
                ],
                [
                    'q' => 'Trong React, Hook nào dùng để quản lý trạng thái cục bộ (local state) bên trong function component?',
                    'opts' => ['useEffect', 'useState', 'useRef', 'useMemo'],
                    'ans' => 1,
                    'exp' => 'useState trả về cặp [state, setState] để lưu trữ và cập nhật trạng thái component.',
                ],
                [
                    'q' => 'Mã trạng thái HTTP 200 OK biểu thị điều gì khi gọi REST API?',
                    'opts' => ['Không tìm thấy tài nguyên', 'Yêu cầu thành công', 'Lỗi máy chủ nội bộ', 'Chưa xác thực'],
                    'ans' => 1,
                    'exp' => 'HTTP 200 nghĩa là máy chủ đã xử lý thành công yêu cầu.',
                ],
            ],
            'python_ai' => [
                [
                    'q' => 'Trong Python, cấu trúc dữ liệu nào lưu cặp khóa-giá trị (key-value) với tốc độ tra cứu trung bình O(1)?',
                    'opts' => ['list', 'tuple', 'dict', 'set'],
                    'ans' => 2,
                    'exp' => 'dict (Dictionary) sử dụng bảng băm (hash table) để lưu cặp key-value.',
                ],
                [
                    'q' => 'Sự khác biệt cốt lõi giữa list và tuple trong Python là gì?',
                    'opts' => ['Tuple cho phép thay đổi phần tử, list thì không', 'List có thể thay đổi (mutable), còn tuple bất biến (immutable)', 'Tuple chỉ chứa được số nguyên', 'List không cho phép chứa phần tử trùng lặp'],
                    'ans' => 1,
                    'exp' => 'List có thể thêm/sửa/xóa sau khi tạo, còn tuple là immutable.',
                ],
                [
                    'q' => 'Thư viện Python nào phổ biến nhất để xử lý bảng dữ liệu (DataFrame) dạng hàng và cột?',
                    'opts' => ['Pandas', 'Matplotlib', 'Flask', 'Pygame'],
                    'ans' => 0,
                    'exp' => 'Pandas cung cấp Series và DataFrame chuyên dụng cho phân tích dữ liệu dạng bảng.',
                ],
                [
                    'q' => 'Trong Machine Learning, thuật toán nào thuộc nhóm học có giám sát (Supervised Learning) cho bài toán phân loại?',
                    'opts' => ['K-Means Clustering', 'Logistic Regression', 'PCA', 'DBSCAN'],
                    'ans' => 1,
                    'exp' => 'Logistic Regression dự đoán xác suất thuộc lớp mục tiêu dựa trên dữ liệu đã gán nhãn.',
                ],
                [
                    'q' => 'Việc chia dữ liệu thành tập Train và Test nhằm mục đích chính gì?',
                    'opts' => ['Tăng dung lượng bộ nhớ sử dụng', 'Đánh giá khả năng tổng quát hóa mô hình trên dữ liệu chưa từng thấy', 'Xóa bớt các cột dư thừa', 'Rút ngắn tên biến trong code'],
                    'ans' => 1,
                    'exp' => 'Kiểm thử trên tập Test giúp phát hiện overfitting và đo hiệu năng thực tế.',
                ],
                [
                    'q' => 'Hàm len([10, 20, 30, 40]) trong Python trả về giá trị bao nhiêu?',
                    'opts' => ['3', '4', '40', '0'],
                    'ans' => 1,
                    'exp' => 'len() trả về số lượng phần tử trong danh sách, tức là 4.',
                ],
            ],
            'php' => [
                [
                    'q' => 'Trong PHP, ký hiệu nào đứng trước tên mọi biến?',
                    'opts' => ['@', '$', '#', '&'],
                    'ans' => 1,
                    'exp' => 'Mọi biến trong PHP đều bắt đầu bằng ký tự $.',
                ],
                [
                    'q' => 'Trong Laravel, kiến trúc chính của framework tuân theo mô hình nào?',
                    'opts' => ['MVC (Model-View-Controller)', 'Peer-to-Peer', 'Assembly Pipeline', 'Singleton Only'],
                    'ans' => 0,
                    'exp' => 'Laravel tổ chức mã nguồn theo chuẩn Model-View-Controller.',
                ],
                [
                    'q' => 'Câu lệnh Artisan nào dùng để chạy các migration chưa thực thi trong Laravel?',
                    'opts' => ['php artisan make:model', 'php artisan migrate', 'php artisan route:list', 'php artisan optimize'],
                    'ans' => 1,
                    'exp' => 'php artisan migrate áp dụng các tệp migration vào cơ sở dữ liệu.',
                ],
                [
                    'q' => 'ORM tích hợp sẵn trong Laravel tên là gì?',
                    'opts' => ['Doctrine', 'Eloquent', 'Hibernate', 'Prisma'],
                    'ans' => 1,
                    'exp' => 'Eloquent ORM giúp thao tác với bảng dữ liệu thông qua các lớp Model PHP.',
                ],
                [
                    'q' => 'Toán tử === trong PHP kiểm tra điều kiện nào?',
                    'opts' => ['Chỉ bằng nhau về giá trị', 'Bằng nhau cả về giá trị lẫn kiểu dữ liệu', 'Phép gán giá trị mặc định', 'So sánh lớn hơn hoặc bằng'],
                    'ans' => 1,
                    'exp' => '=== là phép so sánh nghiêm ngặt (strict equality) kiểm tra cả value và type.',
                ],
            ],
            'database' => [
                [
                    'q' => 'Từ khóa SQL nào dùng để lọc kết quả thỏa mãn điều kiện trước khi nhóm dữ liệu (GROUP BY)?',
                    'opts' => ['ORDER BY', 'WHERE', 'LIMIT', 'JOIN'],
                    'ans' => 1,
                    'exp' => 'Mệnh đề WHERE lọc từng dòng bản ghi đầu vào trước bước gom nhóm.',
                ],
                [
                    'q' => 'Khóa chính (Primary Key) trong bảng SQL cần đảm bảo tính chất nào?',
                    'opts' => ['Cho phép giá trị NULL', 'Duy nhất (Unique) và không NULL', 'Phải luôn là kiểu chuỗi VARCHAR', 'Có thể trùng lặp giữa các hàng'],
                    'ans' => 1,
                    'exp' => 'Primary Key xác định duy nhất từng bản ghi trong bảng và không được NULL.',
                ],
                [
                    'q' => 'Lệnh nào trong SQL tạo chỉ mục (Index) giúp tăng tốc độ truy vấn tìm kiếm?',
                    'opts' => ['CREATE INDEX', 'DROP TABLE', 'ALTER VIEW', 'TRUNCATE TABLE'],
                    'ans' => 0,
                    'exp' => 'CREATE INDEX tạo cấu trúc B-Tree hoặc Hash giúp tìm kiếm nhanh hơn full-table scan.',
                ],
                [
                    'q' => 'Loại JOIN nào trả về tất cả bản ghi từ bảng bên trái và các bản ghi khớp từ bảng bên phải?',
                    'opts' => ['INNER JOIN', 'LEFT JOIN', 'CROSS JOIN', 'SELF JOIN'],
                    'ans' => 1,
                    'exp' => 'LEFT JOIN giữ lại toàn bộ hàng bảng trái ngay cả khi bảng phải không có dữ liệu khớp.',
                ],
                [
                    'q' => 'Trong cơ sở dữ liệu NoSQL như MongoDB, dữ liệu thường được lưu trữ dưới dạng nào?',
                    'opts' => ['Bảng hai chiều cố định', 'Document dạng JSON/BSON linh hoạt', 'Tệp nhị phân CSV', 'Danh sách liên kết đơn'],
                    'ans' => 1,
                    'exp' => 'MongoDB lưu mỗi bản ghi là một BSON document tương tự cấu trúc JSON.',
                ],
            ],
            'devops' => [
                [
                    'q' => 'Lệnh Git nào tạo một nhánh (branch) mới và chuyển ngay sang nhánh đó?',
                    'opts' => ['git status', 'git checkout -b <ten-nhanh>', 'git commit -m', 'git clone'],
                    'ans' => 1,
                    'exp' => 'git checkout -b (hoặc git switch -c) vừa tạo mới vừa chuyển nhánh làm việc.',
                ],
                [
                    'q' => 'Trong Docker, tệp cấu hình định nghĩa các bước đóng gói image gọi là gì?',
                    'opts' => ['Dockerfile', 'DockerLog', 'Container.sql', 'Index.html'],
                    'ans' => 0,
                    'exp' => 'Dockerfile chứa các chỉ thị như FROM, COPY, RUN, CMD để dựng Docker Image.',
                ],
                [
                    'q' => 'Lệnh Linux nào dùng để liệt kê danh sách tệp và thư mục trong thư mục hiện tại?',
                    'opts' => ['cd', 'ls', 'rm', 'cat'],
                    'ans' => 1,
                    'exp' => 'ls (list) hiển thị danh sách tệp tin và thư mục.',
                ],
                [
                    'q' => 'Lợi ích chính của quy trình CI/CD trong phát triển phần mềm là gì?',
                    'opts' => ['Tăng số lượng lỗi thủ công', 'Tự động hóa kiểm thử, đóng gói và triển khai liên tục', 'Loại bỏ hoàn toàn nhu cầu viết code', 'Ngăn không cho nhiều người cùng sửa dự án'],
                    'ans' => 1,
                    'exp' => 'CI/CD giúp phát hiện lỗi sớm qua kiểm thử tự động và phát hành phần mềm nhanh, ổn định.',
                ],
                [
                    'q' => 'Giao thức nào mã hóa dữ liệu truyền tải trên web thông qua chứng chỉ TLS/SSL?',
                    'opts' => ['HTTP', 'FTP', 'HTTPS', 'Telnet'],
                    'ans' => 2,
                    'exp' => 'HTTPS kết hợp HTTP với tầng bảo mật TLS/SSL để mã hóa lưu lượng mạng.',
                ],
            ],
            'oop_algo' => [
                [
                    'q' => 'Cấu trúc dữ liệu Stack (Ngăn xếp) hoạt động theo nguyên tắc nào?',
                    'opts' => ['FIFO (Vào trước ra trước)', 'LIFO (Vào sau ra trước)', 'Truy cập ngẫu nhiên theo hash', 'Sắp xếp giảm dần tự động'],
                    'ans' => 1,
                    'exp' => 'Stack hoạt động theo nguyên tắc Last In, First Out (LIFO).',
                ],
                [
                    'q' => 'Độ phức tạp thời gian trung bình của thuật toán tìm kiếm nhị phân (Binary Search) trên mảng đã sắp xếp kích thước n là bao nhiêu?',
                    'opts' => ['O(n)', 'O(n^2)', 'O(log n)', 'O(1)'],
                    'ans' => 2,
                    'exp' => 'Binary Search chia đôi không gian tìm kiếm ở mỗi bước nên có độ phức tạp O(log n).',
                ],
                [
                    'q' => 'Bốn tính chất cơ bản của lập trình hướng đối tượng (OOP) bao gồm:',
                    'opts' => ['Đóng gói, Kế thừa, Đa hình, Trừu tượng', 'Tuần tự, Rẽ nhánh, Lặp, Đệ quy', 'Select, Insert, Update, Delete', 'HTML, CSS, JS, SQL'],
                    'ans' => 0,
                    'exp' => 'Encapsulation, Inheritance, Polymorphism và Abstraction là 4 trụ cột của OOP.',
                ],
                [
                    'q' => 'Cấu trúc dữ liệu Queue (Hàng đợi) phù hợp nhất cho thuật toán duyệt đồ thị nào?',
                    'opts' => ['DFS (Tìm kiếm theo chiều sâu)', 'BFS (Tìm kiếm theo chiều rộng)', 'Quick Sort', 'Binary Tree Postorder'],
                    'ans' => 1,
                    'exp' => 'BFS dùng Queue để duyệt các đỉnh theo từng lớp khoảng cách từ đỉnh gốc.',
                ],
                [
                    'q' => 'Khi sử dụng kỹ thuật Quy hoạch động (Dynamic Programming), ta cần tối ưu yếu tố nào?',
                    'opts' => ['Chạy lại hàm đệ quy không lưu kết quả', 'Lưu lời giải các bài toán con gối nhau để tái sử dụng', 'Sắp xếp mảng bằng Bubble Sort trước', 'Sử dụng nhiều biến toàn cục ngẫu nhiên'],
                    'ans' => 1,
                    'exp' => 'DP ghi nhớ kết quả bài toán con (Memoization / Tabulation) để tránh tính lại nhiều lần.',
                ],
            ],
            'design' => [
                [
                    'q' => 'Trong thiết kế UI/UX bằng Figma, tính năng Auto Layout giúp ích điều gì?',
                    'opts' => ['Xuất video 4K tự động', 'Khung thiết kế tự động co giãn, căn lề đều khi nội dung thay đổi', 'Biên dịch sang mã C++', 'Tạo mật khẩu ngẫu nhiên'],
                    'ans' => 1,
                    'exp' => 'Auto Layout cho phép tạo bố cục responsive linh hoạt tương tự Flexbox.',
                ],
                [
                    'q' => 'Khái niệm UX (User Experience) tập trung vào điều gì?',
                    'opts' => ['Chỉ màu sắc nút bấm', 'Tổng thể trải nghiệm, sự thuận tiện và cảm xúc người dùng khi sử dụng sản phẩm', 'Tốc độ xung nhịp CPU', 'Dung lượng ổ cứng máy chủ'],
                    'ans' => 1,
                    'exp' => 'UX nghiên cứu luồng thao tác, tính dễ dùng và giá trị mang lại cho người dùng.',
                ],
                [
                    'q' => 'Tỷ lệ tương phản màu (Contrast Ratio) giữa chữ và nền giúp cải thiện điều gì?',
                    'opts' => ['Khả năng đọc và tiếp cận (Accessibility) cho mọi người dùng', 'Tăng kích thước tệp CSS', 'Làm mờ hình ảnh minh họa', 'Thay đổi tên miền website'],
                    'ans' => 0,
                    'exp' => 'Độ tương phản đủ cao giúp văn bản rõ nét, dễ đọc trên nhiều màn hình.',
                ],
                [
                    'q' => 'Wireframe trong quy trình thiết kế giao diện thường là bản phác thảo như thế nào?',
                    'opts' => ['Bản hoàn thiện có hiệu ứng chuyển động 3D', 'Bản khung xương đơn giản tập trung vào cấu trúc và bố cục chức năng', 'Tệp cơ sở dữ liệu SQL', 'Mã nguồn triển khai sản phẩm cuối'],
                    'ans' => 1,
                    'exp' => 'Wireframe định hình bố cục các khối thông tin trước khi lên màu sắc chi tiết.',
                ],
                [
                    'q' => 'Trong Photoshop hoặc thiết kế 2D, Layer (lớp) dùng để làm gì?',
                    'opts' => ['Gộp cứng mọi pixel không thể sửa lại', 'Tách biệt các thành phần ảnh/chữ để chỉnh sửa độc lập không ảnh hưởng nhau', 'Khóa màn hình máy tính', 'Xóa bộ nhớ RAM'],
                    'ans' => 1,
                    'exp' => 'Layer cho phép chỉnh sửa không phá hủy từng đối tượng riêng biệt.',
                ],
            ],
            'general' => [
                [
                    'q' => 'Cách hiệu quả nhất để củng cố kiến thức sau khi hoàn thành một bài giảng video là gì?',
                    'opts' => ['Chỉ xem lướt qua tiêu đề', 'Thực hành lại ví dụ, ghi chú ý chính và làm bài tập kiểm tra', 'Bỏ qua hoàn toàn các lỗi phát sinh', 'Không kiểm tra lại mã nguồn đã viết'],
                    'ans' => 1,
                    'exp' => 'Thực hành chủ động và kiểm tra lại giúp ghi nhớ sâu kiến thức.',
                ],
                [
                    'q' => 'Khi gặp thông báo lỗi (Error/Exception) trong quá trình thực hành, bước đầu tiên nên làm gì?',
                    'opts' => ['Tắt máy tính ngay lập tức', 'Đọc kỹ thông báo lỗi, xác định dòng phát sinh và kiểm tra đầu vào', 'Xóa toàn bộ thư mục dự án', 'Đổi tên tệp ngẫu nhiên'],
                    'ans' => 1,
                    'exp' => 'Đọc stack trace và thông báo lỗi giúp khoanh vùng đúng nguyên nhân.',
                ],
                [
                    'q' => 'Việc chia nhỏ một bài toán lớn thành nhiều bước nhỏ hơn mang lại lợi ích gì?',
                    'opts' => ['Làm chương trình chậm hơn', 'Dễ kiểm soát logic, dễ kiểm thử và dễ bảo trì', 'Tăng độ phức tạp không cần thiết', 'Không thể tái sử dụng code'],
                    'ans' => 1,
                    'exp' => 'Phân rã vấn đề (Decomposition) giúp giải quyết bài toán phức tạp một cách hệ thống.',
                ],
                [
                    'q' => 'Lợi ích của việc đặt tên biến và hàm rõ ràng, có ý nghĩa là gì?',
                    'opts' => ['Mã nguồn dễ đọc, dễ hiểu đối với bản thân và đồng đội', 'Bắt buộc trình biên dịch chạy nhanh hơn 100 lần', 'Giảm số lượng bài giảng trong khóa học', 'Che giấu hoàn toàn logic chương trình'],
                    'ans' => 0,
                    'exp' => 'Clean Code với tên gọi tường minh giúp giảm thiểu hiểu nhầm và bug khi bảo trì.',
                ],
                [
                    'q' => 'Phương pháp học tập nào giúp tiếp thu kỹ năng mới bền vững nhất?',
                    'opts' => ['Học dồn một lần rồi bỏ bẵng', 'Luyện tập đều đặn hàng ngày kết hợp dự án thực tế', 'Chỉ học thuộc lòng lý thuyết không thực hành', 'Không bao giờ xem lại tài liệu tham khảo'],
                    'ans' => 1,
                    'exp' => 'Thực hành liên tục gắn với dự án thực tế giúp chuyển kiến thức thành kỹ năng thực chiến.',
                ],
            ],
        ];
    }
}
