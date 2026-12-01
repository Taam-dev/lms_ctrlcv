<?php

namespace Tests\Feature;

use App\Models\Course;
use Database\Seeders\YoutubeCoursesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class YoutubeCoursesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_seeder_creates_courses_with_channel_author_lesson1_video_and_real_comments(): void
    {
        $tempPath = sys_get_temp_dir().'/yt-seeder-test-'.uniqid().'.json';

        $comments = [];
        for ($i = 1; $i <= 7; $i++) {
            $comments[] = [
                'author_name' => "YouTube Viewer {$i}",
                'author_channel_id' => "UCCOMMENTER000{$i}",
                'author_avatar' => "https://yt3.ggpht.com/commenter-{$i}=s88-c-k-c0x00ffffff-no-rj",
                'text' => "Video huong dan rat de hieu va chi tiet #{$i}",
            ];
        }

        File::put($tempPath, json_encode([
            'courses' => [
                [
                    'video_id' => 'dQw4w9WgXcQ',
                    'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'title' => 'Khoa hoc Laravel Tu A Den Z',
                    'description' => '<p>Huong dan chi tiet Laravel qua video thuc te.</p>',
                    'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
                    'channel_name' => 'KenGiaoTrinhLapTrinh',
                    'channel_id' => 'UCCHANNELTEST12345',
                    'channel_avatar' => 'https://yt3.ggpht.com/channel-avatar-123=s176-c-k-c0x00ffffff-no-rj',
                    'comments' => $comments,
                ],
            ],
        ], JSON_UNESCAPED_UNICODE));

        try {
            (new YoutubeCoursesSeeder)->seedFromFile($tempPath);

            $this->assertSame(1, Course::count());
            $course = Course::with(['teacher', 'lessons', 'reviews.user'])->firstOrFail();

            // Kiem tra banner youtube & mo ta sach the HTML
            $this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $course->thumbnail);
            $this->assertSame('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $course->banner_url);
            $this->assertSame('Huong dan chi tiet Laravel qua video thuc te.', $course->description);
            $this->assertSame(0, (int) $course->price);

            // Kiem tra tac gia kenh YouTube + mat khau chung
            $this->assertNotNull($course->teacher);
            $this->assertSame('KenGiaoTrinhLapTrinh', $course->teacher->name);
            $this->assertSame('teacher', $course->teacher->role);
            $this->assertSame('https://yt3.ggpht.com/channel-avatar-123=s176-c-k-c0x00ffffff-no-rj', $course->teacher->avatar_url);
            $this->assertTrue(Hash::check('12345678910tam', $course->teacher->password));

            // Kiem tra Bai 1 chi chua link video YouTube
            $this->assertCount(1, $course->lessons);
            $lesson1 = $course->lessons->first();
            $this->assertSame('video', $lesson1->content_type);
            $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $lesson1->content);
            $this->assertSame(1, $lesson1->order_number);

            // Kiem tra 7 binh luan dau tu nguoi dung YouTube + avatar + mat khau chung
            $this->assertCount(7, $course->reviews);
            foreach ($course->reviews as $review) {
                $this->assertNotNull($review->user);
                $this->assertStringStartsWith('YouTube Viewer ', $review->user->name);
                $this->assertStringStartsWith('https://yt3.ggpht.com/commenter-', (string) $review->user->avatar_url);
                $this->assertTrue(Hash::check('12345678910tam', $review->user->password));
            }
        } finally {
            File::delete($tempPath);
        }
    }

    public function test_youtube_seeder_persists_paid_course_price_when_provided(): void
    {
        $tempPath = sys_get_temp_dir().'/yt-seeder-paid-test-'.uniqid().'.json';

        File::put($tempPath, json_encode([
            'courses' => [
                [
                    'video_id' => 'paidVideo01',
                    'video_url' => 'https://www.youtube.com/watch?v=paidVideo01',
                    'title' => 'Khoa hoc ReactJS Nang Cao Co Phi',
                    'description' => '<p>Khoa hoc thuc chien chuyen sau co phi.</p>',
                    'thumbnail_url' => 'https://i.ytimg.com/vi/paidVideo01/hqdefault.jpg',
                    'channel_name' => 'KenReactPro',
                    'channel_id' => 'UCCHANNELPAID01',
                    'channel_avatar' => 'https://yt3.ggpht.com/channel-paid-01=s176-c-k-c0x00ffffff-no-rj',
                    'price' => 299000,
                    'comments' => [],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE));

        try {
            (new YoutubeCoursesSeeder)->seedFromFile($tempPath);

            $course = Course::firstOrFail();
            $this->assertSame(299000, (int) $course->price);
        } finally {
            File::delete($tempPath);
        }
    }
}
