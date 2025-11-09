<?php

namespace Tests;

use App\Models\User;
use App\Models\Provider;
use App\Models\Review;
use App\Models\ReviewVote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;

class ReviewVotingTest extends TestCase
{
    protected $user;
    protected $otherUser;
    protected $provider;
    protected $review;
    protected $authHeaders;
    protected $otherUserAuthHeaders;

    public function setUp(): void
    {
        parent::setUp();
        
        // Run migrations
        $this->artisan('migrate:refresh');
        
        // Create test users
        $this->user = User::create([
            'username' => 'testuser',
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        $this->otherUser = User::create([
            'username' => 'otheruser',
            'email' => 'other@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        // Create test provider
        $this->provider = Provider::create([
            'handle' => 'test-provider',
            'display_name' => 'Test Provider',
            'location_text' => 'Los Angeles, CA',
            'is_claimed' => false,
            'community_member_count' => 0,
            'rating_positive_pct' => 0,
            'reviews_count' => 0
        ]);
        
        // Create test review
        $this->review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a test review with enough characters to meet the minimum requirement of 50 characters',
            'status' => 'published'
        ]);
        
        // Generate JWT tokens for authentication
        $token = JWTAuth::fromUser($this->user);
        $this->authHeaders = ['Authorization' => 'Bearer ' . $token];
        
        $otherToken = JWTAuth::fromUser($this->otherUser);
        $this->otherUserAuthHeaders = ['Authorization' => 'Bearer ' . $otherToken];
    }

    // Test ReviewVote Model Functionality
    
    public function testReviewVoteModelCreation()
    {
        $vote = ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        $this->assertInstanceOf(ReviewVote::class, $vote);
        $this->assertEquals($this->review->id, $vote->review_id);
        $this->assertEquals($this->otherUser->id, $vote->user_id);
        $this->assertEquals('slayed', $vote->vote);
        
        $this->assertDatabaseHas('review_votes', [
            'id' => $vote->id,
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
    }
    
    public function testReviewVoteModelRelationships()
    {
        $vote = ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        // Test review relationship
        $this->assertInstanceOf(Review::class, $vote->review);
        $this->assertEquals($this->review->id, $vote->review->id);
        
        // Test user relationship
        $this->assertInstanceOf(User::class, $vote->user);
        $this->assertEquals($this->otherUser->id, $vote->user->id);
    }
    
    public function testReviewVoteUniqueConstraint()
    {
        // Create first vote
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        // Try to create duplicate vote - should throw exception
        $this->expectException(\Illuminate\Database\QueryException::class);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'played'
        ]);
    }

    // Test Voting API Endpoints
    
    public function testVoteSlayedSuccess()
    {
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/vote', [
            'vote' => 'slayed'
        ], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'message'
                 ])
                 ->seeJson([
                     'success' => true,
                     'message' => 'Vote recorded successfully'
                 ]);
        
        // Verify database entry
        $this->assertDatabaseHas('review_votes', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
    }
    
    public function testVotePlayedSuccess()
    {
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/vote', [
            'vote' => 'played'
        ], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true,
                     'message' => 'Vote recorded successfully'
                 ]);
        
        // Verify database entry
        $this->assertDatabaseHas('review_votes', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'played'
        ]);
    }
    
    public function testVoteUpdateExisting()
    {
        // Create initial vote
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        // Update vote to 'played'
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/vote', [
            'vote' => 'played'
        ], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true,
                     'message' => 'Vote recorded successfully'
                 ]);
        
        // Verify vote was updated, not duplicated
        $this->assertDatabaseHas('review_votes', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'played'
        ]);
        
        // Verify only one vote exists for this user/review combination
        $voteCount = ReviewVote::where('review_id', $this->review->id)
                              ->where('user_id', $this->otherUser->id)
                              ->count();
        $this->assertEquals(1, $voteCount);
    }
    
    public function testVoteValidationFailure()
    {
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/vote', [
            'vote' => 'invalid_vote'
        ], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(422)
                 ->seeJsonStructure([
                     'success',
                     'message',
                     'errors'
                 ])
                 ->seeJson([
                     'success' => false,
                     'message' => 'Invalid vote'
                 ]);
    }
    
    public function testVoteRequiresAuthentication()
    {
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/vote', [
            'vote' => 'slayed'
        ]);
        
        $response->seeStatusCode(401);
    }
    
    public function testVoteNonExistentReview()
    {
        $response = $this->json('POST', '/api/reviews/99999/vote', [
            'vote' => 'slayed'
        ], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(404);
    }

    // Test Vote Counting and Percentage Calculations
    
    public function testVoteCountingMethods()
    {
        // Create multiple votes
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        // Create another user for additional vote
        $user3 = User::create([
            'username' => 'user3',
            'email' => 'user3@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'played'
        ]);
        
        // Refresh review to get updated relationships
        $this->review = $this->review->fresh();
        
        $this->assertEquals(1, $this->review->getSlayedVotesCount());
        $this->assertEquals(1, $this->review->getPlayedVotesCount());
        $this->assertEquals(50.0, $this->review->getVotePercentage());
    }
    
    public function testVotePercentageWithOnlySlayedVotes()
    {
        // Create only slayed votes
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        $user3 = User::create([
            'username' => 'user3',
            'email' => 'user3@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'slayed'
        ]);
        
        // Refresh review
        $this->review = $this->review->fresh();
        
        $this->assertEquals(2, $this->review->getSlayedVotesCount());
        $this->assertEquals(0, $this->review->getPlayedVotesCount());
        $this->assertEquals(100.0, $this->review->getVotePercentage());
    }
    
    public function testVotePercentageWithOnlyPlayedVotes()
    {
        // Create only played votes
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'played'
        ]);
        
        $user3 = User::create([
            'username' => 'user3',
            'email' => 'user3@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'played'
        ]);
        
        // Refresh review
        $this->review = $this->review->fresh();
        
        $this->assertEquals(0, $this->review->getSlayedVotesCount());
        $this->assertEquals(2, $this->review->getPlayedVotesCount());
        $this->assertEquals(0.0, $this->review->getVotePercentage());
    }
    
    public function testVotePercentageWithNoVotes()
    {
        // No votes created
        $this->assertEquals(0, $this->review->getSlayedVotesCount());
        $this->assertEquals(0, $this->review->getPlayedVotesCount());
        $this->assertEquals(0, $this->review->getVotePercentage());
    }

    // Test Provider Rating Updates
    
    public function testProviderRatingUpdateAfterVote()
    {
        // Initially provider should have 0% rating
        $this->assertEquals(0, $this->provider->rating_positive_pct);
        
        // Cast a slayed vote
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/vote', [
            'vote' => 'slayed'
        ], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200);
        
        // Refresh provider and check rating was updated
        $this->provider = $this->provider->fresh();
        $this->assertEquals(100.0, $this->provider->rating_positive_pct);
    }
    
    public function testProviderRatingCalculation()
    {
        // Create multiple reviews for the provider
        $review2 = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Second test review with enough characters to meet the minimum requirement of 50 characters',
            'status' => 'published'
        ]);
        
        // Create votes: 2 slayed, 1 played
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        ReviewVote::create([
            'review_id' => $review2->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        $user3 = User::create([
            'username' => 'user3',
            'email' => 'user3@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'played'
        ]);
        
        // Update provider rating
        $this->provider->updateRatingCache();
        
        // Should be 66.67% (2 slayed out of 3 total votes)
        $this->assertEquals(66.67, $this->provider->rating_positive_pct);
    }
    
    public function testProviderGlamJuryApproval()
    {
        // Set provider rating to exactly 80%
        $this->provider->rating_positive_pct = 80.00;
        $this->provider->save();
        
        $this->assertTrue($this->provider->hasGlamJuryApproval());
        
        // Set provider rating below 80%
        $this->provider->rating_positive_pct = 79.99;
        $this->provider->save();
        
        $this->assertFalse($this->provider->hasGlamJuryApproval());
        
        // Set provider rating above 80%
        $this->provider->rating_positive_pct = 85.50;
        $this->provider->save();
        
        $this->assertTrue($this->provider->hasGlamJuryApproval());
    }
}