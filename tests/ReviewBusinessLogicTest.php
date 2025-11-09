<?php

namespace Tests;

use App\Models\User;
use App\Models\Provider;
use App\Models\Review;
use App\Models\ReviewVote;
use App\Models\ReviewComment;
use Laravel\Lumen\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class ReviewBusinessLogicTest extends TestCase
{
    use DatabaseTransactions;
    
    protected $user;
    protected $otherUser;
    protected $provider;
    protected $review;

    public function setUp(): void
    {
        parent::setUp();
        
        // Run migrations
        $this->artisan('migrate');
        
        // Create test users
        $timestamp = time();
        $this->user = User::create([
            'username' => 'testuser_' . $timestamp,
            'email' => 'test_' . $timestamp . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        $this->otherUser = User::create([
            'username' => 'otheruser_' . $timestamp,
            'email' => 'other_' . $timestamp . '@example.com',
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
        
        // Create test review
        $this->review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'This is a comprehensive test review that meets all requirements including the minimum character count of 50 characters',
            'professionalism_rating' => 5,
            'quality_rating' => 4,
            'value_rating' => 5,
            'communication_rating' => 4,
            'status' => 'published'
        ]);
    }

    // REVIEW MODEL TESTS
    
    public function testReviewModelCanBeCreated()
    {
        $review = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Test review with sufficient characters to meet minimum requirements',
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
            'provider_id' => $this->provider->id,
            'status' => 'published'
        ]);
    }
    
    public function testReviewModelRelationships()
    {
        // Test user relationship
        $this->assertInstanceOf(User::class, $this->review->user);
        $this->assertEquals($this->user->id, $this->review->user->id);
        
        // Test provider relationship
        $this->assertInstanceOf(Provider::class, $this->review->provider);
        $this->assertEquals($this->provider->id, $this->review->provider->id);
        
        // Test votes relationship (initially empty)
        $this->assertCount(0, $this->review->votes);
        
        // Test likes relationship (initially empty)
        $this->assertCount(0, $this->review->likes);
        
        // Test comments relationship (initially empty)
        $this->assertCount(0, $this->review->comments);
    }
    
    public function testReviewRatingCalculations()
    {
        // Test average rating calculation
        $expectedRating = (5 + 4 + 5 + 4) / 4; // 4.5
        $this->assertEquals(4.5, $this->review->getAverageRating());
        
        // Test with some null ratings
        $reviewWithNulls = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Review with partial ratings that meets minimum character requirements',
            'professionalism_rating' => 5,
            'quality_rating' => null,
            'value_rating' => 3,
            'communication_rating' => null,
            'status' => 'published'
        ]);
        
        $expectedRating = (5 + 3) / 2; // 4.0
        $this->assertEquals(4.0, $reviewWithNulls->getAverageRating());
        
        // Test with all null ratings
        $reviewWithoutRatings = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Review without any ratings that meets minimum character requirements',
            'status' => 'published'
        ]);
        
        $this->assertNull($reviewWithoutRatings->getAverageRating());
    }

    // VOTING SYSTEM TESTS
    
    public function testSlayedPlayedVotingMechanism()
    {
        // Initially no votes
        $this->assertEquals(0, $this->review->getSlayedVotesCount());
        $this->assertEquals(0, $this->review->getPlayedVotesCount());
        $this->assertEquals(0, $this->review->getVotePercentage());
        
        // Add slayed vote
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        // Refresh review and check counts
        $this->review = $this->review->fresh();
        $this->assertEquals(1, $this->review->getSlayedVotesCount());
        $this->assertEquals(0, $this->review->getPlayedVotesCount());
        $this->assertEquals(100.0, $this->review->getVotePercentage());
        
        // Add played vote from another user
        $user3 = User::create([
            'username' => 'user3_' . time(),
            'email' => 'user3_' . time() . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'played'
        ]);
        
        // Refresh and check updated counts
        $this->review = $this->review->fresh();
        $this->assertEquals(1, $this->review->getSlayedVotesCount());
        $this->assertEquals(1, $this->review->getPlayedVotesCount());
        $this->assertEquals(50.0, $this->review->getVotePercentage());
    }
    
    public function testVoteUniqueConstraint()
    {
        // Create first vote
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        // Verify vote exists
        $this->seeInDatabase('review_votes', [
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
    
    public function testVoteModelRelationships()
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

    // PROVIDER RATING SYSTEM TESTS
    
    public function testProviderRatingCalculation()
    {
        // Create multiple reviews with votes for provider
        $review2 = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Second review for provider rating calculation with minimum character count',
            'status' => 'published'
        ]);
        
        // Create votes: 2 slayed, 1 played = 66.67% positive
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
            'username' => 'user3_' . time(),
            'email' => 'user3_' . time() . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'played'
        ]);
        
        // Test provider rating calculation
        $slayedPercentage = $this->provider->getSlayedPercentage();
        $this->assertEquals(66.67, $slayedPercentage);
        
        // Test GlamJury approval thresholds
        $this->provider->rating_positive_pct = 66.67;
        $this->provider->save();
        $this->assertFalse($this->provider->hasGlamJuryApproval()); // Below 80%
        
        $this->provider->rating_positive_pct = 80.00;
        $this->provider->save();
        $this->assertTrue($this->provider->hasGlamJuryApproval()); // At 80%
        
        $this->provider->rating_positive_pct = 85.50;
        $this->provider->save();
        $this->assertTrue($this->provider->hasGlamJuryApproval()); // Above 80%
    }

    // SOCIAL FEATURES TESTS
    
    public function testReviewLikeSystem()
    {
        // Initially no likes
        $this->assertEquals(0, $this->review->getLikesCount());
        
        // Add like
        $this->review->likes()->attach($this->otherUser->id);
        
        // Check like count
        $this->review = $this->review->fresh();
        $this->assertEquals(1, $this->review->getLikesCount());
        
        // Verify database entry
        $this->seeInDatabase('review_likes', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id
        ]);
        
        // Add multiple likes
        $user3 = User::create([
            'username' => 'user3_' . time(),
            'email' => 'user3_' . time() . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        $this->review->likes()->attach($user3->id);
        
        $this->review = $this->review->fresh();
        $this->assertEquals(2, $this->review->getLikesCount());
    }
    
    public function testReviewCommentSystem()
    {
        // Initially no comments
        $this->assertEquals(0, $this->review->getCommentsCount());
        
        // Add comment
        $comment = ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Great review, very helpful!'
        ]);
        
        // Check comment count and database
        $this->review = $this->review->fresh();
        $this->assertEquals(1, $this->review->getCommentsCount());
        
        $this->seeInDatabase('review_comments', [
            'id' => $comment->id,
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Great review, very helpful!'
        ]);
        
        // Test comment relationships
        $this->assertInstanceOf(User::class, $comment->user);
        $this->assertEquals($this->otherUser->id, $comment->user->id);
        
        $this->assertInstanceOf(Review::class, $comment->review);
        $this->assertEquals($this->review->id, $comment->review->id);
        
        // Add multiple comments
        ReviewComment::create([
            'user_id' => $this->user->id,
            'review_id' => $this->review->id,
            'body' => 'Thanks for the feedback!'
        ]);
        
        $this->review = $this->review->fresh();
        $this->assertEquals(2, $this->review->getCommentsCount());
    }

    // COMPREHENSIVE INTEGRATION TESTS
    
    public function testFullReviewLifecycleWithSocialFeatures()
    {
        // Create a comprehensive review scenario
        $user3 = User::create([
            'username' => 'user3_' . time(),
            'email' => 'user3_' . time() . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        $user4 = User::create([
            'username' => 'user4_' . time(),
            'email' => 'user4_' . time() . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);
        
        // Add votes (2 slayed, 1 played)
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'vote' => 'slayed'
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user3->id,
            'vote' => 'slayed'
        ]);
        
        ReviewVote::create([
            'review_id' => $this->review->id,
            'user_id' => $user4->id,
            'vote' => 'played'
        ]);
        
        // Add likes
        $this->review->likes()->attach([$this->otherUser->id, $user3->id, $user4->id]);
        
        // Add comments
        ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Excellent review!'
        ]);
        
        ReviewComment::create([
            'user_id' => $user3->id,
            'review_id' => $this->review->id,
            'body' => 'Very detailed and helpful.'
        ]);
        
        // Refresh and verify all features
        $this->review = $this->review->fresh();
        
        // Voting verification
        $this->assertEquals(2, $this->review->getSlayedVotesCount());
        $this->assertEquals(1, $this->review->getPlayedVotesCount());
        $this->assertEquals(66.67, $this->review->getVotePercentage());
        
        // Social features verification
        $this->assertEquals(3, $this->review->getLikesCount());
        $this->assertEquals(2, $this->review->getCommentsCount());
        
        // Rating verification
        $this->assertEquals(4.5, $this->review->getAverageRating());
        
        // Provider impact verification
        $this->provider->updateRatingCache();
        $this->assertEquals(66.67, $this->provider->rating_positive_pct);
        $this->assertFalse($this->provider->hasGlamJuryApproval()); // Below 80%
    }
    
    public function testReviewStatusManagement()
    {
        // Test different review statuses
        $publishedReview = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Published review with sufficient character count for minimum requirements',
            'status' => 'published'
        ]);
        
        $hiddenReview = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Hidden review with sufficient character count for minimum requirements',
            'status' => 'hidden'
        ]);
        
        $reportedReview = Review::create([
            'user_id' => $this->user->id,
            'provider_id' => $this->provider->id,
            'body' => 'Reported review with sufficient character count for minimum requirements',
            'status' => 'reported'
        ]);
        
        $this->assertEquals('published', $publishedReview->status);
        $this->assertEquals('hidden', $hiddenReview->status);
        $this->assertEquals('reported', $reportedReview->status);
        
        // Verify database entries
        $this->seeInDatabase('reviews', ['id' => $publishedReview->id, 'status' => 'published']);
        $this->seeInDatabase('reviews', ['id' => $hiddenReview->id, 'status' => 'hidden']);
        $this->seeInDatabase('reviews', ['id' => $reportedReview->id, 'status' => 'reported']);
    }
}