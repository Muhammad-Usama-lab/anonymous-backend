<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointEvent extends Model
{
    protected $fillable = [
        'user_id', 'action', 'points', 'meta'
    ];

    protected $casts = [
        'meta' => 'array'
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Action constants
    public const ACTION_REVIEW_SUBMIT = 'review_submit';
    public const ACTION_REVIEW_VERIFIED = 'review_verified';
    public const ACTION_SOCIAL_SHARE = 'social_share';
    public const ACTION_REFERRAL = 'referral';
    public const ACTION_INTERACTION = 'interaction';
    public const ACTION_VIP_SIGNUP = 'vip_signup';
    public const ACTION_COMMENT = 'comment';
    public const ACTION_LIKE = 'like';

    public static function getPointsForAction(string $action): int
    {
        return match($action) {
            self::ACTION_REVIEW_SUBMIT => env('POINTS_REVIEW_SUBMIT', 100),
            self::ACTION_REVIEW_VERIFIED => env('POINTS_REVIEW_VERIFIED', 150),
            self::ACTION_SOCIAL_SHARE => env('POINTS_SOCIAL_SHARE', 50),
            self::ACTION_REFERRAL => env('POINTS_REFERRAL', 70),
            self::ACTION_INTERACTION => env('POINTS_INTERACTION', 25),
            self::ACTION_VIP_SIGNUP => env('POINTS_VIP_SIGNUP', 200),
            self::ACTION_COMMENT => env('POINTS_COMMENT', 5),
            self::ACTION_LIKE => env('POINTS_LIKE', 1),
            default => 0
        };
    }
}
