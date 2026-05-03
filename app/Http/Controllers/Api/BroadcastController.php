<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BroadcastController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $broadcasts = DB::table('broadcasts')
            ->where('business_id', $businessId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($broadcasts);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'template_id' => 'required|exists:templates,id',
            'name' => 'required|string',
            'target_audience_filters' => 'nullable|array',
            'scheduled_at' => 'nullable|date',
        ]);

        $businessId = $request->user()->business_id;
        $broadcastId = Str::uuid()->toString();

        DB::table('broadcasts')->insert([
            'id' => $broadcastId,
            'business_id' => $businessId,
            'template_id' => $validated['template_id'],
            'name' => $validated['name'],
            'target_audience_filters' => json_encode($validated['target_audience_filters'] ?? []),
            'status' => $validated['scheduled_at'] ? 'scheduled' : 'processing',
            'scheduled_at' => $validated['scheduled_at'],
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // If not scheduled, dispatch job immediately
        if (!$validated['scheduled_at']) {
            // \App\Jobs\ProcessBroadcastCampaign::dispatch($broadcastId);
        }

        return response()->json([
            'success' => true,
            'data' => ['id' => $broadcastId]
        ], 201);
    }
}
