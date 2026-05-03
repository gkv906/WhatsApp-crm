<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KnowledgeBaseController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $articles = DB::table('knowledge_base_articles')
            ->where('business_id', $businessId)
            ->get();

        return response()->json($articles);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string',
            'content' => 'required|string',
        ]);

        $businessId = $request->user()->business_id;
        $articleId = Str::uuid()->toString();

        DB::table('knowledge_base_articles')->insert([
            'id' => $articleId,
            'business_id' => $businessId,
            'title' => $validated['title'],
            'category' => $validated['category'] ?? null,
            'content' => $validated['content'],
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => ['id' => $articleId]
        ], 201);
    }
}
