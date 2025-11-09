<?php

use Laravel\Lumen\Testing\TestCase;
use App\Models\User;
use App\Models\UserBadge;
use Carbon\Carbon;

class UserBadgeModelTest extends TestCase
{
    public function createApplication()
    {
        return require __DIR__.'/../bootstrap/app.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
    }

    public function testUserBadgeCreation()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $badge = UserBadge::create([
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_BENCH_BEGINNER,
            'granted_at' => Carbon::now()
        ]);

        $this->seeInDatabase('user_badges', [
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_BENCH_BEGINNER
        ]);

        $this->assertEquals($user->id, $badge->user_id);
        $this->assertEquals(UserBadge::BADGE_BENCH_BEGINNER, $badge->badge_code);
        $this->assertInstanceOf(\Carbon\Carbon::class, $badge->granted_at);
    }

    public function testUserBadgeRelationships()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $badge = UserBadge::create([
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_GLAM_JUROR,
            'granted_at' => Carbon::now()
        ]);

        // Test belongsTo relationship
        $this->assertInstanceOf(User::class, $badge->user);
        $this->assertEquals($user->id, $badge->user->id);

        // Test hasMany relationship from User
        $this->assertTrue($user->badges->contains($badge));
    }

    public function testBadgeConstants()
    {
        // Verify all badge constants are defined
        $this->assertEquals('bench_beginner', UserBadge::BADGE_BENCH_BEGINNER);
        $this->assertEquals('glam_juror', UserBadge::BADGE_GLAM_JUROR);
        $this->assertEquals('court_correspondent', UserBadge::BADGE_COURT_CORRESPONDENT);
        $this->assertEquals('senior_council', UserBadge::BADGE_SENIOR_COUNCIL);
        $this->assertEquals('beauty_magistrate', UserBadge::BADGE_BEAUTY_MAGISTRATE);
        $this->assertEquals('glam_judge', UserBadge::BADGE_GLAM_JUDGE);
    }

    public function testGetBadgeInfoMethod()
    {
        // Test bench_beginner
        $info = UserBadge::getBadgeInfo(UserBadge::BADGE_BENCH_BEGINNER);
        $this->assertEquals('Bench Beginner', $info['name']);
        $this->assertEquals('Welcome to GlamJury!', $info['description']);
        $this->assertEquals(0, $info['min_points']);

        // Test glam_juror
        $info = UserBadge::getBadgeInfo(UserBadge::BADGE_GLAM_JUROR);
        $this->assertEquals('Glam Juror', $info['name']);
        $this->assertEquals('Active community member', $info['description']);
        $this->assertEquals(200, $info['min_points']);

        // Test court_correspondent
        $info = UserBadge::getBadgeInfo(UserBadge::BADGE_COURT_CORRESPONDENT);
        $this->assertEquals('Court Correspondent', $info['name']);
        $this->assertEquals('Experienced reviewer', $info['description']);
        $this->assertEquals(500, $info['min_points']);

        // Test senior_council
        $info = UserBadge::getBadgeInfo(UserBadge::BADGE_SENIOR_COUNCIL);
        $this->assertEquals('Senior Council', $info['name']);
        $this->assertEquals('Trusted community voice', $info['description']);
        $this->assertEquals(1000, $info['min_points']);

        // Test beauty_magistrate
        $info = UserBadge::getBadgeInfo(UserBadge::BADGE_BEAUTY_MAGISTRATE);
        $this->assertEquals('Beauty Magistrate', $info['name']);
        $this->assertEquals('Expert reviewer', $info['description']);
        $this->assertEquals(2000, $info['min_points']);

        // Test glam_judge
        $info = UserBadge::getBadgeInfo(UserBadge::BADGE_GLAM_JUDGE);
        $this->assertEquals('Glam Judge', $info['name']);
        $this->assertEquals('Ultimate authority', $info['description']);
        $this->assertEquals(5000, $info['min_points']);

        // Test unknown badge
        $info = UserBadge::getBadgeInfo('unknown_badge');
        $this->assertEquals('Unknown Badge', $info['name']);
        $this->assertEquals('', $info['description']);
        $this->assertEquals(0, $info['min_points']);
    }

    public function testBadgeProgressionThresholds()
    {
        // Test that badge thresholds are in ascending order
        $badges = [
            UserBadge::BADGE_BENCH_BEGINNER => 0,
            UserBadge::BADGE_GLAM_JUROR => 200,
            UserBadge::BADGE_COURT_CORRESPONDENT => 500,
            UserBadge::BADGE_SENIOR_COUNCIL => 1000,
            UserBadge::BADGE_BEAUTY_MAGISTRATE => 2000,
            UserBadge::BADGE_GLAM_JUDGE => 5000,
        ];

        $previousThreshold = -1;
        foreach ($badges as $badgeCode => $threshold) {
            $info = UserBadge::getBadgeInfo($badgeCode);
            $this->assertEquals($threshold, $info['min_points']);
            $this->assertGreaterThan($previousThreshold, $threshold);
            $previousThreshold = $threshold;
        }
    }

    public function testUniqueBadgeConstraint()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Create first badge
        UserBadge::create([
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_BENCH_BEGINNER,
            'granted_at' => Carbon::now()
        ]);

        // Try to create duplicate badge - should fail
        try {
            UserBadge::create([
                'user_id' => $user->id,
                'badge_code' => UserBadge::BADGE_BENCH_BEGINNER,
                'granted_at' => Carbon::now()
            ]);
            $this->fail('Expected exception for duplicate badge was not thrown');
        } catch (\Exception $e) {
            // Expected behavior - duplicate should fail
            $this->assertTrue(true);
        }

        // Verify only one badge exists
        $this->assertEquals(1, UserBadge::where('user_id', $user->id)
            ->where('badge_code', UserBadge::BADGE_BENCH_BEGINNER)
            ->count());
    }

    public function testMultipleBadgesForSameUser()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $badges = [
            UserBadge::BADGE_BENCH_BEGINNER,
            UserBadge::BADGE_GLAM_JUROR,
            UserBadge::BADGE_COURT_CORRESPONDENT
        ];

        foreach ($badges as $badgeCode) {
            UserBadge::create([
                'user_id' => $user->id,
                'badge_code' => $badgeCode,
                'granted_at' => Carbon::now()
            ]);
        }

        // Verify all badges were created
        $this->assertEquals(3, UserBadge::where('user_id', $user->id)->count());

        // Verify each badge exists
        foreach ($badges as $badgeCode) {
            $this->seeInDatabase('user_badges', [
                'user_id' => $user->id,
                'badge_code' => $badgeCode
            ]);
        }
    }

    public function testBadgeTimestamps()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $specificTime = \Carbon\Carbon::parse('2025-01-15 14:30:00');
        
        $badge = UserBadge::create([
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_GLAM_JUROR,
            'granted_at' => $specificTime
        ]);

        // Verify granted_at timestamp
        $this->assertEquals($specificTime->format('Y-m-d H:i:s'), $badge->granted_at->format('Y-m-d H:i:s'));
        
        // Verify created_at and updated_at are set
        $this->assertNotNull($badge->created_at);
        $this->assertNotNull($badge->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $badge->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $badge->updated_at);
    }

    public function testBadgeCascadeDeleteOnUserDeletion()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $badge = UserBadge::create([
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_BENCH_BEGINNER,
            'granted_at' => Carbon::now()
        ]);

        $badgeId = $badge->id;

        // Delete user
        $user->delete();

        // Verify badge is also deleted (cascade)
        $this->notSeeInDatabase('user_badges', ['id' => $badgeId]);
    }

    public function testBadgeGrantedAtDefaultValue()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Create badge without explicitly setting granted_at
        $badge = UserBadge::create([
            'user_id' => $user->id,
            'badge_code' => UserBadge::BADGE_BENCH_BEGINNER
        ]);

        // Should default to current timestamp
        $this->assertNotNull($badge->granted_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $badge->granted_at);
        
        // Should be close to now (within 5 seconds)
        $diff = abs($badge->granted_at->diffInSeconds(now()));
        $this->assertLessThan(5, $diff);
    }

    public function testBadgeProgressionLogic()
    {
        // Test the badge progression thresholds match the PointsService logic
        $expectedBadgeThresholds = [
            'bench_beginner' => 0,
            'glam_juror' => 200,
            'court_correspondent' => 500,
            'senior_council' => 1000,
            'beauty_magistrate' => 2000,
            'glam_judge' => 5000,
        ];

        foreach ($expectedBadgeThresholds as $badgeCode => $expectedThreshold) {
            $info = UserBadge::getBadgeInfo($badgeCode);
            $this->assertEquals($expectedThreshold, $info['min_points'], 
                "Badge {$badgeCode} should have threshold {$expectedThreshold}");
        }
    }

    public function testAllBadgeCodesHaveValidInfo()
    {
        $badgeCodes = [
            UserBadge::BADGE_BENCH_BEGINNER,
            UserBadge::BADGE_GLAM_JUROR,
            UserBadge::BADGE_COURT_CORRESPONDENT,
            UserBadge::BADGE_SENIOR_COUNCIL,
            UserBadge::BADGE_BEAUTY_MAGISTRATE,
            UserBadge::BADGE_GLAM_JUDGE
        ];

        foreach ($badgeCodes as $badgeCode) {
            $info = UserBadge::getBadgeInfo($badgeCode);
            
            // Verify all required fields are present and valid
            $this->assertIsString($info['name']);
            $this->assertNotEmpty($info['name']);
            $this->assertIsString($info['description']);
            // Description can be empty for some badges
            $this->assertIsInt($info['min_points']);
            $this->assertGreaterThanOrEqual(0, $info['min_points']);
        }
    }

    public function testBadgeCodeValidation()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Test all valid badge codes can be created
        $validBadgeCodes = [
            UserBadge::BADGE_BENCH_BEGINNER,
            UserBadge::BADGE_GLAM_JUROR,
            UserBadge::BADGE_COURT_CORRESPONDENT,
            UserBadge::BADGE_SENIOR_COUNCIL,
            UserBadge::BADGE_BEAUTY_MAGISTRATE,
            UserBadge::BADGE_GLAM_JUDGE
        ];

        foreach ($validBadgeCodes as $badgeCode) {
            $badge = UserBadge::create([
                'user_id' => $user->id,
                'badge_code' => $badgeCode,
                'granted_at' => Carbon::now()
            ]);
            
            $this->seeInDatabase('user_badges', [
                'user_id' => $user->id,
                'badge_code' => $badgeCode
            ]);
        }
    }
}