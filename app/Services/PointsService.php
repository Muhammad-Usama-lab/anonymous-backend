<?php

namespace App\Services;

use App\Models\User;
use App\Models\PointEvent;
use App\Models\UserBadge;
use App\Models\RewardCandidate;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PointsService
{
    public function awardPoints(User $user, string $action, array $meta = []): PointEvent
    {
        $points = PointEvent::getPointsForAction($action);

        DB::beginTransaction();
        try {
            // Create point event
            $pointEvent = PointEvent::create([
                'user_id' => $user->id,
                'action' => $action,
                'points' => $points,
                'meta' => $meta
            ]);

            // Update user's total points
            $user->increment('points_total', $points);

            // Check for new badges
            $this->checkAndGrantBadges($user);

            // Check for reward eligibility
            $this->checkRewardEligibility($user);

            DB::commit();

            return $pointEvent;

        } catch (\Exception $e) {
            DB::rollback();
            throw $e;
        }
    }

    protected function checkAndGrantBadges(User $user): void
    {
        $currentBadge = $user->getCurrentBadge();
        $existingBadges = $user->badges()->pluck('badge_code')->toArray();

        // Badge thresholds
        $badges = [
            'bench_beginner' => 0,
            'glam_juror' => 200,
            'court_correspondent' => 500,
            'senior_council' => 1000,
            'beauty_magistrate' => 2000,
            'glam_judge' => 5000,
        ];

        foreach ($badges as $badgeCode => $threshold) {
            if ($user->points_total >= $threshold && !in_array($badgeCode, $existingBadges)) {
                UserBadge::create([
                    'user_id' => $user->id,
                    'badge_code' => $badgeCode,
                    'granted_at' => Carbon::now()
                ]);
            }
        }
    }

    protected function checkRewardEligibility(User $user): void
    {
        // Check for milestone rewards
        $milestones = [500, 1000, 2000, 5000, 10000];
        
        foreach ($milestones as $milestone) {
            if ($user->points_total >= $milestone) {
                // Check if reward candidate already exists for this milestone
                $existingCandidate = RewardCandidate::where('user_id', $user->id)
                    ->where('reason', "Reached {$milestone} points")
                    ->first();

                if (!$existingCandidate) {
                    RewardCandidate::create([
                        'user_id' => $user->id,
                        'reason' => "Reached {$milestone} points",
                        'status' => 'pending',
                        'reward_data' => [
                            'type' => 'milestone',
                            'points' => $milestone,
                            'suggested_reward' => $this->getSuggestedReward($milestone)
                        ]
                    ]);
                }
            }
        }
    }

    protected function getSuggestedReward(int $milestone): string
    {
        return match($milestone) {
            500 => 'Coffee shop voucher ($5)',
            1000 => 'Beauty product sample pack',
            2000 => 'Spa service discount (20%)',
            5000 => 'Premium beauty box',
            10000 => 'Luxury spa day experience',
            default => 'Recognition badge'
        };
    }

    public function getUserMonthlyPoints(User $user, string $month): int
    {
        return PointEvent::where('user_id', $user->id)
            ->whereRaw('DATE_FORMAT(created_at, "%Y-%m") = ?', [$month])
            ->sum('points');
    }

    public function getUserVerifiedReviewsCount(User $user, string $month): int
    {
        return PointEvent::where('user_id', $user->id)
            ->where('action', PointEvent::ACTION_REVIEW_VERIFIED)
            ->whereRaw('DATE_FORMAT(created_at, "%Y-%m") = ?', [$month])
            ->count();
    }
}
