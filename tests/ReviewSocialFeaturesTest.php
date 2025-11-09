<?php

namespace Tests;

use App\Models\User;
use App\Models\Provider;
use App\Models\Review;
use App\Models\ReviewComment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;

class ReviewSocialFeaturesTest extends TestCase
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

    // Test Review Like System
    
    public function testLikeReviewSuccess()
    {
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/like', [], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'message'
                 ])
                 ->seeJson([
                     'success' => true,
                     'message' => 'Review liked successfully'
                 ]);
        
        // Verify database entry
        $this->assertDatabaseHas('review_likes', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id
        ]);
    }
    
    public function testLikeReviewAlreadyLiked()
    {
        // First like
        $this->review->likes()->attach($this->otherUser->id);
        
        // Try to like again
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/like', [], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(409)
                 ->seeJson([
                     'success' => false,
                     'message' => 'Review already liked'
                 ]);
    }
    
    public function testUnlikeReviewSuccess()
    {
        // First like the review
        $this->review->likes()->attach($this->otherUser->id);
        
        // Then unlike
        $response = $this->json('DELETE', '/api/reviews/' . $this->review->id . '/like', [], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true,
                     'message' => 'Review unliked successfully'
                 ]);
        
        // Verify like was removed
        $this->assertDatabaseMissing('review_likes', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id
        ]);
    }
    
    public function testUnlikeReviewNotLiked()
    {
        // Try to unlike a review that wasn't liked
        $response = $this->json('DELETE', '/api/reviews/' . $this->review->id . '/like', [], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true,
                     'message' => 'Review unliked successfully'
                 ]);
    }
    
    public function testLikesCountMethod()
    {
        // Initially should have 0 likes
        $this->assertEquals(0, $this->review->getLikesCount());
        
        // Add likes
        $this->review->likes()->attach($this->otherUser->id);
        
        $user3 = User::create([
            'username' => 'user3',
            'email' => 'user3@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        $this->review->likes()->attach($user3->id);
        
        // Refresh review and check count
        $this->review = $this->review->fresh();
        $this->assertEquals(2, $this->review->getLikesCount());
    }
    
    public function testLikeRequiresAuthentication()
    {
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/like');
        
        $response->seeStatusCode(401);
    }
    
    public function testLikeNonExistentReview()
    {
        $response = $this->json('POST', '/api/reviews/99999/like', [], $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(404);
    }

    // Test Review Comment System
    
    public function testAddCommentSuccess()
    {
        $commentData = [
            'body' => 'This is a test comment on the review'
        ];
        
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/comments', $commentData, $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(201)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'id',
                         'user_id',
                         'review_id',
                         'body',
                         'created_at',
                         'updated_at',
                         'user'
                     ],
                     'message'
                 ])
                 ->seeJson([
                     'success' => true,
                     'message' => 'Comment added successfully'
                 ]);
        
        // Verify database entry
        $this->assertDatabaseHas('review_comments', [
            'review_id' => $this->review->id,
            'user_id' => $this->otherUser->id,
            'body' => $commentData['body']
        ]);
    }
    
    public function testAddCommentValidationFailure()
    {
        // Test empty body
        $commentData = [
            'body' => ''
        ];
        
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/comments', $commentData, $this->otherUserAuthHeaders);
        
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
    
    public function testAddCommentMaxLengthValidation()
    {
        // Test comment too long (over 500 characters)
        $commentData = [
            'body' => str_repeat('a', 501)
        ];
        
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/comments', $commentData, $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(422)
                 ->seeJson([
                     'success' => false,
                     'message' => 'Validation failed'
                 ]);
    }
    
    public function testCommentModelCreation()
    {
        $comment = ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Test comment'
        ]);
        
        $this->assertInstanceOf(ReviewComment::class, $comment);
        $this->assertEquals($this->otherUser->id, $comment->user_id);
        $this->assertEquals($this->review->id, $comment->review_id);
        $this->assertEquals('Test comment', $comment->body);
        
        $this->assertDatabaseHas('review_comments', [
            'id' => $comment->id,
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Test comment'
        ]);
    }
    
    public function testCommentModelRelationships()
    {
        $comment = ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Test comment'
        ]);
        
        // Test user relationship
        $this->assertInstanceOf(User::class, $comment->user);
        $this->assertEquals($this->otherUser->id, $comment->user->id);
        
        // Test review relationship
        $this->assertInstanceOf(Review::class, $comment->review);
        $this->assertEquals($this->review->id, $comment->review->id);
    }
    
    public function testCommentsCountMethod()
    {
        // Initially should have 0 comments
        $this->assertEquals(0, $this->review->getCommentsCount());
        
        // Add comments
        ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'First comment'
        ]);
        
        ReviewComment::create([
            'user_id' => $this->user->id,
            'review_id' => $this->review->id,
            'body' => 'Second comment'
        ]);
        
        // Refresh review and check count
        $this->review = $this->review->fresh();
        $this->assertEquals(2, $this->review->getCommentsCount());
    }
    
    public function testAddCommentRequiresAuthentication()
    {
        $commentData = [
            'body' => 'This is a test comment'
        ];
        
        $response = $this->json('POST', '/api/reviews/' . $this->review->id . '/comments', $commentData);
        
        $response->seeStatusCode(401);
    }
    
    public function testAddCommentToNonExistentReview()
    {
        $commentData = [
            'body' => 'This is a test comment'
        ];
        
        $response = $this->json('POST', '/api/reviews/99999/comments', $commentData, $this->otherUserAuthHeaders);
        
        $response->seeStatusCode(404);
    }

    // Test Combined Social Features
    
    public function testReviewWithLikesAndComments()
    {
        // Add likes
        $this->review->likes()->attach($this->otherUser->id);
        
        $user3 = User::create([
            'username' => 'user3',
            'email' => 'user3@example.com',
            'password' => Hash::make('password'),
            'role' => 'client'
        ]);
        
        $this->review->likes()->attach($user3->id);
        
        // Add comments
        ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Great review!'
        ]);
        
        ReviewComment::create([
            'user_id' => $user3->id,
            'review_id' => $this->review->id,
            'body' => 'Thanks for sharing'
        ]);
        
        // Get review details
        $response = $this->json('GET', '/api/reviews/' . $this->review->id, [], $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true,
                     'likes_count' => 2,
                     'comments_count' => 2
                 ]);
        
        $responseData = json_decode($response->response->getContent(), true);
        
        // Verify likes relationship data
        $this->assertCount(2, $responseData['data']['likes']);
        
        // Verify comments relationship data with users
        $this->assertCount(2, $responseData['data']['comments']);
        foreach ($responseData['data']['comments'] as $comment) {
            $this->assertArrayHasKey('user', $comment);
            $this->assertArrayHasKey('username', $comment['user']);
        }
    }
    
    public function testReviewListIncludesSocialCounts()
    {
        // Add social interactions
        $this->review->likes()->attach($this->otherUser->id);
        
        ReviewComment::create([
            'user_id' => $this->otherUser->id,
            'review_id' => $this->review->id,
            'body' => 'Nice review!'
        ]);
        
        // Get reviews list
        $response = $this->json('GET', '/api/reviews', [], $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true
                 ]);
        
        $responseData = json_decode($response->response->getContent(), true);
        $reviewData = $responseData['data']['data'][0];
        
        $this->assertEquals(1, $reviewData['likes_count']);
        $this->assertEquals(1, $reviewData['comments_count']);
    }
    
    public function testMultipleUsersInteractionsWithSingleReview()
    {
        // Create multiple users
        $users = [];
        for ($i = 1; $i <= 5; $i++) {
            $users[] = User::create([
                'username' => 'user' . $i,
                'email' => 'user' . $i . '@example.com',
                'password' => Hash::make('password'),
                'role' => 'client'
            ]);
        }
        
        // Each user likes the review
        foreach ($users as $user) {
            $this->review->likes()->attach($user->id);
        }
        
        // Each user comments on the review
        foreach ($users as $index => $user) {
            ReviewComment::create([
                'user_id' => $user->id,
                'review_id' => $this->review->id,
                'body' => 'Comment from user ' . ($index + 1)
            ]);
        }
        
        // Refresh and verify counts
        $this->review = $this->review->fresh();
        $this->assertEquals(5, $this->review->getLikesCount());
        $this->assertEquals(5, $this->review->getCommentsCount());
        
        // Verify via API
        $response = $this->json('GET', '/api/reviews/' . $this->review->id, [], $this->authHeaders);
        
        $response->seeStatusCode(200)
                 ->seeJson([
                     'success' => true,
                     'likes_count' => 5,
                     'comments_count' => 5
                 ]);
    }
}