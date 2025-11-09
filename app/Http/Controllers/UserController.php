<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserBadge;
use App\Models\UserMonthlySummary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    // Middleware is handled in routes/web.php for Lumen

    public function update(Request $request)
    {
        $user = auth()->user();

        $validator = Validator::make($request->all(), [
            'bio' => 'nullable|string|max:500',
            'avatar' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user->update($request->only(['bio', 'avatar']));

        return response()->json([
            'success' => true,
            'data' => $user->fresh()
        ]);
    }

    public function getBadges(Request $request, $userId = null)
    {
        $user = $userId ? User::findOrFail($userId) : auth()->user();

        $badges = $user->badges()->orderBy('granted_at', 'desc')->get()->map(function ($badge) {
            $badgeInfo = UserBadge::getBadgeInfo($badge->badge_code);
            return [
                'code' => $badge->badge_code,
                'granted_at' => $badge->granted_at,
                ...$badgeInfo
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $badges
        ]);
    }

    public function getMonthlySummary(Request $request)
    {
        $user = auth()->user();
        $month = $request->get('month', now()->format('Y-m'));

        $summary = UserMonthlySummary::where('user_id', $user->id)
            ->where('month', $month)
            ->first();

        if (!$summary) {
            $summary = [
                'month' => $month,
                'points' => 0,
                'verified_reviews' => 0
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $summary
        ]);
    }

    public function getProfile($userId)
    {
        $user = User::findOrFail($userId);
        $user->current_badge = $user->getCurrentBadge();

        // Get user's badges
        $badges = $user->badges()->orderBy('granted_at', 'desc')->limit(5)->get()->map(function ($badge) {
            $badgeInfo = UserBadge::getBadgeInfo($badge->badge_code);
            return [
                'code' => $badge->badge_code,
                'granted_at' => $badge->granted_at,
                ...$badgeInfo
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'badges' => $badges
            ]
        ]);
    }
}
