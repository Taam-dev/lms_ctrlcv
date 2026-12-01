<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Người dùng không phải admin không thể vào trang admin dashboard
     */
    public function test_non_admin_cannot_access_admin_dashboard(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($student)->get(route('admin.dashboard'));
        $response->assertForbidden();
    }

    /**
     * Admin có thể truy cập trang admin dashboard
     */
    public function test_admin_can_access_admin_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Bảng Điều Khiển Quản Trị');
        $response->assertSee('Khóa học / Bài học');
    }

    /**
     * Admin có thể duyệt và từ chối khóa học khi mới tạo (pending)
     */
    public function test_admin_can_approve_and_reject_pending_course(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa học Test',
            'status' => 'pending',
        ]);

        // Duyệt
        $response = $this->actingAs($admin)->post(route('admin.courses.approve', $course->id));
        $response->assertRedirect();
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'approved',
        ]);

        // Từ chối
        $response = $this->actingAs($admin)->post(route('admin.courses.reject', $course->id));
        $response->assertRedirect();
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'rejected',
        ]);
    }

    /**
     * Admin có thể loại bỏ khóa học đã duyệt (chuyển sang rejected để gỡ khỏi trang chủ)
     */
    public function test_admin_can_remove_approved_course(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa học Đã Duyệt',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.courses.remove', $course->id));
        $response->assertRedirect();
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'status' => 'rejected',
        ]);
    }

    /**
     * Admin có thể loại bỏ quiz đã duyệt
     */
    public function test_admin_can_remove_approved_quiz(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa học Lập trình',
            'status' => 'approved',
        ]);
        $quiz = Quiz::create([
            'course_id' => $course->id,
            'teacher_id' => $teacher->id,
            'title' => 'Quiz Đã Duyệt',
            'status' => 'approved',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.quizzes.remove', $quiz->id));
        $response->assertRedirect();
        $this->assertDatabaseHas('quizzes', [
            'id' => $quiz->id,
            'status' => 'rejected',
        ]);
    }

    /**
     * Admin có thể xóa bài giảng
     */
    public function test_admin_can_delete_lesson(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa học',
            'status' => 'approved',
        ]);
        $lesson = Lesson::create([
            'course_id' => $course->id,
            'title' => 'Bài giảng mẫu',
            'content_type' => 'text',
            'content' => 'Nội dung bài học',
            'order_number' => 1,
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.lessons.destroy', $lesson->id));
        $response->assertRedirect();
        $this->assertDatabaseMissing('lessons', [
            'id' => $lesson->id,
        ]);
    }

    /**
     * Header chính không hiển thị option Bảng Quản Trị, chỉ hiển thị ADMIN trong profile dropdown
     */
    public function test_profile_dropdown_shows_admin_link_and_header_does_not_contain_panel_button(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('home'));
        $response->assertStatus(200);

        // Header không hiển thị nút Bảng Quản Trị (Admin)
        $response->assertDontSee('Bảng Quản Trị (Admin)');

        // Profile dropdown hiển thị option ADMIN
        $response->assertSee('ADMIN');
        $response->assertSee(route('admin.dashboard'));

        // Profile dropdown không chứa các nút tạo quiz và khóa học rườm rà (đã nằm trong admin panel)
        $response->assertDontSee('Tạo đề thi Quiz');
    }

    /**
     * Admin có thể xem tab người dùng kèm form phân quyền
     */
    public function test_admin_can_see_user_role_management_in_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['name' => 'Nguyen Van A', 'role' => 'student']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'users']));
        $response->assertStatus(200);
        $response->assertSee('Danh Sách Tài Khoản');
        $response->assertSee('Nguyen Van A');
        $response->assertSee(route('admin.users.update-role', $student));
    }

    /**
     * Admin có thể cập nhật vai trò người dùng (Ví dụ: student -> teacher, teacher -> admin)
     */
    public function test_admin_can_update_user_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $targetUser = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($admin)->patch(route('admin.users.update-role', $targetUser), [
            'role' => 'teacher',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'role' => 'teacher',
        ]);
        $this->assertTrue($targetUser->fresh()->isTeacher());

        // Tiếp tục nâng quyền thành admin
        $response = $this->actingAs($admin)->patch(route('admin.users.update-role', $targetUser), [
            'role' => 'admin',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $targetUser->id,
            'role' => 'admin',
        ]);
        $this->assertTrue($targetUser->fresh()->isAdmin());
    }

    /**
     * Admin không thể tự hạ quyền quản trị viên của chính mình
     */
    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch(route('admin.users.update-role', $admin), [
            'role' => 'student',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'role' => 'admin',
        ]);
    }

    /**
     * Admin không được quyền hạ phân quyền của admin khác
     */
    public function test_admin_cannot_demote_another_admin(): void
    {
        $currentAdmin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['name' => 'Admin Boss', 'role' => 'admin']);

        $response = $this->actingAs($currentAdmin)->patch(route('admin.users.update-role', $otherAdmin), [
            'role' => 'teacher',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', [
            'id' => $otherAdmin->id,
            'role' => 'admin',
        ]);
        $this->assertTrue($otherAdmin->fresh()->isAdmin());

        // Kiểm tra trên giao diện hiển thị trạng thái cố định cho admin khác
        $dashboardResponse = $this->actingAs($currentAdmin)->get(route('admin.dashboard', ['tab' => 'users']));
        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('Admin Boss');
        $dashboardResponse->assertSee('Cố định');
        $dashboardResponse->assertDontSee('Cố định (Chỉ đổi trong DB)');
    }

    /**
     * Người dùng không phải admin không thể gọi route cập nhật vai trò
     */
    public function test_non_admin_cannot_update_user_role(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $otherUser = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($student)->patch(route('admin.users.update-role', $otherUser), [
            'role' => 'admin',
        ]);

        $response->assertForbidden();
        $this->assertEquals('student', $otherUser->fresh()->role);
    }

    /**
     * Cập nhật vai trò phải qua xác thực dữ liệu (role bắt buộc thuộc admin, teacher, student)
     */
    public function test_updating_user_role_requires_valid_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $targetUser = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($admin)->patch(route('admin.users.update-role', $targetUser), [
            'role' => 'super_vip',
        ]);

        $response->assertSessionHasErrors('role');
        $this->assertEquals('student', $targetUser->fresh()->role);
    }

    /**
     * Admin có thể tìm kiếm khóa học theo tên hoặc giảng viên trong cả admin.courses.index và admin.dashboard
     */
    public function test_admin_can_search_courses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Thầy Giáo Ba']);

        $course1 = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa học Docker DevOps',
            'description' => 'Container hóa ứng dụng',
            'status' => 'approved',
        ]);

        $course2 = Course::create([
            'teacher_id' => $admin->id,
            'title' => 'Khóa học Figma UI UX',
            'description' => 'Thiết kế giao diện',
            'status' => 'pending',
        ]);

        // 1. Tìm trên admin.courses.index
        $resIndex = $this->actingAs($admin)->get(route('admin.courses.index', ['search' => 'Docker']));
        $resIndex->assertOk();
        $resIndex->assertSee('Khóa học Docker DevOps');
        $resIndex->assertDontSee('Khóa học Figma UI UX');

        // Tìm kết hợp search và status
        $resIndexStatus = $this->actingAs($admin)->get(route('admin.courses.index', ['search' => 'Docker', 'status' => 'pending']));
        $resIndexStatus->assertOk();
        $resIndexStatus->assertDontSee('Khóa học Docker DevOps');

        // 2. Tìm trên admin.dashboard tab courses
        $resDash = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'courses', 'search' => 'Figma']));
        $resDash->assertOk();
        $resDash->assertSee('Khóa học Figma UI UX');
        $resDash->assertDontSee('Khóa học Docker DevOps');
    }

    /**
     * Admin có thể tìm kiếm bài kiểm tra (quizzes) theo tiêu đề, khóa học hoặc giảng viên
     */
    public function test_admin_can_search_quizzes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Cô Giáo Thảo']);

        $course = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Khóa học Python AI',
            'status' => 'approved',
        ]);

        $quiz1 = Quiz::create([
            'teacher_id' => $teacher->id,
            'course_id' => $course->id,
            'title' => 'Trắc nghiệm Machine Learning Cơ Bản',
            'status' => 'approved',
        ]);

        $quiz2 = Quiz::create([
            'teacher_id' => $admin->id,
            'title' => 'Đề thi Quản trị Mạng CCNA',
            'status' => 'pending',
        ]);

        // 1. Tìm trên admin.quizzes.index theo tiêu đề
        $res = $this->actingAs($admin)->get(route('admin.quizzes.index', ['search' => 'Machine Learning']));
        $res->assertOk();
        $res->assertSee('Trắc nghiệm Machine Learning Cơ Bản');
        $res->assertDontSee('Đề thi Quản trị Mạng CCNA');

        // Tìm kết hợp search và status
        $resStatus = $this->actingAs($admin)->get(route('admin.quizzes.index', ['search' => 'Machine Learning', 'status' => 'pending']));
        $resStatus->assertOk();
        $resStatus->assertDontSee('Trắc nghiệm Machine Learning Cơ Bản');

        // 2. Tìm trên admin.dashboard tab quizzes
        $resDash = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'quizzes', 'search' => 'CCNA']));
        $resDash->assertOk();
        $resDash->assertSee('Đề thi Quản trị Mạng CCNA');
        $resDash->assertDontSee('Trắc nghiệm Machine Learning Cơ Bản');
    }

    /**
     * Admin có thể tìm kiếm bài giảng theo tiêu đề, nội dung hoặc khóa học
     */
    public function test_admin_can_search_lessons(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Thầy Hoàng']);

        $course1 = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Lập trình Flutter Mobile',
            'status' => 'approved',
        ]);

        $course2 = Course::create([
            'teacher_id' => $teacher->id,
            'title' => 'Lập trình React Native',
            'status' => 'approved',
        ]);

        Lesson::create([
            'course_id' => $course1->id,
            'title' => 'Bài 1: Cài đặt Flutter SDK',
            'content_type' => 'text',
            'content' => 'Hướng dẫn cấu hình môi trường Flutter',
            'order_number' => 1,
        ]);

        Lesson::create([
            'course_id' => $course2->id,
            'title' => 'Bài 1: Cài đặt NodeJS và React Native CLI',
            'content_type' => 'text',
            'content' => 'Hướng dẫn cấu hình môi trường React Native',
            'order_number' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.courses.index', ['search' => 'Flutter']));
        $response->assertOk();
        $response->assertSee('Lập trình Flutter Mobile');
        $response->assertSee('Bài 1: Cài đặt Flutter SDK');
        $response->assertDontSee('Lập trình React Native');
    }

    /**
     * Admin có thể tìm kiếm tài khoản người dùng theo tên, email hoặc vai trò
     */
    public function test_admin_can_search_users(): void
    {
        $admin = User::factory()->create([
            'name' => 'Nguyễn Quản Trị',
            'email' => 'admin_test@example.com',
            'role' => 'admin',
        ]);

        $teacher = User::factory()->create([
            'name' => 'Trần Giảng Viên',
            'email' => 'teacher_test@example.com',
            'role' => 'teacher',
        ]);

        $student = User::factory()->create([
            'name' => 'Lê Học Viên',
            'email' => 'student_test@example.com',
            'role' => 'student',
        ]);

        // 1. Tìm theo tên
        $resName = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'users', 'search' => 'Trần Giảng Viên']));
        $resName->assertOk();
        $resName->assertSee('teacher_test@example.com');
        $resName->assertDontSee('student_test@example.com');

        // 2. Tìm theo email
        $resEmail = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'users', 'search' => 'student_test@example.com']));
        $resEmail->assertOk();
        $resEmail->assertSee('Lê Học Viên');
        $resEmail->assertDontSee('Trần Giảng Viên');

        // 3. Tìm theo từ khóa vai trò tiếng Việt "giảng viên"
        $resRole = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'users', 'search' => 'giảng viên']));
        $resRole->assertOk();
        $resRole->assertSee('Trần Giảng Viên');

        // 4. Tìm từ khóa không tồn tại -> hiển thị thông báo không tìm thấy
        $resEmpty = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'users', 'search' => 'KhongTonTai12345']));
        $resEmpty->assertOk();
        $resEmpty->assertSee('Không tìm thấy tài khoản người dùng khớp với');
    }

    /**
     * Admin có thể xem số dư ví và chỉnh sửa số dư ví của người dùng
     */
    public function test_admin_can_view_and_update_user_wallet_balance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create([
            'name' => 'Nguyễn Văn Ví',
            'role' => 'student',
            'balance' => 100000,
        ]);

        // Kiểm tra xem số dư ví có hiển thị trong danh sách người dùng
        $response = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'users']));
        $response->assertOk();
        $response->assertSee('100.000 đ');

        // Admin cập nhật số dư ví thành 500.000 đ
        $updateResponse = $this->actingAs($admin)->patch(route('admin.users.update-wallet', $user), [
            'balance' => 500000,
            'note' => 'Thưởng sự kiện học tập',
        ]);

        $updateResponse->assertRedirect();
        $user->refresh();
        $this->assertEquals(500000, $user->balance);

        // Kiểm tra có tạo giao dịch WalletTransaction
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'balance_before' => 100000,
            'balance_after' => 500000,
            'amount' => 400000,
            'payment_method' => 'admin',
        ]);
    }

    /**
     * Người dùng thường không thể chỉnh sửa số dư ví của người khác
     */
    public function test_non_admin_cannot_update_user_wallet(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $targetUser = User::factory()->create(['role' => 'student', 'balance' => 50000]);

        $response = $this->actingAs($student)->patch(route('admin.users.update-wallet', $targetUser), [
            'balance' => 9999999,
        ]);

        $response->assertForbidden();
        $targetUser->refresh();
        $this->assertEquals(50000, $targetUser->balance);
    }

    /**
     * admin xem danh sach ket qua hoc vien cua quiz do admin tao
     */
    public function test_admin_can_view_student_attempts_for_own_quizzes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['name' => 'Tran Thi Lan', 'role' => 'student']);
        $quiz = Quiz::create([
            'teacher_id' => $admin->id,
            'title' => 'Quiz Admin Toan Cao Cap',
            'type' => 'quiz',
            'duration_minutes' => 15,
            'passing_score' => 5.0,
            'status' => 'approved',
        ]);

        $attempt = QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $student->id,
            'score' => 9.0,
            'correct_answers' => 9,
            'total_questions' => 10,
            'is_passed' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'attempts']));
        $response->assertOk();
        $response->assertSee('Tran Thi Lan');
        $response->assertSee('Quiz Admin Toan Cao Cap');
        $response->assertSee('9.0');
        $response->assertSee('ĐẠT');
        $response->assertSee(route('admin.attempts.destroy', $attempt->id));
    }

    /**
     * admin co the xoa ket qua hoc vien truc tiep tu dashboard va hoc vien khong co quyen xoa
     */
    public function test_admin_can_delete_student_attempt_from_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['name' => 'Nguyen Van A', 'role' => 'student']);
        $quiz = Quiz::create([
            'teacher_id' => $admin->id,
            'title' => 'Quiz Kiem Tra Xoa',
            'type' => 'quiz',
            'duration_minutes' => 15,
            'passing_score' => 5.0,
            'status' => 'approved',
        ]);

        $attempt = QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $student->id,
            'score' => 7.0,
            'correct_answers' => 7,
            'total_questions' => 10,
            'is_passed' => true,
        ]);

        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt->id]);

        // Hoc vien khong co quyen xoa
        $studentRes = $this->actingAs($student)->delete(route('admin.attempts.destroy', $attempt->id));
        $studentRes->assertForbidden();

        // Admin xoa thanh cong
        $adminRes = $this->actingAs($admin)->delete(route('admin.attempts.destroy', $attempt->id));
        $adminRes->assertRedirect();
        $adminRes->assertSessionHas('success');

        $this->assertDatabaseMissing('quiz_attempts', ['id' => $attempt->id]);
    }

    /**
     * admin loc ket qua hoc vien theo diem so trong tab attempts
     */
    public function test_admin_can_filter_student_attempts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $studentPass = User::factory()->create(['name' => 'Sinh Vien Dat', 'role' => 'student']);
        $studentFail = User::factory()->create(['name' => 'Sinh Vien Truot', 'role' => 'student']);
        $quiz = Quiz::create([
            'teacher_id' => $admin->id,
            'title' => 'Quiz Kiem Thu',
            'type' => 'quiz',
            'duration_minutes' => 15,
            'passing_score' => 5.0,
            'status' => 'approved',
        ]);

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $studentPass->id,
            'score' => 9.0,
            'correct_answers' => 9,
            'total_questions' => 10,
            'is_passed' => true,
        ]);

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $studentFail->id,
            'score' => 3.0,
            'correct_answers' => 3,
            'total_questions' => 10,
            'is_passed' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard', [
            'tab' => 'attempts',
            'search' => '>=8',
        ]));
        $response->assertOk();
        $response->assertSee('Sinh Vien Dat');
        $response->assertDontSee('Sinh Vien Truot');
    }

    /**
     * admin xem trang ket qua chi tiet cua bai quiz
     */
    public function test_admin_can_view_quiz_results_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['name' => 'Le Van Tam', 'role' => 'student']);
        $quiz = Quiz::create([
            'teacher_id' => $admin->id,
            'title' => 'Kiem Tra Thuong Xuyen 1',
            'type' => 'quiz',
            'duration_minutes' => 20,
            'passing_score' => 5.0,
            'status' => 'approved',
        ]);

        QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $student->id,
            'score' => 8.0,
            'correct_answers' => 8,
            'total_questions' => 10,
            'is_passed' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.quizzes.results', $quiz->id));
        $response->assertOk();
        $response->assertSee('Kiem Tra Thuong Xuyen 1');
        $response->assertSee('Le Van Tam');
        $response->assertSee('8.0');
    }

    /**
     * admin xoa tai khoan nguoi dung thanh cong
     */
    public function test_admin_can_delete_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create([
            'name' => 'Nguoi Dung Sap Bi Xoa',
            'email' => 'deluser@example.com',
            'role' => 'student',
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $student));
        $response->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $student->id]);
    }

    /**
     * admin khong the tu xoa chinh minh
     */
    public function test_admin_cannot_delete_self(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $admin));
        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    /**
     * admin khong the xoa admin khac
     */
    public function test_admin_cannot_delete_another_admin(): void
    {
        $admin1 = User::factory()->create(['role' => 'admin']);
        $admin2 = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin1)->delete(route('admin.users.destroy', $admin2));
        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin2->id]);
    }

    /**
     * nguoi dung thuong khong the xoa tai khoan
     */
    public function test_non_admin_cannot_delete_user(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $otherUser = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($student)->delete(route('admin.users.destroy', $otherUser));
        $response->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $otherUser->id]);
    }

    /**
     * Admin có thể truy cập giao diện quản lý câu hỏi bài kiểm tra với bố cục grid chuẩn
     */
    public function test_admin_can_access_quiz_questions_page_with_proper_grid_layout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $quiz = Quiz::create([
            'teacher_id' => $admin->id,
            'title' => 'Đề thi trắc nghiệm mẫu cho Admin',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.quizzes.questions', $quiz->id));
        $response->assertOk();
        $response->assertSee('grid grid-cols-1 lg:grid-cols-12 gap-8');
        $response->assertSee('lg:col-span-5 space-y-6');
        $response->assertSee('lg:col-span-7 space-y-4');
        $response->assertSee('Thêm 1 câu');
        $response->assertSee('Tạo bằng AI');
    }

    /**
     * Admin panel & giảng viên phân trang khóa học và quiz để không tải quá nhiều bản ghi cùng lúc
     */
    public function test_admin_courses_and_quizzes_are_paginated_for_performance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        for ($i = 1; $i <= 25; $i++) {
            Course::create([
                'teacher_id' => $teacher->id,
                'title' => sprintf('Khoa hoc phan trang %02d', $i),
                'status' => 'approved',
            ]);
            Quiz::create([
                'teacher_id' => $teacher->id,
                'title' => sprintf('Quiz phan trang %02d', $i),
                'status' => 'approved',
            ]);
        }

        // Trang Quản lý Khóa học / Bài học tải 20 mục/trang
        $coursesRes = $this->actingAs($admin)->get(route('admin.courses.index'));
        $coursesRes->assertOk()
            ->assertSee('Khoa hoc phan trang 25')
            ->assertDontSee('Khoa hoc phan trang 01')
            ->assertSee('page=2');

        $this->actingAs($admin)->get(route('admin.courses.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Khoa hoc phan trang 01');

        // Dashboard tab courses tải 15 mục/trang và giữ ?tab=courses khi qua trang 2
        $dashCourses = $this->actingAs($admin)->get(route('admin.dashboard', ['tab' => 'courses']));
        $dashCourses->assertOk()
            ->assertSee('Khoa hoc phan trang 25')
            ->assertDontSee('Khoa hoc phan trang 01')
            ->assertSee('tab=courses');

        // Trang Quản lý Quizzes tải 20 mục/trang
        $quizzesRes = $this->actingAs($admin)->get(route('admin.quizzes.index'));
        $quizzesRes->assertOk()
            ->assertSee('Quiz phan trang 25')
            ->assertDontSee('Quiz phan trang 01')
            ->assertSee('page=2');

        // Dashboard giảng viên phân trang khóa học (15 mục/trang)
        $teacherDash = $this->actingAs($teacher)->get(route('instructor.dashboard', ['tab' => 'courses']));
        $teacherDash->assertOk()
            ->assertSee('Khoa hoc phan trang 25')
            ->assertDontSee('Khoa hoc phan trang 01');
    }
}
