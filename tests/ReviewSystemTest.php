<?php

namespace Tests;

use App\Models\User;
use App\Models\Provider;
use App\Models\Review;
use App\Models\ReviewVote;
use App\Models\ReviewComment;
use Laravel\Lumen\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Carbon\Carbon;

class ReviewSystemTest extends TestCase
{
    use DatabaseTransactions;
    
    protected $user;
    protected $provider;
    protected $authHeaders;

    public function setUp(): void
    {
        parent::setUp();
        
        // Run migrations
        $this->artisan('migrate');
        
        // Create test user
        $timestamp = time();
        $this->user = User::create([
            'username' => 'testuser_' . $timestamp,
            'email' => 'test_' . $timestamp . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        // Create test provider
        $this->provider = Provider::create([
            'handle' => 'test-provider-' . $timestamp,
            'display_name' => 'Test Provider',
            'location_text' => 'Los Angeles, CA',
            'is_claimed' => false,
            'community_member_count' => 0,
            'rating_positive_pct' => 0,
            'reviews_count' => 0
        ]);
        
        // Generate JWT token for authentication
        $token = JWTAuth::fromUser($this->user);
        $this->authHeaders = ['Authorization' => 'Bearer ' . $token];
    }

    // Test Review Model Functionality
    
    public function testReviewModelCreation()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
            'professionalism_rating' => 5,
            'quality_rating' => 4,
            'value_rating' => 5,
            'communication_rating' => 4,
            'status' => 'published'
        ]);
        
        $this->assertInstanceOf(Review::class, $review);
        $this->assertEquals($this->user->id, $review->user_id);
        $this->assertEquals($this->provider->id, $review->provider_id);
        $this->assertEquals('published', $review->status);
        $this->seeInDatabase('reviews', [
            'id' => $review->id,
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id
        ]);
    }
    
    public function testReviewModelRelationships()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
            'status' => 'published'
        ]);
        
        // Test user relationship
        $this->assertInstanceOf(User::class, $review->user);
        $this->assertEquals($this->user->id, $review->user->id);
        
        // Test provider relationship
        $this->assertInstanceOf(Provider::class, $review->provider);
        $this->assertEquals($this->provider->id, $review->provider->id);
        
        // Test votes relationship
        $this->assertEmpty($review->votes);
        
        // Test comments relationship
        $this->assertEmpty($review->comments);
        
        // Test likes relationship
        $this->assertEmpty($review->likes);
    }
    
    public function testReviewHelperMethods()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
            'professionalism_rating' => 5,
            'quality_rating' => 4,
            'value_rating' => 5,
            'communication_rating' => 4,
            'status' => 'published'
        ]);
        
        // Test vote counts (should be 0 initially)
        $this->assertEquals(0, $review->getSlayedVotesCount());
        $this->assertEquals(0, $review->getPlayedVotesCount());
        $this->assertEquals(0, $review->getVotePercentage());
        
        // Test likes count (should be 0 initially)
        $this->assertEquals(0, $review->getLikesCount());
        
        // Test comments count (should be 0 initially)  
        $this->assertEquals(0, $review->getCommentsCount());
        
        // Test average rating calculation
        $expectedRating = (5 + 4 + 5 + 4) / 4;
        $this->assertEquals(4.5, $review->getAverageRating());
    }
    
    public function testReviewAverageRatingWithNullValues()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
            'professionalism_rating' => 5,
            'quality_rating' => null,
            'value_rating' => 4,
            'communication_rating' => null,
            'status' => 'published'
        ]);
        
        // Should only calculate from non-null values
        $expectedRating = (5 + 4) / 2;
        $this->assertEquals(4.5, $review->getAverageRating());
    }
    
    public function testReviewAverageRatingWithAllNullValues()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
            'status' => 'published'
        ]);
        
        // Should return null when no ratings provided
        $this->assertNull($review->getAverageRating());
    }

    // Test Review Creation API
    
    public function testCreateReviewSuccess()
    {
        $reviewData = [
            'provider_id' => $this->provider->id,
            'body' => 'This is a comprehensive test review that meets all the requirements including the minimum character count of 50 characters',
            'professionalism_rating' => 5,
            'quality_rating' => 4,
            'value_rating' => 5,
            'communication_rating' => 4,
            'service_date' => '2024-01-15',
            'is_verified_evidence' => true
        ];
        
        $response = $this->json('POST', '/api/reviews', $reviewData, $this->authHeaders);
        
        $response->seeStatusCode(201)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'id',
                         'user_id',
                         'provider_id',
                         'body',
                         'professionalism_rating',
                         'quality_rating',
                         'value_rating',
                         'communication_rating',
                         'service_date',
                         'is_verified_evidence',
                         'status',
                         'created_at',
                         'updated_at',
                         'user',
                         'provider'
                     ],
                     'message'
                 ])
                 ->seeJson([
                     'success' => true,
                     'message' => 'Review created successfully'
                 ]);
        
        // Verify database entry
        $this->seeInDatabase('reviews', [
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => $reviewData['body'],
            'professionalism_rating' => 5,
            'quality_rating' => 4,
            'value_rating' => 5,
            'communication_rating' => 4,
            'status' => 'published'
        ]);
    }
    
    public function testCreateReviewValidationFailure()
    {
        $reviewData = [
            'provider_id' => $this->provider->id,
            'body' => 'Too short', // Should fail minimum length validation
        ];
        
        $response = $this->json('POST', '/api/reviews', $reviewData, $this->authHeaders);
        
        $response->seeStatusCode(422)
                 ->seeJsonStructure([
                     'success',
                     'message',
                     'errors'
                 ])
                 ->seeJson([
                     'success' => false,
                     'message' => 'Validation failed'
                 ]);
    }
    
    public function testCreateReviewRequiresAuthentication()
    {
        $reviewData = [
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
        ];
        
        $response = $this->json('POST', '/api/reviews', $reviewData);
        
        // Should return unauthorized without auth headers
        $response->seeStatusCode(401);
    }

    // Test Review Listing API
    
    public function testListReviewsSuccess()
    {
        // Create test reviews
        $review1 = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'First test review with enough characters to meet the minimum requirement of 50 characters',
            'status' => 'published'
        ]);
        
        $review2 = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Second test review with enough characters to meet the minimum requirement of 50 characters',
            'status' => 'published'
        ]);
        
        $response = $this->json('GET', '/api/reviews', [], $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'data' => [
                             '*' => [
                                 'id',
                                 'user_id',
                                 'provider_id',
                                 'body',
                                 'status',
                                 'created_at',
                                 'updated_at',
                                 'user',
                                 'provider',
                                 'votes',
                                 'slayed_votes',
                                 'played_votes',
                                 'vote_percentage',
                                 'likes_count',
                                 'comments_count',
                                 'average_rating'
                             ]
                         ],
                         'current_page',
                         'per_page',
                         'total'
                     ]
                 ])
                 ->seeJson([
                     'success' => true
                 ]);
    }
    
    public function testListReviewsFilterByProvider()
    {
        // Create another provider
        $provider2 = Provider::create([
            'handle' => 'test-provider-2',
            'display_name' => 'Test Provider 2',
            'location_text' => 'New York, NY',
            'is_claimed' => false,
            'community_member_count' => 0,
            'rating_positive_pct' => 0,
            'reviews_count' => 0
        ]);
        
        // Create reviews for both providers
        Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Review for provider 1 with enough characters to meet minimum requirement',
            'status' => 'published'
        ]);
        
        Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $provider2->id,
            'body' => 'Review for provider 2 with enough characters to meet minimum requirement',
            'status' => 'published'
        ]);
        
        $response = $this->json('GET', '/api/reviews?provider_id=' . $this->provider->id, [], $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true
                 ]);
        
        // Verify only reviews for the specified provider are returned
        $responseData = json_decode($response->response->getContent(), true);
        foreach ($responseData['data']['data'] as $review) {
            $this->assertEquals($this->provider->id, $review['provider_id']);
        }
    }

    public function testGetSingleReview()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Test review with enough characters to meet the minimum requirement of 50 characters',
            'professionalism_rating' => 5,
            'quality_rating' => 4,
            'value_rating' => 5,
            'communication_rating' => 4,
            'status' => 'published'
        ]);
        
        $response = $this->json('GET', '/api/reviews/' . $review->id, [], $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'id',
                         'user_id',
                         'provider_id',
                         'body',
                         'professionalism_rating',
                         'quality_rating',
                         'value_rating',
                         'communication_rating',
                         'status',
                         'created_at',
                         'updated_at',
                         'user',
                         'provider',
                         'votes',
                         'likes',
                         'comments',
                         'slayed_votes',
                         'played_votes',
                         'vote_percentage',
                         'likes_count',
                         'comments_count',
                         'average_rating'
                     ]
                 ])
                 ->seeJson([
                     'success' => true,
                     'id' => $review->id
                 ]);
    }
}