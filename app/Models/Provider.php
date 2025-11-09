<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Provider extends Model
{
    protected $fillable = [
        'handle', 'display_name', 'location_text', 'is_claimed', 
        'community_member_count', 'rating_positive_pct', 'reviews_count', 
        'gallery_preview', 'meta'
    ];

    protected $casts = [
        'is_claimed' => 'boolean',
        'meta' => 'array',
        'rating_positive_pct' => 'decimal:2'
    ];

    // Relationships
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function votesSnapshots(): HasMany
    {
        return $this->hasMany(ProviderVotesSnapshot::class);
    }

    // Helper methods
    public function hasGlamJuryApproval(): bool
    {
        return $this->rating_positive_pct >= 80.00;
    }

    public function getSlayedPercentage(): float
    {
        $totalVotes = $this->reviews()
            ->join('review_votes', 'reviews.id', '=', 'review_votes.review_id')
            ->count();

        if ($totalVotes === 0) return 0;

        $slayedVotes = $this->reviews()
            ->join('review_votes', 'reviews.id', '=', 'review_votes.review_id')
            ->where('review_votes.vote', 'slayed')
            ->count();

        return round(($slayedVotes / $totalVotes) * 100, 2);
    }

    public function updateRatingCache(): void
    {
        $this->rating_positive_pct = $this->getSlayedPercentage();
        $this->save();
    }
}
