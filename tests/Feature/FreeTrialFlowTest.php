<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Device;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreeTrialFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $trialPlan;

    protected Plan $proPlan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trialPlan = Plan::where('slug', 'free-trial-7d')->firstOrFail();

        $this->proPlan = Plan::create([
            'name' => 'Pro Bisnis',
            'slug' => 'pro-bisnis',
            'price_monthly' => 179000,
            'price_annually' => 1790000,
            'is_active' => true,
            'limits' => [
                'max_devices' => 3,
                'monthly_message_quota' => 20000,
                'daily_broadcast_limit' => 2500,
                'max_contacts' => 10000,
                'api_rate_limit_per_minute' => 60,
            ],
            'features' => [
                'webhook_access' => true,
                'schedule_broadcast' => true,
                'auto_reply' => true,
                'spintax_enabled' => true,
            ],
        ]);
    }

    public function test_migration_ensures_free_trial_7d_plan_exists(): void
    {
        $this->assertTrue($this->trialPlan->isTrialPromo());
        $this->assertSame(7, $this->trialPlan->trialDays());
        $this->assertSame(500, (int) $this->trialPlan->limits['monthly_message_quota']);
    }

    public function test_new_trial_registration_has_strict_7_days_zero_grace_and_prevents_phone_reuse(): void
    {
        $res = $this->post('/register', [
            'name' => 'Trial User Satu',
            'workspace_name' => 'Bisnis Trial Satu',
            'email' => 'trialsatu@gmail.com',
            'phone' => '081277778888',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'plan_id' => $this->trialPlan->id,
        ]);

        $res->assertRedirect('/dashboard');
        $user = User::where('email', 'trialsatu@gmail.com')->firstOrFail();
        $sub = $user->workspace->subscription;

        $this->assertSame('trial', $sub->status);
        $this->assertSame(0, $sub->grace_period_days);
        $this->assertSame(7, $sub->daysRemaining());
        $this->assertSame(500, $sub->remaining_message_quota);
        $this->assertSame(1, $sub->effectiveMaxDevices());
        $this->assertSame(100, $sub->effectiveDailyBroadcastLimit());
        $this->assertSame(250, $sub->effectiveMaxContacts());

        // Logout and attempt duplicate registration with the same WhatsApp number in +62 format
        $this->post('/logout');

        $dupRes = $this->post('/register', [
            'name' => 'Trial User Dua',
            'workspace_name' => 'Bisnis Trial Dua',
            'email' => 'trialdua@gmail.com',
            'phone' => '+6281277778888',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'plan_id' => $this->trialPlan->id,
        ]);

        $dupRes->assertSessionHasErrors('phone');
        $this->assertDatabaseMissing('users', ['email' => 'trialdua@gmail.com']);
    }

    public function test_expired_trial_is_immediately_blocked_across_inbox_broadcast_and_devices(): void
    {
        $this->post('/register', [
            'name' => 'Expired Trial Owner',
            'workspace_name' => 'Toko Expired',
            'email' => 'expiredtrial@gmail.com',
            'phone' => '081299990001',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'plan_id' => $this->trialPlan->id,
        ]);

        $user = User::where('email', 'expiredtrial@gmail.com')->firstOrFail();
        $workspace = $user->workspace;
        $sub = $workspace->subscription;

        $device = Device::create([
            'workspace_id' => $workspace->id,
            'name' => 'Device Trial',
            'engine' => 'baileys',
            'status' => 'connected',
            'phone_number' => '+6281299990001',
        ]);

        // Expire trial by 1 minute (before cron has run)
        $sub->update(['ends_at' => now()->subMinute()]);

        $service = app(SubscriptionService::class);
        $this->assertFalse($service->canSend($workspace->id));
        $this->assertFalse($service->canUseWorkspace($workspace->id));
        $this->assertStringContainsString('7 hari', (string) $service->getSendRestrictionReason($workspace->id));

        // Inbox send blocked
        $this->actingAs($user)
            ->postJson('/inbox/send', [
                'phone' => '081200001111',
                'message' => 'Test setelah trial habis',
                'device_id' => $device->id,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // Broadcast creation blocked
        $this->actingAs($user)
            ->post('/broadcast', [
                'name' => 'Promo Expired',
                'device_id' => $device->id,
                'message' => 'Halo',
                'target_type' => 'manual',
                'recipients_raw' => '081200001111',
                'min_delay' => 5,
                'max_delay' => 10,
                'schedule_option' => 'now',
            ])
            ->assertSessionHasErrors('recipients_raw');

        // Adding new device blocked
        $this->actingAs($user)
            ->postJson('/devices', [
                'name' => 'Device Kedua',
            ])
            ->assertStatus(402);

        // Cron command transitions expired trial directly to suspended (not grace_period)
        $this->artisan('subscriptions:check-expired')->assertExitCode(0);
        $this->assertSame('suspended', $sub->fresh()->status);
    }

    public function test_upgrading_from_free_trial_to_paid_plan_updates_plan_quota_and_limits_idempotently(): void
    {
        $this->post('/register', [
            'name' => 'Upgrade User',
            'workspace_name' => 'Toko Upgrade',
            'email' => 'upgradeuser@gmail.com',
            'phone' => '081299990002',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'plan_id' => $this->trialPlan->id,
        ]);

        $user = User::where('email', 'upgradeuser@gmail.com')->firstOrFail();
        $workspace = $user->workspace;
        $sub = $workspace->subscription;

        // Checkout paid plan
        $this->actingAs($user)
            ->post('/subscriptions/checkout', [
                'plan_id' => $this->proPlan->id,
                'payment_method' => 'qris',
                'billing_cycle' => 'monthly',
            ])
            ->assertRedirect();

        $payment = Payment::where('workspace_id', $workspace->id)->latest('id')->firstOrFail();
        $paymentService = app(PaymentService::class);
        $paymentService->approvePayment($payment, null, 'Terverifikasi');

        $sub->refresh();
        $this->assertSame($this->proPlan->id, $sub->plan_id);
        $this->assertSame('active', $sub->status);
        $this->assertSame(3, $sub->grace_period_days);
        $this->assertSame(20000, $sub->monthly_message_quota);
        $this->assertSame(20500, $sub->remaining_message_quota);
        $this->assertSame(3, $sub->effectiveMaxDevices());

        // Duplicate approval must be idempotent (no double quota / double duration)
        $paymentService->approvePayment($payment->fresh(), null, 'Duplicate call');
        $this->assertSame(20500, $sub->fresh()->remaining_message_quota);
    }

    public function test_admin_plan_edit_preserves_trial_metadata_and_blocks_deleting_plan_in_trial_use(): void
    {
        $this->post('/register', [
            'name' => 'Active Trial User',
            'workspace_name' => 'Toko Aktif Trial',
            'email' => 'activetrial@gmail.com',
            'phone' => '081299990003',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'plan_id' => $this->trialPlan->id,
        ]);

        $admin = Admin::create([
            'name' => 'Root Admin',
            'email' => 'rootadmin@sapa.test',
            'password' => bcrypt('secret123'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->put("/admin/plans/{$this->trialPlan->id}", [
                'name' => 'Free Trial 7 Hari',
                'slug' => 'free-trial-7d',
                'price_monthly' => 0,
                'price_annually' => 0,
                'max_devices' => 1,
                'monthly_message_quota' => 500,
                'daily_broadcast_limit' => 100,
                'api_rate_limit_per_minute' => 20,
                'auto_reply' => true,
                'is_active' => true,
            ])
            ->assertRedirect();

        $freshPlan = $this->trialPlan->fresh();
        $this->assertSame(7, (int) $freshPlan->limits['trial_days']);
        $this->assertSame(250, (int) $freshPlan->limits['max_contacts']);
        $this->assertTrue((bool) $freshPlan->features['is_trial_promo']);

        // Cannot delete plan while trial users are on it
        $this->actingAs($admin, 'admin')
            ->delete("/admin/plans/{$this->trialPlan->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('plans', ['id' => $this->trialPlan->id]);
    }
}
