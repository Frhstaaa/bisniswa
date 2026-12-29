<?php

namespace App\Providers;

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

        if ($this->app->isProduction()) {
            $nodeSecret = (string) config('services.whatsapp_node.secret', '');
            if ($nodeSecret === '' || $nodeSecret === 'internal_secret_token' || strlen($nodeSecret) < 16) {
                throw new \RuntimeException('WHATSAPP_NODE_SECRET must be set to a strong random value (min 16 chars) in production.');
            }
        }
    }
}
