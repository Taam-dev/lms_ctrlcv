<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Database\Seeders\CrawledCoursesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrawledCoursesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_imports_only_courses_with_valid_covers_and_assigns_mined_users_password(): void
    {
        Storage::fake('public');

        $existingAdmin = User::factory()->create([
            'name' => 'Site Admin',
            'email' => 'admin@custom-site.test',
            'password' => Hash::make('custom-admin-pass'),
            'role' => 'admin',
        ]);

        $tempDir = sys_get_temp_dir().'/crawled-seeder-test-'.uniqid();
        File::ensureDirectoryExists($tempDir.'/thumbnails');
        File::ensureDirectoryExists($tempDir.'/avatars');

        try {
            $sampleCover = File::glob(base_path('caodata/thumbnails/*.jpg'))[0] ?? null;
            $sampleAvatar = File::glob(base_path('caodata/avatars/*.jpg'))[0] ?? null;
            $this->assertNotNull($sampleCover, 'Expected a sample raster cover in caodata/thumbnails.');
            $this->assertNotNull($sampleAvatar, 'Expected a sample avatar in caodata/avatars.');

            File::copy($sampleCover, $tempDir.'/thumbnails/valid-cover.jpg');
            File::put($tempDir.'/thumbnails/badge-icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40"/></svg>');
            File::put($tempDir.'/thumbnails/broken-tiny.jpg', 'not-an-image');
            File::copy($sampleAvatar, $tempDir.'/avatars/teacher-le-chau.jpg');

            File::put($tempDir.'/users.json', json_encode([
                'default_password' => '12345678910tam',
                'users' => [
                    [
                        'name' => 'Lê Châu',
                        'email' => 'le.chau@lms.edu.vn',
                        'password' => '12345678910tam',
                        'role' => 'teacher',
                        'avatar_local' => 'avatars/teacher-le-chau.jpg',
                    ],
                    [
                        'name' => 'Vo Tan Duc',
                        'email' => 'hv.vo.tan.duc@lms.edu.vn',
                        'password' => '12345678910tam',
                        'role' => 'student',
                        'avatar_local' => null,
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE));

            File::put($tempDir.'/courses.json', json_encode([
                'courses' => [
                    [
                        'title' => 'Khóa học Python có ảnh bìa chuẩn',
                        'description' => '<p>This subject is about building an organization.</p> <ul><li><em>C&#43;&#43;</em> &amp; Python l&agrave; ng&ocirc;n ngữ hay</li></ul>',
                        'teacher_name' => 'Lê Châu',
                        'teacher_email' => 'le.chau@lms.edu.vn',
                        'thumbnail_local' => 'thumbnails/valid-cover.jpg',
                        'price' => 0,
                        'lessons' => [
                            ['title' => 'Bài 1', 'type' => 'text', 'content' => 'Nội dung bài 1'],
                        ],
                    ],
                    [
                        'title' => 'Khóa học SVG icon không có ảnh bìa',
                        'description' => 'Phải bị bỏ qua',
                        'teacher_name' => 'Lê Châu',
                        'teacher_email' => 'le.chau@lms.edu.vn',
                        'thumbnail_local' => 'thumbnails/badge-icon.svg',
                        'price' => 0,
                        'lessons' => [],
                    ],
                    [
                        'title' => 'Khóa học lỗi ảnh bìa nhỏ',
                        'description' => 'Phải bị bỏ qua',
                        'teacher_name' => 'Lê Châu',
                        'teacher_email' => 'le.chau@lms.edu.vn',
                        'thumbnail_local' => 'thumbnails/broken-tiny.jpg',
                        'price' => 0,
                        'lessons' => [],
                    ],
                    [
                        'title' => 'Khóa học hoàn toàn không có ảnh bìa',
                        'description' => 'Phải bị bỏ qua',
                        'teacher_name' => 'Lê Châu',
                        'teacher_email' => 'le.chau@lms.edu.vn',
                        'thumbnail_local' => null,
                        'thumbnail_remote' => null,
                        'price' => 0,
                        'lessons' => [],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE));

            (new CrawledCoursesSeeder)->seedFromDirectory($tempDir);

            $this->assertDatabaseCount('courses', 1);
            $course = Course::with('teacher')->firstOrFail();
            $this->assertSame('Khóa học Python có ảnh bìa chuẩn', $course->title);
            $this->assertSame("This subject is about building an organization.\n\n- C++ & Python là ngôn ngữ hay", $course->description);
            $this->assertSame('courses/crawled/valid-cover.jpg', $course->thumbnail);
            Storage::disk('public')->assertExists('courses/crawled/valid-cover.jpg');

            $this->assertSame('le.chau@lms.edu.vn', $course->teacher->email);
            $this->assertSame('teacher', $course->teacher->role);
            $this->assertSame('avatars/crawled/teacher-le-chau.jpg', $course->teacher->avatar);
            Storage::disk('public')->assertExists('avatars/crawled/teacher-le-chau.jpg');
            $this->assertTrue(Hash::check('12345678910tam', $course->teacher->password));

            $student = User::where('email', 'hv.vo.tan.duc@lms.edu.vn')->firstOrFail();
            $this->assertSame('student', $student->role);
            $this->assertTrue(Hash::check('12345678910tam', $student->password));

            // Manually created non-crawled admin must retain its original password
            $existingAdmin->refresh();
            $this->assertTrue(Hash::check('custom-admin-pass', $existingAdmin->password));
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    public function test_caodata_dataset_contains_only_verified_raster_covers_and_mined_users(): void
    {
        $coursesPayload = json_decode((string) File::get(base_path('caodata/courses.json')), true);
        $usersPayload = json_decode((string) File::get(base_path('caodata/users.json')), true);

        $this->assertIsArray($coursesPayload['courses'] ?? null);
        $this->assertNotEmpty($coursesPayload['courses']);
        $this->assertSame('12345678910tam', $usersPayload['default_password'] ?? null);
        $this->assertNotEmpty($usersPayload['users'] ?? []);

        foreach ($coursesPayload['courses'] as $course) {
            $local = (string) ($course['thumbnail_local'] ?? '');
            $this->assertNotSame('', $local, "Missing thumbnail_local on {$course['title']}");
            $this->assertFileExists(base_path('caodata/'.$local));
            $this->assertNotSame('svg', strtolower(pathinfo($local, PATHINFO_EXTENSION)));
            $this->assertNotEmpty($course['teacher_email'] ?? null);

            $description = (string) ($course['description'] ?? '');
            $title = (string) ($course['title'] ?? '');
            $this->assertDoesNotMatchRegularExpression('/<\/?(?:p|ul|ol|li|em|strong|br|div|sup)\b/i', $description, "Raw HTML in description of {$title}");
            $this->assertDoesNotMatchRegularExpression('/&(?:agrave|aacute|acirc|ecirc|egrave|eacute|igrave|iacute|ograve|oacute|ocirc|ugrave|uacute|amp|nbsp|rsquo|ldquo|rdquo);|&#\d+;/i', $description, "Raw HTML entity in description of {$title}");
            $this->assertDoesNotMatchRegularExpression('/<\/?(?:p|ul|ol|li|em|strong|br|div)\b|&(?:amp|nbsp|agrave);|&#\d+;/i', $title, "Raw HTML in title {$title}");
        }

        foreach ($usersPayload['users'] as $user) {
            $this->assertSame('12345678910tam', $user['password'] ?? null);
        }
    }
}
