<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Review extends Model
{
    protected $fillable = [
        'user_id', 'provider_id', 'body', 'media_local_uri', 
        'is_verified_evidence', 'service_date', 'professionalism_rating',
        'quality_rating', 'value_rating', 'communication_rating', 
        'status', 'meta', 'is_verified', 'flag_count', 'is_hidden',
        'last_edited_at', 'edit_reason'
    ];

    protected $casts = [
        'is_verified_evidence' => 'boolean',
        'service_date' => 'date',
        'meta' => 'array',
        'is_verified' => 'boolean',
        'is_hidden' => 'boolean',
        'last_edited_at' => 'datetime'
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ReviewVote::class);
    }

    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'review_likes');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ReviewComment::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ReviewMedia::class);
    }

    public function flags(): HasMany
    {
        return $this->hasMany(ReviewFlag::class);
    }

    // Helper methods
    public function getSlayedVotesCount(): int
    {
        return $this->votes()->where('vote', 'slayed')->count();
    }

    public function getPlayedVotesCount(): int
    {
        return $this->votes()->where('vote', 'played')->count();
    }

    public function getVotePercentage(): float
    {
        $total = $this->votes()->count();
        if ($total === 0) return 0;
        
        $slayed = $this->getSlayedVotesCount();
        return round(($slayed / $total) * 100, 2);
    }

    public function getLikesCount(): int
    {
        return $this->likes()->count();
    }

    public function getCommentsCount(): int
    {
        return $this->comments()->count();
    }

    public function getAverageRating(): ?float
    {
        $ratings = array_filter([
            $this->professionalism_rating,
            $this->quality_rating,
            $this->value_rating,
            $this->communication_rating
        ]);

        if (empty($ratings)) return null;

        return round(array_sum($ratings) / count($ratings), 1);
    }
}
