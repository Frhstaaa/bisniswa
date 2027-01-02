<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\SubscriptionAudit;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('subscriptions:check-expired')]
#[Description('Periksa langganan kedaluwarsa dan perbarui status ke grace_period atau suspended')]
class CheckExpiredSubscriptions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = Carbon::now();
        $movedToGrace = 0;
        $suspended = 0;

        $candidates = Subscription::query()
            ->whereIn('status', ['active', 'trial', 'grace_period'])
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', $now)
            ->get();

        foreach ($candidates as $subscription) {
            $previousStatus = $subscription->status;
            $graceDays = $previousStatus === 'trial' ? 0 : max(0, (int) $subscription->grace_period_days);
            $graceEnd = $subscription->ends_at->copy()->addDays($graceDays);

            if ($graceDays > 0 && $now->lessThanOrEqualTo($graceEnd) && $previousStatus !== 'grace_period') {
                $subscription->update(['status' => 'grace_period']);
                SubscriptionAudit::create([
                    'subscription_id' => $subscription->id,
                    'admin_user_id' => null,
                    'action' => 'AUTO_GRACE_PERIOD',
                    'previous_value' => ['status' => $previousStatus],
                    'new_value' => ['status' => 'grace_period'],
                    'reason' => "Langganan melewati ends_at ({$subscription->ends_at->toDateTimeString()}); memasuki masa tenggang {$graceDays} hari.",
                ]);
                $movedToGrace++;
            } elseif ($now->greaterThan($graceEnd)) {
                $subscription->update(['status' => 'suspended']);
                SubscriptionAudit::create([
                    'subscription_id' => $subscription->id,
                    'admin_user_id' => null,
                    'action' => $previousStatus === 'trial' ? 'AUTO_TRIAL_EXPIRED' : 'AUTO_SUSPENDED',
                    'previous_value' => ['status' => $previousStatus],
                    'new_value' => ['status' => 'suspended'],
                    'reason' => $previousStatus === 'trial'
                        ? "Masa uji coba gratis berakhir ({$subscription->ends_at->toDateTimeString()}); langganan ditangguhkan otomatis hingga upgrade paket."
                        : "Masa tenggang berakhir ({$graceEnd->toDateTimeString()}); langganan ditangguhkan otomatis.",
                ]);
                $suspended++;
            }
        }

        $this->info("Selesai: {$movedToGrace} masuk grace_period, {$suspended} ditangguhkan.");

        return self::SUCCESS;
    }
}
