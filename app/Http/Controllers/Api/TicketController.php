<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $tickets = DB::table('tickets')
            ->where('business_id', $businessId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($tickets);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'conversation_id' => 'nullable|exists:conversations,id',
            'subject' => 'required|string|max:255',
            'category' => 'nullable|string',
            'priority' => 'required|in:low,medium,high,urgent',
            'assigned_agent_id' => 'nullable|exists:users,id',
        ]);

        $businessId = $request->user()->business_id;
        $ticketId = Str::uuid()->toString();
        $ticketNumber = 'TCK-' . strtoupper(Str::random(6));

        DB::table('tickets')->insert([
            'id' => $ticketId,
            'business_id' => $businessId,
            'ticket_number' => $ticketNumber,
            'customer_id' => $validated['customer_id'],
            'conversation_id' => $validated['conversation_id'] ?? null,
            'subject' => $validated['subject'],
            'category' => $validated['category'] ?? null,
            'priority' => $validated['priority'],
            'status' => 'open',
            'assigned_agent_id' => $validated['assigned_agent_id'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $ticketId,
                'ticket_number' => $ticketNumber
            ]
        ], 201);
    }

    public function show(Request $request, string $id)
    {
        $businessId = $request->user()->business_id;
        $ticket = DB::table('tickets')->where('business_id', $businessId)->where('id', $id)->first();
        
        if (!$ticket) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $tasks = DB::table('tasks')->where('ticket_id', $ticket->id)->get();

        return response()->json([
            'ticket' => $ticket,
            'tasks' => $tasks
        ]);
    }

    public function update(Request $request, string $id)
    {
        $businessId = $request->user()->business_id;
        
        $validated = $request->validate([
            'status' => 'nullable|in:open,pending,resolved,closed',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'assigned_agent_id' => 'nullable|exists:users,id',
            'resolution' => 'nullable|string',
        ]);

        $updated = DB::table('tickets')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->update(array_merge($validated, ['updated_at' => now()]));

        if (!$updated) {
            return response()->json(['error' => 'Not found or unchanged'], 404);
        }

        return response()->json(['success' => true]);
    }
}
