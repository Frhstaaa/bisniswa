<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Message;
use App\Models\Plan;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    /**
     * Retrieve active subscription plans directly from storage with cache.
     */
    protected function getCachedPlans(): array
    {
        $cached = Cache::get('public_active_plans');
        if (is_array($cached) && count($cached) > 0) {
            return $cached;
        }

        $plans = Plan::where('is_active', true)->orderBy('price_monthly', 'asc')->get()->toArray();
        if (count($plans) > 0) {
            Cache::put('public_active_plans', $plans, 3600);
        }

        return $plans;
    }

    /**
     * Retrieve platform metrics and operational statistics from real database counts.
     */
    protected function getPlatformStats(): array
    {
        return Cache::remember('public_landing_stats', 300, function () {
            $totalDevices = Device::count();
            $connectedDevices = Device::where('status', 'connected')->count();
            $totalMessages = Message::count();
            $sentMessages = Message::whereIn('status', ['sent', 'delivered', 'read'])->count();
            $deliveryRate = $totalMessages > 0
                ? number_format(($sentMessages / $totalMessages) * 100, 1).'%'
                : 'Belum ada data';

            return [
                'total_devices' => $totalDevices,
                'connected_devices' => $connectedDevices,
                'total_messages' => $totalMessages,
                'delivery_rate' => $deliveryRate,
                'latency' => 'Real-time',
                'uptime' => 'Dipantau',
            ];
        });
    }

    /**
     * Public Homepage.
     */
    public function index(): Response
    {
        return Inertia::render('Welcome', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: Cara Pakai & Alur Integrasi.
     */
    public function howItWorks(): Response
    {
        return Inertia::render('Landing/CaraPakai', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: SAPA UltraSync Engine & Anti-Banned.
     */
    public function dualEngine(): Response
    {
        return Inertia::render('Landing/DualEngine', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: REST API & Developer Playground.
     */
    public function restApi(): Response
    {
        return Inertia::render('Landing/RestApi', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: Pusat Dokumentasi Pengguna & Developer (Mulai Cepat, Fitur, REST API, Webhook).
     */
    public function documentation(): Response
    {
        return Inertia::render('Landing/Documentation', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: Paket & Harga Langganan.
     */
    public function pricing(): Response
    {
        return Inertia::render('Landing/Pricing', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: FAQ & Pusat Bantuan.
     */
    public function faq(): Response
    {
        return Inertia::render('Landing/Faq', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: Syarat & Ketentuan Layanan + Kebijakan Anti-Spam.
     */
    public function terms(): Response
    {
        return Inertia::render('Landing/Terms', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Dedicated Page: Kebijakan Privasi & Kepatuhan UU PDP.
     */
    public function privacy(): Response
    {
        return Inertia::render('Landing/Privacy', [
            'plans' => $this->getCachedPlans(),
            'stats' => $this->getPlatformStats(),
        ]);
    }

    /**
     * Generate dynamic XML sitemap for search engines.
     */
    public function sitemap(): \Illuminate\Http\Response
    {
        $baseUrl = rtrim(config('app.url', url('/')), '/');
        $today = now()->toAtomString();

        $routes = [
            ['url' => "{$baseUrl}/", 'priority' => '1.0', 'changefreq' => 'daily', 'lastmod' => $today],
            ['url' => "{$baseUrl}/harga", 'priority' => '0.9', 'changefreq' => 'weekly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/cara-pakai", 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/dual-engine", 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/rest-api", 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/docs", 'priority' => '0.9', 'changefreq' => 'weekly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/faq", 'priority' => '0.7', 'changefreq' => 'monthly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/syarat-layanan", 'priority' => '0.5', 'changefreq' => 'monthly', 'lastmod' => $today],
            ['url' => "{$baseUrl}/kebijakan-privasi", 'priority' => '0.5', 'changefreq' => 'monthly', 'lastmod' => $today],
        ];

        $content = view('sitemap', compact('routes'))->render();

        return response($content, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
    }
}
