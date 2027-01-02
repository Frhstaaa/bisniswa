<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('plans')->where('slug', 'free-trial-7d')->exists();

        if (! $exists) {
            $now = now();

            DB::table('plans')->insert([
                'name' => 'Free Trial 7 Hari',
                'slug' => 'free-trial-7d',
                'price_monthly' => 0,
                'price_annually' => 0,
                'limits' => json_encode([
                    'max_devices' => 1,
                    'monthly_message_quota' => 500,
                    'daily_broadcast_limit' => 100,
                    'max_contacts' => 250,
                    'api_rate_limit_per_minute' => 20,
                    'trial_days' => 7,
                ]),
                'features' => json_encode([
                    'webhook_access' => false,
                    'schedule_broadcast' => false,
                    'auto_reply' => true,
                    'spintax_enabled' => false,
                    'is_trial_promo' => true,
                ]),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Normalize existing active trial subscriptions so trial ends strictly at 7 days without extra grace period
        DB::table('subscriptions')
            ->where('status', 'trial')
            ->where('grace_period_days', '>', 0)
            ->update(['grace_period_days' => 0]);

        Cache::forget('public_plans');
        Cache::forget('public_landing_plans');
        Cache::forget('public_active_plans');
    }

    public function down(): void
    {
        $plan = DB::table('plans')->where('slug', 'free-trial-7d')->first();

        if ($plan && ! DB::table('subscriptions')->where('plan_id', $plan->id)->exists()) {
            DB::table('plans')->where('id', $plan->id)->delete();
            Cache::forget('public_plans');
            Cache::forget('public_landing_plans');
            Cache::forget('public_active_plans');
        }
    }
};
