<?php

namespace App\Services\Billing;

use App\Models\Subscription;
use App\Repositories\Contracts\SubscriptionRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(
        protected SubscriptionRepositoryInterface $subscriptionRepo
    ) {}

    public function adjustDuration(int $subscriptionId, int $days, string $reason, ?int $adminId = null): Subscription
    {
        $subscription = $this->subscriptionRepo->findById($subscriptionId);
        if (! $subscription) {
            throw ValidationException::withMessages(['subscription' => 'Subscription tidak ditemukan.']);
        }

        return $this->subscriptionRepo->extendDuration($subscription, $days, $reason, $adminId);
    }

    public function setCustomDates(int $subscriptionId, string $startDate, string $endDate, string $reason, ?int $adminId = null): Subscription
    {
        $subscription = $this->subscriptionRepo->findById($subscriptionId);
        if (! $subscription) {
            throw ValidationException::withMessages(['subscription' => 'Subscription tidak ditemukan.']);
        }

        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        if ($end->lessThan($start)) {
            throw ValidationException::withMessages(['end_date' => 'Tanggal berakhir tidak boleh mendahului tanggal mulai.']);
        }

        return $this->subscriptionRepo->setCustomDates($subscription, $start, $end, $reason, $adminId);
    }

    public function topupQuota(int $subscriptionId, int $additionalQuota, string $reason, ?int $adminId = null): Subscription
    {
        $subscription = $this->subscriptionRepo->findById($subscriptionId);
        if (! $subscription) {
            throw ValidationException::withMessages(['subscription' => 'Subscription tidak ditemukan.']);
        }

        return $this->subscriptionRepo->topupQuota($subscription, $additionalQuota, $reason, $adminId);
    }

    public function togglePause(int $subscriptionId, string $reason, ?int $adminId = null): Subscription
    {
        $subscription = $this->subscriptionRepo->findById($subscriptionId);
        if (! $subscription) {
            throw ValidationException::withMessages(['subscription' => 'Subscription tidak ditemukan.']);
        }

        return $this->subscriptionRepo->togglePause($subscription, $reason, $adminId);
    }

    public function canSend(int $workspaceId): bool
    {
        return $this->getSendRestrictionReason($workspaceId) === null;
    }

    public function canUseWorkspace(int $workspaceId): bool
    {
        $subscription = $this->subscriptionRepo->findByWorkspaceId($workspaceId);

        return $subscription !== null && $subscription->isUsable();
    }

    public function getWorkspaceRestrictionReason(int $workspaceId): ?string
    {
        $subscription = $this->subscriptionRepo->findByWorkspaceId($workspaceId);
        if (! $subscription) {
            return 'Langganan workspace tidak ditemukan. Silakan pilih paket di menu Langganan.';
        }

        if ($subscription->paused_at !== null || $subscription->status === 'paused') {
            return 'Langganan Anda sedang dijeda (paused). Hubungi administrator atau periksa menu Langganan.';
        }

        if (in_array($subscription->status, ['suspended', 'cancelled', 'expired'], true)) {
            return 'Langganan Anda sedang ditangguhkan atau berakhir. Silakan upgrade atau perpanjang paket di menu Langganan.';
        }

        if ($subscription->isExpired() && ! $subscription->isInGracePeriod()) {
            if ($subscription->isTrial()) {
                return 'Masa uji coba gratis 7 hari Anda telah berakhir. Silakan upgrade ke paket berbayar di menu Langganan untuk melanjutkan.';
            }

            return 'Masa aktif langganan Anda telah berakhir. Silakan perpanjang paket di menu Langganan untuk melanjutkan.';
        }

        return null;
    }

    public function getSendRestrictionReason(int $workspaceId): ?string
    {
        $workspaceReason = $this->getWorkspaceRestrictionReason($workspaceId);
        if ($workspaceReason !== null) {
            return $workspaceReason;
        }

        $subscription = $this->subscriptionRepo->findByWorkspaceId($workspaceId);
        if (! $subscription || $subscription->remaining_message_quota <= 0) {
            if ($subscription?->isTrial()) {
                return 'Kuota pesan uji coba gratis (500 pesan) Anda sudah habis. Silakan upgrade ke paket berbayar di menu Langganan.';
            }

            return 'Sisa kuota pesan WhatsApp Anda sudah habis (0). Harap lakukan perpanjangan atau upgrade paket di menu Langganan.';
        }

        return null;
    }
}
