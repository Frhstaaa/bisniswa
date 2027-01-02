<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'plan_id',
        'status',
        'starts_at',
        'ends_at',
        'grace_period_days',
        'paused_at',
        'monthly_message_quota',
        'remaining_message_quota',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'paused_at' => 'datetime',
            'grace_period_days' => 'integer',
            'monthly_message_quota' => 'integer',
            'remaining_message_quota' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(SubscriptionAudit::class);
    }

    public function isTrial(): bool
    {
        return $this->status === 'trial';
    }

    public function isExpired(): bool
    {
        return $this->ends_at !== null && Carbon::now()->greaterThan($this->ends_at);
    }

    public function isInGracePeriod(): bool
    {
        if (! $this->isExpired() || $this->isTrial()) {
            return false;
        }

        $graceDays = max(0, (int) $this->grace_period_days);
        if ($graceDays === 0) {
            return false;
        }

        $graceEnd = $this->ends_at->copy()->addDays($graceDays);

        return Carbon::now()->lessThanOrEqualTo($graceEnd);
    }

    public function isUsable(): bool
    {
        if ($this->paused_at !== null) {
            return false;
        }

        if (in_array($this->status, ['suspended', 'paused', 'cancelled', 'expired'], true)) {
            return false;
        }

        if (! $this->isExpired()) {
            return true;
        }

        return $this->isInGracePeriod();
    }

    public function daysRemaining(): int
    {
        if (! $this->ends_at || $this->isExpired()) {
            return 0;
        }

        $seconds = max(0, Carbon::now()->diffInSeconds($this->ends_at, false));

        return (int) ceil($seconds / 86400);
    }

    public function totalDurationDays(): int
    {
        if ($this->starts_at && $this->ends_at) {
            $seconds = max(86400, $this->starts_at->diffInSeconds($this->ends_at, false));

            return max(1, (int) round($seconds / 86400));
        }

        return $this->isTrial() ? 7 : 30;
    }

    public function effectiveMaxDevices(): int
    {
        $planLimit = max(1, (int) ($this->plan?->limits['max_devices'] ?? 1));

        return $this->isTrial() ? 1 : $planLimit;
    }

    public function effectiveDailyBroadcastLimit(): ?int
    {
        $planLimit = $this->plan?->limits['daily_broadcast_limit'] ?? null;

        if ($this->isTrial()) {
            $trialCap = 100;

            return ($planLimit !== null && (int) $planLimit > 0)
                ? min((int) $planLimit, $trialCap)
                : $trialCap;
        }

        return ($planLimit !== null && (int) $planLimit > 0) ? (int) $planLimit : null;
    }

    public function effectiveMaxContacts(): ?int
    {
        $planLimit = $this->plan?->limits['max_contacts'] ?? null;

        if ($this->isTrial()) {
            $trialCap = 250;

            return ($planLimit !== null && (int) $planLimit > 0)
                ? min((int) $planLimit, $trialCap)
                : $trialCap;
        }

        return ($planLimit !== null && (int) $planLimit > 0) ? (int) $planLimit : null;
    }
}
