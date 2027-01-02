<?php

namespace App\Providers;

use App\Models\ApiKey;
use App\Repositories\Contracts\ClientRepositoryInterface;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Repositories\Contracts\SubscriptionRepositoryInterface;
use App\Repositories\Eloquent\ClientRepository;
use App\Repositories\Eloquent\DeviceRepository;
use App\Repositories\Eloquent\MessageRepository;
use App\Repositories\Eloquent\PaymentRepository;
use App\Repositories\Eloquent\SettingRepository;
use App\Repositories\Eloquent\SubscriptionRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SubscriptionRepositoryInterface::class, SubscriptionRepository::class);
        $this->app->bind(DeviceRepositoryInterface::class, DeviceRepository::class);
        $this->app->bind(MessageRepositoryInterface::class, MessageRepository::class);
        $this->app->bind(PaymentRepositoryInterface::class, PaymentRepository::class);
        $this->app->bind(ClientRepositoryInterface::class, ClientRepository::class);
        $this->app->bind(SettingRepositoryInterface::class, SettingRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        RateLimiter::for('api-v1', function (Request $request): Limit {
            $token = $request->bearerToken();
            $limit = 60;
            $key = 'ip:'.$request->ip();

            if (! empty($token)) {
                $keyHash = hash('sha256', $token);
                $apiKey = ApiKey::with('workspace.subscription.plan')
                    ->where('key_hash', $keyHash)
                    ->first();

                if ($apiKey) {
                    $key = 'ws:'.$apiKey->workspace_id;
                    $planLimit = $apiKey->workspace?->subscription?->plan?->limits['api_rate_limit_per_minute'] ?? null;
                    if ($planLimit !== null && (int) $planLimit > 0) {
                        $limit = (int) $planLimit;
                    }
                } else {
                    $key = 'token:'.substr($keyHash, 0, 16);
                }
            }

            return Limit::perMinute($limit)->by($key);
        });

        RateLimiter::for('ai-assistant', function (Request $request): Limit {
            $user = $request->user('web');

            if ($user) {
                return Limit::perHour(15)->by('user:'.$user->id)->response(function () {
                    return response()->json([
                        'reply' => 'Terlalu banyak pertanyaan dalam 1 jam terakhir (maksimal 15 pertanyaan/jam). Silakan tunggu sebentar atau baca panduan di /docs.',
                        'source' => 'limit_reached',
                        'suggested_links' => [
                            ['label' => 'Buka Dokumentasi', 'url' => '/docs'],
                        ],
                    ], 429);
                });
            }

            return Limit::perMinutes(10, 5)->by('guest:'.$request->ip())->response(function () {
                return response()->json([
                    'reply' => 'Batas pertanyaan cepat untuk tamu tercapai (maksimal 5 pertanyaan per 10 menit). Silakan tunggu sebentar atau masuk ke akun SAPA.',
                    'source' => 'limit_reached',
                    'suggested_links' => [
                        ['label' => 'Buka Dokumentasi', 'url' => '/docs'],
                        ['label' => 'Lihat FAQ', 'url' => '/faq'],
                    ],
                ], 429);
            });
        });

        if ($this->app->isProduction()) {
            $nodeSecret = (string) config('services.whatsapp_node.secret', '');
            if ($nodeSecret === '' || $nodeSecret === 'internal_secret_token' || strlen($nodeSecret) < 16) {
                throw new \RuntimeException('WHATSAPP_NODE_SECRET must be set to a strong random value (min 16 chars) in production.');
            }
        }
    }
}
