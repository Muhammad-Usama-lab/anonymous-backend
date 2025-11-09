<?php

namespace Tests;

use App\Models\User;
use Laravel\Lumen\Testing\DatabaseMigrations;
use Laravel\Lumen\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Carbon\Carbon;

class AuthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Run migrations for testing
        $this->artisan('migrate');
    }

    /**
     * Test user registration endpoint
     */
    public function test_user_can_register_successfully()
    {
        $userData = [
            'username' => 'registeruser_' . time(),
            'email' => 'register_' . time() . '@example.com',
            'password' => 'password123'
        ];

        $response = $this->post('/api/auth/register', $userData);

        $response->seeStatusCode(201)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'access_token',
                         'token_type',
                         'expires_in',
                         'user' => [
                             'id',
                             'username',
                             'email',
                             'role',
                             'join_date'
                         ]
                     ]
                 ]);

        // Verify user was created in database
        $this->seeInDatabase('users', [
            'username' => $userData['username'],
            'email' => $userData['email'],
            'role' => 'client'
        ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertEquals('client', $responseData['data']['user']['role']);
        $this->assertNotEmpty($responseData['data']['access_token']);
        $this->assertEquals('bearer', $responseData['data']['token_type']);
    }

    /**
     * Test registration validation - duplicate username
     */
    public function test_registration_fails_with_duplicate_username()
    {
        $timestamp = time();
        // Create existing user
        User::create([
            'username' => 'existinguser_' . $timestamp,
            'email' => 'existing_' . $timestamp . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $userData = [
            'username' => 'existinguser_' . $timestamp, // Duplicate username
            'email' => 'newemail_' . $timestamp . '@example.com',
            'password' => 'password123'
        ];

        $response = $this->post('/api/auth/register', $userData);

        $response->seeStatusCode(422)
                 ->seeJsonStructure([
                     'success',
                     'message',
                     'errors' => ['username']
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertFalse($responseData['success']);
        $this->assertEquals('Validation failed', $responseData['message']);
    }

    /**
     * Test registration validation - duplicate email
     */
    public function test_registration_fails_with_duplicate_email()
    {
        $timestamp = time() + 1;
        // Create existing user
        User::create([
            'username' => 'existinguser_' . $timestamp,
            'email' => 'existing_' . $timestamp . '@example.com',
            'password' => Hash::make('password'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $userData = [
            'username' => 'newuser_' . $timestamp,
            'email' => 'existing_' . $timestamp . '@example.com', // Duplicate email
            'password' => 'password123'
        ];

        $response = $this->post('/api/auth/register', $userData);

        $response->seeStatusCode(422)
                 ->seeJsonStructure([
                     'success',
                     'message',
                     'errors' => ['email']
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertFalse($responseData['success']);
    }

    /**
     * Test registration validation - invalid data
     */
    public function test_registration_fails_with_invalid_data()
    {
        $userData = [
            'username' => '', // Empty username
            'email' => 'invalid-email', // Invalid email format
            'password' => '123' // Too short password
        ];

        $response = $this->post('/api/auth/register', $userData);

        $response->seeStatusCode(422)
                 ->seeJsonStructure([
                     'success',
                     'message',
                     'errors' => ['username', 'email', 'password']
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertFalse($responseData['success']);
        $this->assertEquals('Validation failed', $responseData['message']);
    }

    /**
     * Test user login endpoint
     */
    public function test_user_can_login_successfully()
    {
        $timestamp = time() + 10;
        // Create test user
        $user = User::create([
            'username' => 'loginuser_' . $timestamp,
            'email' => 'login_' . $timestamp . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $loginData = [
            'username' => 'loginuser_' . $timestamp,
            'password' => 'password123'
        ];

        $response = $this->post('/api/auth/login', $loginData);

        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'access_token',
                         'token_type',
                         'expires_in',
                         'user' => [
                             'id',
                             'username',
                             'email',
                             'role'
                         ]
                     ]
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertEquals($user->id, $responseData['data']['user']['id']);
        $this->assertEquals('loginuser_' . $timestamp, $responseData['data']['user']['username']);
        $this->assertNotEmpty($responseData['data']['access_token']);
    }

    /**
     * Test login with invalid credentials
     */
    public function test_login_fails_with_invalid_credentials()
    {
        $timestamp = time() + 20;
        // Create test user
        User::create([
            'username' => 'testuser_' . $timestamp,
            'email' => 'test_' . $timestamp . '@example.com',
            'password' => Hash::make('correctpassword'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $loginData = [
            'username' => 'testuser_' . $timestamp,
            'password' => 'wrongpassword'
        ];

        $response = $this->post('/api/auth/login', $loginData);

        $response->seeStatusCode(401)
                 ->seeJsonStructure([
                     'success',
                     'message'
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertFalse($responseData['success']);
        $this->assertEquals('Invalid credentials', $responseData['message']);
    }

    /**
     * Test login with nonexistent user
     */
    public function test_login_fails_with_nonexistent_user()
    {
        $loginData = [
            'username' => 'nonexistentuser_' . time(),
            'password' => 'password123'
        ];

        $response = $this->post('/api/auth/login', $loginData);

        $response->seeStatusCode(401);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertFalse($responseData['success']);
        $this->assertEquals('Invalid credentials', $responseData['message']);
    }

    /**
     * Test getting current user information
     */
    public function test_authenticated_user_can_get_profile()
    {
        $timestamp = time() + 30;
        // Create and authenticate user
        $user = User::create([
            'username' => 'profileuser_' . $timestamp,
            'email' => 'profile_' . $timestamp . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'vip',
            'join_date' => Carbon::now()
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);

        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'id',
                         'username',
                         'email',
                         'role',
                         'current_badge'
                     ]
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertEquals($user->id, $responseData['data']['id']);
        $this->assertEquals('profileuser_' . $timestamp, $responseData['data']['username']);
        $this->assertEquals('vip', $responseData['data']['role']);
    }

    /**
     * Test unauthorized access to protected endpoint
     */
    public function test_unauthorized_request_fails()
    {
        $response = $this->get('/api/auth/me');

        $response->seeStatusCode(401);
    }

    /**
     * Test token refresh functionality
     */
    public function test_user_can_refresh_token()
    {
        $timestamp = time() + 40;
        // Create user and get initial token
        $user = User::create([
            'username' => 'refreshuser_' . $timestamp,
            'email' => 'refresh_' . $timestamp . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->post('/api/auth/refresh', [], [
            'Authorization' => 'Bearer ' . $token
        ]);

        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'data' => [
                         'access_token',
                         'token_type',
                         'expires_in',
                         'user'
                     ]
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertNotEmpty($responseData['data']['access_token']);
        $this->assertNotEquals($token, $responseData['data']['access_token']); // New token should be different
    }

    /**
     * Test user logout functionality
     */
    public function test_user_can_logout()
    {
        $timestamp = time() + 50;
        // Create user and get token
        $user = User::create([
            'username' => 'logoutuser_' . $timestamp,
            'email' => 'logout_' . $timestamp . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'client',
            'join_date' => Carbon::now()
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->post('/api/auth/logout', [], [
            'Authorization' => 'Bearer ' . $token
        ]);

        $response->seeStatusCode(200)
                 ->seeJsonStructure([
                     'success',
                     'message'
                 ]);

        $responseData = json_decode($response->response->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertEquals('Successfully logged out', $responseData['message']);

        // Verify token is invalidated by trying to use it
        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);

        $response->seeStatusCode(401);
    }

    /**
     * Test user roles are properly assigned during registration
     */
    public function test_user_roles_assignment()
    {
        $timestamp = time() + 60;
        // Test default role assignment (client)
        $userData = [
            'username' => 'clientuser_' . $timestamp,
            'email' => 'client_' . $timestamp . '@example.com',
            'password' => 'password123'
        ];

        $response = $this->post('/api/auth/register', $userData);
        $responseData = json_decode($response->response->getContent(), true);
        
        $this->assertEquals('client', $responseData['data']['user']['role']);

        // Verify user has client role in database
        $user = User::where('username', 'clientuser_' . $timestamp)->first();
        $this->assertEquals('client', $user->role);
        $this->assertTrue($user->hasRole('client'));
        $this->assertFalse($user->hasRole('vip'));
        $this->assertFalse($user->hasRole('provider'));
        $this->assertFalse($user->hasRole('ceo'));
    }

    /**
     * Test JWT token contains correct claims
     */
    public function test_jwt_token_contains_correct_claims()
    {
        $timestamp = time() + 70;
        $user = User::create([
            'username' => 'tokenuser_' . $timestamp,
            'email' => 'token_' . $timestamp . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'vip',
            'join_date' => Carbon::now()
        ]);

        $token = JWTAuth::fromUser($user);
        $payload = JWTAuth::setToken($token)->getPayload();

        // Verify standard JWT claims
        $this->assertNotNull($payload->get('sub')); // Subject (user ID)
        $this->assertNotNull($payload->get('iat')); // Issued at
        $this->assertNotNull($payload->get('exp')); // Expires at
        $this->assertNotNull($payload->get('nbf')); // Not before
        $this->assertNotNull($payload->get('jti')); // JWT ID
        $this->assertNotNull($payload->get('iss')); // Issuer

        // Verify custom claims
        $this->assertEquals('vip', $payload->get('role'));
        $this->assertEquals('tokenuser_' . $timestamp, $payload->get('username'));
    }

    /**
     * Test password is properly hashed during registration
     */
    public function test_password_is_hashed_during_registration()
    {
        $timestamp = time() + 80;
        $userData = [
            'username' => 'hashuser_' . $timestamp,
            'email' => 'hash_' . $timestamp . '@example.com',
            'password' => 'plaintext123'
        ];

        $this->post('/api/auth/register', $userData);

        $user = User::where('username', 'hashuser_' . $timestamp)->first();
        
        // Password should not be stored in plain text
        $this->assertNotEquals('plaintext123', $user->password);
        
        // Password should be properly hashed and verifiable
        $this->assertTrue(Hash::check('plaintext123', $user->password));
        $this->assertFalse(Hash::check('wrongpassword', $user->password));
    }

    /**
     * Test user badge calculation on profile request
     */
    public function test_user_badge_calculation()
    {
        $timestamp = time() + 90;
        $user = User::create([
            'username' => 'badgeuser_' . $timestamp,
            'email' => 'badge_' . $timestamp . '@example.com',
            'password' => Hash::make('password123'),
            'role' => 'client',
            'join_date' => Carbon::now(),
            'points_total' => 1500 // Should result in 'senior_council' badge
        ]);

        $token = JWTAuth::fromUser($user);

        $response = $this->get('/api/auth/me', [
            'Authorization' => 'Bearer ' . $token
        ]);

        $responseData = json_decode($response->response->getContent(), true);
        
        $this->assertEquals('senior_council', $responseData['data']['current_badge']);
    }
}