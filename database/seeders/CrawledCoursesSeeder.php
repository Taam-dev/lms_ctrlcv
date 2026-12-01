<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\MinigameQuiz;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CrawledCoursesSeeder extends Seeder
{
    private const DEFAULT_CRAWLED_PASSWORD = '12345678910tam';

    /**
     * Replace existing courses and lessons with cover-verified courses and mined users from caodata/.
     */
    public function run(): void
    {
        $this->seedFromDirectory(base_path('caodata'));
    }

    /**
     * Seed cover-verified courses and mined users from a custom caodata directory.
     */
    public function seedFromDirectory(string $caodataDir): void
    {
        $caodataDir = rtrim($caodataDir, '/\\');
        $jsonPath = $caodataDir.'/courses.json';
        if (! File::exists($jsonPath)) {
            $this->command?->warn('Khong tim thay file caodata/courses.json');

            return;
        }

        $payload = json_decode((string) File::get($jsonPath), true);
        $coursesData = $payload['courses'] ?? [];
        if (empty($coursesData)) {
            $this->command?->warn('Danh sach khoa hoc trong caodata/courses.json dang trong.');

            return;
        }

        $hashedPassword = Hash::make(self::DEFAULT_CRAWLED_PASSWORD);

        // Clean existing crawled thumbnails and avatars in storage
        foreach (['courses/crawled', 'avatars/crawled'] as $dir) {
            if (Storage::disk('public')->exists($dir)) {
                Storage::disk('public')->deleteDirectory($dir);
            }
        }

        // Seed mined teachers & students from caodata/users.json
        [$teachersByEmail, $teachersByName, $minedStudents] = $this->seedMinedUsers($caodataDir, $hashedPassword);

        // Ensure all crawled/seeded @lms.edu.vn accounts use the unified password
        User::where('email', 'like', '%@lms.edu.vn')->update(['password' => $hashedPassword]);

        $defaultTeacher = $teachersByEmail['kteam@lms.edu.vn']
            ?? $teachersByEmail['howkteam@lms.edu.vn']
            ?? User::updateOrCreate(
                ['email' => 'howkteam@lms.edu.vn'],
                [
                    'name' => 'Đội ngũ HowKteam',
                    'password' => $hashedPassword,
                    'role' => 'teacher',
                ]
            );

        $reviewerStudents = $minedStudents;
        if ($reviewerStudents->isEmpty()) {
            $reviewerStudents = collect(range(1, 5))->map(function (int $i) use ($hashedPassword): User {
                return User::updateOrCreate(
                    ['email' => "student_review_{$i}@lms.edu.vn"],
                    [
                        'name' => "Học viên Nguyễn Văn {$i}",
                        'password' => $hashedPassword,
                        'role' => 'student',
                    ]
                );
            });
        }

        DB::transaction(function () use (
            $coursesData,
            $caodataDir,
            $defaultTeacher,
            &$teachersByEmail,
            &$teachersByName,
            $reviewerStudents,
            $hashedPassword
        ): void {
            // Detach nullable course links before replacing courses
            Quiz::whereNotNull('course_id')->update(['course_id' => null]);
            MinigameQuiz::whereNotNull('course_id')->update(['course_id' => null]);

            LessonCompletion::query()->delete();
            CourseReview::query()->delete();
            Enrollment::query()->delete();
            Lesson::query()->delete();
            Course::query()->delete();

            $sampleComments = [
                'Khóa học miễn phí rất chất lượng, lộ trình bài giảng dễ hiểu!',
                'Nội dung hướng dẫn chi tiết, ví dụ thực hành sát với thực tế.',
                'Rất hữu ích cho người mới bắt đầu tự học lập trình.',
                'Kiến thức hệ thống rõ ràng, trình bày ngắn gọn súc tích.',
                'Tài liệu hay và miễn phí hoàn toàn, cảm ơn giảng viên!',
            ];

            $usedSlugs = [];
            $importedIndex = 0;

            foreach ($coursesData as $cData) {
                $title = preg_replace('/\s+/u', ' ', self::sanitizePlainText((string) ($cData['title'] ?? ''))) ?? '';
                if ($title === '') {
                    continue;
                }

                // Skip any course without a valid cover image
                $thumbnailPath = $this->resolveAndStoreCourseCover($cData, $caodataDir);
                if ($thumbnailPath === null) {
                    continue;
                }

                $teacher = $this->resolveCourseTeacher(
                    $cData,
                    $teachersByEmail,
                    $teachersByName,
                    $defaultTeacher,
                    $hashedPassword
                );

                // Generate unique slug
                $baseSlug = Str::slug($title) ?: 'khoa-hoc';
                $slug = $baseSlug;
                $counter = 1;
                while (isset($usedSlugs[$slug])) {
                    $slug = $baseSlug.'-'.$counter;
                    $counter++;
                }
                $usedSlugs[$slug] = true;

                $course = Course::create([
                    'teacher_id' => $teacher->id,
                    'title' => $title,
                    'slug' => $slug,
                    'description' => self::sanitizePlainText((string) ($cData['description'] ?? '')),
                    'price' => (int) ($cData['price'] ?? 0),
                    'status' => 'approved',
                    'thumbnail' => $thumbnailPath,
                ]);

                $lessons = $cData['lessons'] ?? [];
                $usedLessonSlugs = [];
                foreach ($lessons as $lIdx => $lData) {
                    $lTitle = trim((string) ($lData['title'] ?? 'Bài học '.($lIdx + 1)));
                    $lBaseSlug = Str::slug($lTitle) ?: 'bai-hoc';
                    $lSlug = $lBaseSlug.'-'.($lIdx + 1);
                    while (isset($usedLessonSlugs[$lSlug])) {
                        $lSlug .= '-'.Str::random(3);
                    }
                    $usedLessonSlugs[$lSlug] = true;

                    Lesson::create([
                        'course_id' => $course->id,
                        'title' => $lTitle,
                        'slug' => $lSlug,
                        'content_type' => ($lData['type'] ?? 'text') === 'video' ? 'video' : 'text',
                        'content' => (string) ($lData['content'] ?? ''),
                        'order_number' => $lIdx + 1,
                    ]);
                }

                // Seed realistic enrollments and reviews on top courses for Hero Gallery & ratings
                if ($importedIndex < 24 && $reviewerStudents->isNotEmpty()) {
                    $pickCount = min($reviewerStudents->count(), rand(2, 4));
                    $pickedStudents = $reviewerStudents->random($pickCount);
                    foreach ($pickedStudents as $student) {
                        Enrollment::create([
                            'course_id' => $course->id,
                            'student_id' => $student->id,
                            'price_paid' => 0,
                        ]);

                        CourseReview::create([
                            'course_id' => $course->id,
                            'user_id' => $student->id,
                            'rating' => $importedIndex < 5 ? 5 : fake()->randomElement([4, 5, 5]),
                            'comment' => $sampleComments[($importedIndex + $student->id) % count($sampleComments)],
                        ]);
                    }
                }

                $importedIndex++;
            }
        });
    }

    /**
     * Seed mined teacher and student accounts from caodata/users.json.
     *
     * @return array{0: array<string, User>, 1: array<string, User>, 2: Collection<int, User>}
     */
    private function seedMinedUsers(string $caodataDir, string $hashedPassword): array
    {
        $teachersByEmail = [];
        $teachersByName = [];
        $students = collect();

        $usersPath = $caodataDir.'/users.json';
        if (! File::exists($usersPath)) {
            return [$teachersByEmail, $teachersByName, $students];
        }

        $usersPayload = json_decode((string) File::get($usersPath), true);
        foreach ($usersPayload['users'] ?? [] as $uData) {
            $email = trim((string) ($uData['email'] ?? ''));
            $name = trim((string) ($uData['name'] ?? ''));
            if ($email === '' || $name === '') {
                continue;
            }

            $role = ($uData['role'] ?? 'teacher') === 'student' ? 'student' : 'teacher';
            $avatarPath = null;
            $localAvatar = (string) ($uData['avatar_local'] ?? '');
            if ($localAvatar !== '') {
                $absAvatar = $caodataDir.'/'.$localAvatar;
                if (File::exists($absAvatar) && File::size($absAvatar) > 500) {
                    $destAvatar = 'avatars/crawled/'.basename($localAvatar);
                    Storage::disk('public')->put($destAvatar, File::get($absAvatar));
                    $avatarPath = $destAvatar;
                }
            } elseif (! empty($uData['avatar_remote'])) {
                $avatarPath = (string) $uData['avatar_remote'];
            }

            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $hashedPassword,
                    'role' => $role,
                    'avatar' => $avatarPath,
                ]
            );

            if ($role === 'teacher') {
                $teachersByEmail[strtolower($email)] = $user;
                $teachersByName[mb_strtolower($name)] = $user;
            } else {
                $students->push($user);
            }
        }

        return [$teachersByEmail, $teachersByName, $students];
    }

    /**
     * Validate that a course has a genuine cover image and copy local files to public storage.
     *
     * @param  array<string, mixed>  $courseData
     */
    private function resolveAndStoreCourseCover(array $courseData, string $caodataDir): ?string
    {
        $localRel = trim((string) ($courseData['thumbnail_local'] ?? ''));
        if ($localRel !== '') {
            $absThumb = $caodataDir.'/'.$localRel;
            if (! File::exists($absThumb)) {
                return null;
            }

            $ext = strtolower(pathinfo($absThumb, PATHINFO_EXTENSION));
            if ($ext === 'svg' || $ext === '' || File::size($absThumb) < 5000) {
                return null;
            }

            $imageInfo = @getimagesize($absThumb);
            if (! is_array($imageInfo)) {
                return null;
            }

            $width = (int) ($imageInfo[0] ?? 0);
            $height = (int) ($imageInfo[1] ?? 0);
            if ($width < 250 || $height < 120 || $height < ($width * 0.22)) {
                return null;
            }

            $destRel = 'courses/crawled/'.basename($localRel);
            Storage::disk('public')->put($destRel, File::get($absThumb));

            return $destRel;
        }

        $remote = trim((string) ($courseData['thumbnail_remote'] ?? ''));
        if ($remote !== '' && str_starts_with($remote, 'http') && ! str_ends_with(strtolower($remote), '.svg')) {
            return $remote;
        }

        return null;
    }

    /**
     * Resolve or create the teacher user corresponding to a crawled course.
     *
     * @param  array<string, mixed>  $courseData
     * @param  array<string, User>  $teachersByEmail
     * @param  array<string, User>  $teachersByName
     */
    private function resolveCourseTeacher(
        array $courseData,
        array &$teachersByEmail,
        array &$teachersByName,
        User $defaultTeacher,
        string $hashedPassword
    ): User {
        $teacherEmail = strtolower(trim((string) ($courseData['teacher_email'] ?? '')));
        if ($teacherEmail !== '' && isset($teachersByEmail[$teacherEmail])) {
            return $teachersByEmail[$teacherEmail];
        }

        $teacherName = trim((string) ($courseData['teacher_name'] ?? ''));
        if ($teacherName !== '') {
            $nameKey = mb_strtolower($teacherName);
            if (isset($teachersByName[$nameKey])) {
                return $teachersByName[$nameKey];
            }

            $emailLocal = Str::slug(preg_replace('/^(?:prof\.?|dr\.?|mr\.?|ms\.?)\s+/iu', '', $teacherName) ?? $teacherName, '.');
            $resolvedEmail = $teacherEmail !== '' ? $teacherEmail : (($emailLocal !== '' ? $emailLocal : 'giangvien').'@lms.edu.vn');
            $user = User::updateOrCreate(
                ['email' => $resolvedEmail],
                [
                    'name' => $teacherName,
                    'password' => $hashedPassword,
                    'role' => 'teacher',
                ]
            );
            $teachersByEmail[strtolower($resolvedEmail)] = $user;
            $teachersByName[$nameKey] = $user;

            return $user;
        }

        return $defaultTeacher;
    }

    /**
     * Convert crawled HTML fragments and encoded entities into clean readable plain text.
     */
    public static function sanitizePlainText(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }

        // Decode up to 3 passes in case attributes were double-encoded
        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $text) {
                break;
            }
            $text = $decoded;
        }

        // Preserve paragraph and list formatting before stripping tags
        $text = preg_replace('/<\/\s*(?:p|div|ul|ol|h[1-6]|blockquote|tr)\s*>|<\s*br\s*\/?>/iu', "\n\n", $text) ?? $text;
        $text = preg_replace('/\s*<\s*li\b[^>]*>/iu', "\n- ", $text) ?? $text;
        $text = preg_replace('/<\/\s*li\s*>/iu', '', $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);

        // Clean stray standalone markdown underscores wrapping words (e.g. _Gilbert Strang and_)
        $text = preg_replace('/(?<=^|\s)_([^\s_\n][^_\n]*[^\s_\n])_(?=\s|[.,;:!?\)]|$)/u', '$1', $text) ?? $text;

        $lines = array_map(
            static fn (string $line): string => trim((string) preg_replace('/[ \t]+/u', ' ', $line)),
            explode("\n", str_replace(["\r\n", "\r"], "\n", $text))
        );

        $normalized = implode("\n", $lines);
        $normalized = preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized;
        $normalized = preg_replace("/(\n- [^\n]+)\n{2,}(?=- )/u", "$1\n", $normalized) ?? $normalized;

        return trim($normalized);
    }
}
