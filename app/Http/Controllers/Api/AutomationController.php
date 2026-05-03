<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AutomationController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $automations = DB::table('automations')
            ->where('business_id', $businessId)
            ->get();

        return response()->json($automations);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'trigger_type' => 'required|string',
            'trigger_conditions' => 'required|array',
            'actions' => 'required|array',
        ]);

        $businessId = $request->user()->business_id;
        $automationId = Str::uuid()->toString();

        DB::table('automations')->insert([
            'id' => $automationId,
            'business_id' => $businessId,
            'name' => $validated['name'],
            'trigger_type' => $validated['trigger_type'],
            'trigger_conditions' => json_encode($validated['trigger_conditions']),
            'actions' => json_encode($validated['actions']),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => ['id' => $automationId]
        ], 201);
    }
}
