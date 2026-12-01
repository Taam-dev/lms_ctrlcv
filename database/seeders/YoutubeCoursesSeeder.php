<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class YoutubeCoursesSeeder extends Seeder
{
    public const string DEFAULT_PASSWORD = '12345678910tam';

    /**
     * Import YouTube tutorial video courses, channel authors, Lesson 1 video links, and top comments.
     */
    public function run(): void
    {
        $this->seedFromFile(base_path('caodata/youtube_courses.json'));
    }

    /**
     * Import YouTube courses from a specified JSON payload path.
     */
    public function seedFromFile(string $jsonPath): void
    {
        if (! File::exists($jsonPath)) {
            $this->command?->warn("Khong tim thay file {$jsonPath}");

            return;
        }

        $payload = json_decode((string) File::get($jsonPath), true);
        $items = $payload['courses'] ?? [];
        if (empty($items)) {
            $this->command?->warn('Danh sach video YouTube dang trong.');

            return;
        }

        $hashedPassword = Hash::make(self::DEFAULT_PASSWORD);
        $now = now()->format('Y-m-d H:i:s');

        // Preload existing state to keep seeding fast and idempotent
        $existingUsersByEmail = User::pluck('id', 'email')
            ->mapWithKeys(fn (int $id, string $email): array => [strtolower($email) => $id])
            ->toArray();

        $usedCourseSlugs = Course::pluck('slug')
            ->flip()
            ->toArray();

        $existingVideoUrls = Lesson::where('content_type', 'video')
            ->pluck('content')
            ->flip()
            ->toArray();

        // Filter out already-seeded videos and malformed items
        $pendingItems = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $videoUrl = trim((string) ($item['video_url'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            $thumbnailUrl = trim((string) ($item['thumbnail_url'] ?? ''));
            $channelName = trim((string) ($item['channel_name'] ?? ''));
            $channelAvatar = trim((string) ($item['channel_avatar'] ?? ''));

            if ($videoUrl === '' || $title === '' || $thumbnailUrl === '' || $channelName === '') {
                continue;
            }
            if (isset($existingVideoUrls[$videoUrl])) {
                continue;
            }
            $existingVideoUrls[$videoUrl] = true;
            $pendingItems[] = $item;
        }

        if (empty($pendingItems)) {
            $this->command?->info('Tat ca khoa hoc YouTube da duoc nap truoc do.');

            return;
        }

        // 1. Collect & bulk insert all missing channel teacher + commenter student accounts
        $newUsersBatch = [];
        foreach ($pendingItems as $item) {
            $teacherEmail = $this->makeChannelEmail((string) ($item['channel_id'] ?? ''), (string) $item['channel_name']);
            if (! isset($existingUsersByEmail[$teacherEmail]) && ! isset($newUsersBatch[$teacherEmail])) {
                $newUsersBatch[$teacherEmail] = [
                    'name' => mb_substr(trim((string) $item['channel_name']), 0, 250),
                    'email' => $teacherEmail,
                    'password' => $hashedPassword,
                    'role' => 'teacher',
                    'avatar' => trim((string) ($item['channel_avatar'] ?? '')) ?: null,
                    'avatar_frame' => 'none',
                    'avatar_frame_color' => '#ec4899',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_slice($item['comments'] ?? [], 0, 10) as $comment) {
                if (! is_array($comment)) {
                    continue;
                }
                $authorName = trim((string) ($comment['author_name'] ?? ''));
                if ($authorName === '') {
                    continue;
                }
                $cmEmail = $this->makeCommenterEmail((string) ($comment['author_channel_id'] ?? ''), $authorName);
                if (! isset($existingUsersByEmail[$cmEmail]) && ! isset($newUsersBatch[$cmEmail])) {
                    $newUsersBatch[$cmEmail] = [
                        'name' => mb_substr($authorName, 0, 250),
                        'email' => $cmEmail,
                        'password' => $hashedPassword,
                        'role' => 'student',
                        'avatar' => trim((string) ($comment['author_avatar'] ?? '')) ?: null,
                        'avatar_frame' => 'none',
                        'avatar_frame_color' => '#ec4899',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if (! empty($newUsersBatch)) {
            foreach (array_chunk(array_values($newUsersBatch), 300) as $userChunk) {
                DB::table('users')->insertOrIgnore($userChunk);
            }

            $existingUsersByEmail = User::pluck('id', 'email')
                ->mapWithKeys(fn (int $id, string $email): array => [strtolower($email) => $id])
                ->toArray();
        }

        // 2. Insert Courses, Lesson 1 (YouTube link), and batch CourseReviews in chunks
        foreach (array_chunk($pendingItems, 100) as $chunk) {
            DB::transaction(function () use ($chunk, $existingUsersByEmail, &$usedCourseSlugs, $now): void {
                $lessonsToInsert = [];
                $reviewsToInsert = [];

                foreach ($chunk as $item) {
                    $title = preg_replace('/\s+/u', ' ', CrawledCoursesSeeder::sanitizePlainText((string) $item['title'])) ?? '';
                    if ($title === '') {
                        continue;
                    }
                    $title = mb_substr($title, 0, 250);

                    $teacherEmail = $this->makeChannelEmail((string) ($item['channel_id'] ?? ''), (string) $item['channel_name']);
                    $teacherId = $existingUsersByEmail[$teacherEmail] ?? null;
                    if ($teacherId === null) {
                        continue;
                    }

                    $baseSlug = Str::slug(mb_substr($title, 0, 120)) ?: 'khoa-hoc-yt';
                    $slug = $baseSlug;
                    $suffix = 1;
                    while (isset($usedCourseSlugs[$slug])) {
                        $slug = $baseSlug.'-'.$suffix++;
                    }
                    $usedCourseSlugs[$slug] = true;

                    $description = CrawledCoursesSeeder::sanitizePlainText((string) ($item['description'] ?? ''));
                    if ($description === '') {
                        $description = 'Khóa học video hướng dẫn từ kênh '.trim((string) $item['channel_name']).'.';
                    }

                    $courseId = DB::table('courses')->insertGetId([
                        'teacher_id' => $teacherId,
                        'title' => $title,
                        'slug' => $slug,
                        'description' => $description,
                        'price' => max(0, (int) ($item['price'] ?? 0)),
                        'status' => 'approved',
                        'thumbnail' => trim((string) $item['thumbnail_url']),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $lessonsToInsert[] = [
                        'course_id' => $courseId,
                        'title' => mb_substr('Bài 1: '.$title, 0, 250),
                        'slug' => 'bai-1',
                        'content_type' => 'video',
                        'content' => trim((string) $item['video_url']),
                        'order_number' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $seenReviewers = [];
                    foreach (array_slice($item['comments'] ?? [], 0, 10) as $idx => $comment) {
                        if (! is_array($comment)) {
                            continue;
                        }
                        $authorName = trim((string) ($comment['author_name'] ?? ''));
                        $commentText = CrawledCoursesSeeder::sanitizePlainText((string) ($comment['text'] ?? ''));
                        if ($authorName === '' || $commentText === '') {
                            continue;
                        }
                        $cmEmail = $this->makeCommenterEmail((string) ($comment['author_channel_id'] ?? ''), $authorName);
                        $reviewerId = $existingUsersByEmail[$cmEmail] ?? null;
                        if ($reviewerId === null || isset($seenReviewers[$reviewerId])) {
                            continue;
                        }
                        $seenReviewers[$reviewerId] = true;

                        $reviewsToInsert[] = [
                            'course_id' => $courseId,
                            'user_id' => $reviewerId,
                            'rating' => ($idx % 4 === 3) ? 4 : 5,
                            'comment' => $commentText,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if (! empty($lessonsToInsert)) {
                    foreach (array_chunk($lessonsToInsert, 200) as $lessonBatch) {
                        DB::table('lessons')->insert($lessonBatch);
                    }
                }

                if (! empty($reviewsToInsert)) {
                    foreach (array_chunk($reviewsToInsert, 300) as $reviewBatch) {
                        DB::table('course_reviews')->insertOrIgnore($reviewBatch);
                    }
                }
            });
        }
    }

    /**
     * Tạo email định danh ổn định cho kênh YouTube đóng vai trò giảng viên.
     */
    private function makeChannelEmail(string $channelId, string $channelName): string
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $channelId));
        if ($clean === '') {
            $clean = substr(md5(mb_strtolower($channelName)), 0, 16);
        }

        return 'ytch_'.substr($clean, 0, 48).'@lms.edu.vn';
    }

    /**
     * Tạo email định danh ổn định cho tài khoản bình luận YouTube.
     */
    private function makeCommenterEmail(string $authorChannelId, string $authorName): string
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $authorChannelId));
        if ($clean === '') {
            $clean = substr(md5(mb_strtolower($authorName)), 0, 16);
        }

        return 'ytcm_'.substr($clean, 0, 48).'@lms.edu.vn';
    }
}
