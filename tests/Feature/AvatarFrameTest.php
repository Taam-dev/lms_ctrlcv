<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\ChallengeSubmission;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Document;
use App\Models\User;
use Database\Seeders\ChallengeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvatarFrameTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_edit_displays_avatar_frame_selector_with_padlock_when_locked(): void
    {
        $user = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('Ảnh đại diện (Avatar)');
        $response->assertSee('Viền Avatar');
        $response->assertSee('Mặc định (Không viền)');
        $response->assertSee('Viền Glow Phát Sáng');
        $response->assertSee('data-avatar-lock="true"', false);
        $response->assertSee('Hoàn thành 5 Challenge để mở khóa');
    }

    public function test_user_cannot_equip_glow_frame_before_solving_five_distinct_challenges(): void
    {
        $this->seed(ChallengeSeeder::class);
        $user = User::factory()->create([
            'role' => 'student',
            'avatar_frame' => 'none',
        ]);

        // Giải 1 bài lặp lại 5 lần cũng chỉ tính là 1 thử thách duy nhất
        $firstChallenge = Challenge::firstOrFail();
        for ($i = 0; $i < 5; $i++) {
            ChallengeSubmission::create([
                'user_id' => $user->id,
                'challenge_id' => $firstChallenge->id,
                'language' => 'javascript',
                'code' => 'function solve(){}',
                'passed_count' => 1,
                'total_count' => 1,
                'is_passed' => true,
            ]);
        }

        $this->assertSame(1, $user->solvedChallengesCount());
        $this->assertFalse($user->hasUnlockedGlowFrame());

        $this->actingAs($user)
            ->patchJson(route('profile.avatar-frame.update'), [
                'avatar_frame' => 'glow',
                'avatar_frame_color' => '#22d3ee',
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Bạn cần hoàn thành ít nhất 5 Challenge để mở khóa khung viền phát sáng này! (Hiện tại: 1/5)');

        $user->refresh();
        $this->assertSame('none', $user->avatar_frame);
    }

    public function test_solving_five_distinct_challenges_unlocks_custom_color_glow_frame_globally(): void
    {
        $this->seed(ChallengeSeeder::class);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);

        $challenges = Challenge::take(5)->get();
        $this->assertCount(5, $challenges);

        foreach ($challenges as $challenge) {
            ChallengeSubmission::create([
                'user_id' => $teacher->id,
                'challenge_id' => $challenge->id,
                'language' => 'javascript',
                'code' => 'function solve(){}',
                'passed_count' => 5,
                'total_count' => 5,
                'is_passed' => true,
            ]);
        }

        $teacher->forgetChallengeProgressCache();
        $this->assertSame(5, $teacher->solvedChallengesCount());
        $this->assertTrue($teacher->hasUnlockedGlowFrame());

        // Bật khung Glow với màu xanh cyan tùy chỉnh #22d3ee
        $this->actingAs($teacher)
            ->patch(route('profile.avatar-frame.update'), [
                'avatar_frame' => 'glow',
                'avatar_frame_color' => '#22d3ee',
            ])
            ->assertRedirect(route('profile.edit').'#avatar-frame');

        $teacher->refresh();
        $this->assertSame('glow', $teacher->avatar_frame);
        $this->assertSame('#22d3ee', $teacher->avatar_frame_color);
        $this->assertTrue($teacher->hasActiveGlowFrame());

        // Kiểm tra hiệu ứng glow hiển thị ở trang danh sách khóa học, chi tiết khóa học, tài liệu & hồ sơ
        $course = Course::create([
            'title' => 'Khóa học Glow Demo',
            'slug' => 'khoa-hoc-glow-demo',
            'description' => 'Mô tả khóa học demo',
            'price' => 0,
            'teacher_id' => $teacher->id,
            'status' => 'approved',
        ]);

        CourseReview::create([
            'course_id' => $course->id,
            'user_id' => $teacher->id,
            'rating' => 5,
            'comment' => 'Đánh giá rất tốt',
        ]);

        $document = Document::create([
            'user_id' => $teacher->id,
            'title' => 'Tài liệu thuật toán',
            'slug' => 'tai-lieu-thuat-toan',
            'description' => 'Tài liệu hướng dẫn HackerRank',
            'category' => 'Lập trình',
            'status' => 'approved',
        ]);

        $this->actingAs($teacher)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('data-avatar-lock="true"', false)
            ->assertSee('Đã mở khóa');

        $this->get(route('courses.index'))
            ->assertOk()
            ->assertSee('--avatar-glow-color:#22d3ee', false)
            ->assertSee('avatar-glow-active');

        $this->actingAs($student)->get(route('courses.show', $course->slug))
            ->assertOk()
            ->assertSee('--avatar-glow-color:#22d3ee', false);

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertSee('--avatar-glow-color:#22d3ee', false);

        $this->get(route('documents.show', $document->slug))
            ->assertOk()
            ->assertSee('--avatar-glow-color:#22d3ee', false);

        $this->get(route('users.profile', $teacher->id))
            ->assertOk()
            ->assertSee('--avatar-glow-color:#22d3ee', false);
    }
}
