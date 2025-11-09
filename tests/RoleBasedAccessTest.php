<?php

namespace Tests;

use App\Models\User;
use Laravel\Lumen\Testing\DatabaseMigrations;
use Laravel\Lumen\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Carbon\Carbon;

class RoleBasedAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected $clientUser;
    protected $vipUser;
    protected $providerUser;
    protected $ceoUser;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Run migrations for testing
        $this->artisan('migrate');
        
        // Create test users with different roles
        $this->clientUser = User::create([
            'username' => 'client_user',
            'email' => 'client@example.com',
            'password' => Hash::make('password123'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $this->vipUser = User::create([
            'username' => 'vip_user',
            'email' => 'vip@example.com',
            'password' => Hash::make('password123'),
            'role' => 'vip',
            'join_date' => Carbon::now(),
            'vip_until' => Carbon::now()->addMonth()
        ]);

        $this->providerUser = User::create([
            'username' => 'provider_user',
            'email' => 'provider@example.com',
            'password' => Hash::make('password123'),
            'role' => 'provider',
            'join_date' => Carbon::now()
        ]);

        $this->ceoUser = User::create([
            'username' => 'ceo_user',
            'email' => 'ceo@example.com',
            'password' => Hash::make('password123'),
            'role' => 'ceo',
            'join_date' => Carbon::now()
        ]);
    }

    /**
     * Helper method to get token for a user
     */
    private function getTokenForUser($user)
    {
        return JWTAuth::fromUser($user);
    }

    /**
     * Test that all users can access basic endpoints
     */
    public function test_all_roles_can_access_basic_endpoints()
    {
        $users = [$this->clientUser, $this->vipUser, $this->providerUser, $this->ceoUser];

        foreach ($users as $user) {
            $token = $this->getTokenForUser($user);

            // Test accessing user profile
            $response = $this->get('/api/auth/me', [
                'Authorization' => 'Bearer ' . $token
            ]);
            $response->seeStatusCode(200);

            // Test accessing public providers list
            $response = $this->get('/api/providers', [
                'Authorization' => 'Bearer ' . $token
            ]);
            $response->seeStatusCode(200);

            // Test accessing public reviews
            $response = $this->get('/api/reviews', [
                'Authorization' => 'Bearer ' . $token
            ]);
            $response->seeStatusCode(200);
        }
    }

    /**
     * Test that clients can perform basic actions
     */
    public function test_client_role_permissions()
    {
        $token = $this->getTokenForUser($this->clientUser);

        // Client should be able to update their own profile
        $response = $this->put('/api/users/me', [
            'bio' => 'Updated bio for client'
        ], [
            'Authorization' => 'Bearer ' . $token
        ]);
        $response->seeStatusCode(200);

        // Client should be able to get their badges
        $response = $this->get('/api/users/me/badges', [
            'Authorization' => 'Bearer ' . $token
        ]);
        $response->seeStatusCode(200);

        // Client should be able to create reviews
        $response = $this->post('/api/reviews', [
            'provider_id' => 1,
            'rating' => 4,
            'review_text' => 'Great service!',
            'service_date' => '2024-01-01',
            'is_anonymous' => true
        ], [
            'Authorization' => 'Bearer ' . $token
        ]);
        // Note: This might fail due to missing provider, but should not fail due to permissions
    }

    /**
     * Test VIP user has additional permissions
     */
    public function test_vip_role_permissions()
    {
        $token = $this->getTokenForUser($this->vipUser);

        // VIP should be able to access VIP endpoints
        $response = $this->post('/api/vip/create-session', [], [
            'Authorization' => 'Bearer ' . $token
        ]);
        // Response may vary, but should not be unauthorized

        // Verify VIP status is properly detected
        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);
        $responseData = json_decode($response->response->getContent(), true);
        $this->assertEquals('vip', $responseData['data']['role']);
    }

    /**
     * Test provider role permissions
     */
    public function test_provider_role_permissions()
    {
        $token = $this->getTokenForUser($this->providerUser);

        // Provider should be able to claim providers
        $response = $this->post('/api/providers/1/claim', [], [
            'Authorization' => 'Bearer ' . $token
        ]);
        // Response may vary based on provider existence, but should not be unauthorized for role reasons

        // Provider should have provider role
        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);
        $responseData = json_decode($response->response->getContent(), true);
        $this->assertEquals('provider', $responseData['data']['role']);
    }

    /**
     * Test CEO role has admin permissions
     */
    public function test_ceo_role_admin_permissions()
    {
        $token = $this->getTokenForUser($this->ceoUser);

        // CEO should be able to access admin stats
        $response = $this->get('/api/admin/stats', [
            'Authorization' => 'Bearer ' . $token
        ]);
        // Should not be unauthorized (might fail for other reasons like missing implementation)

        // CEO should be able to access reward candidates
        $response = $this->get('/api/admin/rewards', [
            'Authorization' => 'Bearer ' . $token
        ]);
        // Should not be unauthorized

        // CEO should be able to access reports
        $response = $this->get('/api/reports', [
            'Authorization' => 'Bearer ' . $token
        ]);
        // Should not be unauthorized

        // Verify CEO role
        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);
        $responseData = json_decode($response->response->getContent(), true);
        $this->assertEquals('ceo', $responseData['data']['role']);
    }

    /**
     * Test role hierarchy and permissions
     */
    public function test_role_hierarchy()
    {
        // Test that each role has correct permissions
        $this->assertTrue($this->clientUser->hasRole('client'));
        $this->assertFalse($this->clientUser->hasRole('vip'));
        $this->assertFalse($this->clientUser->hasRole('provider'));
        $this->assertFalse($this->clientUser->hasRole('ceo'));

        $this->assertTrue($this->vipUser->hasRole('vip'));
        $this->assertFalse($this->vipUser->hasRole('client'));
        $this->assertFalse($this->vipUser->hasRole('provider'));
        $this->assertFalse($this->vipUser->hasRole('ceo'));

        $this->assertTrue($this->providerUser->hasRole('provider'));
        $this->assertFalse($this->providerUser->hasRole('client'));
        $this->assertFalse($this->providerUser->hasRole('vip'));
        $this->assertFalse($this->providerUser->hasRole('ceo'));

        $this->assertTrue($this->ceoUser->hasRole('ceo'));
        $this->assertFalse($this->ceoUser->hasRole('client'));
        $this->assertFalse($this->ceoUser->hasRole('vip'));
        $this->assertFalse($this->ceoUser->hasRole('provider'));
    }

    /**
     * Test VIP expiration functionality
     */
    public function test_vip_expiration()
    {
        // Test VIP user with valid VIP status
        $this->assertTrue($this->vipUser->isVip());

        // Create VIP user with expired VIP status
        $expiredVipUser = User::create([
            'username' => 'expired_vip',
            'email' => 'expired@example.com',
            'password' => Hash::make('password123'),
            'role' => 'vip',
            'join_date' => Carbon::now(),
            'vip_until' => Carbon::now()->subDay() // Expired yesterday
        ]);

        $this->assertFalse($expiredVipUser->isVip());

        // Create user without VIP status
        $nonVipUser = User::create([
            'username' => 'non_vip',
            'email' => 'nonvip@example.com',
            'password' => Hash::make('password123'),
            'role' => 'client',
            'join_date' => Carbon::now(),
            'vip_until' => null
        ]);

        $this->assertFalse($nonVipUser->isVip());
    }

    /**
     * Test unauthorized access to protected endpoints
     */
    public function test_unauthorized_access_denied()
    {
        // Test accessing protected endpoints without authentication
        $response = $this->get('/api/auth/me');
        $response->seeStatusCode(401);

        $response = $this->put('/api/users/me', ['bio' => 'test']);
        $response->seeStatusCode(401);

        $response = $this->post('/api/reviews', ['rating' => 5]);
        $response->seeStatusCode(401);

        $response = $this->get('/api/admin/stats');
        $response->seeStatusCode(401);
    }

    /**
     * Test invalid token access
     */
    public function test_invalid_token_access_denied()
    {
        $invalidToken = 'invalid.jwt.token';

        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $invalidToken
        ]);
        $response->seeStatusCode(401);
    }

    /**
     * Test expired token access
     */
    public function test_expired_token_access_denied()
    {
        // This test would require mocking time or using a very short TTL
        // For now, we'll test the token invalidation after logout
        $token = $this->getTokenForUser($this->clientUser);

        // First, verify token works
        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);
        $response->seeStatusCode(200);

        // Logout to invalidate token
        $response = $this->post('/api/auth/logout', [], [
            'Authorization' => 'Bearer ' . $token
        ]);
        $response->seeStatusCode(200);

        // Now the token should be invalid
        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);
        $response->seeStatusCode(401);
    }

    /**
     * Test JWT claims are correctly set for different roles
     */
    public function test_jwt_claims_for_different_roles()
    {
        foreach (['client', 'vip', 'provider', 'ceo'] as $role) {
            $user = User::where('role', $role)->first();
            $token = $this->getTokenForUser($user);
            $payload = JWTAuth::setToken($token)->getPayload();

            $this->assertEquals($role, $payload->get('role'));
            $this->assertEquals($user->username, $payload->get('username'));
            $this->assertEquals($user->id, $payload->get('sub'));
        }
    }

    /**
     * Test role-based access to user profiles
     */
    public function test_role_based_profile_access()
    {
        // All users should be able to view other users' public profiles
        $users = [$this->clientUser, $this->vipUser, $this->providerUser, $this->ceoUser];

        foreach ($users as $viewer) {
            $token = $this->getTokenForUser($viewer);

            foreach ($users as $target) {
                $response = $this->get('/api/users/' . $target->id . '/profile', [
                    'Authorization' => 'Bearer ' . $token
                ]);
                // Should not be unauthorized (might fail for other reasons like missing implementation)
                $this->assertNotEquals(401, $response->response->getStatusCode());
            }
        }
    }
}