<?php

namespace Tests\Feature;

use App\Jobs\DispatchClientWebhook;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\Contact;
use App\Models\Device;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiBridgingTest extends TestCase
{
    use RefreshDatabase;

    protected Workspace $workspace;

    protected User $user;

    protected Subscription $subscription;

    protected Device $device;

    protected string $plainKey;

    protected ApiKey $apiKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Workspace Bridging',
            'slug' => 'bridging-'.Str::random(6),
            'is_active' => true,
        ]);

        $plan = Plan::create([
            'name' => 'Pro API',
            'slug' => 'pro-api-'.Str::random(6),
            'price_monthly' => 199000,
            'price_annually' => 1990000,
            'limits' => [
                'max_devices' => 3,
                'monthly_message_quota' => 5000,
                'daily_broadcast_limit' => 2,
                'api_rate_limit_per_minute' => 100,
            ],
            'features' => ['webhook_access' => true],
            'is_active' => true,
        ]);

        $this->subscription = Subscription::create([
            'workspace_id' => $this->workspace->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'grace_period_days' => 3,
            'monthly_message_quota' => 5000,
            'remaining_message_quota' => 5000,
        ]);

        $this->user = User::factory()->create([
            'workspace_id' => $this->workspace->id,
            'role' => 'client',
        ]);

        $this->device = Device::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Gateway Utama',
            'session_name' => 'gw_main_'.Str::random(5),
            'phone_number' => '+6281200001111',
            'status' => 'connected',
        ]);

        $this->plainKey = 'bk_live_'.Str::random(32);
        $this->apiKey = ApiKey::create([
            'workspace_id' => $this->workspace->id,
            'device_id' => null,
            'name' => 'ERP Integration Key',
            'prefix' => substr($this->plainKey, 0, 8),
            'key_hash' => hash('sha256', $this->plainKey),
            'scopes' => ['messages:send', 'devices:read', 'broadcast:create'],
        ]);
    }

    public function test_quota_and_devices_and_message_status_endpoints_record_real_logs(): void
    {
        $otherWorkspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Tenant Lain',
            'slug' => 'other-'.Str::random(6),
            'is_active' => true,
        ]);

        $otherDevice = Device::create([
            'workspace_id' => $otherWorkspace->id,
            'name' => 'Device Rahasia',
            'session_name' => 'secret_dev_'.Str::random(5),
            'status' => 'connected',
        ]);

        $otherMessage = Message::create([
            'workspace_id' => $otherWorkspace->id,
            'device_id' => $otherDevice->id,
            'direction' => 'outbound',
            'receiver_number' => '+6281111111111',
            'message_type' => 'text',
            'content' => 'Rahasia',
            'status' => 'sent',
        ]);

        $ownMessage = Message::create([
            'workspace_id' => $this->workspace->id,
            'device_id' => $this->device->id,
            'direction' => 'outbound',
            'receiver_number' => '+6281234567890',
            'message_type' => 'text',
            'content' => 'OTP 1234',
            'status' => 'delivered',
            'sent_at' => now(),
            'delivered_at' => now(),
        ]);

        $this->withToken($this->plainKey)
            ->getJson('/api/v1/quota')
            ->assertOk()
            ->assertJsonPath('quota.remaining', 5000);

        $this->assertNotNull($this->apiKey->fresh()->last_used_at);

        $this->withToken($this->plainKey)
            ->getJson('/api/v1/devices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->device->id);

        $this->withToken($this->plainKey)
            ->getJson("/api/v1/messages/{$ownMessage->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        // Cross-tenant message access must return 404
        $this->withToken($this->plainKey)
            ->getJson("/api/v1/messages/{$otherMessage->id}")
            ->assertNotFound();

        $this->assertEquals(4, ApiRequestLog::where('workspace_id', $this->workspace->id)->count());
    }

    public function test_send_validates_phone_and_enforces_ip_whitelist(): void
    {
        $this->withToken($this->plainKey)
            ->postJson('/api/v1/messages/send', [
                'phone' => 'bukan-nomor',
                'message' => 'Test',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_PHONE');

        $this->apiKey->update(['ip_whitelist' => ['203.0.113.10']]);

        $this->withToken($this->plainKey)
            ->postJson('/api/v1/messages/send', [
                'phone' => '081234567890',
                'message' => 'Test IP',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'IP_NOT_ALLOWED');
    }

    public function test_broadcast_create_filters_blacklist_deduplicates_and_enforces_daily_limit(): void
    {
        Contact::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Kontak Diblokir',
            'phone' => '+6281299990001',
            'is_blacklisted' => true,
        ]);

        // 1 blacklisted + 2 valid (1 duplicated) => 2 eligible recipients (fits daily limit = 2)
        $this->withToken($this->plainKey)
            ->postJson('/api/v1/broadcast/create', [
                'campaign_name' => 'API Broadcast Uji',
                'recipients' => ['081299990001', '081299990002', '+6281299990002', '081299990003'],
                'message' => 'Halo {{nama}}',
                'min_delay' => 5,
                'max_delay' => 10,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.total_recipients', 2);

        // Next broadcast exceeds daily_broadcast_limit (2)
        $this->withToken($this->plainKey)
            ->postJson('/api/v1/broadcast/create', [
                'campaign_name' => 'API Broadcast Kelebihan',
                'recipients' => ['081299990004'],
                'message' => 'Halo lagi',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'DAILY_BROADCAST_LIMIT');
    }

    public function test_webhook_ping_and_inbound_events_dispatch_signed_http_post(): void
    {
        Http::fake([
            'https://client-webhook.example.com/*' => Http::response(['ok' => true], 200),
        ]);

        $webhook = Webhook::create([
            'workspace_id' => $this->workspace->id,
            'url' => 'https://client-webhook.example.com/sapa',
            'secret' => 'super_webhook_secret_key',
            'events' => ['message.received', 'message.status', 'device.connected'],
            'is_active' => true,
        ]);

        // 1. Real ping test from dashboard
        $this->actingAs($this->user)
            ->postJson('/api-access/test-ping')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status_code', 200);

        Http::assertSent(function (HttpClientRequest $request) use ($webhook): bool {
            $signature = 'sha256='.hash_hmac('sha256', $request->body(), $webhook->secret);

            return $request->url() === $webhook->url
                && $request->hasHeader('X-SAPA-Event', 'ping.test')
                && $request->hasHeader('X-SAPA-Signature', $signature);
        });

        // 2. Saving webhook preserves existing secret unless rotate_secret is requested
        $this->actingAs($this->user)
            ->post('/api-access/webhooks', [
                'url' => 'https://client-webhook.example.com/sapa-v2',
            ])
            ->assertRedirect();

        $this->assertSame('super_webhook_secret_key', $webhook->fresh()->secret);

        // 3. Private SSRF URL must be rejected
        $this->actingAs($this->user)
            ->post('/api-access/webhooks', [
                'url' => 'http://127.0.0.1:8001/internal',
            ])
            ->assertSessionHasErrors('url');

        // 4. Inbound gateway webhook queues DispatchClientWebhook job asynchronously
        Queue::fake();
        $gatewaySecret = (string) config('services.whatsapp_node.secret');
        $this->withHeader('X-Internal-Secret', $gatewaySecret)
            ->postJson('/api/internal/messages/receive', [
                'device_id' => $this->device->id,
                'sender' => '+6281234567890',
                'message' => 'Halo admin',
                'message_id' => 'ext-msg-001',
            ])
            ->assertOk();

        Queue::assertPushed(DispatchClientWebhook::class, fn (DispatchClientWebhook $job): bool => $job->event === 'message.received' && $job->webhookId === $webhook->id);
    }

    public function test_idempotency_key_prevents_duplicate_send_and_double_quota_deduction(): void
    {
        Http::fake([
            '*/messages/send' => Http::response(['status' => true, 'data' => ['id' => 'gw-msg-99']], 200),
        ]);

        $first = $this->withToken($this->plainKey)
            ->withHeader('Idempotency-Key', 'otp-order-12345')
            ->postJson('/api/v1/messages/send', [
                'phone' => '081234567890',
                'message' => 'Kode OTP: 123456',
            ]);

        $first->assertOk()->assertJsonPath('quota.remaining', 4999);

        $second = $this->withToken($this->plainKey)
            ->withHeader('Idempotency-Key', 'otp-order-12345')
            ->postJson('/api/v1/messages/send', [
                'phone' => '081234567890',
                'message' => 'Kode OTP: 123456',
            ]);

        $second->assertOk()
            ->assertHeader('X-Idempotency-Replayed', 'true')
            ->assertJsonPath('quota.remaining', 4999);

        $this->assertEquals(4999, $this->subscription->fresh()->remaining_message_quota);
        $this->assertEquals(1, Message::where('workspace_id', $this->workspace->id)->count());
    }

    public function test_show_broadcast_returns_breakdown_and_enforces_tenant_isolation(): void
    {
        $createRes = $this->withToken($this->plainKey)
            ->postJson('/api/v1/broadcast/create', [
                'campaign_name' => 'Broadcast Monitor Uji',
                'recipients' => ['081299990011', '081299990012'],
                'message' => 'Halo {{nama}}',
            ]);

        $createRes->assertStatus(201);
        $campaignId = $createRes->json('data.campaign_id');

        $this->withToken($this->plainKey)
            ->getJson("/api/v1/broadcast/{$campaignId}")
            ->assertOk()
            ->assertJsonPath('data.total_recipients', 2)
            ->assertJsonPath('data.breakdown.pending', 2);

        $otherWorkspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Tenant Lain',
            'slug' => 'other-bc-'.Str::random(6),
            'is_active' => true,
        ]);
        $otherToken = 'bk_live_'.Str::random(32);
        ApiKey::create([
            'workspace_id' => $otherWorkspace->id,
            'name' => 'Other Key',
            'prefix' => substr($otherToken, 0, 8),
            'key_hash' => hash('sha256', $otherToken),
            'scopes' => ['broadcast:create'],
        ]);

        $this->withToken($otherToken)
            ->getJson("/api/v1/broadcast/{$campaignId}")
            ->assertNotFound();
    }

    public function test_generate_auto_routed_api_key_with_ip_whitelist(): void
    {
        $this->actingAs($this->user)
            ->post('/api-access/keys', [
                'name' => 'Auto Route Key',
                'device_id' => null,
                'ip_whitelist' => '103.147.154.21, 182.253.110.8',
            ])
            ->assertRedirect()
            ->assertSessionHas('new_api_key');

        $created = ApiKey::where('name', 'Auto Route Key')->firstOrFail();
        $this->assertNull($created->device_id);
        $this->assertSame(['103.147.154.21', '182.253.110.8'], $created->ip_whitelist);
    }

    public function test_postman_collection_contains_all_real_v1_endpoints(): void
    {
        $response = $this->actingAs($this->user)->get('/api-access/download-postman');
        $response->assertOk();

        $content = $response->streamedContent();
        $this->assertStringContainsString('/api/v1/quota', $content);
        $this->assertStringContainsString('/api/v1/devices', $content);
        $this->assertStringContainsString('/api/v1/messages/send', $content);
        $this->assertStringContainsString('/api/v1/messages/send-media', $content);
        $this->assertStringContainsString('/api/v1/messages/1', $content);
        $this->assertStringContainsString('/api/v1/broadcast/create', $content);
        $this->assertStringContainsString('/api/v1/broadcast/1', $content);
    }

    public function test_api_request_logs_prune_deletes_entries_older_than_30_days(): void
    {
        $oldLog = ApiRequestLog::create([
            'workspace_id' => $this->workspace->id,
            'api_key_id' => $this->apiKey->id,
            'endpoint' => '/api/v1/quota',
            'method' => 'GET',
            'status_code' => 200,
            'latency_ms' => 15,
            'ip_address' => '203.0.113.1',
        ]);
        $oldLog->forceFill(['created_at' => now()->subDays(45), 'updated_at' => now()->subDays(45)])->saveQuietly();

        $recentLog = ApiRequestLog::create([
            'workspace_id' => $this->workspace->id,
            'api_key_id' => $this->apiKey->id,
            'endpoint' => '/api/v1/quota',
            'method' => 'GET',
            'status_code' => 200,
            'latency_ms' => 12,
            'ip_address' => '203.0.113.2',
        ]);

        $this->artisan('model:prune', ['--model' => [ApiRequestLog::class]])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('api_request_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('api_request_logs', ['id' => $recentLog->id]);
    }
}
