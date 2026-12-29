<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Services\Security\QrCodeSvgService;
use App\Services\Security\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        AdminRole::firstOrCreate(['slug' => 'superadmin'], [
            'name' => 'Super Administrator',
            'permissions' => ['*'],
            'is_system' => true,
        ]);

        $this->admin = Admin::create([
            'name' => 'Super Admin Uji',
            'email' => 'superadmin.2fa@sapa.id',
            'password' => Hash::make('secret123'),
            'role' => 'superadmin',
            'is_active' => true,
        ]);
    }

    public function test_totp_service_matches_rfc6238_test_vectors(): void
    {
        $service = app(TotpService::class);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', $service->generateCode($secret, 59));
        $this->assertSame('081804', $service->generateCode($secret, 1111111109));
        $this->assertTrue($service->verifyCode($secret, '287082', 1, 59));
        $this->assertTrue($service->verifyCode($secret, '287082', 1, 89));
        $this->assertFalse($service->verifyCode($secret, '000000', 1, 59));
        $this->assertFalse($service->verifyCode($secret, '12345', 1, 59));
    }

    public function test_qr_code_svg_renders_locally_without_external_urls(): void
    {
        $qrService = app(QrCodeSvgService::class);
        $uri = 'otpauth://totp/SAPA:admin%40sapa.id?secret=JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP&issuer=SAPA&algorithm=SHA1&digits=6&period=30';
        $svg = $qrService->renderSvg($uri);

        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringNotContainsString('https://', $svg);
        $this->assertStringNotContainsString('http://', str_replace('xmlns="http://www.w3.org/2000/svg"', '', $svg));
    }

    public function test_admin_can_setup_and_confirm_two_factor_authentication(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/setup')
            ->assertRedirect();

        $this->admin->refresh();
        $this->assertNotNull($this->admin->two_factor_secret);
        $this->assertFalse($this->admin->hasTwoFactorEnabled());

        // Secrets must stay hidden from model serialization
        $serialized = $this->admin->toArray();
        $this->assertArrayNotHasKey('two_factor_secret', $serialized);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $serialized);

        // Wrong code must fail confirmation
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertFalse($this->admin->fresh()->hasTwoFactorEnabled());

        // Valid TOTP code confirms and returns 8 recovery codes
        $secret = Crypt::decryptString($this->admin->two_factor_secret);
        $validCode = app(TotpService::class)->generateCode($secret);

        $response = $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/confirm', ['code' => $validCode]);

        $response->assertRedirect();
        $response->assertSessionHas('new_recovery_codes');
        $recoveryCodes = session('new_recovery_codes');
        $this->assertCount(8, $recoveryCodes);
        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());

        // Page renders cleanly with enabled status
        $this->actingAs($this->admin, 'admin')
            ->get('/admin/security')
            ->assertOk();
    }

    public function test_admin_login_requires_totp_challenge_when_enabled(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret(32);
        $plainRecovery = $totp->generateRecoveryCodes(8);

        $this->admin->update([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($totp->hashRecoveryCodes($plainRecovery))),
            'two_factor_confirmed_at' => now(),
        ]);

        // Password login should redirect to challenge without authenticating admin guard
        $this->post('/admin/login', [
            'email' => $this->admin->email,
            'password' => 'secret123',
        ])->assertRedirect(route('admin.two-factor.challenge'));

        $this->assertGuest('admin');

        // Challenge page renders
        $this->get('/admin/two-factor-challenge')->assertOk();

        // Wrong TOTP code rejected
        $this->post('/admin/two-factor-challenge', ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest('admin');

        // Valid TOTP code completes login
        $validCode = $totp->generateCode($secret);
        $this->post('/admin/two-factor-challenge', ['code' => $validCode])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->admin, 'admin');
    }

    public function test_admin_can_login_with_single_use_recovery_code_only_once(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret(32);
        $plainRecovery = $totp->generateRecoveryCodes(2);

        $this->admin->update([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($totp->hashRecoveryCodes($plainRecovery))),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/admin/login', [
            'email' => $this->admin->email,
            'password' => 'secret123',
        ])->assertRedirect(route('admin.two-factor.challenge'));

        $this->post('/admin/two-factor-challenge', [
            'recovery_code' => $plainRecovery[0],
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->admin, 'admin');

        // Log out and ensure the same recovery code cannot be reused
        $this->post('/admin/logout');
        $this->assertGuest('admin');

        $this->post('/admin/login', [
            'email' => $this->admin->email,
            'password' => 'secret123',
        ])->assertRedirect(route('admin.two-factor.challenge'));

        $this->post('/admin/two-factor-challenge', [
            'recovery_code' => $plainRecovery[0],
        ])->assertSessionHasErrors('recovery_code');

        $this->assertGuest('admin');
    }

    public function test_regenerate_and_disable_require_current_password(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret(32);

        $this->admin->update([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($totp->hashRecoveryCodes($totp->generateRecoveryCodes(8)))),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/recovery-codes', ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/recovery-codes', ['password' => 'secret123'])
            ->assertSessionHas('new_recovery_codes');

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/disable', ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/security/2fa/disable', ['password' => 'secret123'])
            ->assertRedirect();

        $this->assertFalse($this->admin->fresh()->hasTwoFactorEnabled());
    }
}
