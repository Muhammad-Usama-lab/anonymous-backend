<?php

/** @var \Laravel\Lumen\Routing\Router $router */

/*
|--------------------------------------------------------------------------
| Application Routes
|--------------------------------------------------------------------------
|
| Here is where you can register all of the routes for an application.
| It is a breeze. Simply tell Lumen the URIs it should respond to
| and give it the Closure to call when that URI is requested.
|
*/

$router->get('/', function () use ($router) {
    return [
        'name' => 'GlamJury API',
        'version' => $router->app->version(),
        'status' => 'active'
    ];
});

// Health check
$router->get('/health', function () {
    return ['status' => 'healthy', 'timestamp' => \Carbon\Carbon::now()];
});

// API Routes
$router->group(['prefix' => 'api'], function () use ($router) {
    
    // Auth routes
    $router->group(['prefix' => 'auth'], function () use ($router) {
        $router->post('register', 'AuthController@register');
        $router->post('login', 'AuthController@login');
        
        // Protected auth routes
        $router->group(['middleware' => 'auth'], function () use ($router) {
            $router->post('logout', 'AuthController@logout');
            $router->post('refresh', 'AuthController@refresh');
            $router->get('me', 'AuthController@me');
        });
    });

    // User routes (all require authentication)
    $router->group(['prefix' => 'users', 'middleware' => 'auth'], function () use ($router) {
        $router->get('me', 'AuthController@me');
        $router->put('me', 'UserController@update');
        $router->get('me/badges', 'UserController@getBadges');
        $router->get('me/summary', 'UserController@getMonthlySummary');
        $router->get('{id}/profile', 'UserController@getProfile');
        $router->get('{id}/badges', 'UserController@getBadges');
    });

    // Provider routes
    $router->group(['prefix' => 'providers'], function () use ($router) {
        // Public routes
        $router->get('/', 'ProviderController@index');
        $router->get('featured', 'ProviderController@getFeatured');
        $router->get('top-rated', 'ProviderController@getTopRated');
        $router->get('{id}', 'ProviderController@show');
        
        // Protected routes
        $router->group(['middleware' => 'auth'], function () use ($router) {
            $router->post('{id}/claim', 'ProviderController@claim');
        });
    });

    // Review routes
    $router->group(['prefix' => 'reviews'], function () use ($router) {
        // Public routes
        $router->get('/', 'ReviewController@index');
        
        // Protected routes (require authentication)
        $router->group(['middleware' => 'auth'], function () use ($router) {
            $router->post('/', 'ReviewController@store');
            $router->put('comments/{id}', 'ReviewController@updateComment');
            $router->delete('comments/{id}', 'ReviewController@deleteComment');
            $router->post('comments/{id}/like', 'ReviewController@likeComment');
            $router->delete('comments/{id}/like', 'ReviewController@unlikeComment');
            
            // CEO-only review management (must come before {id} routes)
            $router->group(['middleware' => 'role:ceo'], function () use ($router) {
                $router->get('analytics', 'ReviewController@getReviewAnalytics');
                $router->get('trends', 'ReviewController@getReviewTrends');
                $router->get('reported', 'ReviewController@getReportedReviews');
            });
            
            // Variable routes (must come after static routes)
            $router->put('{id}', 'ReviewController@updateReview');
            $router->post('{id}/vote', 'ReviewController@vote');
            $router->post('{id}/like', 'ReviewController@like');
            $router->delete('{id}/like', 'ReviewController@unlike');
            $router->post('{id}/comments', 'ReviewController@comment');
            
            // Media upload routes
            $router->post('{id}/media', 'ReviewController@uploadEvidence');
            $router->get('{id}/media', 'ReviewController@getReviewMedia');
            $router->put('{id}/media/order', 'ReviewController@reorderMedia');
            
            // Review flagging and reporting
            $router->post('{id}/flag', 'ReviewController@flagReview');
            $router->post('{id}/report-fake', 'ReviewController@reportFakeReview');
            $router->put('{id}/moderate', 'ReviewController@moderateReview');
            $router->put('{id}/verify', 'ReviewController@verifyReview');
        });
        
        // Public routes with {id} parameter (must be at the end)
        $router->get('{id}', 'ReviewController@show');
        $router->get('{id}/comments', 'ReviewController@getComments');
    });

    // Media routes (standalone for direct media operations)
    $router->group(['prefix' => 'media', 'middleware' => 'auth'], function () use ($router) {
        $router->delete('{id}', 'ReviewController@deleteMedia');
    });

    // Points routes (all require authentication)
    $router->group(['prefix' => 'points', 'middleware' => 'auth'], function () use ($router) {
        $router->get('events', 'PointController@getEvents');
        $router->post('award', 'PointController@awardPoints');
    });

    // VIP routes
    $router->group(['prefix' => 'vip'], function () use ($router) {
        // Protected routes
        $router->group(['middleware' => 'auth'], function () use ($router) {
            $router->post('create-session', 'VipController@createStripeSession');
            $router->post('mock-upgrade-complete', 'VipController@mockUpgradeComplete'); // Test endpoint
        });
        
        // Webhook (public - Stripe calls this)
        $router->post('webhook', 'VipController@handleWebhook');
    });

    // Report routes
    $router->group(['prefix' => 'reports'], function () use ($router) {
        // Any authenticated user can create a report
        $router->group(['middleware' => 'auth'], function () use ($router) {
            $router->post('/', 'ReportController@store');
        });
        
        // CEO only routes
        $router->group(['middleware' => ['auth', 'role:ceo']], function () use ($router) {
            $router->get('/', 'ReportController@index');
            $router->put('{id}', 'ReportController@update');
        });
    });

    // Search routes (authenticated users only)
    $router->group(['prefix' => 'search', 'middleware' => 'auth'], function () use ($router) {
        $router->get('providers', 'SearchController@searchProviders');
        $router->get('reviews', 'SearchController@searchReviews');
        $router->get('all', 'SearchController@searchAll');
        $router->get('trending', 'SearchController@getTrendingSearches');
        $router->get('popular-providers', 'SearchController@getPopularProviders');
    });

    // Admin routes (CEO only)
    $router->group(['prefix' => 'admin', 'middleware' => ['auth', 'role:ceo']], function () use ($router) {
        // Existing routes
        $router->get('rewards', 'AdminController@getRewardCandidates');
        $router->put('rewards/{id}', 'AdminController@approveReward');
        $router->get('stats', 'AdminController@getStats');
        $router->get('feature-flags', 'AdminController@getFeatureFlags');
        $router->post('feature-flag', 'AdminController@setFeatureFlag');
        
        // Feature Flag Management (CRUD + History)
        $router->post('feature-flags', 'AdminController@createFeatureFlag');
        $router->put('feature-flags/bulk', 'AdminController@bulkUpdateFeatureFlags');
        $router->put('feature-flags/{id}', 'AdminController@updateFeatureFlag');
        $router->delete('feature-flags/{id}', 'AdminController@deleteFeatureFlag');
        $router->get('feature-flags/{id}/history', 'AdminController@getFeatureFlagHistory');
        
        // A/B Testing System
        $router->get('feature-flags/{id}/ab-test', 'AdminController@getABTestConfig');
        $router->post('ab-tests', 'AdminController@createABTest');
        $router->put('ab-tests/{id}', 'AdminController@updateABTest');
        
        // Advanced Report Management
        $router->put('reports/bulk-update', 'AdminController@bulkUpdateReports');
        $router->get('reports/analytics', 'AdminController@getReportAnalytics');
        $router->get('reports/{id}', 'AdminController@getReportDetails');
        $router->post('moderate-content', 'AdminController@moderateContent');
        $router->get('users/{id}/violations', 'AdminController@getUserViolationHistory');
    });
});
