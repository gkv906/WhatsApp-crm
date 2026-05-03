<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $payments = DB::table('payments')
            ->where('business_id', $businessId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($payments);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'amount' => 'required|numeric|min:1',
            'gateway' => 'required|in:razorpay,cashfree',
        ]);

        $businessId = $request->user()->business_id;
        $order = DB::table('orders')->where('id', $validated['order_id'])->where('business_id', $businessId)->first();
        
        if (!$order) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        // Placeholder: Call Razorpay API to generate Payment Link
        $paymentLinkId = 'plink_' . Str::random(10); 

        $paymentId = Str::uuid()->toString();

        DB::table('payments')->insert([
            'id' => $paymentId,
            'business_id' => $businessId,
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'amount' => $validated['amount'],
            'gateway' => $validated['gateway'],
            'payment_link_id' => $paymentLinkId,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'payment_id' => $paymentId,
                'payment_link' => "https://razorpay.com/pay/{$paymentLinkId}"
            ]
        ], 201);
    }
}
