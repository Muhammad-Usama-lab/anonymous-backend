<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeatureFlag extends Model
{
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'key', 'value', 'description'
    ];

    protected $casts = [
        'value' => 'array'
    ];

    public static function isEnabled(string $key, bool $default = false): bool
    {
        $flag = self::find($key);
        if (!$flag) return $default;
        
        return $flag->value['enabled'] ?? $default;
    }

    public static function getValue(string $key, $default = null)
    {
        $flag = self::find($key);
        if (!$flag) return $default;
        
        return $flag->value['value'] ?? $default;
    }

    // Relationships
    public function history(): HasMany
    {
        return $this->hasMany(FeatureFlagHistory::class, 'feature_flag_key', 'key');
    }

    public function abTests(): HasMany
    {
        return $this->hasMany(ABTest::class, 'feature_flag_key', 'key');
    }
}
