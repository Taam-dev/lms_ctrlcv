<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_upload_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('avatar.jpg', 200, 200);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $file,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
        $this->assertNotNull($user->avatar_url);
    }

    public function test_avatar_must_be_valid_image(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $invalidFile = UploadedFile::fake()->create('document.pdf', 100);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $invalidFile,
            ]);

        $response->assertSessionHasErrors('avatar');
    }

    public function test_user_can_remove_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('avatar.jpg');
        $path = $file->store('avatars', 'public');
        $user->update(['avatar' => $path]);

        Storage::disk('public')->assertExists($path);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'remove_avatar' => true,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertNull($user->avatar);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_user_can_upload_cropped_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        // A minimal valid 1x1 png base64
        $fakeBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar_cropped_data' => $fakeBase64,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
        $this->assertNotNull($user->avatar_url);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_user_can_change_email_with_correct_password(): void
    {
        $user = User::factory()->create([
            'email' => 'original@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile/email', [
                'email' => 'new-email@example.com',
                'password' => 'correct-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('new-email@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_user_cannot_change_email_with_incorrect_password(): void
    {
        $user = User::factory()->create([
            'email' => 'original@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile/email', [
                'email' => 'new-email@example.com',
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('changeEmail', 'password');

        $user->refresh();

        $this->assertSame('original@example.com', $user->email);
    }

    public function test_user_cannot_change_email_to_already_used_email(): void
    {
        $existingUser = User::factory()->create([
            'email' => 'taken@example.com',
        ]);

        $user = User::factory()->create([
            'email' => 'original@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile/email', [
                'email' => 'taken@example.com',
                'password' => 'correct-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('changeEmail', [
                'email' => 'Email đã được sử dụng',
            ]);

        $user->refresh();

        $this->assertSame('original@example.com', $user->email);
    }

    public function test_user_can_request_password_reset_link_to_original_email_from_profile(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'original@example.com',
        ]);

        $response = $this
            ->actingAs($user)
            ->postJson('/profile/forgot-password');

        $response->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_public_profile_can_be_viewed_by_guest_and_shows_teacher_courses(): void
    {
        $teacher = User::factory()->create([
            'name' => 'Thầy Giáo Ba',
            'role' => 'teacher',
        ]);

        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa Học Lập Trình Python',
            'status' => 'approved',
            'price' => 50000,
        ]);

        $response = $this->get(route('users.profile', $teacher));
        $response->assertOk();
        $response->assertSee('Thầy Giáo Ba');
        $response->assertSee('Giảng viên');
        $response->assertSee('Khóa Học Lập Trình Python');
    }

    public function test_public_profile_displays_student_reviews(): void
    {
        $student = User::factory()->create([
            'name' => 'Nguyễn Học Sinh',
            'role' => 'student',
        ]);

        $teacher = User::factory()->create(['role' => 'teacher']);
        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa Học ReactJS',
            'status' => 'approved',
        ]);

        CourseReview::create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'rating' => 5,
            'comment' => 'Khóa học tuyệt vời và dễ hiểu!',
        ]);

        $response = $this->get(route('users.profile', $student));
        $response->assertOk();
        $response->assertSee('Nguyễn Học Sinh');
        $response->assertSee('Học viên');
        $response->assertSee('Khóa học tuyệt vời và dễ hiểu!');
    }

    public function test_personal_profile_displays_enrolled_courses_and_progress(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Lập trình game Zombie Hunter với Unity3D',
            'slug' => 'lap-trinh-game-zombie-hunter-voi-unity3d',
            'status' => 'approved',
            'price' => 0,
        ]);

        $lesson = Lesson::create([
            'course_id' => $course->id,
            'title' => 'Bài 1: Cài đặt Unity',
            'content_type' => 'text',
            'content' => 'Nội dung bài 1',
            'order_number' => 1,
        ]);

        Enrollment::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'price_paid' => 0,
        ]);

        LessonCompletion::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'lesson_id' => $lesson->id,
            'completed_at' => now(),
        ]);

        // Trang Hồ sơ cá nhân (/profile)
        $editRes = $this->actingAs($student)->get(route('profile.edit'));
        $editRes->assertOk();
        $editRes->assertSee('Khóa học đã đăng ký');
        $editRes->assertSee('Lập trình game Zombie Hunter với Unity3D');
        $editRes->assertSee('100%');

        // Trang hồ sơ cá nhân công khai của chính mình (/profile/{user})
        $showRes = $this->actingAs($student)->get(route('users.profile', $student));
        $showRes->assertOk();
        $showRes->assertSee('Khóa học đã đăng ký');
        $showRes->assertSee('Lập trình game Zombie Hunter với Unity3D');
    }

    public function test_personal_profile_paginates_enrolled_courses(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        for ($i = 1; $i <= 8; $i++) {
            $course = Course::create([
                'teacher_id' => $teacher->id,
                'title' => sprintf('Khóa học phân trang %02d', $i),
                'slug' => sprintf('khoa-hoc-phan-trang-%02d', $i),
                'status' => 'approved',
                'price' => 0,
            ]);

            Enrollment::create([
                'student_id' => $student->id,
                'course_id' => $course->id,
                'price_paid' => 0,
                'created_at' => now()->subMinutes(10 - $i),
            ]);
        }

        // Trang 1 hiển thị 6 khóa mới nhất + giữ tổng badge 8 + có link enrolled_page=2
        $page1 = $this->actingAs($student)->get(route('profile.edit'));
        $page1->assertOk();
        $page1->assertSee('Khóa học phân trang 08');
        $page1->assertSee('Khóa học phân trang 03');
        $page1->assertDontSee('Khóa học phân trang 02');
        $page1->assertSee('enrolled_page=2');

        // Trang 2 hiển thị 2 khóa còn lại
        $page2 = $this->actingAs($student)->get(route('profile.edit', ['enrolled_page' => 2]));
        $page2->assertOk();
        $page2->assertSee('Khóa học phân trang 02');
        $page2->assertSee('Khóa học phân trang 01');
        $page2->assertDontSee('Khóa học phân trang 08');
    }
}
