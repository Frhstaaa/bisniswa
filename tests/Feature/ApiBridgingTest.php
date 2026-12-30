<?php

namespace Tests\Feature;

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

        // 4. Inbound gateway webhook triggers outbound signed message.received webhook
        $gatewaySecret = (string) config('services.whatsapp_node.secret');
        $this->withHeader('X-Internal-Secret', $gatewaySecret)
            ->postJson('/api/internal/messages/receive', [
                'device_id' => $this->device->id,
                'sender' => '+6281234567890',
                'message' => 'Halo admin',
                'message_id' => 'ext-msg-001',
            ])
            ->assertOk();

        Http::assertSent(fn (HttpClientRequest $request): bool => $request->hasHeader('X-SAPA-Event', 'message.received'));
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
    }
}
