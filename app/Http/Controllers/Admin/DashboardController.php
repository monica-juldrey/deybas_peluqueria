<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $today = now()->startOfDay();
        $monthStart = now()->startOfMonth();

        $attentionsToday = Attention::whereDate('created_at', $today)->count();

        $monthlyRevenue = Payment::where('created_at', '>=', $monthStart)->sum('amount');

        $closedTotal = Attention::where('status', 'closed')
            ->where('closed_at', '>=', $monthStart)
            ->sum('final_total');
        $closedPaid = Payment::whereHas('attention', function ($q) use ($monthStart) {
            $q->where('status', 'closed')->where('closed_at', '>=', $monthStart);
        })->sum('amount');
        $pendingToCollect = max(0, $closedTotal - $closedPaid);

        $activeServices = Service::where('is_active', true)->count();
        $totalClients = Client::count();
        $totalEmployees = User::where('role', 'employee')->count();

        $todayAttentions = Attention::whereDate('created_at', $today)
            ->with(['client', 'services.employee', 'services.service'])
            ->latest()
            ->get();

        $recentAttentions = Attention::with(['client', 'services.employee'])
            ->latest()
            ->limit(10)
            ->get();

        $dailyRevenue = Payment::where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as date, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'attentionsToday' => $attentionsToday,
                'monthlyRevenue' => $monthlyRevenue,
                'pendingToCollect' => $pendingToCollect,
                'activeServices' => $activeServices,
                'totalClients' => $totalClients,
                'totalEmployees' => $totalEmployees,
            ],
            'todayAttentions' => $todayAttentions,
            'recentAttentions' => $recentAttentions,
            'dailyRevenue' => $dailyRevenue,
        ]);
    }
}
