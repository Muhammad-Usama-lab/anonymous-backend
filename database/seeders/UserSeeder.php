<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create CEO user
        \App\Models\User::create([
            'username' => 'admin',
            'email' => 'admin@glamjury.com',
            'password' => \Illuminate\Support\Facades\Hash::make('password'),
            'role' => 'ceo',
            'bio' => 'GlamJury CEO and platform administrator',
            'join_date' => \Carbon\Carbon::now()->subMonths(6),
            'points_total' => 10000
        ]);

        // Create VIP users
        for ($i = 1; $i <= 5; $i++) {
            \App\Models\User::create([
                'username' => "vip_user_{$i}",
                'email' => "vip{$i}@example.com",
                'password' => \Illuminate\Support\Facades\Hash::make('password'),
                'role' => 'vip',
                'bio' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
                'join_date' => \Carbon\Carbon::now()->subDays(rand(30, 180)),
                'vip_until' => \Carbon\Carbon::now()->addMonth(),
                'points_total' => rand(2000, 8000),
                'reviews_count' => rand(10, 25)
            ]);
        }

        // Create provider users
        for ($i = 1; $i <= 3; $i++) {
            \App\Models\User::create([
                'username' => "provider_{$i}",
                'email' => "provider{$i}@example.com",
                'password' => \Illuminate\Support\Facades\Hash::make('password'),
                'role' => 'provider',
                'bio' => 'Professional beauty & wellness provider',
                'join_date' => \Carbon\Carbon::now()->subDays(rand(60, 300)),
                'points_total' => rand(500, 2000),
                'reviews_count' => rand(2, 8)
            ]);
        }

        // Create regular client users
        for ($i = 1; $i <= 20; $i++) {
            \App\Models\User::create([
                'username' => "user_{$i}",
                'email' => "user{$i}@example.com",
                'password' => \Illuminate\Support\Facades\Hash::make('password'),
                'role' => 'client',
                'bio' => $i % 3 === 0 ? 'Beauty enthusiast who loves trying new places!' : null,
                'join_date' => \Carbon\Carbon::now()->subDays(rand(1, 365)),
                'points_total' => rand(0, 1500),
                'reviews_count' => rand(0, 12)
            ]);
        }
    }
}
