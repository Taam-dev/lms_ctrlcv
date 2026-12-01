<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Challenge extends Model
{
    use HasFactory;

    /**
     * Danh sách đầy đủ ngôn ngữ lập trình hỗ trợ cho thử thách.
     *
     * @var array<string, array{name: string, short: string, live_judge: bool, badge_class: string}>
     */
    public const array LANGUAGES = [
        'javascript' => [
            'name' => 'JavaScript',
            'short' => 'JS',
            'live_judge' => true,
            'badge_class' => 'bg-amber-50 text-amber-800 border-amber-200',
        ],
        'python' => [
            'name' => 'Python',
            'short' => 'PY',
            'live_judge' => true,
            'badge_class' => 'bg-sky-50 text-sky-800 border-sky-200',
        ],
        'php' => [
            'name' => 'PHP',
            'short' => 'PHP',
            'live_judge' => true,
            'badge_class' => 'bg-indigo-50 text-indigo-800 border-indigo-200',
        ],
        'typescript' => [
            'name' => 'TypeScript',
            'short' => 'TS',
            'live_judge' => true,
            'badge_class' => 'bg-blue-50 text-blue-800 border-blue-200',
        ],
        'cpp' => [
            'name' => 'C++',
            'short' => 'C++',
            'live_judge' => false,
            'badge_class' => 'bg-blue-50 text-blue-900 border-blue-200',
        ],
        'c' => [
            'name' => 'C',
            'short' => 'C',
            'live_judge' => false,
            'badge_class' => 'bg-slate-100 text-slate-800 border-slate-200',
        ],
        'java' => [
            'name' => 'Java',
            'short' => 'JAVA',
            'live_judge' => false,
            'badge_class' => 'bg-orange-50 text-orange-800 border-orange-200',
        ],
        'csharp' => [
            'name' => 'C#',
            'short' => 'C#',
            'live_judge' => false,
            'badge_class' => 'bg-purple-50 text-purple-800 border-purple-200',
        ],
        'go' => [
            'name' => 'Go',
            'short' => 'GO',
            'live_judge' => false,
            'badge_class' => 'bg-cyan-50 text-cyan-800 border-cyan-200',
        ],
        'rust' => [
            'name' => 'Rust',
            'short' => 'RS',
            'live_judge' => false,
            'badge_class' => 'bg-orange-50 text-orange-900 border-orange-200',
        ],
        'ruby' => [
            'name' => 'Ruby',
            'short' => 'RB',
            'live_judge' => false,
            'badge_class' => 'bg-rose-50 text-rose-800 border-rose-200',
        ],
        'swift' => [
            'name' => 'Swift',
            'short' => 'SWIFT',
            'live_judge' => false,
            'badge_class' => 'bg-orange-50 text-orange-700 border-orange-200',
        ],
        'kotlin' => [
            'name' => 'Kotlin',
            'short' => 'KT',
            'live_judge' => false,
            'badge_class' => 'bg-violet-50 text-violet-800 border-violet-200',
        ],
        'dart' => [
            'name' => 'Dart',
            'short' => 'DART',
            'live_judge' => false,
            'badge_class' => 'bg-sky-50 text-sky-900 border-sky-200',
        ],
        'sql' => [
            'name' => 'SQL',
            'short' => 'SQL',
            'live_judge' => false,
            'badge_class' => 'bg-teal-50 text-teal-800 border-teal-200',
        ],
    ];

    protected $fillable = [
        'title',
        'slug',
        'difficulty',
        'category',
        'language',
        'description',
        'constraints',
        'input_format',
        'output_format',
        'sample_input',
        'sample_output',
        'starter_code',
        'test_cases',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'test_cases' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Automatically ensure a unique slug when creating/saving if missing.
     */
    protected static function booted(): void
    {
        static::creating(function (self $challenge): void {
            if (empty($challenge->slug)) {
                $base = Str::slug($challenge->title) ?: 'challenge';
                $slug = $base;
                $suffix = 1;
                while (static::where('slug', $slug)->exists()) {
                    $slug = $base.'-'.$suffix++;
                }
                $challenge->slug = $slug;
            }
            if (empty($challenge->language) || ! isset(self::LANGUAGES[$challenge->language])) {
                $challenge->language = 'javascript';
            }
        });
    }

    /**
     * Người tạo thử thách (Quản trị viên).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Danh sách lượt nộp bài cho thử thách này.
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(ChallengeSubmission::class)->latest();
    }

    /**
     * Lấy danh sách test case hiển thị công khai (sample).
     *
     * @return array<int, array<string, mixed>>
     */
    public function sampleTestCases(): array
    {
        $cases = collect($this->test_cases ?? [])
            ->filter(fn (mixed $case): bool => is_array($case) && ! empty($case['is_sample']))
            ->values()
            ->all();

        if (empty($cases) && ! empty($this->test_cases) && is_array($this->test_cases[0] ?? null)) {
            return [$this->test_cases[0]];
        }

        return $cases;
    }

    /**
     * Kiểm tra người dùng đã giải thành công thử thách này chưa.
     */
    public function isSolvedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->submissions()
            ->where('user_id', $user->id)
            ->where('is_passed', true)
            ->exists();
    }

    /**
     * Lấy thông tin siêu dữ liệu của ngôn ngữ lập trình của Challenge.
     *
     * @return array{name: string, short: string, live_judge: bool, badge_class: string}
     */
    public function getLanguageMetaAttribute(): array
    {
        $key = $this->language ?: 'javascript';

        return self::LANGUAGES[$key] ?? self::LANGUAGES['javascript'];
    }

    /**
     * Tên hiển thị chuẩn của ngôn ngữ lập trình.
     */
    public function getLanguageNameAttribute(): string
    {
        return $this->language_meta['name'];
    }

    /**
     * Code mẫu khởi tạo tương ứng theo từng ngôn ngữ lập trình.
     */
    public static function defaultStarterCode(string $language): string
    {
        return match ($language) {
            'python' => "def solve(raw_input: str):\n    lines = raw_input.strip().splitlines()\n    # Viết lời giải Python tại đây\n    return \"\"\n",
            'php' => "<?php\n\nfunction solve(string \$input): string\n{\n    \$lines = explode(\"\\n\", trim(\$input));\n    // Viết lời giải PHP tại đây\n    return '';\n}\n",
            'typescript' => "function solve(input: string): string | number {\n    const lines: string[] = input.trim().split('\\n');\n    // Viết lời giải TypeScript tại đây\n    return '';\n}\n",
            'cpp' => "#include <iostream>\nusing namespace std;\n\nint main() {\n    // Viết lời giải C++ tại đây\n    return 0;\n}\n",
            'c' => "#include <stdio.h>\n\nint main() {\n    // Viết lời giải C tại đây\n    return 0;\n}\n",
            'java' => "import java.util.*;\n\npublic class Main {\n    public static void main(String[] args) {\n        Scanner sc = new Scanner(System.in);\n    }\n}\n",
            'csharp' => "using System;\n\nclass Program {\n    static void Main() {\n        // Viết lời giải C# tại đây\n    }\n}\n",
            'go' => "package main\n\nimport \"fmt\"\n\nfunc main() {\n    // Viết lời giải Go tại đây\n    _ = fmt.Sprint()\n}\n",
            'rust' => "use std::io::{self, Read};\n\nfn main() {\n    let mut input = String::new();\n    let _ = io::stdin().read_to_string(&mut input);\n}\n",
            'ruby' => "def solve(input)\n  lines = input.strip.split(\"\\n\")\nend\n",
            'swift' => "import Foundation\n\n// Viết lời giải Swift tại đây\n",
            'kotlin' => "fun main() {\n    // Viết lời giải Kotlin tại đây\n}\n",
            'dart' => "void main() {\n  // Viết lời giải Dart tại đây\n}\n",
            'sql' => "-- Viết truy vấn SQL tại đây\nSELECT 1;\n",
            default => "function solve(input) {\n    const lines = input.trim().split('\\n');\n    // Viết lời giải JavaScript tại đây\n    \n}\n",
        };
    }

    /**
     * Nhãn độ khó tiếng Việt.
     */
    public function getDifficultyLabelAttribute(): string
    {
        return match ($this->difficulty) {
            'hard' => 'Khó',
            'medium' => 'Trung bình',
            default => 'Dễ',
        };
    }

    /**
     * Mã lớp CSS màu sắc theo độ khó.
     */
    public function getDifficultyBadgeClassAttribute(): string
    {
        return match ($this->difficulty) {
            'hard' => 'bg-rose-500/15 text-rose-400 border-rose-500/30',
            'medium' => 'bg-amber-500/15 text-amber-400 border-amber-500/30',
            default => 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
        };
    }
}
