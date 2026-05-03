<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Customer;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;
use App\Models\Ticket;

class DashboardController extends Controller
{
    /**
     * Provide key metrics for the main SaaS dashboard overview
     */
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;

        // 1. Chat Metrics
        $openChats = Conversation::where('business_id', $businessId)
            ->where('status', 'open')
            ->count();
            
        $pendingChats = Conversation::where('business_id', $businessId)
            ->where('status', 'pending')
            ->count();

        $aiHandoffs = Conversation::where('business_id', $businessId)
            ->where('ai_handoff', true)
            ->where('status', 'open')
            ->count();

        // 2. Customer Metrics
        $totalCustomers = Customer::where('business_id', $businessId)->count();
        $newCustomersThisMonth = Customer::where('business_id', $businessId)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        // 3. E-commerce Metrics
        $ordersThisMonth = Order::where('business_id', $businessId)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        $revenueThisMonth = Order::where('business_id', $businessId)
            ->where('payment_status', 'paid')
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('total');

        // 4. Ticket Metrics
        $openTickets = Ticket::where('business_id', $businessId)
            ->where('status', 'open')
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'chats' => [
                    'open' => $openChats,
                    'pending' => $pendingChats,
                    'requiring_human' => $aiHandoffs,
                ],
                'customers' => [
                    'total' => $totalCustomers,
                    'new_this_month' => $newCustomersThisMonth,
                ],
                'ecommerce' => [
                    'orders_this_month' => $ordersThisMonth,
                    'revenue_this_month' => $revenueThisMonth,
                ],
                'support' => [
                    'open_tickets' => $openTickets,
                ]
            ]
        ]);
    }
}
