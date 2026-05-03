<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        
        $query = Order::with('customer')
            ->where('business_id', $businessId)
            ->orderBy('created_at', 'desc');
            
        if ($request->has('status')) {
            $query->where('order_status', $request->query('status'));
        }
        
        return response()->json($query->paginate(20));
    }

    public function show(Request $request, string $id)
    {
        $businessId = $request->user()->business_id;
        
        $order = Order::with(['customer', 'items.product'])
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->firstOrFail();
            
        return response()->json($order);
    }
}
