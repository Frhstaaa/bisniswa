<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPlanAndStaffRbacTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $superAdmin;

    protected Admin $adminStaff;

    protected Admin $marketingStaff;

    protected Admin $supportStaff;

    protected User $regularClient;

    protected Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'PT Mardira Test',
            'slug' => 'pt-mardira-test',
            'phone' => '+6281234567890',
            'is_active' => true,
        ]);

        $this->superAdmin = Admin::create([
            'name' => 'Super Administrator',
            'email' => 'superadmin@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);

        $this->adminStaff = Admin::create([
            'name' => 'Admin Operasional',
            'email' => 'admin@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->marketingStaff = Admin::create([
            'name' => 'Marketing Officer',
            'email' => 'marketing@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => 'marketing',
            'is_active' => true,
        ]);

        $this->supportStaff = Admin::create([
            'name' => 'Support Agent',
            'email' => 'support@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => 'support',
            'is_active' => true,
        ]);

        $this->regularClient = User::create([
            'name' => 'Client User',
            'email' => 'client@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => 'client',
            'is_active' => true,
            'workspace_id' => $this->workspace->id,
        ]);
    }

    // ==========================================
    // 1. Plan Management Tests
    // ==========================================

    public function test_superadmin_and_marketing_can_view_plans_list(): void
    {
        $this->actingAs($this->superAdmin, 'admin')->get('/admin/plans')->assertStatus(200);
        $this->actingAs($this->adminStaff, 'admin')->get('/admin/plans')->assertStatus(200);
        $this->actingAs($this->marketingStaff, 'admin')->get('/admin/plans')->assertStatus(200);
    }

    public function test_support_is_forbidden_from_plans(): void
    {
        $this->actingAs($this->supportStaff, 'admin')->get('/admin/plans')->assertStatus(403);
    }

    public function test_regular_client_is_forbidden_from_plans_and_redirected_to_admin_login(): void
    {
        $this->actingAs($this->regularClient)->get('/admin/plans')->assertRedirect('/admin/login');
    }

    public function test_superadmin_can_create_new_plan_and_cache_is_cleared(): void
    {
        Cache::put('public_plans', ['dummy_plan'], 3600);

        $payload = [
            'name' => 'Startup Booster',
            'slug' => 'startup-booster',
            'price_monthly' => 129000,
            'price_annually' => 1290000,
            'max_devices' => 2,
            'monthly_message_quota' => 10000,
            'daily_broadcast_limit' => 2000,
            'api_rate_limit_per_minute' => 45,
            'spintax_enabled' => true,
            'auto_reply' => true,
            'webhook_access' => true,
            'schedule_broadcast' => true,
            'multi_agent' => false,
            'ai_bot' => false,
            'is_active' => true,
        ];

        $response = $this->actingAs($this->superAdmin, 'admin')->post('/admin/plans', $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('plans', [
            'slug' => 'startup-booster',
            'price_monthly' => 129000,
        ]);

        $this->assertNull(Cache::get('public_plans'));
    }

    public function test_superadmin_can_update_existing_plan(): void
    {
        $plan = Plan::create([
            'name' => 'Old Plan Name',
            'slug' => 'old-plan',
            'price_monthly' => 80000,
            'price_annually' => 800000,
            'limits' => ['max_devices' => 1, 'monthly_message_quota' => 2000, 'daily_broadcast_limit' => 500, 'api_rate_limit_per_minute' => 20],
            'features' => ['spintax_enabled' => false],
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin')->put("/admin/plans/{$plan->id}", [
            'name' => 'New Plan Name',
            'slug' => 'new-plan',
            'price_monthly' => 95000,
            'price_annually' => 950000,
            'max_devices' => 2,
            'monthly_message_quota' => 4000,
            'daily_broadcast_limit' => 1000,
            'api_rate_limit_per_minute' => 30,
            'spintax_enabled' => true,
            'is_active' => true,
        ]);

        $response->assertRedirect();
        $this->assertEquals('New Plan Name', $plan->fresh()->name);
        $this->assertEquals(95000, (int) $plan->fresh()->price_monthly);
    }

    public function test_superadmin_can_toggle_plan_status(): void
    {
        $plan = Plan::create([
            'name' => 'Toggle Test Plan',
            'slug' => 'toggle-test',
            'price_monthly' => 50000,
            'price_annually' => 500000,
            'limits' => ['max_devices' => 1, 'monthly_message_quota' => 1000, 'daily_broadcast_limit' => 500, 'api_rate_limit_per_minute' => 10],
            'features' => [],
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin')->post("/admin/plans/{$plan->id}/toggle-status");
        $response->assertRedirect();
        $this->assertFalse($plan->fresh()->is_active);

        $response2 = $this->actingAs($this->superAdmin, 'admin')->post("/admin/plans/{$plan->id}/toggle-status");
        $response2->assertRedirect();
        $this->assertTrue($plan->fresh()->is_active);
    }

    public function test_plan_with_active_subscriptions_cannot_be_deleted(): void
    {
        $plan = Plan::create([
            'name' => 'In-Use Plan',
            'slug' => 'in-use-plan',
            'price_monthly' => 150000,
            'price_annually' => 1500000,
            'limits' => ['max_devices' => 3, 'monthly_message_quota' => 15000, 'daily_broadcast_limit' => 2000, 'api_rate_limit_per_minute' => 50],
            'features' => [],
            'is_active' => true,
        ]);

        Subscription::create([
            'workspace_id' => $this->workspace->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
            'monthly_message_quota' => 15000,
            'remaining_message_quota' => 15000,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin')->delete("/admin/plans/{$plan->id}");

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_unused_plan_can_be_deleted(): void
    {
        $plan = Plan::create([
            'name' => 'Unused Plan',
            'slug' => 'unused-plan',
            'price_monthly' => 50000,
            'price_annually' => 500000,
            'limits' => ['max_devices' => 1, 'monthly_message_quota' => 1000, 'daily_broadcast_limit' => 500, 'api_rate_limit_per_minute' => 10],
            'features' => [],
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin')->delete("/admin/plans/{$plan->id}");

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    // ==========================================
    // 2. Staff Management & RBAC Tests
    // ==========================================

    public function test_superadmin_and_admin_can_access_staff_management_while_subordinates_cannot(): void
    {
        $this->actingAs($this->superAdmin, 'admin')->get('/admin/staff')->assertStatus(200);
        $this->actingAs($this->adminStaff, 'admin')->get('/admin/staff')->assertStatus(200);

        // Marketing and support cannot access staff management
        $this->actingAs($this->marketingStaff, 'admin')->get('/admin/staff')->assertStatus(403);
        $this->actingAs($this->supportStaff, 'admin')->get('/admin/staff')->assertStatus(403);
    }

    public function test_regular_client_is_redirected_to_admin_login_from_staff_management(): void
    {
        $this->actingAs($this->regularClient)->get('/admin/staff')->assertRedirect('/admin/login');
    }

    public function test_subordinate_admin_cannot_see_superadmin_in_rbac_list(): void
    {
        $response = $this->actingAs($this->adminStaff, 'admin')->get('/admin/staff');
        $response->assertStatus(200);

        $staffList = $response->viewData('page')['props']['staff'];
        $staffIds = collect($staffList)->pluck('id')->toArray();

        // The superadmin id MUST NOT be in the returned staff list
        $this->assertNotContains($this->superAdmin->id, $staffIds);

        // Metrics superadmin_count must be 0 for subordinate admin
        $metrics = $response->viewData('page')['props']['metrics'];
        $this->assertEquals(0, $metrics['superadmin_count']);

        // isSuperAdmin prop must be false
        $this->assertFalse($response->viewData('page')['props']['isSuperAdmin']);
    }

    public function test_subordinate_admin_cannot_update_or_delete_superadmin(): void
    {
        // If an admin tries to update superadmin by ID, gets 404
        $updateResp = $this->actingAs($this->adminStaff, 'admin')->put("/admin/staff/{$this->superAdmin->id}", [
            'name' => 'Hacked Superadmin',
            'email' => 'hacked@example.com',
            'role' => 'marketing',
        ]);
        $updateResp->assertStatus(404);

        // If an admin tries to delete superadmin by ID, gets 404
        $deleteResp = $this->actingAs($this->adminStaff, 'admin')->delete("/admin/staff/{$this->superAdmin->id}");
        $deleteResp->assertStatus(404);

        // If an admin tries to toggle status of superadmin, gets 404
        $toggleResp = $this->actingAs($this->adminStaff, 'admin')->post("/admin/staff/{$this->superAdmin->id}/toggle-status");
        $toggleResp->assertStatus(404);
    }

    public function test_superadmin_can_change_own_email_and_password(): void
    {
        $payload = [
            'name' => 'Super Administrator Baru',
            'email' => 'superadmin_baru@kirimwa.pro',
            'phone' => '+628999888777',
            'password' => 'supersecret12345',
            'password_confirmation' => 'supersecret12345',
        ];

        $response = $this->actingAs($this->superAdmin, 'admin')->put("/admin/staff/{$this->superAdmin->id}", $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertEquals('superadmin_baru@kirimwa.pro', $this->superAdmin->fresh()->email);
        $this->assertEquals('Super Administrator Baru', $this->superAdmin->fresh()->name);
        $this->assertTrue(Hash::check('supersecret12345', $this->superAdmin->fresh()->password));
        $this->assertEquals('superadmin', $this->superAdmin->fresh()->role);
    }

    public function test_superadmin_can_create_staff_with_allowed_roles(): void
    {
        $payload = [
            'name' => 'Staff Marketing Baru',
            'email' => 'newmarketing@kirimwa.pro',
            'phone' => '+628111222333',
            'role' => 'marketing',
            'password' => 'secret12345',
            'password_confirmation' => 'secret12345',
        ];

        $response = $this->actingAs($this->superAdmin, 'admin')->post('/admin/staff', $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('admins', [
            'email' => 'newmarketing@kirimwa.pro',
            'role' => 'marketing',
            'is_active' => true,
        ]);
    }

    public function test_superadmin_role_cannot_be_created_via_rbac_form(): void
    {
        $payload = [
            'name' => 'Fake Super Admin',
            'email' => 'fake_superadmin@kirimwa.pro',
            'role' => 'superadmin',
            'password' => 'secret12345',
            'password_confirmation' => 'secret12345',
        ];

        $response = $this->actingAs($this->superAdmin, 'admin')->post('/admin/staff', $payload);

        $response->assertSessionHasErrors(['role']);
        $this->assertDatabaseMissing('admins', ['email' => 'fake_superadmin@kirimwa.pro']);
    }

    public function test_superadmin_cannot_be_deleted(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin')->delete("/admin/staff/{$this->superAdmin->id}");

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('admins', ['id' => $this->superAdmin->id]);
    }

    public function test_superadmin_cannot_be_deactivated(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin')->post("/admin/staff/{$this->superAdmin->id}/toggle-status");

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertTrue($this->superAdmin->fresh()->is_active);
    }

    public function test_superadmin_can_toggle_and_delete_other_staff(): void
    {
        $staff = Admin::create([
            'name' => 'Staff To Delete',
            'email' => 'delete_me@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => 'support',
            'is_active' => true,
        ]);

        // Toggle status
        $toggleResp = $this->actingAs($this->superAdmin, 'admin')->post("/admin/staff/{$staff->id}/toggle-status");
        $toggleResp->assertRedirect();
        $this->assertFalse($staff->fresh()->is_active);

        // Delete
        $deleteResp = $this->actingAs($this->superAdmin, 'admin')->delete("/admin/staff/{$staff->id}");
        $deleteResp->assertRedirect();
        $deleteResp->assertSessionHas('success');
        $this->assertDatabaseMissing('admins', ['id' => $staff->id]);
    }

    public function test_marketing_cannot_access_gateways_or_settings(): void
    {
        $this->actingAs($this->marketingStaff, 'admin')->get('/admin/gateways')->assertStatus(403);
        $this->actingAs($this->marketingStaff, 'admin')->get('/admin/settings')->assertStatus(403);
    }

    public function test_support_can_access_gateways_but_not_payments(): void
    {
        $this->actingAs($this->supportStaff, 'admin')->get('/admin/gateways')->assertStatus(200);
        $this->actingAs($this->supportStaff, 'admin')->get('/admin/payments')->assertStatus(403);
    }

    public function test_superadmin_can_setup_annual_pricing_and_client_can_checkout_annually(): void
    {
        // 1. Superadmin sets up a plan with monthly and annual price
        $planData = [
            'name' => 'Paket Edukasi Tahunan',
            'slug' => 'edukasi-tahunan',
            'price_monthly' => 100000,
            'price_annually' => 1000000,
            'max_devices' => 2,
            'monthly_message_quota' => 6000,
            'daily_broadcast_limit' => 2000,
            'api_rate_limit_per_minute' => 60,
            'spintax_enabled' => true,
            'auto_reply' => true,
            'webhook_access' => true,
            'schedule_broadcast' => true,
            'multi_agent' => false,
            'ai_bot' => false,
            'is_active' => true,
        ];

        $response = $this->actingAs($this->superAdmin, 'admin')->post('/admin/plans', $planData);
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $plan = Plan::where('slug', 'edukasi-tahunan')->first();
        $this->assertNotNull($plan);
        $this->assertEquals(100000, (int) $plan->price_monthly);
        $this->assertEquals(1000000, (int) $plan->price_annually);

        // 2. Client initiates checkout with annually billing cycle
        $checkoutResponse = $this->actingAs($this->regularClient)->post('/subscriptions/checkout', [
            'plan_id' => $plan->id,
            'payment_method' => 'qris',
            'billing_cycle' => 'annually',
        ]);

        $checkoutResponse->assertRedirect();
        $checkoutResponse->assertSessionHas('success');

        // Verify payment record
        $payment = Payment::where('workspace_id', $this->regularClient->workspace_id)
            ->latest('id')
            ->first();

        $this->assertNotNull($payment);
        $this->assertEquals(1000000, (int) $payment->amount);
        $this->assertEquals('annually', $payment->billing_cycle);
        $this->assertEquals('pending', $payment->status);

        // Approve payment via PaymentService (simulating verified gateway / admin approval)
        app(PaymentService::class)->approvePayment($payment, $this->superAdmin->id, 'Verifikasi pembayaran tahunan');

        $this->assertEquals('paid', $payment->fresh()->status);

        // Verify subscription duration extended by ~365 days and 12x quota added
        $sub = Subscription::where('workspace_id', $this->workspace->id)->first();
        $this->assertNotNull($sub);
        $this->assertTrue($sub->ends_at->isFuture());
        $this->assertEquals(72000, $sub->remaining_message_quota);
    }

    // ==========================================
    // 3. Dynamic RBAC Roles & Per-Page Permissions Tests
    // ==========================================

    public function test_superadmin_can_create_new_dynamic_role_with_specific_permissions(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin')->post('/admin/roles', [
            'name' => 'Staff Keuangan & Pajak',
            'slug' => 'finance_tax',
            'description' => 'Akses kelola transaksi dan tagihan pembayaran',
            'badge_color' => 'indigo',
            'permissions' => ['manage_payments', 'manage_plans'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('admin_roles', [
            'slug' => 'finance_tax',
            'name' => 'Staff Keuangan & Pajak',
            'badge_color' => 'indigo',
        ]);
    }

    public function test_staff_with_new_dynamic_role_has_exact_granted_permissions(): void
    {
        $role = AdminRole::create([
            'name' => 'Auditor Pembayaran',
            'slug' => 'auditor_payments',
            'description' => 'Hanya verifikasi pembayaran',
            'badge_color' => 'blue',
            'permissions' => ['manage_payments'],
            'is_system' => false,
        ]);

        $auditorStaff = Admin::create([
            'name' => 'Auditor Staff',
            'email' => 'auditor@kirimwa.pro',
            'password' => bcrypt('password'),
            'role' => $role->slug,
            'is_active' => true,
        ]);

        // Granted page: payments
        $this->actingAs($auditorStaff, 'admin')->get('/admin/payments')->assertStatus(200);

        // Disallowed page: gateways, staff, plans
        $this->actingAs($auditorStaff, 'admin')->get('/admin/gateways')->assertStatus(403);
        $this->actingAs($auditorStaff, 'admin')->get('/admin/staff')->assertStatus(403);
        $this->actingAs($auditorStaff, 'admin')->get('/admin/plans')->assertStatus(403);
    }

    public function test_superadmin_can_edit_permissions_of_existing_role_and_staff_access_updates_immediately(): void
    {
        // Initially, marketing cannot access gateways
        $this->actingAs($this->marketingStaff, 'admin')->get('/admin/gateways')->assertStatus(403);

        $marketingRole = AdminRole::where('slug', 'marketing')->first();
        $this->assertNotNull($marketingRole);

        // Superadmin edits marketing role to include manage_gateways
        $response = $this->actingAs($this->superAdmin, 'admin')->put("/admin/roles/{$marketingRole->id}", [
            'name' => 'Marketing & Gateway Monitor',
            'description' => 'Diperluas dengan akses monitoring gateway',
            'badge_color' => 'cyan',
            'permissions' => ['manage_plans', 'manage_payments', 'manage_gateways'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Immediately, marketing staff can now access gateways!
        $this->actingAs($this->marketingStaff, 'admin')->get('/admin/gateways')->assertStatus(200);
    }

    public function test_superadmin_can_delete_unused_custom_role(): void
    {
        $role = AdminRole::create([
            'name' => 'Temporary Role',
            'slug' => 'temp_role',
            'badge_color' => 'slate',
            'permissions' => ['manage_clients'],
            'is_system' => false,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin')->delete("/admin/roles/{$role->id}");
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('admin_roles', ['id' => $role->id]);
    }

    public function test_superadmin_cannot_delete_role_still_in_use_by_staff(): void
    {
        $supportRole = AdminRole::where('slug', 'support')->first();
        $this->assertNotNull($supportRole);

        // Support staff currently exists with role 'support'
        $response = $this->actingAs($this->superAdmin, 'admin')->delete("/admin/roles/{$supportRole->id}");
        $response->assertRedirect();
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('admin_roles', ['id' => $supportRole->id]);
    }

    public function test_subordinate_staff_cannot_create_or_modify_roles(): void
    {
        $createResponse = $this->actingAs($this->adminStaff, 'admin')->post('/admin/roles', [
            'name' => 'Hacker Role',
            'slug' => 'hacker',
            'permissions' => ['manage_settings'],
        ]);
        $createResponse->assertStatus(403);

        $supportRole = AdminRole::where('slug', 'support')->first();
        $updateResponse = $this->actingAs($this->supportStaff, 'admin')->put("/admin/roles/{$supportRole->id}", [
            'name' => 'Elevated Support',
            'permissions' => ['manage_settings'],
        ]);
        $updateResponse->assertStatus(403);
    }
}
