<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionAudit;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\SubscriptionRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(
        protected PaymentRepositoryInterface $paymentRepo,
        protected SubscriptionRepositoryInterface $subscriptionRepo
    ) {}

    /**
     * Approve and mark a payment as paid.
     * Automatically activates/extends the tenant's subscription and top-ups message quota.
     */
    public function approvePayment(Payment $payment, ?int $adminId = null, ?string $notes = null): Payment
    {
        if ($payment->status === 'paid' && $payment->paid_at !== null) {
            return $payment;
        }

        $paidPayment = $this->paymentRepo->markAsPaid($payment, $notes);

        $workspace = $payment->workspace;
        $plan = $payment->plan ?? Plan::first();

        if ($workspace && $plan) {
            $isAnnually = ($payment->billing_cycle === 'annually')
                || ((float) $payment->amount >= ((float) $plan->price_annually - 100) && (float) $plan->price_annually > 0 && (float) $payment->amount > (float) $plan->price_monthly);
            $daysToAdd = $isAnnually ? 365 : 30;
            $quotaMultiplier = $isAnnually ? 12 : 1;

            $subscription = $workspace->subscription;

            if ($subscription) {
                $wasTrialOrExpired = $subscription->isTrial()
                    || $subscription->isExpired()
                    || in_array($subscription->status, ['suspended', 'expired'], true);

                // Determine new period: fresh paid period when upgrading from trial/expired, otherwise extend active end date
                $currentEnd = $subscription->ends_at ? Carbon::parse($subscription->ends_at) : now();
                $baseDate = ($wasTrialOrExpired || $currentEnd->isPast()) ? now() : $currentEnd;
                $newStartsAt = $wasTrialOrExpired ? now() : ($subscription->starts_at ?? now());
                $newEndDate = $baseDate->copy()->addDays($daysToAdd);

                $previousPlanId = $subscription->plan_id;
                $previousStatus = $subscription->status;
                $previousEnd = $subscription->ends_at;
                $previousQuota = $subscription->remaining_message_quota;

                $addedQuota = (int) (($plan->limits['monthly_message_quota'] ?? 5000) * $quotaMultiplier);
                $newQuota = $subscription->remaining_message_quota + $addedQuota;

                $subscription->update([
                    'plan_id' => $plan->id,
                    'status' => 'active',
                    'starts_at' => $newStartsAt,
                    'ends_at' => $newEndDate,
                    'grace_period_days' => 3,
                    'monthly_message_quota' => $addedQuota,
                    'remaining_message_quota' => $newQuota,
                    'paused_at' => null,
                ]);

                // Create audit log
                SubscriptionAudit::create([
                    'subscription_id' => $subscription->id,
                    'admin_user_id' => $adminId,
                    'action' => 'PAYMENT_APPROVED',
                    'reason' => "Pembayaran Invoice {$payment->invoice_number} ({$payment->billing_cycle}) sebesar Rp ".number_format($payment->amount, 0, ',', '.')." disetujui — paket {$plan->name} aktif.",
                    'previous_value' => [
                        'plan_id' => $previousPlanId,
                        'ends_at' => $previousEnd instanceof Carbon ? $previousEnd->toIso8601String() : $previousEnd,
                        'remaining_message_quota' => $previousQuota,
                        'status' => $previousStatus,
                    ],
                    'new_value' => [
                        'plan_id' => $plan->id,
                        'ends_at' => $newEndDate->toIso8601String(),
                        'monthly_message_quota' => $addedQuota,
                        'remaining_message_quota' => $newQuota,
                        'status' => 'active',
                    ],
                ]);
            } else {
                // Create brand new subscription
                $startsAt = now();
                $endsAt = now()->addDays($daysToAdd);
                $quota = (int) (($plan->limits['monthly_message_quota'] ?? 5000) * $quotaMultiplier);

                $newSubscription = Subscription::create([
                    'workspace_id' => $workspace->id,
                    'plan_id' => $plan->id,
                    'status' => 'active',
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'grace_period_days' => 3,
                    'monthly_message_quota' => $quota,
                    'remaining_message_quota' => $quota,
                ]);

                SubscriptionAudit::create([
                    'subscription_id' => $newSubscription->id,
                    'admin_user_id' => $adminId,
                    'action' => 'PAYMENT_APPROVED_NEW_SUBSCRIPTION',
                    'reason' => "Aktivasi langganan baru ({$payment->billing_cycle}) via Invoice {$payment->invoice_number}.",
                    'previous_value' => [],
                    'new_value' => [
                        'plan_id' => $plan->id,
                        'ends_at' => $endsAt->toIso8601String(),
                        'monthly_message_quota' => $quota,
                        'remaining_message_quota' => $quota,
                        'status' => 'active',
                    ],
                ]);

                $paidPayment->update(['subscription_id' => $newSubscription->id]);
            }
        }

        return $paidPayment->fresh();
    }

    /**
     * Create a manual payment recorded by Super Admin.
     */
    public function createManualPayment(array $data, ?int $adminId = null): Payment
    {
        $invoiceNumber = 'INV-'.now()->format('Ymd').'-'.strtoupper(Str::random(5));
        $shouldApproveImmediately = ($data['status'] ?? '') === 'paid';

        $payment = $this->paymentRepo->recordPayment([
            'invoice_number' => $invoiceNumber,
            'workspace_id' => $data['workspace_id'],
            'subscription_id' => $data['subscription_id'] ?? null,
            'plan_id' => $data['plan_id'] ?? null,
            'amount' => $data['amount'],
            'payment_method' => $data['payment_method'] ?? 'manual_admin',
            'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
            'status' => $shouldApproveImmediately ? 'pending' : ($data['status'] ?? 'pending'),
            'paid_at' => null,
            'notes' => $data['notes'] ?? 'Dibuat secara manual oleh Super Admin',
        ]);

        if ($shouldApproveImmediately) {
            return $this->approvePayment($payment, $adminId, $payment->notes);
        }

        return $payment;
    }
}
