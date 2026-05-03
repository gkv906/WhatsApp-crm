<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TemplateController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $templates = DB::table('templates')->where('business_id', $businessId)->get();
        return response()->json($templates);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'language' => 'required|string|max:10',
            'category' => 'required|string',
            'components' => 'required|array',
        ]);

        $businessId = $request->user()->business_id;

        $templateId = Str::uuid()->toString();

        DB::table('templates')->insert([
            'id' => $templateId,
            'business_id' => $businessId,
            'name' => $validated['name'],
            'language' => $validated['language'],
            'category' => $validated['category'],
            'components' => json_encode($validated['components']),
            'status' => 'DRAFT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // TODO: Dispatch Job to sync with Meta WhatsApp Cloud API

        return response()->json([
            'success' => true,
            'data' => ['id' => $templateId]
        ], 201);
    }
}
