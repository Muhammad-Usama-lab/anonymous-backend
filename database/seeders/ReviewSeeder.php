<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $reviews = [
            [
                'user_id' => 2, // vip_user_1
                'provider_id' => 1, // Bella Beauty Salon
                'body' => 'Absolutely amazing experience! The staff was professional and friendly. My manicure lasted for weeks and the atmosphere was so relaxing. Definitely worth every penny and I will be coming back soon.',
                'service_date' => '2025-01-13',
                'professionalism_rating' => 5,
                'quality_rating' => 5,
                'value_rating' => 4,
                'communication_rating' => 5,
                'is_verified_evidence' => true,
                'status' => 'published'
            ],
            [
                'user_id' => 8, // user_3
                'provider_id' => 2, // Luxe Spa & Wellness
                'body' => 'The massage was incredible and the facial left my skin glowing. The facilities are top-notch and the staff really knows what they are doing. A bit pricey but totally worth it for special occasions.',
                'service_date' => '2025-01-06',
                'professionalism_rating' => 5,
                'quality_rating' => 5,
                'value_rating' => 3,
                'communication_rating' => 4,
                'is_verified_evidence' => false,
                'status' => 'published'
            ],
            [
                'user_id' => 15, // user_10
                'provider_id' => 3, // Glamour Nails Studio
                'body' => 'Had a disappointing experience here. The nail polish chipped within two days and the staff seemed rushed. Not great value for the price they charge.',
                'service_date' => '2025-01-10',
                'professionalism_rating' => 2,
                'quality_rating' => 2,
                'value_rating' => 2,
                'communication_rating' => 3,
                'is_verified_evidence' => false,
                'status' => 'published'
            ],
            [
                'user_id' => 4, // vip_user_3
                'provider_id' => 4, // Serenity Day Spa
                'body' => 'Perfect day spa experience! The deep tissue massage was exactly what I needed and the hot stone treatment was divine. Clean facilities and excellent customer service throughout.',
                'service_date' => '2025-01-15',
                'professionalism_rating' => 5,
                'quality_rating' => 5,
                'value_rating' => 4,
                'communication_rating' => 5,
                'is_verified_evidence' => true,
                'status' => 'published'
            ],
            [
                'user_id' => 20, // user_15
                'provider_id' => 5, // Chic Hair Lounge
                'body' => 'Mixed feelings about this place. The haircut was okay but not amazing. The stylist was nice but I felt like they could have listened better to what I wanted.',
                'service_date' => '2025-01-03',
                'professionalism_rating' => 3,
                'quality_rating' => 3,
                'value_rating' => 3,
                'communication_rating' => 2,
                'is_verified_evidence' => false,
                'status' => 'published'
            ],
            [
                'user_id' => 3, // vip_user_2
                'provider_id' => 7, // Zen Massage Therapy
                'body' => 'This is hands down the best massage place in the area! The therapist was skilled and the environment is so peaceful. Great prices too. Highly recommend for anyone looking to relax.',
                'service_date' => '2025-01-11',
                'professionalism_rating' => 5,
                'quality_rating' => 5,
                'value_rating' => 5,
                'communication_rating' => 5,
                'is_verified_evidence' => true,
                'status' => 'published'
            ],
            [
                'user_id' => 12, // user_7
                'provider_id' => 8, // Elite Skincare Clinic
                'body' => 'Great results from my facial treatment. The aesthetician was knowledgeable and the products they use are high quality. Booking process was smooth and staff was accommodating.',
                'service_date' => '2025-01-08',
                'professionalism_rating' => 4,
                'quality_rating' => 4,
                'value_rating' => 3,
                'communication_rating' => 4,
                'is_verified_evidence' => false,
                'status' => 'published'
            ],
            [
                'user_id' => 18, // user_13
                'provider_id' => 9, // Diamond Nails & Spa
                'body' => 'Service was slow and the end result was just average. Staff seemed undertrained and the place could use some updating. Probably won\'t return.',
                'service_date' => '2024-12-29',
                'professionalism_rating' => 2,
                'quality_rating' => 3,
                'value_rating' => 2,
                'communication_rating' => 2,
                'is_verified_evidence' => false,
                'status' => 'published'
            ]
        ];

        foreach ($reviews as $reviewData) {
            \App\Models\Review::create($reviewData);
        }

        // Create some votes for the reviews
        $this->createSampleVotes();
    }

    private function createSampleVotes()
    {
        $users = \App\Models\User::where('role', '!=', 'ceo')->pluck('id')->toArray();
        $reviews = \App\Models\Review::all();

        foreach ($reviews as $review) {
            // Randomly assign votes to create variety
            $voterCount = rand(5, 15);
            $selectedUsers = array_rand(array_flip($users), min($voterCount, count($users)));
            
            if (!is_array($selectedUsers)) {
                $selectedUsers = [$selectedUsers];
            }

            foreach ($selectedUsers as $userId) {
                // Don't let users vote on their own reviews
                if ($userId == $review->user_id) continue;

                // Create bias based on review quality
                $avgRating = ($review->professionalism_rating + $review->quality_rating + 
                            $review->value_rating + $review->communication_rating) / 4;
                
                $slayedProbability = $avgRating >= 4 ? 0.8 : ($avgRating >= 3 ? 0.5 : 0.2);
                $vote = rand(1, 100) <= ($slayedProbability * 100) ? 'slayed' : 'played';

                \App\Models\ReviewVote::create([
                    'review_id' => $review->id,
                    'user_id' => $userId,
                    'vote' => $vote
                ]);
            }
        }
    }
}