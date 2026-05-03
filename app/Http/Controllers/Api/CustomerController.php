<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $search = $request->query('search');
        
        $query = Customer::where('business_id', $businessId);
        
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('profile_name', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%")
                  ->orWhere('bsuid', 'like', "%{$search}%");
            });
        }
        
        return response()->json($query->paginate(20));
    }

    public function show(Request $request, string $id)
    {
        $businessId = $request->user()->business_id;
        
        $customer = Customer::with(['assignedAgent', 'orders' => function($q) {
            $q->latest()->limit(5);
        }])
        ->where('business_id', $businessId)
        ->where('id', $id)
        ->firstOrFail();
            
        return response()->json($customer);
    }
    
    public function update(Request $request, string $id)
    {
        $businessId = $request->user()->business_id;
        
        $customer = Customer::where('business_id', $businessId)
            ->where('id', $id)
            ->firstOrFail();
            
        $validated = $request->validate([
            'profile_name' => 'nullable|string',
            'email' => 'nullable|email',
            'city' => 'nullable|string',
            'marketing_opt_in' => 'nullable|boolean',
            'assigned_agent_id' => 'nullable|exists:users,id',
        ]);
        
        $customer->update($validated);
        
        return response()->json([
            'success' => true,
            'data' => $customer
        ]);
    }
}
