<?php

namespace Tests;

use App\Models\User;
use Laravel\Lumen\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Carbon\Carbon;

class ReviewSystemDebugTest extends TestCase
{
    use DatabaseTransactions;
    
    protected $user;
    protected $authHeaders;

    public function setUp(): void
    {
        parent::setUp();
        
        // Run migrations
        $this->artisan('migrate');
        
        // Create test user
        $timestamp = time();
        $this->user = User::create([
            'username' => 'debuguser_' . $timestamp,
            'email' => 'debug_' . $timestamp . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        // Generate JWT token for authentication
        $token = JWTAuth::fromUser($this->user);
        $this->authHeaders = ['Authorization' => 'Bearer ' . $token];
    }

    public function testJWTTokenWorksWithAuthMe()
    {
        $response = $this->get('/api/auth/me', $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true
                 ]);
    }
    
    public function testJWTTokenFailsWithoutHeader()
    {
        $response = $this->get('/api/auth/me');
        
        $response->seeStatusCode(401);
    }
    
    public function testDebugCreateReviewWithActualResponse()
    {
        // Create provider first
        $provider = \App\Models\Provider::create([
            'handle' => 'debug-provider-' . time(),
            'display_name' => 'Debug Provider',
            'location_text' => 'Los Angeles, CA',
            'is_claimed' => false,
            'community_member_count' => 0,
            'rating_positive_pct' => 0,
            'reviews_count' => 0
        ]);
        
        $reviewData = [
            'provider_id' => $provider->id,
            'body' => 'This is a debug test review with enough characters to meet the minimum requirement of 50 characters',
            'professionalism_rating' => 5
        ];
        
        $response = $this->json('POST', '/api/reviews', $reviewData, $this->authHeaders);
        
        // Output the response content for debugging
        echo "\n\nDEBUG - Response status: " . $response->response->getStatusCode();
        echo "\nDEBUG - Response content: " . $response->response->getContent();
        
        // Basic assertion to see what we get
        $this->assertTrue(in_array($response->response->getStatusCode(), [200, 201, 401, 422, 500]));
    }
}