<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class FeatureFlagSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $flags = [
            [
                'key' => 'vip_upgrade_enabled',
                'value' => ['enabled' => true],
                'description' => 'Enable VIP upgrade functionality'
            ],
            [
                'key' => 'points_system_enabled',
                'value' => ['enabled' => true],
                'description' => 'Enable points and badges system'
            ],
            [
                'key' => 'weekly_featured_enabled',
                'value' => ['enabled' => true],
                'description' => 'Enable weekly featured providers'
            ],
            [
                'key' => 'trending_feed_weights',
                'value' => [
                    'enabled' => true,
                    'recent_weight' => 0.3,
                    'votes_weight' => 0.4,
                    'comments_weight' => 0.2,
                    'likes_weight' => 0.1
                ],
                'description' => 'Weights for trending feed algorithm'
            ],
            [
                'key' => 'current_featured_type',
                'value' => ['value' => 'spa'],
                'description' => 'Current provider type featured this week'
            ],
            [
                'key' => 'points_multipliers',
                'value' => [
                    'enabled' => false,
                    'weekend_multiplier' => 1.5,
                    'vip_multiplier' => 1.2
                ],
                'description' => 'Point multipliers for special events'
            ],
            [
                'key' => 'review_verification_required',
                'value' => ['enabled' => false],
                'description' => 'Require verification for all reviews'
            ],
            [
                'key' => 'auto_approve_provider_claims',
                'value' => ['enabled' => true],
                'description' => 'Auto-approve provider claims (MVP only)'
            ]
        ];

        foreach ($flags as $flag) {
            \App\Models\FeatureFlag::create($flag);
        }
    }
}
