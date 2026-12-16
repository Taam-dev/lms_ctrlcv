<?php

namespace App\Services\Ai;

use App\Models\Challenge;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Document;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiQueryToolbox
{
    public function __construct(
        protected ?LmsContextService $contextService = null
    ) {
        $this->contextService = $contextService ?? app(LmsContextService::class);
    }

    /**
     * Danh sách định nghĩa Tool chuẩn OpenAI Function Calling cấp cho AI Provider.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getToolDefinitions(?User $user): array
    {
        $tools = [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'query_courses',
                    'description' => 'Tra cứu, lọc và xếp hạng các khóa học đã duyệt theo đánh giá, điểm rating, học viên, bài giảng, học phí, tên giảng viên hoặc từ khóa.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'sort_by' => [
                                'type' => 'string',
                                'enum' => ['most_reviews', 'highest_rating', 'most_enrolled', 'most_lessons', 'newest', 'cheapest', 'most_expensive'],
                                'description' => 'Tiêu chí sắp xếp khóa học.',
                            ],
                            'teacher_name' => [
                                'type' => 'string',
                                'description' => 'Lọc theo tên giảng viên (nếu có).',
                            ],
                            'keyword' => [
                                'type' => 'string',
                                'description' => 'Từ khóa tìm trong tiêu đề hoặc mô tả khóa học.',
                            ],
                            'is_free' => [
                                'type' => 'boolean',
                                'description' => 'True nếu chỉ lấy khóa miễn phí, false nếu chỉ lấy khóa có phí.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Số lượng kết quả cần lấy (1-15, mặc định 5).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'query_teachers',
                    'description' => 'Thống kê, xếp hạng hoặc tra cứu giảng viên theo số khóa học, số đánh giá, số đánh giá tốt (4-5 sao), điểm trung bình, số học viên hoặc lượt tải tài liệu.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'sort_by' => [
                                'type' => 'string',
                                'enum' => ['most_courses', 'most_reviews', 'most_good_reviews', 'highest_rating', 'most_students', 'most_document_downloads'],
                                'description' => 'Tiêu chí xếp hạng giảng viên.',
                            ],
                            'teacher_name' => [
                                'type' => 'string',
                                'description' => 'Tên giảng viên cụ thể cần xem chi tiết thống kê (tùy chọn).',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Số lượng giảng viên cần lấy (1-15, mặc định 10).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'query_documents',
                    'description' => 'Tra cứu và xếp hạng tài liệu trong Kho Tài Liệu theo lượt tải, lượt xem, số file, tác giả/giảng viên, chuyên mục hoặc từ khóa.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'sort_by' => [
                                'type' => 'string',
                                'enum' => ['most_downloaded', 'most_viewed', 'newest', 'most_files'],
                                'description' => 'Tiêu chí sắp xếp tài liệu.',
                            ],
                            'author_name' => [
                                'type' => 'string',
                                'description' => 'Tên giảng viên / người đăng tài liệu (nếu có).',
                            ],
                            'category' => [
                                'type' => 'string',
                                'description' => 'Chuyên mục tài liệu (nếu có).',
                            ],
                            'keyword' => [
                                'type' => 'string',
                                'description' => 'Từ khóa tìm kiếm tài liệu.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Số lượng tài liệu trả về (1-15, mặc định 5).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'query_quizzes',
                    'description' => 'Tra cứu và thống kê các bài kiểm tra trắc nghiệm đã duyệt theo lượt làm bài hoặc theo khóa học.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'sort_by' => [
                                'type' => 'string',
                                'enum' => ['most_attempted', 'newest'],
                                'description' => 'Tiêu chí sắp xếp bài kiểm tra.',
                            ],
                            'course_keyword' => [
                                'type' => 'string',
                                'description' => 'Từ khóa tên khóa học hoặc tiêu đề quiz.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Số lượng kết quả (1-15, mặc định 5).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'query_challenges',
                    'description' => 'Tra cứu metadata công khai của các bài Code Challenge (tên, độ khó, ngôn ngữ, chuyên mục, lượt pass, link). Không trả đề bài hay lời giải.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'sort_by' => [
                                'type' => 'string',
                                'enum' => ['most_passed', 'newest'],
                                'description' => 'Tiêu chí sắp xếp Challenge.',
                            ],
                            'difficulty' => [
                                'type' => 'string',
                                'enum' => ['easy', 'medium', 'hard'],
                                'description' => 'Lọc theo độ khó.',
                            ],
                            'language' => [
                                'type' => 'string',
                                'description' => 'Lọc theo ngôn ngữ lập trình.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Số lượng bài trả về (1-15, mặc định 5).',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        if ($user && $user->isAdmin()) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'query_users_admin',
                    'description' => 'Chỉ dành cho Admin: thống kê số lượng người dùng theo vai trò, liệt kê hoặc tìm kiếm tài khoản (tên, email, vai trò, số dư ví). Tuyệt đối không có mật khẩu.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => [
                                'type' => 'string',
                                'enum' => ['stats', 'search', 'list_by_role'],
                                'description' => 'Kiểu tra cứu: stats (thống kê tổng), search (tìm theo tên/email/ID), list_by_role (lọc theo vai trò).',
                            ],
                            'role' => [
                                'type' => 'string',
                                'enum' => ['student', 'teacher', 'admin'],
                                'description' => 'Vai trò cần lọc khi action là list_by_role.',
                            ],
                            'search' => [
                                'type' => 'string',
                                'description' => 'Tên, email hoặc ID tài khoản cần tìm.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Số lượng kết quả (1-15, mặc định 10).',
                            ],
                        ],
                    ],
                ],
            ];
        }

        return $tools;
    }

    /**
     * Thực thi an toàn một tool được AI yêu cầu.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function execute(string $toolName, array $arguments, ?User $user): array
    {
        return match ($toolName) {
            'query_courses' => $this->queryCourses($arguments, $user),
            'query_teachers' => $this->queryTeachers($arguments),
            'query_documents' => $this->queryDocuments($arguments),
            'query_quizzes' => $this->queryQuizzes($arguments),
            'query_challenges' => $this->queryChallenges($arguments),
            'query_users_admin' => $this->queryUsersAdmin($arguments, $user),
            default => ['error' => 'Tool không được hỗ trợ.'],
        };
    }

    /**
     * Lọc và xếp hạng khóa học đã duyệt từ database.
     *
     * @param  array<string, mixed>  $args
     * @return array{total_matched: int, courses: array<int, array<string, mixed>>}
     */
    public function queryCourses(array $args, ?User $user = null): array
    {
        $limit = $this->clampLimit($args['limit'] ?? 5, 5);
        $sortBy = (string) ($args['sort_by'] ?? 'most_enrolled');
        $teacherName = trim((string) ($args['teacher_name'] ?? ''));
        $keyword = trim((string) ($args['keyword'] ?? ''));
        $isFree = array_key_exists('is_free', $args) && $args['is_free'] !== null
            ? filter_var($args['is_free'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        $query = Course::where('status', 'approved')
            ->with(['teacher:id,name'])
            ->withCount(['lessons', 'reviews', 'enrollments'])
            ->withAvg('reviews', 'rating');

        if ($isFree === true) {
            $query->where('price', '<=', 0);
        } elseif ($isFree === false) {
            $query->where('price', '>', 0);
        }

        if ($teacherName !== '') {
            $teacherAscii = Str::ascii(mb_strtolower($teacherName, 'UTF-8'));
            $query->whereHas('teacher', function ($q) use ($teacherName, $teacherAscii): void {
                $q->where('name', 'like', '%'.$teacherName.'%')
                    ->orWhere('name', 'like', '%'.$teacherAscii.'%');
            });
        }

        if ($keyword !== '') {
            $kwAscii = Str::ascii(mb_strtolower($keyword, 'UTF-8'));
            $query->where(function ($q) use ($keyword, $kwAscii): void {
                $q->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('description', 'like', '%'.$keyword.'%')
                    ->orWhere('title', 'like', '%'.$kwAscii.'%')
                    ->orWhereHas('teacher', function ($t) use ($keyword, $kwAscii): void {
                        $t->where('name', 'like', '%'.$keyword.'%')
                            ->orWhere('name', 'like', '%'.$kwAscii.'%');
                    });
            });
        }

        $courses = $query->get();

        $enrolledIds = $user
            ? $user->enrollments()->pluck('course_id')->flip()->toArray()
            : [];

        $mapped = $courses->map(fn (Course $c): array => [
            'id' => $c->id,
            'title' => $c->title,
            'url' => $c->url,
            'teacher' => $c->teacher?->name ?? 'Ban Đào Tạo',
            'price' => $c->formatted_price,
            'price_number' => (int) $c->price,
            'is_free' => (bool) $c->is_free,
            'average_rating' => round((float) ($c->reviews_avg_rating ?? 0), 1),
            'reviews_count' => (int) ($c->reviews_count ?? 0),
            'enrollments_count' => (int) ($c->enrollments_count ?? 0),
            'lessons_count' => (int) ($c->lessons_count ?? 0),
            'is_enrolled' => isset($enrolledIds[$c->id]),
        ])->values()->all();

        match ($sortBy) {
            'most_reviews' => usort($mapped, fn (array $a, array $b): int => $b['reviews_count'] <=> $a['reviews_count']
                ?: $b['average_rating'] <=> $a['average_rating']
                ?: $b['enrollments_count'] <=> $a['enrollments_count']),
            'highest_rating' => usort($mapped, function (array $a, array $b): int {
                $aHasReview = $a['reviews_count'] > 0 ? 1 : 0;
                $bHasReview = $b['reviews_count'] > 0 ? 1 : 0;

                return $bHasReview <=> $aHasReview
                    ?: $b['average_rating'] <=> $a['average_rating']
                    ?: $b['reviews_count'] <=> $a['reviews_count']
                    ?: $b['enrollments_count'] <=> $a['enrollments_count'];
            }),
            'most_lessons' => usort($mapped, fn (array $a, array $b): int => $b['lessons_count'] <=> $a['lessons_count']
                ?: $b['enrollments_count'] <=> $a['enrollments_count']),
            'newest' => usort($mapped, fn (array $a, array $b): int => $b['id'] <=> $a['id']),
            'cheapest' => usort($mapped, fn (array $a, array $b): int => $a['price_number'] <=> $b['price_number']
                ?: $b['average_rating'] <=> $a['average_rating']),
            'most_expensive' => usort($mapped, fn (array $a, array $b): int => $b['price_number'] <=> $a['price_number']),
            default => usort($mapped, fn (array $a, array $b): int => $b['enrollments_count'] <=> $a['enrollments_count']
                ?: $b['reviews_count'] <=> $a['reviews_count']
                ?: $b['average_rating'] <=> $a['average_rating']),
        };

        return [
            'total_matched' => count($mapped),
            'courses' => array_slice($mapped, 0, $limit),
        ];
    }

    /**
     * Thống kê và xếp hạng giảng viên theo khóa học, đánh giá, đánh giá tốt (4-5 sao), học viên hoặc lượt tải tài liệu.
     *
     * @param  array<string, mixed>  $args
     * @return array{total_teachers: int, teachers: array<int, array<string, mixed>>}
     */
    public function queryTeachers(array $args): array
    {
        $limit = $this->clampLimit($args['limit'] ?? 10, 10);
        $sortBy = (string) ($args['sort_by'] ?? 'most_courses');
        $teacherFilter = trim((string) ($args['teacher_name'] ?? ''));
        $teacherFilterAscii = Str::ascii(mb_strtolower($teacherFilter, 'UTF-8'));

        $reviewAggregates = CourseReview::query()
            ->selectRaw('course_id, COUNT(*) as total_reviews, SUM(rating) as rating_sum, SUM(CASE WHEN rating >= 4 THEN 1 ELSE 0 END) as good_reviews_count, SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star_count')
            ->groupBy('course_id')
            ->get()
            ->keyBy('course_id');

        $courses = Course::where('status', 'approved')
            ->with(['teacher:id,name'])
            ->withCount(['enrollments', 'lessons'])
            ->get();

        $documents = Document::with(['user:id,name'])
            ->withCount('files')
            ->get();

        $stats = [];

        $initTeacher = static function (int $userId, string $name) use (&$stats): void {
            if (! isset($stats[$userId])) {
                $stats[$userId] = [
                    'name' => $name,
                    'courses_count' => 0,
                    'total_students' => 0,
                    'total_reviews' => 0,
                    'good_reviews_count' => 0,
                    'five_star_reviews_count' => 0,
                    'rating_sum' => 0.0,
                    'average_rating' => 0.0,
                    'top_reviewed_course' => null,
                    'top_enrolled_course' => null,
                    'documents_count' => 0,
                    'document_downloads' => 0,
                    'document_views' => 0,
                    'top_document' => null,
                ];
            }
        };

        foreach ($courses as $course) {
            if (! $course->teacher) {
                continue;
            }

            $tid = (int) $course->teacher->id;
            $initTeacher($tid, $course->teacher->name);

            $revAgg = $reviewAggregates->get($course->id);
            $revCount = (int) ($revAgg->total_reviews ?? 0);
            $goodCount = (int) ($revAgg->good_reviews_count ?? 0);
            $fiveStarCount = (int) ($revAgg->five_star_count ?? 0);
            $ratingSum = (float) ($revAgg->rating_sum ?? 0);
            $courseAvg = $revCount > 0 ? round($ratingSum / $revCount, 1) : 0.0;
            $enrollCount = (int) ($course->enrollments_count ?? 0);

            $stats[$tid]['courses_count']++;
            $stats[$tid]['total_students'] += $enrollCount;
            $stats[$tid]['total_reviews'] += $revCount;
            $stats[$tid]['good_reviews_count'] += $goodCount;
            $stats[$tid]['five_star_reviews_count'] += $fiveStarCount;
            $stats[$tid]['rating_sum'] += $ratingSum;

            $coursePayload = [
                'title' => $course->title,
                'url' => $course->url,
                'reviews_count' => $revCount,
                'average_rating' => $courseAvg,
                'enrollments_count' => $enrollCount,
                'price' => $course->formatted_price,
            ];

            if ($stats[$tid]['top_reviewed_course'] === null
                || $revCount > $stats[$tid]['top_reviewed_course']['reviews_count']
                || ($revCount === $stats[$tid]['top_reviewed_course']['reviews_count'] && $courseAvg > $stats[$tid]['top_reviewed_course']['average_rating'])) {
                $stats[$tid]['top_reviewed_course'] = $coursePayload;
            }

            if ($stats[$tid]['top_enrolled_course'] === null
                || $enrollCount > $stats[$tid]['top_enrolled_course']['enrollments_count']) {
                $stats[$tid]['top_enrolled_course'] = $coursePayload;
            }
        }

        foreach ($documents as $doc) {
            if (! $doc->user) {
                continue;
            }

            $uid = (int) $doc->user->id;
            $initTeacher($uid, $doc->user->name);

            $downloads = (int) $doc->download_count;
            $views = (int) $doc->view_count;
            $stats[$uid]['documents_count']++;
            $stats[$uid]['document_downloads'] += $downloads;
            $stats[$uid]['document_views'] += $views;

            $docPayload = [
                'title' => $doc->title,
                'url' => route('documents.show', $doc->slug ?: $doc->id),
                'category' => $doc->category ?? 'Tài liệu chung',
                'downloads' => $downloads,
                'views' => $views,
            ];

            if ($stats[$uid]['top_document'] === null || $downloads > $stats[$uid]['top_document']['downloads']) {
                $stats[$uid]['top_document'] = $docPayload;
            }
        }

        $list = [];
        foreach ($stats as $entry) {
            $entry['average_rating'] = $entry['total_reviews'] > 0
                ? round($entry['rating_sum'] / $entry['total_reviews'], 2)
                : 0.0;
            unset($entry['rating_sum']);

            if ($teacherFilter !== '') {
                $nameAscii = Str::ascii(mb_strtolower($entry['name'], 'UTF-8'));
                if (! str_contains($nameAscii, $teacherFilterAscii) && stripos($entry['name'], $teacherFilter) === false) {
                    continue;
                }
            }

            if ($sortBy === 'most_document_downloads' && $entry['documents_count'] === 0) {
                continue;
            }

            if (in_array($sortBy, ['most_courses', 'most_reviews', 'most_good_reviews', 'highest_rating', 'most_students'], true)
                && $entry['courses_count'] === 0
                && $teacherFilter === '') {
                continue;
            }

            $list[] = $entry;
        }

        match ($sortBy) {
            'most_reviews' => usort($list, fn (array $a, array $b): int => $b['total_reviews'] <=> $a['total_reviews']
                ?: $b['good_reviews_count'] <=> $a['good_reviews_count']
                ?: $b['average_rating'] <=> $a['average_rating']),
            'most_good_reviews' => usort($list, fn (array $a, array $b): int => $b['good_reviews_count'] <=> $a['good_reviews_count']
                ?: $b['five_star_reviews_count'] <=> $a['five_star_reviews_count']
                ?: $b['average_rating'] <=> $a['average_rating']),
            'highest_rating' => usort($list, function (array $a, array $b): int {
                $aRated = $a['total_reviews'] > 0 ? 1 : 0;
                $bRated = $b['total_reviews'] > 0 ? 1 : 0;

                return $bRated <=> $aRated
                    ?: $b['average_rating'] <=> $a['average_rating']
                    ?: $b['good_reviews_count'] <=> $a['good_reviews_count']
                    ?: $b['total_reviews'] <=> $a['total_reviews'];
            }),
            'most_students' => usort($list, fn (array $a, array $b): int => $b['total_students'] <=> $a['total_students']
                ?: $b['courses_count'] <=> $a['courses_count']),
            'most_document_downloads' => usort($list, fn (array $a, array $b): int => $b['document_downloads'] <=> $a['document_downloads']
                ?: $b['documents_count'] <=> $a['documents_count']
                ?: $b['document_views'] <=> $a['document_views']),
            default => usort($list, fn (array $a, array $b): int => $b['courses_count'] <=> $a['courses_count']
                ?: $b['total_students'] <=> $a['total_students']
                ?: $b['total_reviews'] <=> $a['total_reviews']),
        };

        return [
            'total_teachers' => count($list),
            'teachers' => array_slice($list, 0, $limit),
        ];
    }

    /**
     * Tra cứu và xếp hạng tài liệu trong Kho Tài Liệu.
     *
     * @param  array<string, mixed>  $args
     * @return array{total_matched: int, documents: array<int, array<string, mixed>>}
     */
    public function queryDocuments(array $args): array
    {
        $limit = $this->clampLimit($args['limit'] ?? 5, 5);
        $sortBy = (string) ($args['sort_by'] ?? 'most_downloaded');
        $authorName = trim((string) ($args['author_name'] ?? ''));
        $category = trim((string) ($args['category'] ?? ''));
        $keyword = trim((string) ($args['keyword'] ?? ''));

        $query = Document::with(['user:id,name'])->withCount('files');

        if ($authorName !== '') {
            $authorAscii = Str::ascii(mb_strtolower($authorName, 'UTF-8'));
            $query->whereHas('user', function ($q) use ($authorName, $authorAscii): void {
                $q->where('name', 'like', '%'.$authorName.'%')
                    ->orWhere('name', 'like', '%'.$authorAscii.'%');
            });
        }

        if ($category !== '') {
            $query->where('category', 'like', '%'.$category.'%');
        }

        if ($keyword !== '') {
            $kwAscii = Str::ascii(mb_strtolower($keyword, 'UTF-8'));
            $query->where(function ($q) use ($keyword, $kwAscii): void {
                $q->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('description', 'like', '%'.$keyword.'%')
                    ->orWhere('title', 'like', '%'.$kwAscii.'%')
                    ->orWhereHas('teacher', function ($t) use ($keyword, $kwAscii): void {
                        $t->where('name', 'like', '%'.$keyword.'%')
                            ->orWhere('name', 'like', '%'.$kwAscii.'%');
                    });
            });
        }

        match ($sortBy) {
            'most_viewed' => $query->orderByDesc('view_count')->orderByDesc('download_count'),
            'newest' => $query->orderByDesc('id'),
            'most_files' => $query->orderByDesc('files_count')->orderByDesc('download_count'),
            default => $query->orderByDesc('download_count')->orderByDesc('view_count'),
        };

        $docs = $query->get();

        $mapped = $docs->take($limit)->map(fn (Document $d): array => [
            'id' => $d->id,
            'title' => $d->title,
            'url' => route('documents.show', $d->slug ?: $d->id),
            'category' => $d->category ?? 'Tài liệu chung',
            'author' => $d->user?->name ?? 'Giảng viên',
            'downloads' => (int) $d->download_count,
            'views' => (int) $d->view_count,
            'files_count' => (int) ($d->files_count ?? 0),
        ])->values()->all();

        return [
            'total_matched' => $docs->count(),
            'documents' => $mapped,
        ];
    }

    /**
     * Tra cứu và thống kê bài kiểm tra trắc nghiệm đã duyệt.
     *
     * @param  array<string, mixed>  $args
     * @return array{total_matched: int, quizzes: array<int, array<string, mixed>>}
     */
    public function queryQuizzes(array $args): array
    {
        $limit = $this->clampLimit($args['limit'] ?? 5, 5);
        $sortBy = (string) ($args['sort_by'] ?? 'most_attempted');
        $courseKeyword = trim((string) ($args['course_keyword'] ?? ''));

        $query = Quiz::where('status', 'approved')
            ->with(['course:id,title,slug', 'teacher:id,name'])
            ->withCount(['attempts', 'questions']);

        if ($courseKeyword !== '') {
            $query->where(function ($q) use ($courseKeyword): void {
                $q->where('title', 'like', '%'.$courseKeyword.'%')
                    ->orWhereHas('course', fn ($cq) => $cq->where('title', 'like', '%'.$courseKeyword.'%'));
            });
        }

        if ($sortBy === 'newest') {
            $query->orderByDesc('id');
        } else {
            $query->orderByDesc('attempts_count')->orderByDesc('id');
        }

        $quizzes = $query->get();

        $mapped = $quizzes->take($limit)->map(fn (Quiz $q): array => [
            'id' => $q->id,
            'title' => $q->title,
            'course_title' => $q->course?->title,
            'teacher' => $q->teacher?->name ?? 'Giảng viên',
            'duration_minutes' => (int) $q->duration_minutes,
            'questions_count' => (int) ($q->questions_count ?? 0),
            'attempts_count' => (int) ($q->attempts_count ?? 0),
            'url' => route('student.quizzes.index'),
        ])->values()->all();

        return [
            'total_matched' => $quizzes->count(),
            'quizzes' => $mapped,
        ];
    }

    /**
     * Tra cứu metadata công khai của bài Code Challenge (không bao giờ trả đề bài, code mẫu hay test case).
     *
     * @param  array<string, mixed>  $args
     * @return array{total_matched: int, challenges: array<int, array<string, mixed>>}
     */
    public function queryChallenges(array $args): array
    {
        $limit = $this->clampLimit($args['limit'] ?? 5, 5);
        $sortBy = (string) ($args['sort_by'] ?? 'most_passed');
        $difficulty = trim((string) ($args['difficulty'] ?? ''));
        $language = trim((string) ($args['language'] ?? ''));

        $query = Challenge::where('is_active', true)
            ->withCount([
                'submissions as passed_submissions_count' => fn ($q) => $q
                    ->where('is_passed', true)
                    ->select(DB::raw('count(distinct user_id)')),
            ]);

        if (in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $query->where('difficulty', $difficulty);
        }

        if ($language !== '') {
            $query->where('language', strtolower($language));
        }

        if ($sortBy === 'newest') {
            $query->orderByDesc('id');
        } else {
            $query->orderByDesc('passed_submissions_count')->orderBy('id');
        }

        $challenges = $query->get(['id', 'title', 'slug', 'difficulty', 'category', 'language']);

        $mapped = $challenges->take($limit)->map(fn (Challenge $c): array => [
            'title' => $c->title,
            'difficulty' => $c->difficulty_label,
            'language' => $c->language_name,
            'category' => $c->category,
            'passed_count' => (int) ($c->passed_submissions_count ?? 0),
            'url' => route('challenges.show', $c->slug),
        ])->values()->all();

        return [
            'total_matched' => $challenges->count(),
            'challenges' => $mapped,
        ];
    }

    /**
     * Tra cứu người dùng an toàn chỉ dành cho Quản trị viên (Admin). Tuyệt đối không trả mật khẩu / token.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function queryUsersAdmin(array $args, ?User $user): array
    {
        if (! $user || ! $user->isAdmin()) {
            return ['error' => 'Không có quyền truy cập dữ liệu người dùng.'];
        }

        $action = (string) ($args['action'] ?? 'stats');
        $role = trim((string) ($args['role'] ?? ''));
        $search = trim((string) ($args['search'] ?? ''));
        $limit = $this->clampLimit($args['limit'] ?? 10, 10);

        if ($action === 'search' && $search !== '') {
            $result = $this->contextService?->getAdminUsersContext($search) ?? [];
            if (! ($result['can_answer_directly'] ?? true)) {
                $result['guidance'] = 'Không truy xuất trực tiếp được điều kiện này; hãy hướng dẫn Admin vào trang Admin phần Người dùng để tìm kiếm theo link admin_users_url.';
            }

            return $result;
        }

        if ($action === 'list_by_role' && in_array($role, ['student', 'teacher', 'admin'], true)) {
            $users = User::query()
                ->select(['id', 'name', 'email', 'role', 'balance', 'google_id', 'email_verified_at', 'created_at'])
                ->withCount(['enrollments', 'courses'])
                ->where('role', $role)
                ->latest('id')
                ->take($limit)
                ->get()
                ->map(fn (User $u): array => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role_label' => $u->role_label,
                    'balance' => $u->formatted_balance,
                    'enrollments_count' => (int) $u->enrollments_count,
                    'teaching_courses_count' => (int) $u->courses_count,
                    'created_at' => $u->created_at?->format('d/m/Y H:i'),
                ])
                ->values()
                ->all();

            return [
                'role' => $role,
                'count' => User::where('role', $role)->count(),
                'users' => $users,
            ];
        }

        $result = $this->contextService?->getAdminUsersContext($search) ?? [];
        if (! ($result['can_answer_directly'] ?? true)) {
            $result['guidance'] = 'Không truy xuất trực tiếp được điều kiện này; hãy hướng dẫn Admin vào trang Admin phần Người dùng để tìm kiếm theo link admin_users_url.';
        }

        return $result;
    }

    /**
     * Giới hạn số lượng bản ghi an toàn cho câu trả lời AI.
     */
    protected function clampLimit(mixed $rawLimit, int $default = 5): int
    {
        $limit = is_numeric($rawLimit) ? (int) $rawLimit : $default;

        return max(1, min($limit, 15));
    }
}
