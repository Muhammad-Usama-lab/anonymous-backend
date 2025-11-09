<?php

use Laravel\Lumen\Testing\TestCase;
use App\Models\User;
use App\Models\RewardCandidate;
use Carbon\Carbon;

class RewardCandidateTest extends TestCase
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

    public function testRewardCandidateCreation()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Reached 500 points milestone',
            'status' => 'pending',
            'reward_data' => [
                'type' => 'milestone',
                'points' => 500,
                'suggested_reward' => 'Coffee shop voucher ($5)'
            ]
        ]);

        $this->seeInDatabase('reward_candidates', [
            'user_id' => $user->id,
            'reason' => 'Reached 500 points milestone',
            'status' => 'pending'
        ]);

        $this->assertEquals($user->id, $rewardCandidate->user_id);
        $this->assertEquals('Reached 500 points milestone', $rewardCandidate->reason);
        $this->assertEquals('pending', $rewardCandidate->status);
        $this->assertIsArray($rewardCandidate->reward_data);
    }

    public function testRewardCandidateRelationships()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $approver = User::create([
            'username' => 'admin_' . uniqid(),
            'email' => 'admin_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'ceo',
            'points_total' => 0
        ]);

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Reached 1000 points',
            'status' => 'approved',
            'approved_by' => $approver->id,
            'issued_at' => Carbon::now(),
            'reward_data' => ['type' => 'milestone', 'points' => 1000]
        ]);

        // Test belongsTo user relationship
        $this->assertInstanceOf(User::class, $rewardCandidate->user);
        $this->assertEquals($user->id, $rewardCandidate->user->id);
        $this->assertEquals($user->name, $rewardCandidate->user->name);

        // Test belongsTo approver relationship
        $this->assertInstanceOf(User::class, $rewardCandidate->approver);
        $this->assertEquals($approver->id, $rewardCandidate->approver->id);
        $this->assertEquals($approver->name, $rewardCandidate->approver->name);
    }

    public function testRewardCandidateStatusEnum()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        // Test all valid status values
        $validStatuses = ['pending', 'approved', 'rejected'];

        foreach ($validStatuses as $status) {
            $rewardCandidate = RewardCandidate::create([
                'user_id' => $user->id,
                'reason' => "Test reason for {$status}",
                'status' => $status,
                'reward_data' => ['test' => true]
            ]);

            $this->assertDatabaseHas('reward_candidates', [
                'user_id' => $user->id,
                'status' => $status
            ]);
        }
    }

    public function testRewardCandidateDefaultStatus()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        // Create reward candidate without explicit status
        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test milestone',
            'reward_data' => ['type' => 'test']
        ]);

        // Should default to 'pending'
        $this->assertEquals('pending', $rewardCandidate->status);
        $this->seeInDatabase('reward_candidates', [
            'user_id' => $user->id,
            'status' => 'pending'
        ]);
    }

    public function testRewardDataJsonCasting()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $rewardData = [
            'type' => 'milestone',
            'points' => 1000,
            'suggested_reward' => 'Beauty product sample pack',
            'additional_info' => [
                'eligibility_date' => '2025-01-15',
                'special_notes' => 'High-value user'
            ]
        ];

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Reached 1000 points',
            'status' => 'pending',
            'reward_data' => $rewardData
        ]);

        // Test that reward_data is properly cast to array
        $this->assertIsArray($rewardCandidate->reward_data);
        $this->assertEquals($rewardData, $rewardCandidate->reward_data);

        // Test nested array access
        $this->assertEquals('High-value user', $rewardCandidate->reward_data['additional_info']['special_notes']);

        // Test that reward_data can be null
        $rewardCandidate2 = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test null reward data',
            'status' => 'pending',
            'reward_data' => null
        ]);

        $this->assertNull($rewardCandidate2->reward_data);
    }

    public function testIssuedAtTimestampCasting()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $specificTime = \Carbon\Carbon::parse('2025-01-15 10:30:45');

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test issued timestamp',
            'status' => 'approved',
            'issued_at' => $specificTime,
            'reward_data' => ['type' => 'test']
        ]);

        // Test that issued_at is properly cast to Carbon instance
        $this->assertInstanceOf(\Carbon\Carbon::class, $rewardCandidate->issued_at);
        $this->assertEquals($specificTime->format('Y-m-d H:i:s'), $rewardCandidate->issued_at->format('Y-m-d H:i:s'));

        // Test that issued_at can be null
        $rewardCandidate2 = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test null issued timestamp',
            'status' => 'pending',
            'reward_data' => ['type' => 'test']
        ]);

        $this->assertNull($rewardCandidate2->issued_at);
    }

    public function testApprovalWorkflow()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $admin = User::create([
            'username' => 'admin_' . uniqid(),
            'email' => 'admin_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'ceo',
            'points_total' => 0
        ]);

        // Create pending reward candidate
        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Reached 500 points',
            'status' => 'pending',
            'reward_data' => [
                'type' => 'milestone',
                'points' => 500,
                'suggested_reward' => 'Coffee voucher'
            ]
        ]);

        // Simulate approval
        $approvalTime = now();
        $rewardCandidate->update([
            'status' => 'approved',
            'approved_by' => $admin->id,
            'issued_at' => $approvalTime,
            'reward_data' => array_merge($rewardCandidate->reward_data, [
                'approved_reward' => 'Coffee shop voucher ($5)',
                'approval_notes' => 'Standard milestone reward'
            ])
        ]);

        // Verify approval data
        $rewardCandidate->refresh();
        $this->assertEquals('approved', $rewardCandidate->status);
        $this->assertEquals($admin->id, $rewardCandidate->approved_by);
        $this->assertInstanceOf(\Carbon\Carbon::class, $rewardCandidate->issued_at);
        $this->assertEquals('Coffee shop voucher ($5)', $rewardCandidate->reward_data['approved_reward']);
    }

    public function testRejectionWorkflow()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $admin = User::create([
            'username' => 'admin_' . uniqid(),
            'email' => 'admin_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'ceo',
            'points_total' => 0
        ]);

        // Create pending reward candidate
        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Special request',
            'status' => 'pending',
            'reward_data' => [
                'type' => 'special_request',
                'requested_reward' => 'Expensive spa day'
            ]
        ]);

        // Simulate rejection
        $rewardCandidate->update([
            'status' => 'rejected',
            'approved_by' => $admin->id,
            'reward_data' => array_merge($rewardCandidate->reward_data, [
                'rejection_reason' => 'Reward too expensive for current point level',
                'alternative_suggestion' => 'Consider smaller reward option'
            ])
        ]);

        // Verify rejection data
        $rewardCandidate->refresh();
        $this->assertEquals('rejected', $rewardCandidate->status);
        $this->assertEquals($admin->id, $rewardCandidate->approved_by);
        $this->assertNull($rewardCandidate->issued_at); // Should remain null for rejections
        $this->assertEquals('Reward too expensive for current point level', $rewardCandidate->reward_data['rejection_reason']);
    }

    public function testCascadeDeleteOnUserDeletion()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test cascade delete',
            'status' => 'pending',
            'reward_data' => ['type' => 'test']
        ]);

        $candidateId = $rewardCandidate->id;

        // Delete user
        $user->delete();

        // Verify reward candidate is also deleted (cascade)
        $this->notSeeInDatabase('reward_candidates', ['id' => $candidateId]);
    }

    public function testSetNullOnApproverDeletion()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $admin = User::create([
            'username' => 'admin_' . uniqid(),
            'email' => 'admin_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'ceo',
            'points_total' => 0
        ]);

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test set null',
            'status' => 'approved',
            'approved_by' => $admin->id,
            'issued_at' => Carbon::now(),
            'reward_data' => ['type' => 'test']
        ]);

        $candidateId = $rewardCandidate->id;

        // Delete admin user
        $admin->delete();

        // Verify reward candidate still exists but approved_by is null
        $rewardCandidate->refresh();
        $this->assertNotNull($rewardCandidate);
        $this->assertNull($rewardCandidate->approved_by);
        $this->seeInDatabase('reward_candidates', [
            'id' => $candidateId,
            'approved_by' => null
        ]);
    }

    public function testMultipleRewardCandidatesForUser()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 1500
        ]);

        $reasons = [
            'Reached 500 points',
            'Reached 1000 points',
            'Special contribution to community',
            'Monthly top reviewer'
        ];

        foreach ($reasons as $reason) {
            RewardCandidate::create([
                'user_id' => $user->id,
                'reason' => $reason,
                'status' => 'pending',
                'reward_data' => [
                    'type' => str_contains($reason, 'points') ? 'milestone' : 'special',
                    'reason' => $reason
                ]
            ]);
        }

        // Verify all reward candidates were created
        $this->assertEquals(4, RewardCandidate::where('user_id', $user->id)->count());

        // Verify each reason exists
        foreach ($reasons as $reason) {
            $this->seeInDatabase('reward_candidates', [
                'user_id' => $user->id,
                'reason' => $reason
            ]);
        }
    }

    public function testTimestamps()
    {
        $user = User::create([
            'username' => 'testuser_' . uniqid(),
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => app('hash')->make('password'),
            'role' => 'client',
            'points_total' => 500
        ]);

        $rewardCandidate = RewardCandidate::create([
            'user_id' => $user->id,
            'reason' => 'Test timestamps',
            'status' => 'pending',
            'reward_data' => ['type' => 'test']
        ]);

        // Verify timestamps are set
        $this->assertNotNull($rewardCandidate->created_at);
        $this->assertNotNull($rewardCandidate->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $rewardCandidate->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $rewardCandidate->updated_at);

        // Test updated_at changes on update
        $originalUpdatedAt = $rewardCandidate->updated_at;
        sleep(1); // Ensure time difference
        
        $rewardCandidate->update(['status' => 'approved']);
        $rewardCandidate->refresh();
        
        $this->assertGreaterThan($originalUpdatedAt, $rewardCandidate->updated_at);
    }
}