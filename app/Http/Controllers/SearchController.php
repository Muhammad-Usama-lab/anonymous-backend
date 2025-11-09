<?php

namespace App\Http\Controllers;

use App\Models\Provider;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class SearchController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Search providers by name, services, location, and rating
     */
    public function searchProviders(Request $request)
    {
        $query = $request->get('query', '');
        $serviceType = $request->get('service_type');
        $location = $request->get('location');
        $minRating = $request->get('min_rating');
        $sortBy = $request->get('sort', 'rating');
        $limit = $request->get('limit', 20);

        $providers = Provider::query();

        // Search by name and handle (no services column in providers table)
        if (!empty($query)) {
            $providers->where(function ($q) use ($query) {
                $q->where('display_name', 'like', "%{$query}%")
                  ->orWhere('handle', 'like', "%{$query}%");
            });
        }

        // Note: service_type filtering removed as providers table doesn't have services column
        // This would need to be implemented via a separate services/categories table

        // Filter by location
        if ($location) {
            $providers->where('location_text', 'like', "%{$location}%");
        }

        // Filter by minimum rating
        if ($minRating) {
            $providers->where('rating_positive_pct', '>=', $minRating);
        }

        // Sort results
        switch ($sortBy) {
            case 'rating':
                $providers->orderBy('rating_positive_pct', 'desc');
                break;
            case 'reviews':
                $providers->orderBy('reviews_count', 'desc');
                break;
            case 'name':
                $providers->orderBy('display_name', 'asc');
                break;
            case 'newest':
                $providers->orderBy('created_at', 'desc');
                break;
            default:
                $providers->orderBy('rating_positive_pct', 'desc');
        }

        // VIP users get enhanced results with verified providers priority
        $user = auth()->user();
        if ($user && $user->isVip()) {
            // Prioritize verified providers for VIP users
            $providers->orderByRaw('has_glamjury_approval DESC');
            
            // Load additional relationship data for VIP users
            $providers->with(['reviews' => function($q) {
                $q->where('is_verified_evidence', true)
                  ->orderBy('created_at', 'desc')
                  ->limit(3);
            }]);
        }

        $results = $providers->limit($limit)->get();

        return response()->json([
            'providers' => $results,
            'total_results' => $providers->count(),
            'search_term' => $query,
            'filters_applied' => [
                'service_type' => $serviceType,
                'location' => $location,
                'min_rating' => $minRating,
                'sort' => $sortBy
            ]
        ]);
    }

    /**
     * Search reviews by content, provider, rating, and date
     */
    public function searchReviews(Request $request)
    {
        $query = $request->get('query', '');
        $providerId = $request->get('provider_id');
        $minRating = $request->get('min_rating');
        $dateFrom = $request->get('date_from');
        $dateTo = $request->get('date_to');
        $sortBy = $request->get('sort', 'recent');
        $limit = $request->get('limit', 20);

        $reviews = Review::with(['user', 'provider'])
            ->where('status', 'published');

        // Search by review body content
        if (!empty($query)) {
            $reviews->where('body', 'like', "%{$query}%");
        }

        // Filter by provider
        if ($providerId) {
            $reviews->where('provider_id', $providerId);
        }

        // Filter by minimum rating (using quality_rating as primary rating)
        if ($minRating) {
            $reviews->where('quality_rating', '>=', $minRating);
        }

        // Filter by date range
        if ($dateFrom) {
            $reviews->where('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $reviews->where('created_at', '<=', $dateTo);
        }

        // Sort results
        switch ($sortBy) {
            case 'recent':
                $reviews->orderBy('created_at', 'desc');
                break;
            case 'oldest':
                $reviews->orderBy('created_at', 'asc');
                break;
            case 'rating_high':
                $reviews->orderBy('quality_rating', 'desc');
                break;
            case 'rating_low':
                $reviews->orderBy('quality_rating', 'asc');
                break;
            case 'trending':
                $reviews->withCount(['votes', 'likes'])
                    ->orderBy('votes_count', 'desc')
                    ->orderBy('created_at', 'desc');
                break;
            default:
                $reviews->orderBy('created_at', 'desc');
        }

        // VIP users get enhanced review search with verified evidence priority
        $user = auth()->user();
        if ($user && $user->isVip()) {
            // Prioritize reviews with verified evidence for VIP users
            $reviews->orderByRaw('is_verified_evidence DESC');
        }

        $results = $reviews->limit($limit)->get();

        return response()->json([
            'reviews' => $results,
            'total_results' => $reviews->count(),
            'search_term' => $query,
            'filters_applied' => [
                'provider_id' => $providerId,
                'min_rating' => $minRating,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'sort' => $sortBy
            ]
        ]);
    }

    /**
     * Combined search across providers and reviews with relevance ranking
     */
    public function searchAll(Request $request)
    {
        $query = $request->get('query', '');
        $limit = $request->get('limit', 20);
        $providerLimit = $request->get('provider_limit', 10);
        $reviewLimit = $request->get('review_limit', 10);

        if (empty($query)) {
            return response()->json([
                'providers' => [],
                'reviews' => [],
                'total_results' => 0,
                'search_term' => $query
            ]);
        }

        // Search providers (no services column available)
        $providers = Provider::where(function ($q) use ($query) {
                $q->where('display_name', 'like', "%{$query}%")
                  ->orWhere('handle', 'like', "%{$query}%");
            })
            ->orderBy('rating_positive_pct', 'desc')
            ->limit($providerLimit)
            ->get();

        // Search reviews (using correct body column)
        $reviews = Review::with(['user', 'provider'])
            ->where('status', 'published')
            ->where('body', 'like', "%{$query}%")
            ->orderBy('created_at', 'desc')
            ->limit($reviewLimit)
            ->get();

        $totalResults = $providers->count() + $reviews->count();

        return response()->json([
            'providers' => $providers,
            'reviews' => $reviews,
            'total_results' => $totalResults,
            'search_term' => $query,
            'provider_count' => $providers->count(),
            'review_count' => $reviews->count()
        ]);
    }

    /**
     * Get trending/popular search terms
     */
    public function getTrendingSearches()
    {
        // For now, return static trending searches
        // In production, this would track actual search queries
        $trendingSearches = Cache::remember('trending_searches', 3600, function () {
            return [
                'beauty salon',
                'hair stylist',
                'nail art',
                'massage therapy',
                'facial treatment',
                'makeup artist',
                'spa services',
                'eyebrow threading'
            ];
        });

        return response()->json([
            'trending_searches' => $trendingSearches
        ]);
    }

    /**
     * Get popular/trending providers
     */
    public function getPopularProviders()
    {
        $popularProviders = Cache::remember('popular_providers', 1800, function () {
            return Provider::where('rating_positive_pct', '>=', 80)
                ->where('reviews_count', '>=', 5)
                ->orderBy('reviews_count', 'desc')
                ->orderBy('rating_positive_pct', 'desc')
                ->limit(10)
                ->get();
        });

        return response()->json([
            'popular_providers' => $popularProviders
        ]);
    }
}