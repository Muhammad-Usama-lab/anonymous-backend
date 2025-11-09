<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ABTest extends Model
{
    protected $table = 'ab_tests';
    
    protected $fillable = [
        'feature_flag_key', 'name', 'rollout_percentage', 'target_audience', 
        'success_metrics', 'start_date', 'end_date', 'status'
    ];

    protected $casts = [
        'target_audience' => 'array',
        'success_metrics' => 'array',
        'start_date' => 'datetime',
        'end_date' => 'datetime'
    ];

    // Relationships
    public function featureFlag(): BelongsTo
    {
        return $this->belongsTo(FeatureFlag::class, 'feature_flag_key', 'key');
    }

    // Scope for active tests
    public function scopeActive($query)
    {
        return $query->where('status', 'active')
                    ->where('start_date', '<=', now())
                    ->where(function ($q) {
                        $q->whereNull('end_date')->orWhere('end_date', '>', now());
                    });
    }
}