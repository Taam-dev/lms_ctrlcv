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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CrawledCoursesSeeder extends Seeder
{
    /**
     * Replace existing courses and lessons with the scraped dataset from caodata/courses.json.
     */
    public function run(): void
    {
        $jsonPath = base_path('caodata/courses.json');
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

        // Prepare instructors mapped by source / teacher_name
        $defaultTeacher = User::firstOrCreate(
            ['email' => 'howkteam@lms.edu.vn'],
            [
                'name' => 'Đội ngũ HowKteam',
                'password' => bcrypt('password'),
                'role' => 'teacher',
                'avatar' => 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=200&fit=crop&q=80',
            ]
        );

        $mitTeacher = User::firstOrCreate(
            ['email' => 'mitocw@lms.edu.vn'],
            [
                'name' => 'MIT OpenCourseWare Faculty',
                'password' => bcrypt('password'),
                'role' => 'teacher',
                'avatar' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=200&fit=crop&q=80',
            ]
        );

        $odinTeacher = User::firstOrCreate(
            ['email' => 'odinproject@lms.edu.vn'],
            [
                'name' => 'The Odin Project Community',
                'password' => bcrypt('password'),
                'role' => 'teacher',
                'avatar' => 'https://images.unsplash.com/photo-1519085360753-af0119f7cbe7?w=200&fit=crop&q=80',
            ]
        );

        $microsoftTeacher = User::firstOrCreate(
            ['email' => 'microsoftedu@lms.edu.vn'],
            [
                'name' => 'Microsoft Cloud & AI Advocates',
                'password' => bcrypt('password'),
                'role' => 'teacher',
                'avatar' => 'https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?w=200&fit=crop&q=80',
            ]
        );

        $extraTeachers = User::where('role', 'teacher')->get()->values();

        $reviewerStudents = collect(range(1, 5))->map(function (int $i): User {
            return User::firstOrCreate(
                ['email' => "student_review_{$i}@lms.edu.vn"],
                [
                    'name' => "Học viên Nguyễn Văn {$i}",
                    'password' => bcrypt('password'),
                    'role' => 'student',
                ]
            );
        });

        // Clean existing crawled thumbnails in storage
        if (Storage::disk('public')->exists('courses/crawled')) {
            Storage::disk('public')->deleteDirectory('courses/crawled');
        }

        DB::transaction(function () use ($coursesData, $defaultTeacher, $mitTeacher, $odinTeacher, $microsoftTeacher, $extraTeachers, $reviewerStudents): void {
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
                'Video hướng dẫn chi tiết, ví dụ thực hành sát với thực tế.',
                'Rất hữu ích cho người mới bắt đầu tự học lập trình.',
                'Kiến thức hệ thống rõ ràng, trình bày ngắn gọn súc tích.',
                'Nội dung hay và miễn phí hoàn toàn, cảm ơn giảng viên!',
            ];

            $usedSlugs = [];

            foreach ($coursesData as $index => $cData) {
                $title = trim((string) ($cData['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                // Resolve teacher account
                $source = (string) ($cData['source'] ?? '');
                if ($source === 'MIT OpenCourseWare') {
                    $teacher = $mitTeacher;
                } elseif ($source === 'The Odin Project') {
                    $teacher = $odinTeacher;
                } elseif ($source === 'Microsoft Open Curricula') {
                    $teacher = $microsoftTeacher;
                } elseif ($index % 5 === 0 || $extraTeachers->isEmpty()) {
                    $teacher = $defaultTeacher;
                } else {
                    $teacher = $extraTeachers->get($index % $extraTeachers->count()) ?? $defaultTeacher;
                }

                // Copy local thumbnail to storage/app/public/courses/crawled/
                $thumbnailPath = $cData['thumbnail_remote'] ?? null;
                $localRel = $cData['thumbnail_local'] ?? null;
                if (! empty($localRel)) {
                    $absThumb = base_path('caodata/'.$localRel);
                    if (File::exists($absThumb)) {
                        $destRel = 'courses/crawled/'.basename($localRel);
                        Storage::disk('public')->put($destRel, File::get($absThumb));
                        $thumbnailPath = $destRel;
                    }
                }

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
                    'description' => (string) ($cData['description'] ?? ''),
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
                if ($index < 18) {
                    $pickedStudents = $reviewerStudents->random(rand(2, 4));
                    foreach ($pickedStudents as $student) {
                        Enrollment::create([
                            'course_id' => $course->id,
                            'student_id' => $student->id,
                            'price_paid' => 0,
                        ]);

                        CourseReview::create([
                            'course_id' => $course->id,
                            'user_id' => $student->id,
                            'rating' => $index < 5 ? 5 : fake()->randomElement([4, 5, 5]),
                            'comment' => $sampleComments[($index + $student->id) % count($sampleComments)],
                        ]);
                    }
                }
            }
        });
    }
}
