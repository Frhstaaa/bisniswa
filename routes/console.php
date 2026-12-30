<?php

use App\Models\ApiRequestLog;
use App\Services\WhatsApp\BroadcastDispatcher;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

if (class_exists(DevCommands::class)) {
    DevCommands::artisan('serve', 'server');
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => app(BroadcastDispatcher::class)->runDue())
    ->name('broadcast:send-due')
    ->everySecond()
    ->withoutOverlapping(5);

Schedule::command('subscriptions:check-expired')
    ->dailyAt('00:15')
    ->withoutOverlapping();

Schedule::command('model:prune', ['--model' => [ApiRequestLog::class]])
    ->dailyAt('01:00')
    ->withoutOverlapping();
