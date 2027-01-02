<?php

namespace App\Services\WhatsApp;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class BroadcastDispatcher
{
    public function __construct(
        private WhatsAppGatewayService $gateway,
        private AntiBanThrottleService $throttle,
        private SubscriptionService $subscriptionService,
    ) {}

    /** @return list<string> */
    public static function contactNumbers(string $phone): array
    {
        if (str_starts_with($phone, '+628')) {
            $local = substr($phone, 3);

            return [$phone, '+'.$local, '0'.$local, substr($phone, 1)];
        }

        return [$phone];
    }

    public function runDue(): void
    {
        Campaign::where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->whereHas('messages', fn (Builder $query) => $query->where('status', 'queued')->where('scheduled_at', '<=', now()))
            ->eachById(function (Campaign $campaign): void {
                try {
                    $this->sendNext($campaign);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }, 50);
    }

    public function sendNext(Campaign $campaign, ?string $filename = null): void
    {
        Cache::lock("broadcast:{$campaign->id}", 120)->get(function () use ($campaign, $filename): void {
            $campaign->refresh();
            if ($campaign->status !== 'scheduled' || $campaign->scheduled_at->isFuture()) {
                return;
            }

            $message = $campaign->messages()->where('workspace_id', $campaign->workspace_id)
                ->where('status', 'queued')->oldest('id')->first();
            if (! $message || ! $message->scheduled_at || $message->scheduled_at->isFuture()) {
                return;
            }

            $message->update(['status' => 'sending']);
            $result = $this->deliver($campaign, $message, $filename);

            DB::transaction(function () use ($campaign, $message, $result): void {
                $failed = ! $result['success'];
                $message->update([
                    'status' => $failed ? 'failed' : ($result['status'] ?? 'sent'),
                    'error_message' => $failed ? ($result['error'] ?? 'Pengiriman gagal.') : null,
                    'failed_at' => $failed ? now() : null,
                    'sent_at' => $failed ? null : now(),
                    'external_id' => $result['message_id'] ?? null,
                ]);

                $campaign->increment($failed ? 'failed_count' : 'sent_count');
                $next = $campaign->messages()->where('status', 'queued')->oldest('id')->first();
                if ($next) {
                    $delay = $this->throttle->calculateJitterDelay($campaign->min_delay_seconds, $campaign->max_delay_seconds);
                    $next->update(['scheduled_at' => now()->addSeconds($delay)]);

                    return;
                }

                $campaign->update([
                    'status' => $campaign->failed_count === 0 ? 'completed' : ($campaign->sent_count ? 'partially_delivered' : 'failed'),
                    'completed_at' => now(),
                ]);
            });
        });
    }

    /** @return array{success: bool, status?: string, error?: string, message_id?: string} */
    private function deliver(Campaign $campaign, Message $message, ?string $filename): array
    {
        $device = $campaign->device;
        if (! $device || $device->workspace_id !== $campaign->workspace_id || ! $campaign->workspace?->is_active) {
            return ['success' => false, 'error' => 'Perangkat atau workspace tidak tersedia.'];
        }

        if (Contact::where('workspace_id', $campaign->workspace_id)->whereIn('phone', self::contactNumbers($message->receiver_number))->where('is_blacklisted', true)->exists()) {
            return ['success' => false, 'error' => 'Nomor masuk daftar blokir.'];
        }

        $restriction = $this->subscriptionService->getSendRestrictionReason($campaign->workspace_id);
        if ($restriction !== null) {
            return ['success' => false, 'error' => $restriction];
        }

        $subscription = Subscription::where('workspace_id', $campaign->workspace_id)->first();
        if (! $subscription || ! $subscription->newQuery()->whereKey($subscription->id)->where('remaining_message_quota', '>', 0)->decrement('remaining_message_quota')) {
            return ['success' => false, 'error' => 'Kuota pesan habis.'];
        }

        try {
            $result = $this->gateway->sendMessage($device, $message->receiver_number, $message->content, $message->media_url, [
                'media_filename' => $filename ?? ($message->media_url ? basename(parse_url($message->media_url, PHP_URL_PATH) ?? 'lampiran') : null),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $result = ['success' => false, 'error' => 'Gateway tidak dapat dihubungi.'];
        }

        if (! ($result['success'] ?? false) || ($result['status'] ?? null) === 'failed') {
            $subscription?->increment('remaining_message_quota');
            $result['success'] = false;
        }

        return $result;
    }
}
