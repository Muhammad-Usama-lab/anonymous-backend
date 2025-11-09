<?php

use Laravel\Lumen\Testing\TestCase;
use App\Models\User;
use App\Models\PointEvent;
use App\Models\UserBadge;
use App\Models\RewardCandidate;
use App\Services\PointsService;

class PointsServiceTest extends TestCase
{
    protected $pointsService;

    public function createApplication()
    {
        return require __DIR__.'/../bootstrap/app.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        $this->pointsService = new PointsService();
    }

    public function testAwardPointsBasicFunctionality()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $pointEvent = $this->pointsService->awardPoints(
            $user, 
            PointEvent::ACTION_REVIEW_SUBMIT,
            ['review_id' => 1]
        );

        // Verify point event was created
        $this->assertInstanceOf(PointEvent::class, $pointEvent);
        $this->assertEquals($user->id, $pointEvent->user_id);
        $this->assertEquals(PointEvent::ACTION_REVIEW_SUBMIT, $pointEvent->action);
        $this->assertEquals(100, $pointEvent->points);
        $this->assertEquals(['review_id' => 1], $pointEvent->meta);

        // Verify user's total points were updated
        $user->refresh();
        $this->assertEquals(100, $user->points_total);

        // Verify database records
        $this->seeInDatabase('point_events', [
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100
        ]);
    }

    public function testAwardPointsUpdatesUserTotal()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 50
        ]);

        // Award points multiple times
        $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT);
        $this->pointsService->awardPoints($user, PointEvent::ACTION_LIKE);
        $this->pointsService->awardPoints($user, PointEvent::ACTION_COMMENT);

        $user->refresh();
        $this->assertEquals(156, $user->points_total); // 50 + 100 + 1 + 5
    }

    public function testBadgeProgressionSystem()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Test bench_beginner badge (0 points threshold)
        $this->pointsService->awardPoints($user, PointEvent::ACTION_LIKE); // 1 point
        $this->seeInDatabase('user_badges', [
            'user_id' => $user->id,
            'badge_code' => 'bench_beginner'
        ]);

        // Test glam_juror badge (200 points threshold)
        // Award enough points to reach 200
        for ($i = 0; $i < 2; $i++) {
            $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT); // 100 points each
        }
        $user->refresh();
        $this->assertEquals(201, $user->points_total); // 1 + 100 + 100

        $this->seeInDatabase('user_badges', [
            'user_id' => $user->id,
            'badge_code' => 'glam_juror'
        ]);

        // Test court_correspondent badge (500 points threshold)
        for ($i = 0; $i < 3; $i++) {
            $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT); // 100 points each
        }
        $user->refresh();
        $this->assertEquals(501, $user->points_total); // 201 + 300

        $this->seeInDatabase('user_badges', [
            'user_id' => $user->id,
            'badge_code' => 'court_correspondent'
        ]);
    }

    public function testBadgeNoDuplication()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Award points multiple times after reaching threshold
        for ($i = 0; $i < 5; $i++) {
            $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT);
        }

        // Should only have one of each badge
        $this->assertEquals(1, UserBadge::where('user_id', $user->id)->where('badge_code', 'bench_beginner')->count());
        $this->assertEquals(1, UserBadge::where('user_id', $user->id)->where('badge_code', 'glam_juror')->count());
        $this->assertEquals(1, UserBadge::where('user_id', $user->id)->where('badge_code', 'court_correspondent')->count());
    }

    public function testRewardCandidateCreation()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Award enough points to reach 500 milestone
        for ($i = 0; $i < 5; $i++) {
            $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT);
        }

        // Should create reward candidate
        $this->seeInDatabase('reward_candidates', [
            'user_id' => $user->id,
            'reason' => 'Reached 500 points',
            'status' => 'pending'
        ]);

        $candidate = RewardCandidate::where('user_id', $user->id)->first();
        $this->assertIsArray($candidate->reward_data);
        $this->assertEquals('milestone', $candidate->reward_data['type']);
        $this->assertEquals(500, $candidate->reward_data['points']);
        $this->assertEquals('Coffee shop voucher ($5)', $candidate->reward_data['suggested_reward']);
    }

    public function testMultipleMilestoneRewards()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Award enough points to reach 1000 milestone
        for ($i = 0; $i < 10; $i++) {
            $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT);
        }

        // Should create both 500 and 1000 milestone candidates
        $this->seeInDatabase('reward_candidates', [
            'user_id' => $user->id,
            'reason' => 'Reached 500 points'
        ]);

        $this->seeInDatabase('reward_candidates', [
            'user_id' => $user->id,
            'reason' => 'Reached 1000 points'
        ]);

        $candidate1000 = RewardCandidate::where('user_id', $user->id)
            ->where('reason', 'Reached 1000 points')
            ->first();
        
        $this->assertEquals('Beauty product sample pack', $candidate1000->reward_data['suggested_reward']);
    }

    public function testRewardCandidateNoDuplication()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 450
        ]);

        // Award points multiple times crossing the 500 threshold
        $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT); // 550 total
        $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT); // 650 total
        $this->pointsService->awardPoints($user, PointEvent::ACTION_REVIEW_SUBMIT); // 750 total

        // Should only have one 500-point milestone candidate
        $this->assertEquals(1, RewardCandidate::where('user_id', $user->id)
            ->where('reason', 'Reached 500 points')
            ->count());
    }

    public function testGetSuggestedRewardMethod()
    {
        // Test protected method through reflection
        $reflection = new ReflectionClass($this->pointsService);
        $method = $reflection->getMethod('getSuggestedReward');
        $method->setAccessible(true);

        $this->assertEquals('Coffee shop voucher ($5)', $method->invoke($this->pointsService, 500));
        $this->assertEquals('Beauty product sample pack', $method->invoke($this->pointsService, 1000));
        $this->assertEquals('Spa service discount (20%)', $method->invoke($this->pointsService, 2000));
        $this->assertEquals('Premium beauty box', $method->invoke($this->pointsService, 5000));
        $this->assertEquals('Luxury spa day experience', $method->invoke($this->pointsService, 10000));
        $this->assertEquals('Recognition badge', $method->invoke($this->pointsService, 999999));
    }

    public function testGetUserMonthlyPoints()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Create point events for different months
        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100,
            'created_at' => '2025-01-15'
        ]);

        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_LIKE,
            'points' => 1,
            'created_at' => '2025-01-20'
        ]);

        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_COMMENT,
            'points' => 5,
            'created_at' => '2025-02-10'
        ]);

        // Test January 2025
        $januaryPoints = $this->pointsService->getUserMonthlyPoints($user, '2025-01');
        $this->assertEquals(101, $januaryPoints);

        // Test February 2025
        $februaryPoints = $this->pointsService->getUserMonthlyPoints($user, '2025-02');
        $this->assertEquals(5, $februaryPoints);

        // Test non-existent month
        $marchPoints = $this->pointsService->getUserMonthlyPoints($user, '2025-03');
        $this->assertEquals(0, $marchPoints);
    }

    public function testGetUserVerifiedReviewsCount()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Create different types of point events
        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_VERIFIED,
            'points' => 150,
            'created_at' => '2025-01-15'
        ]);

        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_VERIFIED,
            'points' => 150,
            'created_at' => '2025-01-20'
        ]);

        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100,
            'created_at' => '2025-01-25'
        ]);

        PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_VERIFIED,
            'points' => 150,
            'created_at' => '2025-02-10'
        ]);

        // Test January verified reviews
        $januaryVerified = $this->pointsService->getUserVerifiedReviewsCount($user, '2025-01');
        $this->assertEquals(2, $januaryVerified);

        // Test February verified reviews
        $februaryVerified = $this->pointsService->getUserVerifiedReviewsCount($user, '2025-02');
        $this->assertEquals(1, $februaryVerified);
    }

    public function testTransactionRollbackOnFailure()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Mock a database failure scenario by using invalid action
        try {
            $this->pointsService->awardPoints($user, 'invalid_action');
        } catch (\Exception $e) {
            // Exception should be thrown
        }

        // Verify no partial data was saved
        $this->assertEquals(0, PointEvent::where('user_id', $user->id)->count());
        $user->refresh();
        $this->assertEquals(0, $user->points_total);
    }

    public function testCompletePointsAndBadgesFlow()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Simulate user activity progression
        $activities = [
            ['action' => PointEvent::ACTION_REVIEW_SUBMIT, 'count' => 12], // 1200 points
            ['action' => PointEvent::ACTION_LIKE, 'count' => 50],          // 50 points
            ['action' => PointEvent::ACTION_COMMENT, 'count' => 20],       // 100 points
            ['action' => PointEvent::ACTION_SOCIAL_SHARE, 'count' => 5],   // 250 points
        ];

        foreach ($activities as $activity) {
            for ($i = 0; $i < $activity['count']; $i++) {
                $this->pointsService->awardPoints($user, $activity['action']);
            }
        }

        $user->refresh();
        $expectedPoints = (12 * 100) + (50 * 1) + (20 * 5) + (5 * 50);
        $this->assertEquals($expectedPoints, $user->points_total); // 1600 points

        // Verify all appropriate badges were granted
        $expectedBadges = ['bench_beginner', 'glam_juror', 'court_correspondent', 'senior_council'];
        foreach ($expectedBadges as $badge) {
            $this->seeInDatabase('user_badges', [
                'user_id' => $user->id,
                'badge_code' => $badge
            ]);
        }

        // Verify reward candidates were created for appropriate milestones
        $expectedMilestones = [500, 1000];
        foreach ($expectedMilestones as $milestone) {
            $this->seeInDatabase('reward_candidates', [
                'user_id' => $user->id,
                'reason' => "Reached {$milestone} points",
                'status' => 'pending'
            ]);
        }

        // Verify correct number of point events
        $expectedEventCount = array_sum(array_column($activities, 'count'));
        $this->assertEquals($expectedEventCount, PointEvent::where('user_id', $user->id)->count());
    }
}