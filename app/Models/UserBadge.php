<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBadge extends Model
{
    protected $fillable = [
        'user_id', 'badge_code', 'granted_at'
    ];

    protected $casts = [
        'granted_at' => 'datetime'
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Badge constants
    public const BADGE_BENCH_BEGINNER = 'bench_beginner';
    public const BADGE_GLAM_JUROR = 'glam_juror';
    public const BADGE_COURT_CORRESPONDENT = 'court_correspondent';
    public const BADGE_SENIOR_COUNCIL = 'senior_council';
    public const BADGE_BEAUTY_MAGISTRATE = 'beauty_magistrate';
    public const BADGE_GLAM_JUDGE = 'glam_judge';

    public static function getBadgeInfo(string $badgeCode): array
    {
        return match($badgeCode) {
            self::BADGE_BENCH_BEGINNER => [
                'name' => 'Bench Beginner',
                'description' => 'Welcome to GlamJury!',
                'min_points' => 0
            ],
            self::BADGE_GLAM_JUROR => [
                'name' => 'Glam Juror',
                'description' => 'Active community member',
                'min_points' => 200
            ],
            self::BADGE_COURT_CORRESPONDENT => [
                'name' => 'Court Correspondent',
                'description' => 'Experienced reviewer',
                'min_points' => 500
            ],
            self::BADGE_SENIOR_COUNCIL => [
                'name' => 'Senior Council',
                'description' => 'Trusted community voice',
                'min_points' => 1000
            ],
            self::BADGE_BEAUTY_MAGISTRATE => [
                'name' => 'Beauty Magistrate',
                'description' => 'Expert reviewer',
                'min_points' => 2000
            ],
            self::BADGE_GLAM_JUDGE => [
                'name' => 'Glam Judge',
                'description' => 'Ultimate authority',
                'min_points' => 5000
            ],
            default => [
                'name' => 'Unknown Badge',
                'description' => '',
                'min_points' => 0
            ]
        };
    }
}
