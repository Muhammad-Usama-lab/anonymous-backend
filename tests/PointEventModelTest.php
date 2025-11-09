<?php

use Laravel\Lumen\Testing\TestCase;
use App\Models\User;
use App\Models\PointEvent;

class PointEventModelTest extends TestCase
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

    public function testPointEventCreation()
    {
        // Create test user
        $user = User::create([
            'username' => 'testuser',
            'email' => 'test@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Create point event
        $pointEvent = PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100,
            'meta' => ['review_id' => 1]
        ]);

        $this->seeInDatabase('point_events', [
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100
        ]);

        $this->assertEquals(['review_id' => 1], $pointEvent->meta);
        $this->assertEquals($user->id, $pointEvent->user_id);
    }

    public function testPointEventRelationships()
    {
        $user = User::create([
            'username' => 'testuser2',
            'email' => 'test2@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $pointEvent = PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100,
            'meta' => ['review_id' => 1]
        ]);

        // Test belongsTo relationship
        $this->assertInstanceOf(User::class, $pointEvent->user);
        $this->assertEquals($user->id, $pointEvent->user->id);

        // Test hasMany relationship from User
        $this->assertTrue($user->pointEvents->contains($pointEvent));
    }

    public function testGetPointsForActionMethod()
    {
        // Test default point values
        $this->assertEquals(100, PointEvent::getPointsForAction(PointEvent::ACTION_REVIEW_SUBMIT));
        $this->assertEquals(150, PointEvent::getPointsForAction(PointEvent::ACTION_REVIEW_VERIFIED));
        $this->assertEquals(50, PointEvent::getPointsForAction(PointEvent::ACTION_SOCIAL_SHARE));
        $this->assertEquals(70, PointEvent::getPointsForAction(PointEvent::ACTION_REFERRAL));
        $this->assertEquals(25, PointEvent::getPointsForAction(PointEvent::ACTION_INTERACTION));
        $this->assertEquals(200, PointEvent::getPointsForAction(PointEvent::ACTION_VIP_SIGNUP));
        $this->assertEquals(5, PointEvent::getPointsForAction(PointEvent::ACTION_COMMENT));
        $this->assertEquals(1, PointEvent::getPointsForAction(PointEvent::ACTION_LIKE));
        
        // Test invalid action
        $this->assertEquals(0, PointEvent::getPointsForAction('invalid_action'));
    }

    public function testActionConstants()
    {
        // Verify all action constants are defined
        $this->assertEquals('review_submit', PointEvent::ACTION_REVIEW_SUBMIT);
        $this->assertEquals('review_verified', PointEvent::ACTION_REVIEW_VERIFIED);
        $this->assertEquals('social_share', PointEvent::ACTION_SOCIAL_SHARE);
        $this->assertEquals('referral', PointEvent::ACTION_REFERRAL);
        $this->assertEquals('interaction', PointEvent::ACTION_INTERACTION);
        $this->assertEquals('vip_signup', PointEvent::ACTION_VIP_SIGNUP);
        $this->assertEquals('comment', PointEvent::ACTION_COMMENT);
        $this->assertEquals('like', PointEvent::ACTION_LIKE);
    }

    public function testPointEventEnumValidation()
    {
        $user = User::create([
            'username' => 'testuser2',
            'email' => 'test2@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Test that all valid enum values can be created
        $validActions = [
            'review_submit', 'review_verified', 'social_share', 
            'referral', 'interaction', 'vip_signup', 'comment', 'like'
        ];

        foreach ($validActions as $action) {
            $pointEvent = PointEvent::create([
                'user_id' => $user->id,
                'action' => $action,
                'points' => 10,
                'meta' => []
            ]);
            
            $this->seeInDatabase('point_events', [
                'user_id' => $user->id,
                'action' => $action,
                'points' => 10
            ]);
        }
    }

    public function testMetaDataCasting()
    {
        $user = User::create([
            'username' => 'testuser2',
            'email' => 'test2@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $metaData = [
            'review_id' => 123,
            'provider_id' => 456,
            'social_platform' => 'instagram',
            'referral_code' => 'ABC123'
        ];

        $pointEvent = PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REFERRAL,
            'points' => 70,
            'meta' => $metaData
        ]);

        // Test that meta data is properly cast to array
        $this->assertIsArray($pointEvent->meta);
        $this->assertEquals($metaData, $pointEvent->meta);

        // Test that meta can be null
        $pointEvent2 = PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_LIKE,
            'points' => 1,
            'meta' => null
        ]);

        $this->assertNull($pointEvent2->meta);
    }

    public function testPointEventTimestamps()
    {
        $user = User::create([
            'username' => 'testuser2',
            'email' => 'test2@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $pointEvent = PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100,
            'meta' => []
        ]);

        // Verify timestamps are set
        $this->assertNotNull($pointEvent->created_at);
        $this->assertNotNull($pointEvent->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $pointEvent->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $pointEvent->updated_at);
    }

    public function testCascadeDeleteOnUserDeletion()
    {
        $user = User::create([
            'username' => 'testuser2',
            'email' => 'test2@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        $pointEvent = PointEvent::create([
            'user_id' => $user->id,
            'action' => PointEvent::ACTION_REVIEW_SUBMIT,
            'points' => 100,
            'meta' => []
        ]);

        $pointEventId = $pointEvent->id;

        // Delete user
        $user->delete();

        // Verify point event is also deleted (cascade)
        $this->notSeeInDatabase('point_events', ['id' => $pointEventId]);
    }

    public function testBulkPointEventCreation()
    {
        $user = User::create([
            'username' => 'testuser2',
            'email' => 'test2@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 0
        ]);

        // Create multiple point events for different actions
        $events = [
            ['action' => PointEvent::ACTION_REVIEW_SUBMIT, 'points' => 100],
            ['action' => PointEvent::ACTION_LIKE, 'points' => 1],
            ['action' => PointEvent::ACTION_COMMENT, 'points' => 5],
            ['action' => PointEvent::ACTION_SOCIAL_SHARE, 'points' => 50],
        ];

        foreach ($events as $eventData) {
            PointEvent::create([
                'user_id' => $user->id,
                'action' => $eventData['action'],
                'points' => $eventData['points'],
                'meta' => []
            ]);
        }

        // Verify all events were created
        $this->assertEquals(4, PointEvent::where('user_id', $user->id)->count());
        
        // Verify total points calculation
        $totalPoints = PointEvent::where('user_id', $user->id)->sum('points');
        $this->assertEquals(156, $totalPoints); // 100 + 1 + 5 + 50
    }
}