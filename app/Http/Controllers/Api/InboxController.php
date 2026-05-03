<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    /**
     * Get list of conversations for the current tenant
     */
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        
        $status = $request->query('status', 'all');
        
        $query = Conversation::with(['customer', 'assignedAgent'])
            ->where('business_id', $businessId);
            
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        
        // Sorting by latest updated
        $conversations = $query->orderBy('updated_at', 'desc')->paginate(20);
        
        return response()->json($conversations);
    }

    /**
     * Get messages for a specific conversation
     */
    public function show(Request $request, string $id)
    {
        $businessId = $request->user()->business_id;
        
        $conversation = Conversation::where('business_id', $businessId)
            ->where('id', $id)
            ->firstOrFail();
            
        $messages = Message::where('conversation_id', $conversation->id)
            ->orderBy('created_at', 'desc') // For cursor-based / infinite scroll
            ->paginate(50);
            
        return response()->json([
            'conversation' => $conversation->load('customer'),
            'messages' => $messages
        ]);
    }

    /**
     * Send a manual reply from an agent
     */
    public function reply(Request $request, string $id)
    {
        $request->validate([
            'body' => 'required|string',
            'type' => 'nullable|string|in:text,image,document',
        ]);

        $businessId = $request->user()->business_id;
        
        $conversation = Conversation::where('business_id', $businessId)
            ->where('id', $id)
            ->firstOrFail();
            
        // 1. Create message record locally
        $message = Message::create([
            'business_id' => $businessId,
            'conversation_id' => $conversation->id,
            'customer_id' => $conversation->customer_id,
            'agent_id' => $request->user()->id,
            'direction' => 'outgoing',
            'message_type' => $request->type ?? 'text',
            'body' => $request->body,
            'status' => 'queued',
        ]);
        
        // Disable AI handoff since a human intervened
        $conversation->update([
            'ai_handoff' => true,
            'updated_at' => now(),
        ]);
        
        // 2. Dispatch job to send to Meta API
        // \App\Jobs\SendWhatsAppMessage::dispatch($message);
        
        return response()->json([
            'success' => true,
            'data' => $message
        ]);
    }
}
