<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeatureFlagHistory extends Model
{
    protected $table = 'feature_flag_history';
    
    protected $fillable = [
        'feature_flag_key', 'changed_by', 'old_value', 'new_value', 'action', 'notes'
    ];

    protected $casts = [
        'old_value' => 'array',
        'new_value' => 'array'
    ];

    // Relationships
    public function featureFlag(): BelongsTo
    {
        return $this->belongsTo(FeatureFlag::class, 'feature_flag_key', 'key');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}