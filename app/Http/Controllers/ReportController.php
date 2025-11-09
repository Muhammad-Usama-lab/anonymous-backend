<?php

namespace App\Http\Controllers;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'target_type' => 'required|in:review,user,provider',
            'target_id' => 'required|integer',
            'reason' => 'required|string|max:500'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth()->user();

        // Check if user already reported this target
        $existingReport = Report::where('reporter_id', $user->id)
            ->where('target_type', $request->target_type)
            ->where('target_id', $request->target_id)
            ->first();

        if ($existingReport) {
            return response()->json([
                'success' => false,
                'message' => 'You have already reported this item'
            ], 409);
        }

        $report = Report::create([
            'reporter_id' => $user->id,
            'target_type' => $request->target_type,
            'target_id' => $request->target_id,
            'reason' => $request->reason,
            'status' => 'pending'
        ]);

        return response()->json([
            'success' => true,
            'data' => $report,
            'message' => 'Report submitted successfully'
        ], 201);
    }

    public function index(Request $request)
    {
        $user = auth()->user();

        // Only CEO can view all reports
        if ($user->role !== 'ceo') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $query = Report::with(['reporter', 'handler'])
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->get('status'));
        }

        // Filter by type
        if ($request->has('target_type')) {
            $query->where('target_type', $request->get('target_type'));
        }

        $reports = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $reports
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();

        // Only CEO can update reports
        if ($user->role !== 'ceo') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,resolved,dismissed',
            'admin_notes' => 'nullable|string|max:1000'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $report = Report::findOrFail($id);

        $report->update([
            'status' => $request->status,
            'admin_notes' => $request->admin_notes,
            'handled_by' => $user->id
        ]);

        return response()->json([
            'success' => true,
            'data' => $report->fresh(['reporter', 'handler']),
            'message' => 'Report updated successfully'
        ]);
    }
}
