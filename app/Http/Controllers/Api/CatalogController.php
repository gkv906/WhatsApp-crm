<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        
        $query = Product::where('business_id', $businessId);
        
        if ($request->has('search')) {
            $search = $request->query('search');
            $query->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%");
        }
        
        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'name' => 'required|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'integer|min:0',
            'category' => 'nullable|string',
            'description' => 'nullable|string',
            'images' => 'nullable|array',
        ]);
        
        $validated['business_id'] = $request->user()->business_id;
        
        $product = Product::create($validated);
        
        return response()->json([
            'success' => true,
            'data' => $product
        ], 201);
    }
}
