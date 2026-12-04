<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_with_duplicate_email_fails_with_specific_message(): void
    {
        User::factory()->create([
            'email' => 'existing@example.com',
        ]);

        $response = $this->post('/register', [
            'name' => 'Another User',
            'email' => 'existing@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Email đã được sử dụng',
        ]);
        $this->assertGuest();
    }

    public function test_check_email_endpoint_returns_correct_status(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
        ]);

        $responseTaken = $this->postJson('/check-email', [
            'email' => 'taken@example.com',
        ]);

        $responseTaken->assertOk()
            ->assertJson([
                'exists' => true,
                'message' => 'Email đã được sử dụng',
            ]);

        $responseAvailable = $this->postJson('/check-email', [
            'email' => 'available@example.com',
        ]);

        $responseAvailable->assertOk()
            ->assertJson([
                'exists' => false,
                'message' => null,
            ]);

        $responseUppercase = $this->postJson('/check-email', [
            'email' => 'Capitalized@example.com',
        ]);

        $responseUppercase->assertOk()
            ->assertJson([
                'exists' => false,
                'message' => 'Email không hợp lệ',
            ]);
    }

    public function test_registration_fails_when_email_starts_with_uppercase_letter(): void
    {
        $response = $this->post('/register', [
            'name' => 'Capital User',
            'email' => 'Capital@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Email không hợp lệ',
        ]);
        $this->assertGuest();
    }

    public function test_registration_form_includes_double_submit_guard(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('submitting = true', false);
        $response->assertSee(':disabled="submitting"', false);
    }

    public function test_concurrent_duplicate_submit_does_not_throw_unique_constraint_500(): void
    {
        // Giả lập race-condition: giữa lúc validate() pass và User::create() chạy thì 1 request khác vừa chèn xong email này
        $raceEmail = 'race-condition@example.com';
        $insertedOnce = false;

        User::creating(function (User $pendingUser) use ($raceEmail, &$insertedOnce): void {
            if ($pendingUser->email === $raceEmail && ! $insertedOnce) {
                $insertedOnce = true;
                DB::table('users')->insert([
                    'name' => 'First Request User',
                    'email' => $raceEmail,
                    'password' => bcrypt('password123'),
                    'role' => 'student',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $response = $this->post('/register', [
            'name' => 'Second Request User',
            'email' => $raceEmail,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        // Phải trả về lỗi validation thân thiện thay vì 500 UniqueConstraintViolationException
        $response->assertSessionHasErrors([
            'email' => 'Email đã được sử dụng',
        ]);
        $this->assertGuest();

        // Trường hợp cùng session vừa đăng ký thành công (double click) -> tự động đăng nhập và chuyển về dashboard
        $sameSessionEmail = 'same-session-race@example.com';
        $sameSessionInserted = false;

        User::creating(function (User $pendingUser) use ($sameSessionEmail, &$sameSessionInserted): void {
            if ($pendingUser->email === $sameSessionEmail && ! $sameSessionInserted) {
                $sameSessionInserted = true;
                $id = DB::table('users')->insertGetId([
                    'name' => 'Same Session First',
                    'email' => $sameSessionEmail,
                    'password' => bcrypt('password123'),
                    'role' => 'student',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $liveSessionId = (string) request()->session()->getId();
                Cache::put('register_dedup_'.sha1($liveSessionId.'|'.$sameSessionEmail), $id, 15);
            }
        });

        $sameSessionRes = $this->post('/register', [
            'name' => 'Same Session Second',
            'email' => $sameSessionEmail,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $sameSessionRes->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
        $this->assertEquals($sameSessionEmail, auth()->user()->email);
    }
}
