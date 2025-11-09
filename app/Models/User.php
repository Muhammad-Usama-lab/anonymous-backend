<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laravel\Lumen\Auth\Authorizable;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class User extends Model implements AuthenticatableContract, AuthorizableContract, JWTSubject
{
    use Authenticatable, Authorizable, HasFactory;

    protected $fillable = [
        'username', 'email', 'password', 'role', 'bio', 'avatar', 'vip_until', 'join_date', 'banned_until'
    ];

    protected $hidden = [
        'password', 'remember_token'
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'join_date' => 'datetime',
        'vip_until' => 'datetime',
        'banned_until' => 'datetime',
        'is_banned' => 'boolean',
    ];

    // JWT implementation
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            'role' => $this->role,
            'username' => $this->username
        ];
    }

    // Relationships
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function reviewVotes(): HasMany
    {
        return $this->hasMany(ReviewVote::class);
    }

    public function reviewLikes(): BelongsToMany
    {
        return $this->belongsToMany(Review::class, 'review_likes');
    }

    public function reviewComments(): HasMany
    {
        return $this->hasMany(ReviewComment::class);
    }

    public function pointEvents(): HasMany
    {
        return $this->hasMany(PointEvent::class);
    }

    public function badges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    public function monthlySummaries(): HasMany
    {
        return $this->hasMany(UserMonthlySummary::class);
    }

    public function rewardCandidates(): HasMany
    {
        return $this->hasMany(RewardCandidate::class);
    }

    // Helper methods
    public function isVip(): bool
    {
        return $this->vip_until && $this->vip_until->isFuture();
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function getCurrentBadge(): ?string
    {
        $points = $this->points_total;
        
        if ($points >= 5000) return 'glam_judge';
        if ($points >= 2000) return 'beauty_magistrate';
        if ($points >= 1000) return 'senior_council';
        if ($points >= 500) return 'court_correspondent';
        if ($points >= 200) return 'glam_juror';
        
        return 'bench_beginner';
    }
}
