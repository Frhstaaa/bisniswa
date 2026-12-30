<?php

namespace Tests\Feature;

use App\Models\AutoReply;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Device;
use App\Models\Message;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PaymentService;
use App\Services\WhatsApp\BroadcastDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Workspace $workspace;

    protected Plan $plan;

    protected Subscription $subscription;

    protected Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'PT Digital Sukses Mandiri',
            'slug' => 'digital-sukses-mandiri',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'workspace_id' => $this->workspace->id,
            'email' => 'client@enterprise.com',
            'role' => 'client',
        ]);

        $this->plan = Plan::create([
            'name' => 'Enterprise Pro',
            'slug' => 'enterprise-pro',
            'price_monthly' => 299000,
            'price_annually' => 2990000,
            'limits' => [
                'max_devices' => 5,
                'monthly_message_quota' => 50000,
            ],
            'features' => [
                'auto_reply' => true,
                'spintax_enabled' => true,
                'webhook_access' => true,
            ],
            'is_active' => true,
        ]);

        $this->subscription = Subscription::create([
            'workspace_id' => $this->workspace->id,
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
            'grace_period_days' => 3,
            'monthly_message_quota' => 50000,
            'remaining_message_quota' => 50000,
        ]);

        $this->device = Device::create([
            'workspace_id' => $this->workspace->id,
            'name' => 'Gateway Utama',
            'engine' => 'wwebjs',
            'status' => 'connected',
            'phone_number' => '+6281234567890',
        ]);
    }

    public function test_contacts_page_renders_and_contacts_can_be_stored_and_imported(): void
    {
        $this->actingAs($this->user);

        // 1. Visit contacts page
        $res = $this->get('/contacts');
        $res->assertStatus(200);

        // 2. Create contact group
        $groupRes = $this->post('/contacts/groups', [
            'name' => 'Mahasiswa Baru 2026',
            'description' => 'Segmentasi mahasiswa angkatan baru',
        ]);
        $groupRes->assertRedirect();
        $this->assertDatabaseHas('contact_groups', ['name' => 'Mahasiswa Baru 2026']);
        $group = ContactGroup::where('name', 'Mahasiswa Baru 2026')->first();

        // 3. Store single contact
        $contactRes = $this->post('/contacts', [
            'name' => 'Budi Santoso',
            'phone' => '081234567899',
            'group_id' => $group->id,
        ]);
        $contactRes->assertRedirect();
        $this->assertDatabaseHas('contacts', [
            'phone' => '+6281234567899',
            'name' => 'Budi Santoso',
        ]);

        // 4. Batch Import CSV
        $csvText = "Siti Rahma, 081987654321, Lunas, Manajemen\nAhmad Fauzi, 085712345678";
        $importRes = $this->post('/contacts/import', [
            'group_id' => $group->id,
            'csv_data' => $csvText,
        ]);
        $importRes->assertRedirect();

        $this->assertDatabaseHas('contacts', ['phone' => '+6281987654321', 'name' => 'Siti Rahma']);
        $this->assertDatabaseHas('contacts', ['phone' => '+6285712345678', 'name' => 'Ahmad Fauzi']);
    }

    public function test_auto_reply_rules_and_live_simulation(): void
    {
        $this->actingAs($this->user);

        // 1. Visit auto-reply page
        $res = $this->get('/auto-reply');
        $res->assertStatus(200);

        // 2. Create keyword rule
        $createRule = $this->post('/auto-reply', [
            'name' => 'Info Pendaftaran',
            'trigger_type' => 'contains',
            'keyword' => 'daftar',
            'reply_message' => 'Halo! Pendaftaran dibuka sampai akhir bulan ini.',
        ]);
        $createRule->assertRedirect();
        $this->assertDatabaseHas('auto_replies', ['keyword' => 'daftar']);

        // 3. Simulate matching keyword
        $matchRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'Halo Kak mau tanya info cara daftar kuliah dong',
        ]);
        $matchRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'keyword_rule',
                'reply' => 'Halo! Pendaftaran dibuka sampai akhir bulan ini.',
            ]);

        // 4. Update rule with multi-keyword alias via PUT /auto-reply/{id}
        $rule = AutoReply::where('keyword', 'daftar')->first();
        $updateRes = $this->put("/auto-reply/{$rule->id}", [
            'name' => 'Info Pendaftaran & Penerimaan',
            'trigger_type' => 'contains',
            'keyword' => '1, info daftar, registrasi',
            'reply_message' => 'Halo! Pendaftaran dibuka sampai akhir bulan ini. Silakan siapkan berkas.',
            'is_active' => true,
        ]);
        $updateRes->assertRedirect();
        $this->assertDatabaseHas('auto_replies', [
            'id' => $rule->id,
            'name' => 'Info Pendaftaran & Penerimaan',
            'keyword' => '1, info daftar, registrasi',
        ]);

        // 5. Test number menu selection (user inputs '1' or 'menu 1')
        $numberRes = $this->postJson('/auto-reply/simulate', [
            'message' => '1',
        ]);
        $numberRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'keyword_rule',
                'reply' => 'Halo! Pendaftaran dibuka sampai akhir bulan ini. Silakan siapkan berkas.',
            ]);

        // 6. Test auto menu generator (user inputs 'menu')
        $menuRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'menu',
            'device_id' => $this->device->id,
        ]);
        $menuRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'auto_menu',
            ]);
        $this->assertStringContainsString('DAFTAR MENU', $menuRes->json('reply'));
        $this->assertStringContainsString('Info Pendaftaran & Penerimaan', $menuRes->json('reply'));

        // 7. Test greeting & inquiry triggers: user inputs 'info' or 'hi' on target device
        $infoRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'info',
            'device_id' => $this->device->id,
        ]);
        $infoRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'auto_menu',
            ]);

        $hiRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'hi',
            'device_id' => $this->device->id,
        ]);
        $hiRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'auto_menu',
            ]);

        // 8. Update Menu Configuration
        $configRes = $this->post('/auto-reply/menu-config', [
            'enabled' => true,
            'keywords' => 'hi, halo, info, menu, bantuan, p',
            'device_id' => $this->device->id,
            'header' => '📋 *MENU RESMI {target}*',
            'footer' => '_Ketik nomor untuk info lebih lanjut._',
        ]);
        $configRes->assertRedirect();
        $this->assertEquals('hi, halo, info, menu, bantuan, p', SystemSetting::get("greeting_menu_keywords_{$this->workspace->id}"));

        // 9. Load Starter Template Rules ala BPJS CHIKA & Pandawa
        $seedRes = $this->post('/auto-reply/seed-templates');
        $seedRes->assertRedirect();
        $this->assertDatabaseHas('auto_replies', [
            'workspace_id' => $this->workspace->id,
            'name' => 'Administrasi',
            'cta_text' => 'Isi Formulir',
        ]);

        // 9b. Test interactive quick reply buttons and CTA simulation
        $btnRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'hi',
            'device_id' => $this->device->id,
        ]);
        $btnRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'auto_menu',
                'menu_style' => 'buttons',
            ]);
        $this->assertNotEmpty($btnRes->json('buttons'));
        $this->assertEquals('Administrasi', $btnRes->json('buttons')[0]['label']);

        // 9c. Test clicking 'Administrasi' button triggers rule with CTA URL button
        $adminRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'Administrasi',
            'device_id' => $this->device->id,
        ]);
        $adminRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'keyword_rule',
                'cta_text' => 'Isi Formulir',
                'cta_url' => 'https://pmb.mardira.ac.id/form',
            ]);

        // 10. Simulate unmatched message (triggers AI Fallback)
        $aiRes = $this->postJson('/auto-reply/simulate', [
            'message' => 'Apakah kampus menyediakan fasilitas kolam renang olympic?',
        ]);
        $aiRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'source' => 'ai_gemini',
            ]);
    }

    private function trackedMessage(string $externalId): Message
    {
        return Message::create([
            'workspace_id' => $this->workspace->id,
            'device_id' => $this->device->id,
            'direction' => 'outbound',
            'external_id' => $externalId,
            'receiver_number' => '+6281234567891',
            'message_type' => 'text',
            'content' => 'Tagihan April',
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    public function test_inbox_receipts_preserve_read_status_and_quoted_reply_targets_only_the_original(): void
    {
        Http::fake(['*/messages/send' => Http::response(['success' => true, 'status' => 'sent', 'message_id' => 'wa1'])]);
        $this->actingAs($this->user)->postJson('/inbox/send', [
            'device_id' => $this->device->id, 'phone' => '+6281234567891', 'message' => 'Tagihan April',
        ])->assertOk();
        $message = Message::sole();
        $this->assertSame('wa1', $message->external_id);
        $data = ['device_id' => $this->device->id, 'message_id' => 'wa1', 'status' => 'read'];
        $this->postJson('/api/internal/messages/status', $data)->assertForbidden();
        $this->withHeader('X-Internal-Secret', config('services.whatsapp_node.secret'));
        $this->postJson('/api/internal/messages/status', $data)->assertOk();
        $data['status'] = 'delivered';
        $this->postJson('/api/internal/messages/status', $data)->assertOk();
        $this->assertSame('read', $message->refresh()->status);
        $this->assertNotNull($message->read_at);
        $this->assertNotNull($message->delivered_at);
        $this->getJson('/inbox/sync?'.http_build_query(['phone' => $message->receiver_number, 'after_id' => $message->id]))
            ->assertOk()->assertJsonCount(0, 'messages')
            ->assertJsonPath('statuses.'.$message->id, 'read');
        $newer = $this->trackedMessage('wa2');
        $this->postJson('/api/internal/messages/receive', [
            'device_id' => $this->device->id, 'sender' => '+6281234567891', 'message' => 'Sudah bayar',
            'quoted_id' => 'wa1', 'message_id' => 'wa3',
        ])->assertOk();
        $this->assertTrue($message->refresh()->reply_quoted);
        $this->assertNotNull($message->replied_at);
        $this->assertNull($newer->refresh()->replied_at);
    }

    public function test_meta_status_failure_and_conversation_reply_are_tracked_separately(): void
    {
        $this->freezeTime();
        Http::fake();
        $this->device->update(['engine' => 'cloud_api', 'meta_phone_number_id' => '111']);
        $sent = $this->trackedMessage('meta1');
        $failed = $this->trackedMessage('meta2');
        $value = [
            'metadata' => ['phone_number_id' => '111'],
            'statuses' => [
                ['id' => 'meta2', 'status' => 'failed', 'errors' => [['title' => 'Nomor tidak aktif']]],
                ['id' => 'meta1', 'status' => 'read'],
            ],
            'messages' => [['from' => '6281234567891', 'id' => 'incoming', 'type' => 'text', 'text' => ['body' => 'Terima kasih']]],
        ];
        $payload = ['entry' => [['changes' => [['field' => 'messages', 'value' => $value]]]]];
        $this->postJson('/api/webhook/meta-whatsapp', $payload)->assertOk();
        $this->assertSame('failed', $failed->refresh()->status);
        $this->assertSame('Nomor tidak aktif', $failed->error_message);
        $this->assertNull($failed->replied_at);
        $this->assertSame('read', $sent->refresh()->status);
        $this->assertNotNull($sent->replied_at);
        $this->assertFalse($sent->reply_quoted);
    }

    public function test_message_log_filters_out_other_workspaces_and_inbound_messages(): void
    {
        $this->get('/message-log')->assertRedirect('/login');
        $this->trackedMessage('mine');
        $this->trackedMessage('in')->update(['direction' => 'inbound']);
        $other = Workspace::create(['uuid' => (string) Str::uuid(), 'name' => 'Other', 'slug' => 'other']);
        $this->trackedMessage('other')->update(['workspace_id' => $other->id, 'device_id' => null]);
        $this->actingAs($this->user)->get('/message-log?state=unread&q=tagihan')
            ->assertOk()->assertInertia(fn ($page) => $page->component('Inbox/Log', false)
            ->where('counts.unread', 1)->where('messages.total', 1)
            ->where('messages.data.0.category', 'unread')->where('messages.data.0.device.name', 'Gateway Utama')
            ->missing('messages.data.0.device.meta_access_token'));
    }

    public function test_delayed_failure_updates_broadcast_counts_only_once(): void
    {
        Http::fake(['*/messages/send' => Http::response(['success' => true, 'status' => 'sent', 'message_id' => 'late'])]);
        $this->actingAs($this->user)->post('/broadcast', $this->broadcastPayload('081234567890'))->assertSessionHasNoErrors();
        $this->withHeader('X-Internal-Secret', config('services.whatsapp_node.secret'));
        $receipt = ['device_id' => $this->device->id, 'message_id' => 'late', 'status' => 'failed'];
        $this->postJson('/api/internal/messages/status', $receipt)->assertOk();
        $this->postJson('/api/internal/messages/status', $receipt)->assertOk();

        $campaign = Campaign::sole();
        $this->assertSame('failed', $campaign->status);
        $this->assertSame(1, $campaign->failed_count);
        $this->assertSame(0, $campaign->sent_count);
    }

    public function test_unquoted_reply_after_a_day_does_not_count_as_a_response(): void
    {
        $this->freezeTime();
        Http::fake();
        $message = $this->trackedMessage('old');
        $this->travel(25)->hours();
        $this->withHeader('X-Internal-Secret', config('services.whatsapp_node.secret'))
            ->postJson('/api/internal/messages/receive', [
                'device_id' => $this->device->id, 'sender' => $message->receiver_number, 'message' => 'Halo',
            ])->assertOk();
        $this->assertNull($message->refresh()->replied_at);
    }

    public function test_inbox_renders_and_can_send_live_chat_message(): void
    {
        $this->actingAs($this->user);

        $initialQuota = $this->subscription->remaining_message_quota;

        // 1. Visit live chat inbox
        $res = $this->get('/inbox');
        $res->assertStatus(200);

        // 2. Send live message to a customer
        $sendRes = $this->post('/inbox/send', [
            'phone' => '+6281999888777',
            'message' => 'Halo Kak, tagihan semester Anda sudah terbit.',
            'device_id' => $this->device->id,
        ]);
        $sendRes->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'receiver_number' => '+6281999888777',
            'direction' => 'outbound',
            'content' => 'Halo Kak, tagihan semester Anda sudah terbit.',
        ]);

        // Assert message quota is decremented by 1
        $this->assertEquals($initialQuota - 1, $this->subscription->fresh()->remaining_message_quota);
    }

    public function test_qris_checkout_creates_pending_payment_until_verified(): void
    {
        $this->actingAs($this->user);

        $initialQuota = $this->subscription->remaining_message_quota;

        // Perform QRIS checkout — must stay pending until verified by webhook or admin
        $checkoutRes = $this->post('/subscriptions/checkout', [
            'plan_id' => $this->plan->id,
            'payment_method' => 'qris',
        ]);
        $checkoutRes->assertRedirect();

        // Assert payment is created as pending (never auto-approved without payment verification)
        $this->assertDatabaseHas('payments', [
            'workspace_id' => $this->workspace->id,
            'plan_id' => $this->plan->id,
            'payment_method' => 'qris',
            'status' => 'pending',
        ]);

        // Assert quota has NOT been topped up yet
        $this->subscription->refresh();
        $this->assertEquals($initialQuota, $this->subscription->remaining_message_quota);

        // Once admin/webhook verifies the payment, quota and audit are applied
        $payment = Payment::where('workspace_id', $this->workspace->id)->latest('id')->firstOrFail();
        app(PaymentService::class)->approvePayment($payment, null, 'Terverifikasi oleh Payment Gateway');

        $this->subscription->refresh();
        $this->assertEquals($initialQuota + 50000, $this->subscription->remaining_message_quota);

        // Assert audit log was recorded
        $this->assertDatabaseHas('subscription_audits', [
            'subscription_id' => $this->subscription->id,
            'action' => 'PAYMENT_APPROVED',
        ]);
    }

    public function test_profile_page_renders_and_updates_successfully(): void
    {
        $this->actingAs($this->user);

        $res = $this->get('/profile');
        $res->assertStatus(200);

        $updateRes = $this->post('/profile', [
            'name' => 'Budi Santoso MBA',
            'email' => 'budi.santoso@enterprise.com',
            'phone' => '+6281234567890',
            'workspace_name' => 'PT Mardira Sukses Mandiri',
        ]);
        $updateRes->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'name' => 'Budi Santoso MBA',
            'email' => 'budi.santoso@enterprise.com',
        ]);

        $this->assertDatabaseHas('workspaces', [
            'id' => $this->workspace->id,
            'name' => 'PT Mardira Sukses Mandiri',
        ]);
    }

    public function test_postman_collection_download(): void
    {
        $this->actingAs($this->user);

        $res = $this->get('/api-access/download-postman');
        $res->assertStatus(200);
        $res->assertHeader('content-disposition', 'attachment; filename=SAPA_Postman_Collection.json');
    }

    public function test_bridging_documentation_download(): void
    {
        $this->actingAs($this->user);

        $res = $this->get('/api-access/download-docs');
        $res->assertStatus(200);
        $res->assertHeader('content-disposition', 'attachment; filename=SAPA_Panduan_Bridging_API.pdf');
    }

    public function test_webhook_test_ping(): void
    {
        Http::fake([
            'https://webhook.site/*' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($this->user);

        // Save webhook URL first
        $this->post('/api-access/webhooks', [
            'url' => 'https://webhook.site/test-uuid',
        ]);

        $res = $this->postJson('/api-access/test-ping');
        $res->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status_code' => 200,
            ]);
    }

    public function test_invoice_printable_view(): void
    {
        $this->actingAs($this->user);

        $payment = Payment::create([
            'workspace_id' => $this->workspace->id,
            'plan_id' => $this->plan->id,
            'invoice_number' => 'INV-TEST9999',
            'amount' => 299000,
            'payment_method' => 'qris',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $res = $this->get("/subscriptions/invoice/{$payment->invoice_number}");
        $res->assertStatus(200);
    }

    private function broadcastPayload(string $numbers): array
    {
        return [
            'name' => 'Pengumuman',
            'device_id' => $this->device->id,
            'message' => 'Halo {{nama}}, nomor {{ nomor }}',
            'target_type' => 'manual',
            'recipients_raw' => $numbers,
            'min_delay' => 8,
            'max_delay' => 8,
            'schedule_option' => 'now',
        ];
    }

    public function test_manual_broadcast_filters_blocked_and_duplicate_numbers_and_respects_delay(): void
    {
        $this->freezeTime();
        Http::fake(['*/messages/send' => Http::response(['success' => true, 'status' => 'delivered'])]);
        Contact::create(['workspace_id' => $this->workspace->id, 'name' => 'Budi', 'phone' => '+6281234567890']);
        Contact::create(['workspace_id' => $this->workspace->id, 'name' => 'Ani', 'phone' => '+81234567891', 'is_blacklisted' => true]);

        $this->actingAs($this->user)->post('/broadcast', $this->broadcastPayload(
            '0812-3456-7890,+6281234567890,081234567891,081234567892'
        ))->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertSame(2, $campaign->total_recipients);
        Http::assertSent(fn ($request) => $request['message'] === 'Halo Budi, nomor +6281234567890');
        $this->travel(7)->seconds();
        app(BroadcastDispatcher::class)->runDue();
        Http::assertSentCount(1);
        $this->travel(1)->second();
        app(BroadcastDispatcher::class)->runDue();
        app(BroadcastDispatcher::class)->runDue();
        Http::assertSentCount(2);
        $this->assertSame('completed', $campaign->refresh()->status);
        $this->assertSame(2, $campaign->sent_count);
        $this->assertSame(49998, $this->subscription->refresh()->remaining_message_quota);
    }

    public function test_invalid_manual_number_rejects_the_entire_list(): void
    {
        Http::fake();
        $this->actingAs($this->user)->post('/broadcast', $this->broadcastPayload('081234567890,abc123'))
            ->assertSessionHasErrors('recipients_raw');
        $this->assertDatabaseCount('campaigns', 0);
        Http::assertNothingSent();
    }

    public function test_scheduled_broadcast_checks_pause_blacklist_and_refunds_failed_delivery(): void
    {
        $this->freezeTime();
        Http::fake(['*/messages/send' => Http::response(['success' => false], 503)]);
        $payload = $this->broadcastPayload('081234567890,081234567891');
        $payload['schedule_option'] = 'scheduled';
        $payload['scheduled_at'] = now()->addMinute()->toDateTimeString();
        $this->actingAs($this->user)->post('/broadcast', $payload)->assertSessionHasNoErrors();
        $campaign = Campaign::sole();
        $dispatcher = app(BroadcastDispatcher::class);
        $dispatcher->runDue();
        $this->post("/broadcast/{$campaign->id}/toggle-pause")->assertRedirect();
        $this->travel(1)->minute();
        $dispatcher->runDue();
        Http::assertNothingSent();
        Contact::create(['workspace_id' => $this->workspace->id, 'name' => 'Budi', 'phone' => '+6281234567890', 'is_blacklisted' => true]);
        $this->post("/broadcast/{$campaign->id}/toggle-pause")->assertRedirect();
        $dispatcher->runDue();
        Http::assertNothingSent();
        $this->travel(8)->seconds();
        $dispatcher->runDue();
        Http::assertSentCount(1);
        $this->assertSame('failed', $campaign->refresh()->status);
        $this->assertSame(2, $campaign->failed_count);
        $this->assertSame(50000, $this->subscription->refresh()->remaining_message_quota);
    }

    public function test_broadcast_stops_charging_when_quota_runs_out_between_messages(): void
    {
        $this->freezeTime();
        Http::fake(['*/messages/send' => Http::response(['success' => true, 'status' => 'sent'])]);
        $this->actingAs($this->user)->post('/broadcast', $this->broadcastPayload('081234567890,081234567891'))
            ->assertSessionHasNoErrors();
        $this->subscription->update(['remaining_message_quota' => 0]);
        $this->travel(8)->seconds();
        app(BroadcastDispatcher::class)->runDue();

        Http::assertSentCount(1);
        $this->assertSame('partially_delivered', Campaign::sole()->status);
        $this->assertSame(0, $this->subscription->refresh()->remaining_message_quota);
    }

    public function test_broadcast_with_direct_pdf_upload(): void
    {
        $this->actingAs($this->user);
        Http::fake([
            '*/messages/send' => Http::response(['success' => true, 'status' => 'delivered', 'message_id' => 'MSG_TEST_PDF'], 200),
        ]);

        $pdf = UploadedFile::fake()->create('jadwal-kuliah.pdf', 500, 'application/pdf');

        $response = $this->from('/broadcast')->post('/broadcast', [
            'name' => 'Broadcast Brosur PDF',
            'device_id' => $this->device->id,
            'message' => 'Halo Kak {{nama}}, berikut dokumen pengumuman.',
            'target_type' => 'manual',
            'recipients_raw' => '+6281234567890',
            'media_file' => $pdf,
            'min_delay' => 8,
            'max_delay' => 18,
            'schedule_option' => 'now',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect('/broadcast');

        $campaign = Campaign::where('name', 'Broadcast Brosur PDF')->first();
        $this->assertNotNull($campaign);
        $this->assertStringContainsString('.pdf', $campaign->media_url);

        $message = Message::where('campaign_id', $campaign->id)->first();
        $this->assertNotNull($message);
        $this->assertEquals('document', $message->message_type);
        $this->assertStringContainsString('.pdf', $message->media_url);
    }

    public function test_broadcast_with_direct_image_upload(): void
    {
        $this->actingAs($this->user);
        Http::fake([
            '*/messages/send' => Http::response(['success' => true, 'status' => 'delivered', 'message_id' => 'MSG_TEST_IMG'], 200),
        ]);

        $image = UploadedFile::fake()->image('promo-banner.jpg', 600, 400);

        $response = $this->from('/broadcast')->post('/broadcast', [
            'name' => 'Broadcast Banner Promo',
            'device_id' => $this->device->id,
            'message' => 'Halo Kak {{nama}}, lihat promo menarik kami!',
            'target_type' => 'manual',
            'recipients_raw' => '+6281234567891',
            'media_file' => $image,
            'min_delay' => 8,
            'max_delay' => 18,
            'schedule_option' => 'now',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect('/broadcast');

        $campaign = Campaign::where('name', 'Broadcast Banner Promo')->first();
        $this->assertNotNull($campaign);
        $this->assertStringContainsString('.jpg', $campaign->media_url);

        $message = Message::where('campaign_id', $campaign->id)->first();
        $this->assertNotNull($message);
        $this->assertEquals('media', $message->message_type);
    }

    public function test_device_rescan_qr_endpoint(): void
    {
        Http::fake([
            '127.0.0.1:3001/*' => Http::response([
                'status' => 'qr_ready',
                'qr' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            ], 200),
        ]);

        $this->actingAs($this->user);

        $response = $this->from('/devices')->post("/devices/{$this->device->id}/rescan");
        $response->assertSessionHasNoErrors();
        $response->assertRedirect('/devices');

        $this->device->refresh();
        $this->assertEquals('qr_ready', $this->device->status);
        $this->assertNotNull($this->device->qr_code);
    }
}
