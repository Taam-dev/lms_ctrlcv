<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RandomPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_access_random_picker_page(): void
    {
        $response = $this->get(route('random.index'));

        $response->assertStatus(200);
        $response->assertSee('Random Gọi Tên May Mắn');
        $response->assertSee('Đua Vịt');
        $response->assertSee('Gắp Thú');
        $response->assertSee('Câu Cá');
        $response->assertSee('Trường Đua Sông Vịt');
        $response->assertSee('Máy Gắp Thú Bông');
        $response->assertSee('Câu Cá Đại Dương');
        $response->assertSee('ClawMachineGame');
        $response->assertSee('FishingGame');
        $response->assertSee('images/random/duck-icon.jpg');
        $response->assertSee('images/claw/plush-1.jpg');
        $response->assertSee('images/claw/plush-2.jpg');
        $response->assertSee('images/claw/plush-3.jpg');
        $response->assertSee('images/fishing/fish-1-catfish.png');
        $response->assertSee('images/fishing/fish-2-purple.png');
        $response->assertSee('images/fishing/fish-3-yellow.png');
        $response->assertSee('images/fishing/fish-4-pink.png');
        $response->assertSee('images/fishing/fish-5-green.png');
        $response->assertSee('images/fishing/fish-6-blue.png');
        $response->assertSee('images/fishing/fish-7-shark.png');
        $response->assertSee('duckRaceCanvas');
        $response->assertSee('Nguyễn Văn An');
    }

    public function test_navigation_header_contains_random_link(): void
    {
        $response = $this->get(route('home'));

        $response->assertStatus(200);
        $response->assertSee(route('random.index'));
        $response->assertSee('Random');
    }

    public function test_teacher_random_picker_does_not_show_course_roster_selector(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student', 'name' => 'Học Sinh Đỗ Thủ Khoa']);
        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa Học Đồ Án 2 Random',
            'description' => 'Mô tả khóa học',
            'price' => 0,
            'status' => 'approved',
        ]);
        Enrollment::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'price_paid' => 0,
        ]);

        $response = $this->actingAs($teacher)->get(route('random.index'));

        $response->assertStatus(200);
        $response->assertDontSee('Tải từ lớp học của bạn');
        $response->assertDontSee('courseSearchQuery');
        $response->assertDontSee('Khóa Học Đồ Án 2 Random');
        $response->assertDontSee('Học Sinh Đỗ Thủ Khoa');
    }
}
