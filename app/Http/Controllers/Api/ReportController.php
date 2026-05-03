<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Message;
use App\Models\Order;
use Carbon\Carbon;

class ReportController extends Controller
{
    /**
     * Generate tabular reports based on types (e.g. agent_performance, broadcasts, orders)
     */
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;
        $reportType = $request->query('type', 'messages'); // messages, orders, ai
        
        $startDate = $request->query('start_date', Carbon::now()->subDays(30)->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->toDateString());

        $data = [];

        switch ($reportType) {
            case 'messages':
                $data = $this->getMessageReport($businessId, $startDate, $endDate);
                break;
            case 'orders':
                $data = $this->getOrderReport($businessId, $startDate, $endDate);
                break;
            case 'ai':
                $data = $this->getAiPerformanceReport($businessId, $startDate, $endDate);
                break;
            default:
                return response()->json(['error' => 'Invalid report type'], 400);
        }

        return response()->json([
            'success' => true,
            'report_type' => $reportType,
            'date_range' => [$startDate, $endDate],
            'data' => $data
        ]);
    }

    private function getMessageReport($businessId, $startDate, $endDate)
    {
        return Message::select(DB::raw('DATE(created_at) as date'), 'direction', 'status', DB::raw('count(*) as total'))
            ->where('business_id', $businessId)
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->groupBy('date', 'direction', 'status')
            ->orderBy('date', 'desc')
            ->get();
    }

    private function getOrderReport($businessId, $startDate, $endDate)
    {
        return Order::select(DB::raw('DATE(created_at) as date'), 'order_status', 'payment_status', DB::raw('count(*) as total_orders'), DB::raw('sum(total) as revenue'))
            ->where('business_id', $businessId)
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->groupBy('date', 'order_status', 'payment_status')
            ->orderBy('date', 'desc')
            ->get();
    }

    private function getAiPerformanceReport($businessId, $startDate, $endDate)
    {
        // Total messages sent by AI vs Handed off to Humans
        $aiSent = Message::where('business_id', $businessId)
            ->where('ai_generated', true)
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->count();

        $humanHandoffs = DB::table('conversations')
            ->where('business_id', $businessId)
            ->where('ai_handoff', true)
            ->whereBetween('updated_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->count();

        return [
            'total_ai_replies' => $aiSent,
            'total_human_handoffs' => $humanHandoffs,
            'deflection_rate' => ($aiSent + $humanHandoffs > 0) ? round(($aiSent / ($aiSent + $humanHandoffs)) * 100, 2) . '%' : '0%'
        ];
    }
    
    // Future expansion: export(Request $request) to CSV/Excel
}
