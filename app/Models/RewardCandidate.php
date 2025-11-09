<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RewardCandidate extends Model
{
    protected $fillable = [
        'user_id', 'reason', 'status', 'approved_by', 'issued_at', 'reward_data'
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'reward_data' => 'array'
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
