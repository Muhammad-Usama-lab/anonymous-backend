<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderVotesSnapshot extends Model
{
    protected $table = 'provider_votes_snapshot';

    protected $fillable = [
        'provider_id', 'slayed_count', 'played_count', 'positive_pct', 'week_start'
    ];

    protected $casts = [
        'week_start' => 'date',
        'positive_pct' => 'decimal:2'
    ];

    // Relationships
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
