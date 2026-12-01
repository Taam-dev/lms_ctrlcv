<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Số lượng thử thách cần hoàn thành để mở khóa viền avatar phát sáng.
     */
    public const int GLOW_FRAME_REQUIRED_CHALLENGES = 5;

    /**
     * Bộ nhớ tạm trong phiên request tránh truy vấn lặp lại số bài đã giải.
     */
    protected ?int $solvedChallengesCountCache = null;

    // khai báo các trường cho phép điền dữ liệu, nhớ thêm role vào ko là lỗi mass assignment
    protected $fillable = [
        'name',
        'email',
        'password',
        'role', // thêm role vô đây để tí nữa phân quyền admin/teacher/student
        'avatar',
        'avatar_frame',
        'avatar_frame_color',
        'google_id',
        'balance',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'balance' => 'integer',
        ];
    }

    // 1 giảng viên thì tạo đc nhiều khóa học
    public function courses()
    {
        return $this->hasMany(Course::class, 'teacher_id');
    }

    // 1 sinh viên thì đăng ký học đc nhiều khóa
    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    // giảng viên tạo các bài quiz
    public function quizzes()
    {
        return $this->hasMany(Quiz::class, 'teacher_id');
    }

    // học viên làm các bài quiz
    public function quizAttempts()
    {
        return $this->hasMany(QuizAttempt::class, 'student_id');
    }

    // các bài giảng học viên đã hoàn thành
    public function lessonCompletions()
    {
        return $this->hasMany(LessonCompletion::class, 'student_id');
    }

    /**
     * Các đánh giá khóa học do người dùng thực hiện
     */
    public function courseReviews(): HasMany
    {
        return $this->hasMany(CourseReview::class, 'user_id');
    }

    /**
     * Lịch sử giao dịch ví tiền của người dùng
     */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'user_id');
    }

    /**
     * Định dạng số dư ví tiền theo đơn vị VNĐ
     */
    public function getFormattedBalanceAttribute(): string
    {
        return number_format($this->balance ?? 0, 0, ',', '.').' đ';
    }

    /**
     * Lấy đường dẫn URL của avatar nếu tồn tại trong storage.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (empty($this->avatar)) {
            return null;
        }

        if (str_starts_with($this->avatar, 'http://') || str_starts_with($this->avatar, 'https://')) {
            return $this->avatar;
        }

        if (Storage::disk('public')->exists($this->avatar) || file_exists(public_path('storage/'.$this->avatar))) {
            return asset('storage/'.$this->avatar);
        }

        return null;
    }

    /**
     * Kiểm tra người dùng có quyền Giảng viên (Teacher / GV)
     */
    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    /**
     * Alias kiểm tra quyền Giảng viên để tương thích ngược
     */
    public function isInstructor(): bool
    {
        return $this->isTeacher();
    }

    /**
     * Kiểm tra người dùng có quyền Quản trị viên (Admin)
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Kiểm tra người dùng có phải là Học viên (Student)
     */
    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /**
     * Nhãn hiển thị vai trò người dùng tiếng Việt
     */
    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'admin' => 'Quản trị viên',
            'teacher' => 'Giảng viên',
            default => 'Học viên',
        };
    }

    /**
     * Danh sách thông báo trong hệ thống
     */
    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class)->latest();
    }

    /**
     * Đếm số lượng thông báo chưa đọc
     */
    public function unreadNotificationsCount(): int
    {
        return $this->appNotifications()->whereNull('read_at')->count();
    }

    /**
     * Kiểm tra quyền tạo/quản lý bộ câu hỏi và phòng chơi Minigame (Admin hoặc Giảng viên)
     */
    public function canManageMinigames(): bool
    {
        return $this->isAdmin() || $this->isTeacher();
    }

    /**
     * Kiểm tra quyền đăng và quản lý tài liệu trong Kho Tài Liệu (Admin hoặc Giảng viên)
     */
    public function canManageDocuments(): bool
    {
        return $this->isAdmin() || $this->isTeacher();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'user_id');
    }

    public function minigameQuizzes(): HasMany
    {
        return $this->hasMany(MinigameQuiz::class, 'user_id');
    }

    public function hostedMinigameRooms(): HasMany
    {
        return $this->hasMany(MinigameRoom::class, 'host_id');
    }

    public function minigameParticipations(): HasMany
    {
        return $this->hasMany(MinigameParticipant::class, 'user_id');
    }

    /**
     * Lịch sử nộp bài thử thách lập trình.
     */
    public function challengeSubmissions(): HasMany
    {
        return $this->hasMany(ChallengeSubmission::class, 'user_id');
    }

    /**
     * Số lượng thử thách khác nhau mà người dùng đã hoàn thành.
     */
    public function solvedChallengesCount(): int
    {
        if ($this->solvedChallengesCountCache !== null) {
            return $this->solvedChallengesCountCache;
        }

        if (! $this->exists) {
            return 0;
        }

        $this->solvedChallengesCountCache = (int) $this->challengeSubmissions()
            ->where('is_passed', true)
            ->distinct('challenge_id')
            ->count('challenge_id');

        return $this->solvedChallengesCountCache;
    }

    /**
     * Xóa bộ nhớ tạm đếm số bài đã giải (dùng sau khi vừa nộp bài thành công).
     */
    public function forgetChallengeProgressCache(): void
    {
        $this->solvedChallengesCountCache = null;
    }

    /**
     * Kiểm tra người dùng đã mở khóa viền avatar phát sáng hay chưa.
     */
    public function hasUnlockedGlowFrame(): bool
    {
        return $this->solvedChallengesCount() >= self::GLOW_FRAME_REQUIRED_CHALLENGES;
    }

    /**
     * Kiểm tra người dùng đang bật viền avatar phát sáng (và hợp lệ).
     */
    public function hasActiveGlowFrame(): bool
    {
        if (($this->avatar_frame ?? 'none') !== 'glow') {
            return false;
        }

        return $this->hasUnlockedGlowFrame();
    }

    /**
     * Lấy mã màu HEX hợp lệ cho viền phát sáng avatar.
     */
    public function getAvatarGlowColorAttribute(): string
    {
        $color = (string) ($this->avatar_frame_color ?? '#ec4899');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '#ec4899';
    }

    /**
     * Trả về chuỗi CSS inline tạo hiệu ứng phát sáng quanh avatar khi được kích hoạt.
     */
    public function getAvatarFrameStyleAttribute(): string
    {
        if (! $this->hasActiveGlowFrame()) {
            return '';
        }

        $color = $this->avatar_glow_color;

        return sprintf(
            '--avatar-glow-color:%1$s; border:2px solid %1$s; box-shadow:0 0 0 2px %1$s44, 0 0 12px %1$s, 0 0 22px %1$s88;',
            $color
        );
    }

    /**
     * Chuẩn hóa dữ liệu người dùng cho bộ chọn tìm kiếm ở Admin.
     *
     * @return array<string, mixed>
     */
    public function toPickerOption(): array
    {
        $role = (string) ($this->role ?? 'student');
        $roleLabel = match ($role) {
            'admin' => 'Admin',
            'teacher' => 'Giảng viên',
            default => 'Học viên',
        };
        $trimmedName = trim((string) $this->name);
        $displayName = $trimmedName !== '' ? $trimmedName : 'Người dùng #'.$this->id;

        return [
            'id' => (int) $this->id,
            'name' => $displayName,
            'email' => (string) $this->email,
            'role' => $role,
            'role_label' => $roleLabel,
            'label' => $displayName,
            'sublabel' => (string) $this->email,
            'badge' => $roleLabel,
            'badge_tone' => $role === 'admin' ? 'pink' : 'slate',
            'trigger_text' => "{$displayName} ({$roleLabel} - {$this->email})",
            'avatar_url' => $this->avatar_url,
            'initial' => mb_strtoupper(mb_substr($displayName, 0, 1, 'UTF-8'), 'UTF-8'),
        ];
    }

    /**
     * Lấy danh sách gọn ban đầu cho ô chọn tác giả/giảng viên có thanh tìm kiếm.
     *
     * @return array{options: array<int, array<string, mixed>>, total_count: int, selected: ?array<string, mixed>}
     */
    public static function staffPickerData(?int $selectedId = null, int $limit = 30): array
    {
        $baseQuery = static::whereIn('role', ['teacher', 'admin']);
        $totalCount = (clone $baseQuery)->count();

        $staff = $baseQuery
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email', 'role', 'avatar', 'avatar_frame', 'avatar_frame_color']);

        $options = $staff->map(fn (self $u): array => $u->toPickerOption())->values()->all();
        $selectedOption = null;

        if ($selectedId !== null && $selectedId > 0) {
            foreach ($options as $opt) {
                if ($opt['id'] === $selectedId) {
                    $selectedOption = $opt;
                    break;
                }
            }

            if ($selectedOption === null) {
                $selectedUser = static::find($selectedId, ['id', 'name', 'email', 'role', 'avatar', 'avatar_frame', 'avatar_frame_color']);
                if ($selectedUser !== null) {
                    $selectedOption = $selectedUser->toPickerOption();
                    array_unshift($options, $selectedOption);
                }
            }
        }

        return [
            'options' => $options,
            'total_count' => $totalCount,
            'selected' => $selectedOption,
        ];
    }
}
