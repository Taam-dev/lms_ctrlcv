<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChallengeSubmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'challenge_id',
        'language',
        'code',
        'passed_count',
        'total_count',
        'is_passed',
        'execution_time_ms',
        'results',
    ];

    protected function casts(): array
    {
        return [
            'passed_count' => 'integer',
            'total_count' => 'integer',
            'is_passed' => 'boolean',
            'execution_time_ms' => 'integer',
            'results' => 'array',
        ];
    }

    /**
     * Người dùng thực hiện bài nộp.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Thử thách tương ứng.
     */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }
}
