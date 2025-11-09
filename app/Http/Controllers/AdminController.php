<?php

namespace App\Http\Controllers;

use App\Models\RewardCandidate;
use App\Models\FeatureFlag;
use App\Models\FeatureFlagHistory;
use App\Models\ABTest;
use App\Models\User;
use App\Models\Provider;
use App\Models\Review;
use App\Models\PointEvent;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AdminController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
        // Use the proper CheckRole middleware instead of inline closure
        $this->middleware('role:ceo');
    }

    public function getRewardCandidates(Request $request)
    {
        $query = RewardCandidate::with(['user', 'approver'])
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->get('status'));
        }

        $candidates = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $candidates
        ]);
    }

    public function approveReward(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:approved,rejected',
            'reward_data' => 'nullable|array'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();
        $candidate = RewardCandidate::findOrFail($id);

        $updateData = [
            'status' => $request->status,
            'approved_by' => $user->id
        ];

        if ($request->status === 'approved') {
            $updateData['issued_at'] = Carbon::now();
            if ($request->has('reward_data')) {
                $updateData['reward_data'] = $request->reward_data;
            }
        }

        $candidate->update($updateData);

        return response()->json([
            'success' => true,
            'data' => $candidate->fresh(['user', 'approver']),
            'message' => 'Reward candidate updated successfully'
        ]);
    }

    public function getStats()
    {
        $stats = [
            'users' => [
                'total' => User::count(),
                'vip' => User::where('role', 'vip')->count(),
                'providers' => User::where('role', 'provider')->count(),
                'new_this_month' => User::whereMonth('created_at', Carbon::now()->month)->count()
            ],
            'providers' => [
                'total' => Provider::count(),
                'claimed' => Provider::where('is_claimed', true)->count(),
                'with_approval' => Provider::where('rating_positive_pct', '>=', 80)->count()
            ],
            'reviews' => [
                'total' => Review::where('status', 'published')->count(),
                'this_month' => Review::where('status', 'published')
                    ->whereMonth('created_at', Carbon::now()->month)->count(),
                'verified' => Review::where('is_verified_evidence', true)->count()
            ],
            'points' => [
                'total_awarded' => PointEvent::sum('points'),
                'this_month' => PointEvent::whereMonth('created_at', Carbon::now()->month)->sum('points'),
                'top_actions' => PointEvent::select('action', DB::raw('count(*) as count'))
                    ->groupBy('action')
                    ->orderBy('count', 'desc')
                    ->limit(5)
                    ->get()
            ]
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    public function setFeatureFlag(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'key' => 'required|string|max:100',
            'value' => 'required|array',
            'description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $flag = FeatureFlag::updateOrCreate(
            ['key' => $request->key],
            [
                'value' => $request->value,
                'description' => $request->description
            ]
        );

        return response()->json([
            'success' => true,
            'data' => $flag,
            'message' => 'Feature flag updated successfully'
        ]);
    }

    public function getFeatureFlags()
    {
        $flags = FeatureFlag::orderBy('key')->get();

        return response()->json([
            'success' => true,
            'data' => $flags
        ]);
    }

    // ======== PHASE 1: FEATURE FLAG SYSTEM COMPLETION ========

    public function createFeatureFlag(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'key' => 'required|string|max:100|unique:feature_flags,key',
            'value' => 'required|array',
            'description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $flag = FeatureFlag::create([
                'key' => $request->key,
                'value' => $request->value,
                'description' => $request->description
            ]);

            // Record creation in history
            FeatureFlagHistory::create([
                'feature_flag_key' => $flag->key,
                'changed_by' => auth()->id(),
                'old_value' => null,
                'new_value' => $request->value,
                'action' => 'created',
                'notes' => 'Feature flag created'
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $flag,
                'message' => 'Feature flag created successfully'
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create feature flag'
            ], 500);
        }
    }

    public function updateFeatureFlag(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'value' => 'required|array',
            'description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $flag = FeatureFlag::find($id);
        if (!$flag) {
            return response()->json([
                'success' => false,
                'message' => 'Feature flag not found'
            ], 404);
        }

        DB::beginTransaction();
        try {
            $oldValue = $flag->value;
            
            $flag->update([
                'value' => $request->value,
                'description' => $request->description
            ]);

            // Record update in history
            FeatureFlagHistory::create([
                'feature_flag_key' => $flag->key,
                'changed_by' => auth()->id(),
                'old_value' => $oldValue,
                'new_value' => $request->value,
                'action' => 'updated',
                'notes' => $request->input('notes', 'Feature flag updated')
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $flag->fresh(),
                'message' => 'Feature flag updated successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update feature flag'
            ], 500);
        }
    }

    public function deleteFeatureFlag($id)
    {
        $flag = FeatureFlag::find($id);
        if (!$flag) {
            return response()->json([
                'success' => false,
                'message' => 'Feature flag not found'
            ], 404);
        }

        // Check if flag has active A/B tests
        $activeTests = ABTest::where('feature_flag_key', $flag->key)
                            ->where('status', 'active')
                            ->count();

        if ($activeTests > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete feature flag with active A/B tests'
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Record deletion in history
            FeatureFlagHistory::create([
                'feature_flag_key' => $flag->key,
                'changed_by' => auth()->id(),
                'old_value' => $flag->value,
                'new_value' => null,
                'action' => 'deleted',
                'notes' => 'Feature flag deleted'
            ]);

            $flag->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Feature flag deleted successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete feature flag'
            ], 500);
        }
    }

    public function getFeatureFlagHistory($id)
    {
        $flag = FeatureFlag::find($id);
        if (!$flag) {
            return response()->json([
                'success' => false,
                'message' => 'Feature flag not found'
            ], 404);
        }

        $history = FeatureFlagHistory::with('changedBy:id,name,email')
                                   ->where('feature_flag_key', $flag->key)
                                   ->orderBy('created_at', 'desc')
                                   ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $history
        ]);
    }

    public function bulkUpdateFeatureFlags(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'updates' => 'required|array',
            'updates.*.key' => 'required|string|exists:feature_flags,key',
            'updates.*.value' => 'required|array',
            'updates.*.description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $updated = [];
            $userId = auth()->id();

            foreach ($request->updates as $update) {
                $flag = FeatureFlag::find($update['key']);
                if ($flag) {
                    $oldValue = $flag->value;
                    
                    $flag->update([
                        'value' => $update['value'],
                        'description' => $update['description'] ?? $flag->description
                    ]);

                    // Record in history
                    FeatureFlagHistory::create([
                        'feature_flag_key' => $flag->key,
                        'changed_by' => $userId,
                        'old_value' => $oldValue,
                        'new_value' => $update['value'],
                        'action' => 'updated',
                        'notes' => 'Bulk update operation'
                    ]);

                    $updated[] = $flag->fresh();
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $updated,
                'message' => 'Feature flags updated successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update feature flags'
            ], 500);
        }
    }

    // ======== PHASE 2: A/B TESTING SYSTEM ========

    public function getABTestConfig($id)
    {
        $flag = FeatureFlag::find($id);
        if (!$flag) {
            return response()->json([
                'success' => false,
                'message' => 'Feature flag not found'
            ], 404);
        }

        $abTest = ABTest::where('feature_flag_key', $flag->key)->first();

        return response()->json([
            'success' => true,
            'data' => [
                'feature_flag' => $flag,
                'ab_test' => $abTest
            ]
        ]);
    }

    public function createABTest(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'feature_flag_key' => 'required|string|exists:feature_flags,key',
            'name' => 'required|string|max:255',
            'rollout_percentage' => 'required|integer|min:0|max:100',
            'target_audience' => 'nullable|array',
            'success_metrics' => 'nullable|array',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'status' => 'in:active,paused'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        // Check if feature flag already has an A/B test
        $existingTest = ABTest::where('feature_flag_key', $request->feature_flag_key)->first();
        if ($existingTest) {
            return response()->json([
                'success' => false,
                'message' => 'Feature flag already has an A/B test configured'
            ], 422);
        }

        try {
            $abTest = ABTest::create([
                'feature_flag_key' => $request->feature_flag_key,
                'name' => $request->name,
                'rollout_percentage' => $request->rollout_percentage,
                'target_audience' => $request->target_audience,
                'success_metrics' => $request->success_metrics,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'status' => $request->status ?? 'paused'
            ]);

            return response()->json([
                'success' => true,
                'data' => $abTest->fresh(['featureFlag']),
                'message' => 'A/B test created successfully'
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create A/B test'
            ], 500);
        }
    }

    public function updateABTest(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'string|max:255',
            'rollout_percentage' => 'integer|min:0|max:100',
            'target_audience' => 'nullable|array',
            'success_metrics' => 'nullable|array',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'status' => 'in:active,paused,completed'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $abTest = ABTest::find($id);
        if (!$abTest) {
            return response()->json([
                'success' => false,
                'message' => 'A/B test not found'
            ], 404);
        }

        try {
            $abTest->update($request->only([
                'name', 'rollout_percentage', 'target_audience', 'success_metrics',
                'start_date', 'end_date', 'status'
            ]));

            return response()->json([
                'success' => true,
                'data' => $abTest->fresh(['featureFlag']),
                'message' => 'A/B test updated successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update A/B test'
            ], 500);
        }
    }

    // ======== PHASE 3: ADVANCED REPORT MANAGEMENT ========

    public function getReportDetails($id)
    {
        $report = Report::with(['reporter', 'handler', 'target'])->find($id);
        
        if (!$report) {
            return response()->json([
                'success' => false,
                'message' => 'Report not found'
            ], 404);
        }

        // Get additional context based on target type
        $additionalData = [];
        if ($report->target_type === 'App\\Models\\Review') {
            $additionalData['review_stats'] = [
                'likes_count' => $report->target->likes_count ?? 0,
                'comments_count' => $report->target->comments_count ?? 0,
                'votes_played' => $report->target->votes_played ?? 0,
                'votes_slayed' => $report->target->votes_slayed ?? 0,
            ];
        } elseif ($report->target_type === 'App\\Models\\User') {
            $additionalData['user_stats'] = [
                'reviews_count' => Review::where('user_id', $report->target_id)->count(),
                'total_points' => $report->target->points ?? 0,
                'account_age_days' => $report->target->created_at->diffInDays(now()),
                'is_verified' => $report->target->email_verified_at !== null,
            ];
        }

        // Get user's violation history
        $violationHistory = Report::where('target_type', $report->target_type)
                                ->where('target_id', $report->target_id)
                                ->where('status', '!=', 'pending')
                                ->orderBy('created_at', 'desc')
                                ->limit(10)
                                ->get(['id', 'reason', 'status', 'created_at']);

        return response()->json([
            'success' => true,
            'data' => [
                'report' => $report,
                'additional_context' => $additionalData,
                'violation_history' => $violationHistory
            ]
        ]);
    }

    public function bulkUpdateReports(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'report_ids' => 'required|array',
            'report_ids.*' => 'integer|exists:reports,id',
            'action' => 'required|in:approve,reject,escalate',
            'admin_notes' => 'nullable|string|max:1000'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $status = $request->action === 'approve' ? 'resolved' : 
                 ($request->action === 'reject' ? 'dismissed' : 'escalated');

        DB::beginTransaction();
        try {
            $updated = Report::whereIn('id', $request->report_ids)
                           ->where('status', 'pending')
                           ->update([
                               'status' => $status,
                               'handled_by' => auth()->id(),
                               'admin_notes' => $request->admin_notes,
                               'updated_at' => now()
                           ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => ['updated_count' => $updated],
                'message' => "Successfully {$request->action}d {$updated} reports"
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update reports'
            ], 500);
        }
    }

    public function getReportAnalytics()
    {
        try {
            $analytics = [
                'overview' => [
                    'total_reports' => Report::count(),
                    'pending_reports' => Report::where('status', 'pending')->count(),
                    'resolved_reports' => Report::where('status', 'resolved')->count(),
                    'dismissed_reports' => Report::where('status', 'dismissed')->count(),
                    'reports_this_month' => Report::whereMonth('created_at', now()->month)->count(),
                ],
                'trends' => [
                    'daily_reports_last_week' => Report::selectRaw('DATE(created_at) as date, COUNT(*) as count')
                                                      ->where('created_at', '>=', now()->subDays(7))
                                                      ->groupBy('date')
                                                      ->orderBy('date')
                                                      ->get(),
                    'monthly_reports_last_year' => Report::selectRaw('YEAR(created_at) as year, MONTH(created_at) as month, COUNT(*) as count')
                                                        ->where('created_at', '>=', now()->subYear())
                                                        ->groupByRaw('YEAR(created_at), MONTH(created_at)')
                                                        ->orderByRaw('year, month')
                                                        ->get(),
                ],
                'categories' => [
                    'by_reason' => Report::selectRaw('reason, COUNT(*) as count')
                                        ->groupBy('reason')
                                        ->orderBy('count', 'desc')
                                        ->get(),
                    'by_target_type' => Report::selectRaw('target_type, COUNT(*) as count')
                                             ->groupBy('target_type')
                                             ->orderBy('count', 'desc')
                                             ->get(),
                ],
                'response_times' => [
                    'avg_resolution_hours' => Report::whereNotNull('handled_by')
                                                   ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, created_at, updated_at)) as avg_hours')
                                                   ->value('avg_hours'),
                    'pending_by_age' => [
                        'under_24h' => Report::where('status', 'pending')
                                            ->where('created_at', '>=', now()->subDay())
                                            ->count(),
                        'under_week' => Report::where('status', 'pending')
                                             ->where('created_at', '>=', now()->subWeek())
                                             ->where('created_at', '<', now()->subDay())
                                             ->count(),
                        'over_week' => Report::where('status', 'pending')
                                            ->where('created_at', '<', now()->subWeek())
                                            ->count(),
                    ]
                ]
            ];

            return response()->json([
                'success' => true,
                'data' => $analytics
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch report analytics'
            ], 500);
        }
    }

    public function moderateContent(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'target_type' => 'required|in:App\\Models\\Review,App\\Models\\User',
            'target_id' => 'required|integer',
            'action' => 'required|in:hide,ban,warn,restore',
            'reason' => 'required|string|max:500',
            'duration' => 'nullable|integer|min:1' // hours for temporary actions
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $target = $request->target_type::find($request->target_id);
            if (!$target) {
                return response()->json([
                    'success' => false,
                    'message' => 'Target not found'
                ], 404);
            }

            // Apply moderation action
            switch ($request->action) {
                case 'hide':
                    if ($request->target_type === 'App\\Models\\Review') {
                        $target->update(['status' => 'hidden']);
                    }
                    break;
                case 'ban':
                    if ($request->target_type === 'App\\Models\\User') {
                        $target->update(['banned_until' => $request->duration ? 
                            now()->addHours($request->duration) : '2099-12-31 23:59:59']);
                    }
                    break;
                case 'restore':
                    if ($request->target_type === 'App\\Models\\Review') {
                        $target->update(['status' => 'published']);
                    } elseif ($request->target_type === 'App\\Models\\User') {
                        $target->update(['banned_until' => null]);
                    }
                    break;
            }

            // Create report record for this moderation action
            Report::create([
                'reporter_id' => auth()->id(),
                'target_type' => $request->target_type,
                'target_id' => $request->target_id,
                'reason' => "Admin moderation: {$request->action} - {$request->reason}",
                'status' => 'resolved',
                'handled_by' => auth()->id(),
                'admin_notes' => "Moderation action taken by " . auth()->user()->name
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Content moderation action '{$request->action}' applied successfully"
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to moderate content'
            ], 500);
        }
    }

    public function getUserViolationHistory($id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $violations = Report::where('target_type', 'App\\Models\\User')
                           ->where('target_id', $id)
                           ->with(['reporter:id,name', 'handler:id,name'])
                           ->orderBy('created_at', 'desc')
                           ->paginate(20);

        $summary = [
            'total_violations' => $violations->total(),
            'resolved_violations' => Report::where('target_type', 'App\\Models\\User')
                                         ->where('target_id', $id)
                                         ->where('status', 'resolved')
                                         ->count(),
            'pending_violations' => Report::where('target_type', 'App\\Models\\User')
                                        ->where('target_id', $id)
                                        ->where('status', 'pending')
                                        ->count(),
            'user_info' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'created_at' => $user->created_at,
                'banned_until' => $user->banned_until ?? null
            ]
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'violations' => $violations,
                'summary' => $summary
            ]
        ]);
    }
}
