<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\LessonCompletion;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Hiển thị trang hồ sơ công khai của người dùng (Giảng viên / Học viên / Quản trị viên)
     */
    public function show(User $user): View
    {
        $courses = collect();
        $totalStudents = 0;
        $averageCourseRating = 0.0;
        $totalReviewsReceived = 0;

        // Nếu là giảng viên hoặc tài khoản có khóa học
        if ($user->isTeacher() || $user->courses()->exists()) {
            $courses = Course::where('teacher_id', $user->id)
                ->where('status', 'approved')
                ->with(['teacher'])
                ->withCount(['lessons', 'reviews'])
                ->withAvg('reviews', 'rating')
                ->latest()
                ->get();

            $courseIds = $courses->pluck('id');
            if ($courseIds->isNotEmpty()) {
                $totalStudents = Enrollment::whereIn('course_id', $courseIds)
                    ->distinct('student_id')
                    ->count('student_id');

                $reviewsQuery = CourseReview::whereIn('course_id', $courseIds);
                $totalReviewsReceived = (clone $reviewsQuery)->count();
                $averageCourseRating = round((float) ((clone $reviewsQuery)->avg('rating') ?? 0), 1);
            }

            // Gắn thông tin tiến độ / trạng thái đã học của người dùng hiện tại (nếu đã đăng nhập)
            if (Auth::check()) {
                $currentUserId = Auth::id();
                $enrollments = Enrollment::where('student_id', $currentUserId)
                    ->whereIn('course_id', $courseIds)
                    ->get(['course_id', 'price_paid', 'created_at'])
                    ->keyBy('course_id');

                $completedCounts = LessonCompletion::where('student_id', $currentUserId)
                    ->whereIn('course_id', $courseIds)
                    ->groupBy('course_id')
                    ->selectRaw('course_id, count(*) as total_completed')
                    ->pluck('total_completed', 'course_id');

                foreach ($courses as $c) {
                    $enrollment = $enrollments->get($c->id);
                    $c->is_enrolled = (bool) $enrollment;
                    $c->purchased_price = $enrollment?->price_paid;
                    $completed = (int) ($completedCounts[$c->id] ?? 0);
                    $c->completed_lessons_count = $completed;
                    $totalLessons = $c->lessons_count ?? $c->lessons()->count();
                    $c->progress_percent = ($totalLessons > 0) ? (int) round(($completed / $totalLessons) * 100) : 0;
                }
            }
        }

        // Thống kê hoạt động của học viên
        $enrolledCount = $user->enrollments()->count();
        $completedLessonsCount = $user->lessonCompletions()->count();
        $quizAttemptsCount = $user->quizAttempts()->count();
        $enrolledCourses = (Auth::check() && Auth::id() === $user->id)
            ? $this->getEnrolledCoursesForUser($user)
            : collect();

        // Các đánh giá / nhận xét gần đây do người này viết
        $userReviews = $user->courseReviews()
            ->with(['course.teacher'])
            ->latest()
            ->take(6)
            ->get();

        return view('profile.show', compact(
            'user',
            'courses',
            'totalStudents',
            'averageCourseRating',
            'totalReviewsReceived',
            'enrolledCount',
            'completedLessonsCount',
            'quizAttemptsCount',
            'enrolledCourses',
            'userReviews'
        ));
    }

    /**
     * Display the user's profile form along with their enrolled courses.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('profile.edit', [
            'user' => $user,
            'enrolledCourses' => $this->getEnrolledCoursesForUser($user),
            'solvedChallengesCount' => $user->solvedChallengesCount(),
            'requiredChallengesCount' => User::GLOW_FRAME_REQUIRED_CHALLENGES,
        ]);
    }

    /**
     * Lấy danh sách khóa học người dùng đã đăng ký kèm tiến độ học tập (có phân trang).
     */
    protected function getEnrolledCoursesForUser(User $user, int $perPage = 6): LengthAwarePaginator
    {
        $enrollments = Enrollment::where('student_id', $user->id)
            ->whereHas('course', fn ($q) => $q->where('status', 'approved'))
            ->with([
                'course' => fn ($q) => $q->where('status', 'approved')
                    ->with([
                        'teacher:id,name',
                        'lessons' => fn ($l) => $l->orderBy('order_number'),
                    ])
                    ->withCount('lessons'),
            ])
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'enrolled_page')
            ->withQueryString()
            ->fragment('enrolled-courses');

        $courseIds = $enrollments->getCollection()
            ->pluck('course_id')
            ->filter()
            ->values();

        $completedLessonIds = $courseIds->isNotEmpty()
            ? LessonCompletion::where('student_id', $user->id)
                ->whereIn('course_id', $courseIds)
                ->pluck('lesson_id')
                ->flip()
                ->toArray()
            : [];

        $courses = $enrollments->getCollection()->map(function (Enrollment $enrollment) use ($completedLessonIds) {
            $course = $enrollment->course;
            if (! $course) {
                return null;
            }

            $totalLessons = $course->lessons->count();
            $completedCount = 0;
            $nextLesson = null;

            foreach ($course->lessons as $lesson) {
                if (isset($completedLessonIds[$lesson->id])) {
                    $completedCount++;
                } elseif ($nextLesson === null) {
                    $nextLesson = $lesson;
                }
            }

            $firstLesson = $course->lessons->first();
            $targetLesson = $nextLesson ?? $firstLesson;

            $course->purchased_price = (int) $enrollment->price_paid;
            $course->enrolled_at = $enrollment->created_at;
            $course->completed_lessons_count = $completedCount;
            $course->total_lessons_count = $totalLessons;
            $course->progress_percent = $totalLessons > 0 ? (int) round(($completedCount / $totalLessons) * 100) : 0;
            $course->next_lesson_url = $targetLesson
                ? route('student.lessons.friendly', ['courseId' => $course->id, 'lessonId' => $targetLesson->id])
                : $course->url;

            return $course;
        })->filter()->values();

        return $enrollments->setCollection($courses);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->only(['name', 'email']));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        // Xóa avatar cũ nếu người dùng yêu cầu gỡ bỏ ảnh
        if ($request->boolean('remove_avatar') && $user->avatar) {
            if (Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
            $user->avatar = null;
        }

        // Lưu avatar mới nếu có tải lên (tệp tin hoặc dữ liệu đã crop)
        if ($request->hasFile('avatar')) {
            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
            $path = $request->file('avatar')->store('avatars', 'public');
            $user->avatar = $path;
        } elseif ($request->filled('avatar_cropped_data') && str_starts_with($request->avatar_cropped_data, 'data:image/')) {
            if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
                Storage::disk('public')->delete($user->avatar);
            }
            if (preg_match('/^data:image\/(\w+);base64,/', $request->avatar_cropped_data, $type)) {
                $data = substr($request->avatar_cropped_data, strpos($request->avatar_cropped_data, ',') + 1);
                $decoded = base64_decode($data);
                if ($decoded !== false) {
                    $ext = strtolower($type[1] === 'jpeg' ? 'jpg' : $type[1]);
                    $fileName = 'avatars/'.Str::uuid().'.'.$ext;
                    Storage::disk('public')->put($fileName, $decoded);
                    $user->avatar = $fileName;
                }
            }
        }

        $user->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Cập nhật khung viền avatar (Mặc định hoặc Glow phát sáng khi đã hoàn thành đủ 5 Challenge).
     */
    public function updateAvatarFrame(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'avatar_frame' => ['required', 'string', 'in:none,glow'],
            'avatar_frame_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'avatar_frame.in' => 'Loại khung viền avatar không hợp lệ.',
            'avatar_frame_color.regex' => 'Mã màu viền phải là định dạng HEX hợp lệ (ví dụ #ec4899).',
        ]);

        $user = $request->user();

        if ($validated['avatar_frame'] === 'glow' && ! $user->hasUnlockedGlowFrame()) {
            $message = sprintf(
                'Bạn cần hoàn thành ít nhất %d Challenge để mở khóa khung viền phát sáng này! (Hiện tại: %d/%d)',
                User::GLOW_FRAME_REQUIRED_CHALLENGES,
                $user->solvedChallengesCount(),
                User::GLOW_FRAME_REQUIRED_CHALLENGES
            );

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return Redirect::to(route('profile.edit').'#avatar-frame')
                ->withErrors(['avatar_frame' => $message]);
        }

        $user->avatar_frame = $validated['avatar_frame'];
        if (! empty($validated['avatar_frame_color'])) {
            $user->avatar_frame_color = strtolower($validated['avatar_frame_color']);
        }
        $user->save();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'avatar-frame-updated',
                'avatar_frame' => $user->avatar_frame,
                'avatar_frame_color' => $user->avatar_glow_color,
            ]);
        }

        return Redirect::to(route('profile.edit').'#avatar-frame')
            ->with('status', 'avatar-frame-updated');
    }

    /**
     * Update the user's email address with current password confirmation.
     */
    public function updateEmail(Request $request): RedirectResponse
    {
        $request->validateWithBag('changeEmail', [
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($request->user()->id),
            ],
            'password' => ['required', 'current_password'],
        ], [
            'email.required' => 'Vui lòng nhập địa chỉ email mới.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'email.unique' => 'Email đã được sử dụng',
            'password.required' => 'Vui lòng nhập mật khẩu hiện tại để xác nhận đổi email.',
            'password.current_password' => 'Mật khẩu hiện tại không chính xác.',
        ]);

        $user = $request->user();
        $user->email = $request->email;
        $user->email_verified_at = null;
        $user->save();

        return Redirect::route('profile.edit')->with('status', 'email-updated');
    }

    /**
     * Send password reset link to user's original email.
     */
    public function sendPasswordResetLink(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $status = Password::sendResetLink(['email' => $user->email]);

        $message = $status === Password::RESET_LINK_SENT
            ? 'Đã gửi liên kết đổi mật khẩu về email gốc ('.$user->email.'). Vui lòng kiểm tra hộp thư để đổi lại mật khẩu.'
            : 'Không thể gửi email đặt lại mật khẩu: '.($status ? __($status) : '');

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => $status === Password::RESET_LINK_SENT,
                'message' => $message,
            ]);
        }

        return Redirect::route('profile.edit')
            ->with('status', 'reset-link-sent')
            ->with('reset_message', $message)
            ->with('email_modal_open', true);
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu để xác nhận xóa tài khoản.',
            'password.current_password' => 'Mật khẩu xác nhận không chính xác.',
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
