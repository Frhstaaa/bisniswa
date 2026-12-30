<?php

namespace App\Services\WhatsApp;

use App\Jobs\DispatchClientWebhook;
use App\Models\Webhook;
use App\Rules\SafePublicUrlRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WebhookDispatcher
{
    /**
     * Queue a signed webhook event for all active workspace webhook endpoints subscribed to it.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatch(int $workspaceId, string $event, array $data): void
    {
        $webhooks = Webhook::where('workspace_id', $workspaceId)
            ->where('is_active', true)
            ->get();

        foreach ($webhooks as $webhook) {
            $events = is_array($webhook->events) ? $webhook->events : [];
            if (! empty($events) && ! in_array($event, $events, true) && ! in_array('*', $events, true)) {
                continue;
            }

            DispatchClientWebhook::dispatch($webhook->id, $event, $data);
        }
    }

    /**
     * Deliver a single signed HTTP POST webhook request and return delivery diagnostics.
     *
     * @param  array<string, mixed>  $data
     * @return array{success: bool, target_url: string, status_code: int|null, latency_ms: float, message: string, event: string, timestamp: string}
     */
    public function sendToWebhook(Webhook $webhook, string $event, array $data): array
    {
        $timestamp = now()->toIso8601String();
        $url = trim((string) $webhook->url);

        $validator = Validator::make(
            ['url' => $url],
            ['url' => ['required', 'url', 'max:500', new SafePublicUrlRule]]
        );

        if ($validator->fails()) {
            return [
                'success' => false,
                'target_url' => $url,
                'status_code' => null,
                'latency_ms' => 0.0,
                'message' => 'URL Webhook ditolak karena tidak valid atau mengarah ke jaringan privat.',
                'event' => $event,
                'timestamp' => $timestamp,
            ];
        }

        $payload = [
            'event' => $event,
            'workspace_id' => $webhook->workspace_id,
            'timestamp' => $timestamp,
            'data' => $data,
        ];

        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $signature = 'sha256='.hash_hmac('sha256', $rawBody, (string) $webhook->secret);

        $started = microtime(true);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'User-Agent' => 'SAPA-Webhook/1.0',
                'X-SAPA-Event' => $event,
                'X-SAPA-Timestamp' => $timestamp,
                'X-SAPA-Signature' => $signature,
            ])
                ->timeout(4)
                ->withBody($rawBody, 'application/json')
                ->post($url);

            $latencyMs = round((microtime(true) - $started) * 1000, 1);
            $statusCode = $response->status();
            $success = $response->successful();

            $webhook->update(['last_triggered_at' => now()]);

            return [
                'success' => $success,
                'target_url' => $url,
                'status_code' => $statusCode,
                'latency_ms' => $latencyMs,
                'message' => $success
                    ? "Webhook berhasil dikirim dan direspon HTTP {$statusCode}."
                    : "Server webhook merespon dengan HTTP {$statusCode}.",
                'event' => $event,
                'timestamp' => $timestamp,
            ];
        } catch (\Throwable $e) {
            $latencyMs = round((microtime(true) - $started) * 1000, 1);
            Log::warning("Outbound webhook delivery failed for Workspace {$webhook->workspace_id} ({$event}): {$e->getMessage()}");

            return [
                'success' => false,
                'target_url' => $url,
                'status_code' => null,
                'latency_ms' => $latencyMs,
                'message' => 'Gagal menghubungi endpoint webhook: '.$e->getMessage(),
                'event' => $event,
                'timestamp' => $timestamp,
            ];
        }
    }
}
