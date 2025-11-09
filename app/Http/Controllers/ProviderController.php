<?php

namespace App\Http\Controllers;

use App\Models\Provider;
use App\Models\ProviderVotesSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProviderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api', ['except' => ['index', 'show']]);
    }

    public function index(Request $request)
    {
        $query = Provider::query();

        // Search by name or handle
        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('display_name', 'like', "%{$search}%")
                  ->orWhere('handle', 'like', "%{$search}%");
            });
        }

        // Filter by location
        if ($request->has('location')) {
            $query->where('location_text', 'like', "%{$request->get('location')}%");
        }

        // Sort options
        $sort = $request->get('sort', 'rating');
        switch ($sort) {
            case 'rating':
                $query->orderBy('rating_positive_pct', 'desc');
                break;
            case 'reviews':
                $query->orderBy('reviews_count', 'desc');
                break;
            case 'name':
                $query->orderBy('display_name', 'asc');
                break;
            default:
                $query->orderBy('rating_positive_pct', 'desc');
        }

        $providers = $query->paginate($request->get('per_page', 15));

        // Add GlamJury approval status
        $providers->getCollection()->transform(function ($provider) {
            $provider->has_glamjury_approval = $provider->hasGlamJuryApproval();
            return $provider;
        });

        return response()->json([
            'success' => true,
            'data' => $providers
        ]);
    }

    public function show($id)
    {
        $provider = Provider::with(['reviews.user', 'reviews.votes'])->findOrFail($id);
        $provider->has_glamjury_approval = $provider->hasGlamJuryApproval();

        return response()->json([
            'success' => true,
            'data' => $provider
        ]);
    }

    public function claim(Request $request, $id)
    {
        $user = auth()->user();
        $provider = Provider::findOrFail($id);

        // Check if user has provider role
        if ($user->role !== 'provider') {
            return response()->json([
                'success' => false,
                'message' => 'Only providers can claim profiles'
            ], 403);
        }

        // Check if already claimed
        if ($provider->is_claimed) {
            return response()->json([
                'success' => false,
                'message' => 'This provider profile is already claimed'
            ], 409);
        }

        // For MVP, auto-approve claims (in production, this would need CEO approval)
        $provider->update(['is_claimed' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Provider profile claimed successfully'
        ]);
    }

    public function getFeatured()
    {
        // Get current week's snapshots
        $weekStart = now()->startOfWeek();
        
        $slayed = ProviderVotesSnapshot::with('provider')
            ->where('week_start', $weekStart)
            ->orderBy('positive_pct', 'desc')
            ->take(10)
            ->get()
            ->pluck('provider');

        $played = ProviderVotesSnapshot::with('provider')
            ->where('week_start', $weekStart)
            ->orderBy('positive_pct', 'asc')
            ->take(10)
            ->get()
            ->pluck('provider');

        return response()->json([
            'success' => true,
            'data' => [
                'slayed' => $slayed,
                'played' => $played
            ]
        ]);
    }

    public function getTopRated()
    {
        $providers = Provider::where('reviews_count', '>=', 5)
            ->orderBy('rating_positive_pct', 'desc')
            ->take(20)
            ->get();

        $providers->transform(function ($provider) {
            $provider->has_glamjury_approval = $provider->hasGlamJuryApproval();
            return $provider;
        });

        return response()->json([
            'success' => true,
            'data' => $providers
        ]);
    }
}
