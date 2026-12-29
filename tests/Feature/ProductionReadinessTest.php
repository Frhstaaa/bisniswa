<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Device;
use App\Models\Message;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AutoReplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function createWorkspaceWithLimits(array $limits = []): array
    {
        $workspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Workspace Uji',
            'slug' => 'workspace-uji-'.Str::random(6),
            'is_active' => true,
        ]);

        $plan = Plan::create([
            'name' => 'Plan Uji',
            'slug' => 'plan-uji-'.Str::random(6),
            'price_monthly' => 99000,
            'price_annually' => 990000,
            'limits' => array_merge([
                'max_devices' => 2,
                'monthly_message_quota' => 1000,
                'max_contacts' => 2,
                'daily_broadcast_limit' => 2,
                'api_rate_limit_per_minute' => 2,
            ], $limits),
            'features' => ['auto_reply' => true],
            'is_active' => true,
        ]);

        $subscription = Subscription::create([
            'workspace_id' => $workspace->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'grace_period_days' => 3,
            'monthly_message_quota' => $plan->limits['monthly_message_quota'],
            'remaining_message_quota' => $plan->limits['monthly_message_quota'],
        ]);

        $user = User::factory()->create([
            'workspace_id' => $workspace->id,
            'role' => 'client',
            'phone' => '+6281234567890',
        ]);

        return [$workspace, $plan, $subscription, $user];
    }

    public function test_password_reset_does_not_use_another_tenants_device(): void
    {
        Mail::fake();
        Http::fake();
        config()->set('services.whatsapp_node.system_device_id', null);

        [$tenantWorkspace, , , $tenantUser] = $this->createWorkspaceWithLimits();
        Device::create([
            'workspace_id' => $tenantWorkspace->id,
            'name' => 'Device Tenant Lain',
            'session_name' => 'tenant_other_device',
            'status' => 'connected',
        ]);

        $requester = User::factory()->create([
            'email' => 'peminta@contoh.id',
            'phone' => '+6281111111111',
            'role' => 'client',
            'workspace_id' => $tenantWorkspace->id,
        ]);

        $response = $this->post(route('password.email'), [
            'email' => $requester->email,
        ]);

        $response->assertRedirect();
        $response->assertSessionMissing('wa_sent');
        Http::assertNothingSent();
    }

    public function test_password_reset_uses_only_configured_system_device(): void
    {
        Mail::fake();
        Http::fake([
            '*/messages/send' => Http::response(['status' => true, 'data' => ['id' => 'msg-1']], 200),
        ]);

        [$workspace, , , $user] = $this->createWorkspaceWithLimits();
        $systemDevice = Device::create([
            'workspace_id' => $workspace->id,
            'name' => 'Platform System Device',
            'session_name' => 'platform_sys',
            'status' => 'connected',
        ]);

        config()->set('services.whatsapp_node.system_device_id', $systemDevice->id);

        $response = $this->post(route('password.email'), [
            'email' => $user->email,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('wa_sent', true);
    }

    public function test_contact_creation_and_csv_import_enforce_max_contacts_limit(): void
    {
        [$workspace, , , $user] = $this->createWorkspaceWithLimits(['max_contacts' => 2]);

        $this->actingAs($user)->post('/contacts', [
            'name' => 'Kontak 1',
            'phone' => '08123450001',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post('/contacts', [
            'name' => 'Kontak 2',
            'phone' => '08123450002',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post('/contacts', [
            'name' => 'Kontak 3',
            'phone' => '08123450003',
        ])->assertSessionHasErrors('phone');

        $this->assertEquals(2, Contact::where('workspace_id', $workspace->id)->count());

        $this->actingAs($user)->post('/contacts/import', [
            'csv_data' => "Kontak 4,08123450004\nKontak 5,08123450005",
        ])->assertSessionHas('success');

        $this->assertEquals(2, Contact::where('workspace_id', $workspace->id)->count());
    }

    public function test_broadcast_enforces_daily_broadcast_limit(): void
    {
        [$workspace, , , $user] = $this->createWorkspaceWithLimits([
            'daily_broadcast_limit' => 2,
            'monthly_message_quota' => 1000,
        ]);

        $device = Device::create([
            'workspace_id' => $workspace->id,
            'name' => 'Gateway Broadcast',
            'session_name' => 'gw_bc',
            'status' => 'connected',
        ]);

        $campaign = Campaign::create([
            'workspace_id' => $workspace->id,
            'device_id' => $device->id,
            'name' => 'Kampanye Sebelumnya',
            'message' => 'Halo',
            'total_recipients' => 2,
            'sent_count' => 2,
            'failed_count' => 0,
            'min_delay_seconds' => 3,
            'max_delay_seconds' => 5,
            'status' => 'completed',
        ]);

        Message::create([
            'workspace_id' => $workspace->id,
            'device_id' => $device->id,
            'campaign_id' => $campaign->id,
            'direction' => 'outbound',
            'receiver_number' => '+628123450001',
            'message_type' => 'text',
            'content' => 'Halo',
            'status' => 'sent',
        ]);

        Message::create([
            'workspace_id' => $workspace->id,
            'device_id' => $device->id,
            'campaign_id' => $campaign->id,
            'direction' => 'outbound',
            'receiver_number' => '+628123450002',
            'message_type' => 'text',
            'content' => 'Halo',
            'status' => 'sent',
        ]);

        $response = $this->actingAs($user)->post('/broadcast', [
            'name' => 'Kampanye Melebihi Batas',
            'device_id' => $device->id,
            'message' => 'Promo hari ini',
            'target_type' => 'manual',
            'recipients_raw' => '08123450009',
            'min_delay' => 3,
            'max_delay' => 5,
            'schedule_option' => 'now',
        ]);

        $response->assertSessionHasErrors('recipients_raw');
    }

    public function test_api_v1_uses_workspace_plan_rate_limit(): void
    {
        [$workspace] = $this->createWorkspaceWithLimits(['api_rate_limit_per_minute' => 2]);
        $plainToken = 'sapa_test_'.Str::random(24);

        ApiKey::create([
            'workspace_id' => $workspace->id,
            'name' => 'Key Uji',
            'key_prefix' => substr($plainToken, 0, 10),
            'key_hash' => hash('sha256', $plainToken),
            'scopes' => ['send_message'],
        ]);

        $this->withToken($plainToken)->getJson('/api/v1/quota')->assertOk();
        $this->withToken($plainToken)->getJson('/api/v1/quota')->assertOk();
        $this->withToken($plainToken)->getJson('/api/v1/quota')->assertStatus(429);
    }

    public function test_gemini_api_key_is_sent_in_header_not_query_string(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Halo dari AI']]]],
                ],
            ], 200),
        ]);

        [$workspace] = $this->createWorkspaceWithLimits();
        SystemSetting::set("ai_gemini_api_key_{$workspace->id}", 'secret-gemini-key-test');

        $service = app(AutoReplyService::class);
        $reply = $service->generateGeminiResponse('Halo', 'Anda CS ramah', 'secret-gemini-key-test', null, $workspace->id);

        $this->assertSame('Halo dari AI', $reply);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return ! str_contains($request->url(), 'key=')
                && $request->hasHeader('x-goog-api-key', 'secret-gemini-key-test');
        });
    }

    public function test_landing_page_returns_real_platform_stats_without_inflation(): void
    {
        Cache::forget('public_landing_stats');

        $response = $this->get('/');
        $response->assertOk();

        $stats = $response->viewData('page')['props']['stats'];
        $this->assertSame(0, $stats['total_devices']);
        $this->assertSame(0, $stats['connected_devices']);
        $this->assertSame(0, $stats['total_messages']);
    }

    public function test_cors_excludes_internal_routes_and_internal_secret_header(): void
    {
        $publicResponse = $this->options('/api/v1/quota');
        $publicResponse->assertOk();
        $this->assertStringNotContainsString(
            'X-Internal-Secret',
            (string) $publicResponse->headers->get('Access-Control-Allow-Headers')
        );

        $internalResponse = $this->options('/api/internal/devices/webhook');
        $this->assertNull($internalResponse->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_legal_pages_are_accessible_and_listed_in_sitemap(): void
    {
        $this->get('/syarat-layanan')->assertOk();
        $this->get('/kebijakan-privasi')->assertOk();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('/syarat-layanan', false)
            ->assertSee('/kebijakan-privasi', false);
    }

    public function test_check_expired_subscriptions_command_updates_status_and_audits(): void
    {
        [, , $graceSub] = $this->createWorkspaceWithLimits();
        $graceSub->update([
            'status' => 'active',
            'ends_at' => now()->subDay(),
            'grace_period_days' => 3,
        ]);

        [, , $suspendedSub] = $this->createWorkspaceWithLimits();
        $suspendedSub->update([
            'status' => 'trial',
            'ends_at' => now()->subDays(10),
            'grace_period_days' => 3,
        ]);

        $this->artisan('subscriptions:check-expired')->assertExitCode(0);

        $this->assertSame('grace_period', $graceSub->fresh()->status);
        $this->assertSame('suspended', $suspendedSub->fresh()->status);
        $this->assertDatabaseHas('subscription_audits', [
            'subscription_id' => $graceSub->id,
            'action' => 'AUTO_GRACE_PERIOD',
        ]);
        $this->assertDatabaseHas('subscription_audits', [
            'subscription_id' => $suspendedSub->id,
            'action' => 'AUTO_SUSPENDED',
        ]);
    }

    public function test_auto_reply_simulator_respects_master_toggle_off(): void
    {
        [$workspace] = $this->createWorkspaceWithLimits();
        SystemSetting::set("auto_reply_master_enabled_{$workspace->id}", false);

        $service = app(AutoReplyService::class);
        $result = $service->simulateResponse($workspace->id, 'halo');

        $this->assertSame('master_off', $result['source']);
    }

    public function test_turnstile_blocks_login_when_enabled_and_token_missing_or_invalid(): void
    {
        config()->set('services.turnstile.site_key', 'test-site-key');
        config()->set('services.turnstile.secret_key', 'test-secret-key');

        [, , , $user] = $this->createWorkspaceWithLimits();

        // Missing token should fail validation
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('turnstile_token');

        // Invalid token from Cloudflare should fail validation
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => false], 200),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'turnstile_token' => 'bad-token',
        ])->assertSessionHasErrors('turnstile_token');
    }

    public function test_turnstile_allows_login_when_cloudflare_verifies_token(): void
    {
        config()->set('services.turnstile.site_key', 'test-site-key');
        config()->set('services.turnstile.secret_key', 'test-secret-key');

        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(['success' => true], 200),
        ]);

        [, , , $user] = $this->createWorkspaceWithLimits();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'turnstile_token' => 'valid-token',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }
}
