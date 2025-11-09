<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProviderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $providers = [
            [
                'handle' => 'bella_beauty_salon',
                'display_name' => 'Bella Beauty Salon',
                'location_text' => 'Downtown Los Angeles, CA',
                'is_claimed' => true,
                'community_member_count' => 1250,
                'rating_positive_pct' => 85.5,
                'reviews_count' => 47
            ],
            [
                'handle' => 'luxe_spa_wellness',
                'display_name' => 'Luxe Spa & Wellness',
                'location_text' => 'Beverly Hills, CA',
                'is_claimed' => true,
                'community_member_count' => 890,
                'rating_positive_pct' => 92.3,
                'reviews_count' => 65
            ],
            [
                'handle' => 'glamour_nails_studio',
                'display_name' => 'Glamour Nails Studio',
                'location_text' => 'Santa Monica, CA',
                'is_claimed' => false,
                'community_member_count' => 456,
                'rating_positive_pct' => 78.2,
                'reviews_count' => 33
            ],
            [
                'handle' => 'serenity_day_spa',
                'display_name' => 'Serenity Day Spa',
                'location_text' => 'Manhattan Beach, CA',
                'is_claimed' => true,
                'community_member_count' => 678,
                'rating_positive_pct' => 88.9,
                'reviews_count' => 54
            ],
            [
                'handle' => 'chic_hair_lounge',
                'display_name' => 'Chic Hair Lounge',
                'location_text' => 'West Hollywood, CA',
                'is_claimed' => false,
                'community_member_count' => 234,
                'rating_positive_pct' => 72.1,
                'reviews_count' => 29
            ],
            [
                'handle' => 'urban_beauty_bar',
                'display_name' => 'Urban Beauty Bar',
                'location_text' => 'Culver City, CA',
                'is_claimed' => true,
                'community_member_count' => 567,
                'rating_positive_pct' => 81.4,
                'reviews_count' => 42
            ],
            [
                'handle' => 'zen_massage_therapy',
                'display_name' => 'Zen Massage Therapy',
                'location_text' => 'Venice Beach, CA',
                'is_claimed' => false,
                'community_member_count' => 123,
                'rating_positive_pct' => 95.2,
                'reviews_count' => 21
            ],
            [
                'handle' => 'elite_skincare_clinic',
                'display_name' => 'Elite Skincare Clinic',
                'location_text' => 'Brentwood, CA',
                'is_claimed' => true,
                'community_member_count' => 789,
                'rating_positive_pct' => 89.7,
                'reviews_count' => 58
            ],
            [
                'handle' => 'diamond_nails_spa',
                'display_name' => 'Diamond Nails & Spa',
                'location_text' => 'Torrance, CA',
                'is_claimed' => false,
                'community_member_count' => 345,
                'rating_positive_pct' => 76.8,
                'reviews_count' => 37
            ],
            [
                'handle' => 'royal_beauty_palace',
                'display_name' => 'Royal Beauty Palace',
                'location_text' => 'Pasadena, CA',
                'is_claimed' => true,
                'community_member_count' => 901,
                'rating_positive_pct' => 83.6,
                'reviews_count' => 72
            ],
            [
                'handle' => 'trendy_cuts_salon',
                'display_name' => 'Trendy Cuts Salon',
                'location_text' => 'Long Beach, CA',
                'is_claimed' => false,
                'community_member_count' => 198,
                'rating_positive_pct' => 69.4,
                'reviews_count' => 18
            ],
            [
                'handle' => 'bliss_wellness_center',
                'display_name' => 'Bliss Wellness Center',
                'location_text' => 'Marina del Rey, CA',
                'is_claimed' => true,
                'community_member_count' => 612,
                'rating_positive_pct' => 91.1,
                'reviews_count' => 45
            ],
            [
                'handle' => 'glow_aesthetics',
                'display_name' => 'Glow Aesthetics',
                'location_text' => 'Redondo Beach, CA',
                'is_claimed' => false,
                'community_member_count' => 287,
                'rating_positive_pct' => 87.3,
                'reviews_count' => 26
            ],
            [
                'handle' => 'pristine_beauty_spa',
                'display_name' => 'Pristine Beauty Spa',
                'location_text' => 'El Segundo, CA',
                'is_claimed' => true,
                'community_member_count' => 534,
                'rating_positive_pct' => 79.9,
                'reviews_count' => 41
            ],
            [
                'handle' => 'radiant_skin_studio',
                'display_name' => 'Radiant Skin Studio',
                'location_text' => 'Manhattan Beach, CA',
                'is_claimed' => false,
                'community_member_count' => 156,
                'rating_positive_pct' => 93.8,
                'reviews_count' => 16
            ]
        ];

        foreach ($providers as $provider) {
            \App\Models\Provider::create($provider);
        }
    }
}
