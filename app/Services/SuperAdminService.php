<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Workspace;
use App\Repositories\Contracts\ClientRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class SuperAdminService
{
    public function __construct(
        protected ClientRepositoryInterface $clientRepo,
        protected PaymentRepositoryInterface $paymentRepo
    ) {}

    /**
     * Aggregate system-wide operational metrics for the Super Admin overview.
     * Cached with short TTL for snappy, low-latency SPA navigation.
     *
     * @return array<string, mixed>
     */
    public function getOverviewStats(): array
    {
        return Cache::remember('admin_overview_stats', 30, function () {
            $totalWorkspaces = $this->clientRepo->getTotalCount();
            $activeWorkspaces = $this->clientRepo->getActiveCount();

            $monthStart = now()->startOfMonth();
            $monthEnd = now()->endOfMonth();

            // Single aggregate query for all payment metrics
            $paymentStats = Payment::selectRaw(
                "COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as total_revenue,
                 COALESCE(SUM(CASE WHEN status = 'paid' AND created_at >= ? AND created_at <= ? THEN amount ELSE 0 END), 0) as monthly_revenue,
                 COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                 COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending_amount",
                [$monthStart, $monthEnd]
            )->first();

            $totalRevenue = (float) ($paymentStats->total_revenue ?? 0);
            $monthlyRevenue = (float) ($paymentStats->monthly_revenue ?? 0);
            $pendingPaymentsCount = (int) ($paymentStats->pending_count ?? 0);
            $pendingPaymentsAmount = (float) ($paymentStats->pending_amount ?? 0);

            // Single aggregate query for device counts
            $deviceStats = Device::selectRaw(
                "COUNT(*) as total_devices,
                 COUNT(CASE WHEN status = 'connected' THEN 1 END) as online_devices"
            )->first();
            $totalDevices = (int) ($deviceStats->total_devices ?? 0);
            $onlineDevices = (int) ($deviceStats->online_devices ?? 0);

            // Single aggregate query for message counts & delivery rate
            $todayStart = today()->startOfDay();
            $messageStats = Message::selectRaw(
                "COUNT(*) as messages_total,
                 COUNT(CASE WHEN created_at >= ? THEN 1 END) as messages_today,
                 COUNT(CASE WHEN direction = 'outbound' THEN 1 END) as total_outbound,
                 COUNT(CASE WHEN direction = 'outbound' AND status IN ('delivered', 'sent', 'read') THEN 1 END) as delivered_outbound",
                [$todayStart]
            )->first();

            $messagesTotal = (int) ($messageStats->messages_total ?? 0);
            $messagesToday = (int) ($messageStats->messages_today ?? 0);
            $totalOutbound = (int) ($messageStats->total_outbound ?? 0);
            $deliveredOutbound = (int) ($messageStats->delivered_outbound ?? 0);
            $deliveryRate = $totalOutbound > 0 ? round(($deliveredOutbound / $totalOutbound) * 100, 1) : 100.0;

            // Plan distribution breakdown via single withCount query (no N+1)
            $plans = Plan::withCount([
                'subscriptions as active_subscribers_count' => fn ($query) => $query->where('status', 'active'),
            ])->get()->map(fn (Plan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'slug' => $plan->slug,
                'price' => (float) $plan->price_monthly,
                'subscribers' => (int) $plan->active_subscribers_count,
            ]);

            $activeSubscribers = $plans->sum('subscribers');

            // 7-day revenue trend in a single grouped query (database-agnostic via PHP date bucketing)
            $sevenDaysStart = Carbon::today()->subDays(6)->startOfDay();
            $recentPaid = Payment::where('status', 'paid')
                ->where('created_at', '>=', $sevenDaysStart)
                ->get(['amount', 'created_at'])
                ->groupBy(fn (Payment $p): string => $p->created_at?->format('Y-m-d') ?? '');

            $sevenDaysRevenue = collect(range(6, 0))->map(function (int $daysAgo) use ($recentPaid): array {
                $date = Carbon::today()->subDays($daysAgo);
                $dateKey = $date->format('Y-m-d');
                $sum = isset($recentPaid[$dateKey]) ? (float) $recentPaid[$dateKey]->sum('amount') : 0.0;

                return [
                    'date' => $dateKey,
                    'day' => $date->translatedFormat('D'),
                    'amount' => $sum,
                ];
            });

            return [
                'metrics' => [
                    'total_workspaces' => $totalWorkspaces,
                    'active_workspaces' => $activeWorkspaces,
                    'total_revenue' => $totalRevenue,
                    'monthly_revenue' => $monthlyRevenue,
                    'pending_payments_count' => $pendingPaymentsCount,
                    'pending_payments_amount' => $pendingPaymentsAmount,
                    'total_devices' => $totalDevices,
                    'online_devices' => $onlineDevices,
                    'messages_today' => $messagesToday,
                    'messages_total' => $messagesTotal,
                    'delivery_rate' => $deliveryRate,
                    'active_subscribers' => $activeSubscribers,
                ],
                'plans_breakdown' => $plans->values()->all(),
                'revenue_trend' => $sevenDaysRevenue->values()->all(),
                'engine_health' => [
                    'baileys' => [
                        'active_instances' => $onlineDevices,
                        'status' => 'operational',
                        'estimated_ram_mb' => $onlineDevices * 25,
                        'engine_version' => 'SAPA Baileys Engine (WebSocket Native)',
                    ],
                    'wwebjs' => [
                        'active_instances' => $onlineDevices,
                        'status' => 'operational',
                        'estimated_ram_mb' => $onlineDevices * 25,
                        'engine_version' => 'SAPA Baileys Engine (WebSocket Native)',
                    ],
                ],
                'recent_payments' => $this->paymentRepo->getRecentPayments(6)->values()->all(),
                'recent_clients' => Workspace::with(['users', 'subscription.plan'])
                    ->latest()
                    ->limit(6)
                    ->get()
                    ->values()
                    ->all(),
            ];
        });
    }
}
