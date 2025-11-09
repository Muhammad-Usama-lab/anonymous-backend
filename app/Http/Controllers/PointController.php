<?php

namespace App\Http\Controllers;

use App\Models\PointEvent;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PointController extends Controller
{
    protected $pointsService;

    public function __construct(PointsService $pointsService)
    {
        $this->middleware('auth:api');
        $this->pointsService = $pointsService;
    }

    public function getEvents(Request $request)
    {
        $user = auth()->user();
        
        $query = PointEvent::where('user_id', $user->id)
            ->orderBy('created_at', 'desc');

        // Filter by action type
        if ($request->has('action')) {
            $query->where('action', $request->get('action'));
        }

        // Filter by date range
        if ($request->has('from')) {
            $query->whereDate('created_at', '>=', $request->get('from'));
        }
        if ($request->has('to')) {
            $query->whereDate('created_at', '<=', $request->get('to'));
        }

        $events = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $events
        ]);
    }

    public function awardPoints(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'action' => 'required|string',
            'meta' => 'nullable|array'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();

        try {
            $pointEvent = $this->pointsService->awardPoints(
                $user, 
                $request->action, 
                $request->get('meta', [])
            );

            return response()->json([
                'success' => true,
                'data' => $pointEvent,
                'message' => 'Points awarded successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to award points'
            ], 500);
        }
    }
}
