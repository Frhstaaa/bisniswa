<?php

namespace App\Jobs;

use App\Models\Webhook;
use App\Services\WhatsApp\WebhookDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class DispatchClientWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Exponential retry backoff in seconds.
     *
     * @var list<int>
     */
    public array $backoff = [10, 60, 180];

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public int $webhookId,
        public string $event,
        public array $data,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(WebhookDispatcher $dispatcher): void
    {
        $webhook = Webhook::find($this->webhookId);
        if (! $webhook || ! $webhook->is_active) {
            return;
        }

        $result = $dispatcher->sendToWebhook($webhook, $this->event, $this->data);

        // Throw to trigger retry backoff when delivery fails due to transient error or 5xx
        if (! $result['success'] && ($result['status_code'] === null || $result['status_code'] >= 500)) {
            Log::warning("Webhook job retry scheduled for Webhook #{$this->webhookId} ({$this->event}): {$result['message']}");
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)] ?? 60);
        }
    }
}
