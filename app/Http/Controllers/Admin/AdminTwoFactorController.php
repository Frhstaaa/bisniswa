<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Security\QrCodeSvgService;
use App\Services\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class AdminTwoFactorController extends Controller
{
    public function __construct(
        protected TotpService $totpService,
        protected QrCodeSvgService $qrCodeService,
    ) {}

    /**
     * Show the 2FA verification challenge screen during admin login.
     */
    public function showChallenge(Request $request): Response|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        if (! $this->resolvePendingAdmin($request)) {
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Sesi verifikasi 2FA telah berakhir. Silakan login kembali.']);
        }

        return Inertia::render('Admin/Auth/TwoFactorChallenge');
    }

    /**
     * Verify a 6-digit TOTP code or single-use recovery code to complete admin login.
     */
    public function verifyChallenge(Request $request): RedirectResponse
    {
        $admin = $this->resolvePendingAdmin($request);
        if (! $admin) {
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Sesi verifikasi 2FA telah berakhir. Silakan login kembali.']);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $code = trim((string) ($validated['code'] ?? ''));
        $recoveryCode = trim((string) ($validated['recovery_code'] ?? ''));

        if ($code === '' && $recoveryCode === '') {
            return back()->withErrors([
                'code' => 'Masukkan kode 6 digit Authenticator atau kode pemulihan.',
            ]);
        }

        $verified = false;

        if ($recoveryCode !== '') {
            $hashedCodes = $this->decryptRecoveryCodes($admin);
            $remaining = $this->totpService->consumeRecoveryCode($hashedCodes, $recoveryCode);
            if ($remaining !== null) {
                $admin->update([
                    'two_factor_recovery_codes' => Crypt::encryptString(json_encode($remaining)),
                ]);
                $verified = true;
            }
        } else {
            $secret = $this->decryptSecret($admin);
            if ($secret !== null && $this->totpService->verifyCode($secret, $code, 1)) {
                $verified = true;
            }
        }

        if (! $verified) {
            $field = $recoveryCode !== '' ? 'recovery_code' : 'code';

            return back()->withErrors([
                $field => $recoveryCode !== ''
                    ? 'Kode pemulihan tidak valid atau sudah pernah digunakan.'
                    : 'Kode Authenticator 6 digit tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $remember = (bool) $request->session()->get('admin_2fa_pending_remember', false);
        $request->session()->forget([
            'admin_2fa_pending_id',
            'admin_2fa_pending_remember',
            'admin_2fa_pending_expires_at',
        ]);

        Auth::guard('admin')->login($admin, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'))
            ->with('success', "Verifikasi 2FA berhasil. Selamat datang, {$admin->name}!");
    }

    /**
     * Display the authenticated admin's 2FA management page.
     */
    public function index(Request $request): Response
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');
        $enabled = $admin->hasTwoFactorEnabled();
        $setupData = null;

        if (! $enabled && ! empty($admin->two_factor_secret)) {
            $secret = $this->decryptSecret($admin);
            if ($secret !== null) {
                $issuer = config('app.name', 'SAPA');
                $uri = $this->totpService->getProvisioningUri($issuer, $admin->email, $secret);
                $setupData = [
                    'secret' => $secret,
                    'otpauth_uri' => $uri,
                    'qr_svg' => $this->qrCodeService->renderSvg($uri, 5, 3),
                ];
            }
        }

        return Inertia::render('Admin/Security/TwoFactor', [
            'twoFactor' => [
                'enabled' => $enabled,
                'confirmed_at' => $admin->two_factor_confirmed_at?->toIso8601String(),
                'recovery_codes_count' => $enabled ? count($this->decryptRecoveryCodes($admin)) : 0,
            ],
            'setup' => $setupData,
            'newRecoveryCodes' => fn () => $request->session()->get('new_recovery_codes'),
        ]);
    }

    /**
     * Generate a new pending TOTP secret for Google Authenticator enrollment.
     */
    public function setup(Request $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        if ($admin->hasTwoFactorEnabled()) {
            return back()->with('error', '2FA sudah aktif. Nonaktifkan terlebih dahulu jika ingin mengatur ulang.');
        }

        $secret = $this->totpService->generateSecret(32);
        $admin->update([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);

        return back()->with('success', 'Kode rahasia 2FA baru telah dibuat. Pindai kode QR dan konfirmasi dengan 6 digit kode.');
    }

    /**
     * Confirm 2FA enrollment by verifying a 6-digit TOTP code and issuing recovery codes.
     */
    public function confirm(Request $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\s*\d{6}\s*$/'],
        ], [
            'code.required' => 'Kode 6 digit Authenticator wajib diisi.',
            'code.regex' => 'Kode Authenticator harus berupa 6 digit angka.',
        ]);

        $secret = $this->decryptSecret($admin);
        if ($secret === null) {
            return back()->withErrors([
                'code' => 'Belum ada konfigurasi 2FA yang dimulai. Klik tombol Aktifkan 2FA terlebih dahulu.',
            ]);
        }

        if (! $this->totpService->verifyCode($secret, $validated['code'], 1)) {
            return back()->withErrors([
                'code' => 'Kode 6 digit tidak cocok. Pastikan waktu di perangkat Anda sinkron dan coba lagi.',
            ]);
        }

        $plainCodes = $this->totpService->generateRecoveryCodes(8);
        $hashedCodes = $this->totpService->hashRecoveryCodes($plainCodes);

        $admin->update([
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($hashedCodes)),
            'two_factor_confirmed_at' => now(),
        ]);

        return back()
            ->with('success', 'Two-Factor Authentication (2FA) berhasil diaktifkan! Simpan kode pemulihan Anda di tempat aman.')
            ->with('new_recovery_codes', $plainCodes);
    }

    /**
     * Regenerate single-use recovery codes after verifying the admin's password.
     */
    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        if (! $admin->hasTwoFactorEnabled()) {
            return back()->with('error', 'Aktifkan 2FA terlebih dahulu sebelum membuat kode pemulihan.');
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Kata sandi saat ini wajib diisi.',
        ]);

        if (! Hash::check($validated['password'], $admin->password)) {
            return back()->withErrors([
                'password' => 'Kata sandi saat ini tidak sesuai.',
            ]);
        }

        $plainCodes = $this->totpService->generateRecoveryCodes(8);
        $hashedCodes = $this->totpService->hashRecoveryCodes($plainCodes);

        $admin->update([
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($hashedCodes)),
        ]);

        return back()
            ->with('success', 'Kode pemulihan baru berhasil dibuat. Kode lama sudah tidak berlaku.')
            ->with('new_recovery_codes', $plainCodes);
    }

    /**
     * Disable 2FA after verifying the admin's current password.
     */
    public function disable(Request $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Kata sandi saat ini wajib diisi untuk menonaktifkan 2FA.',
        ]);

        if (! Hash::check($validated['password'], $admin->password)) {
            return back()->withErrors([
                'password' => 'Kata sandi saat ini tidak sesuai.',
            ]);
        }

        $admin->update([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);

        return back()->with('success', 'Two-Factor Authentication (2FA) telah dinonaktifkan.');
    }

    /**
     * Resolve the pending admin model from the 2FA login challenge session.
     */
    private function resolvePendingAdmin(Request $request): ?Admin
    {
        $adminId = $request->session()->get('admin_2fa_pending_id');
        $expiresAt = (int) $request->session()->get('admin_2fa_pending_expires_at', 0);

        if (empty($adminId) || $expiresAt < time()) {
            $request->session()->forget([
                'admin_2fa_pending_id',
                'admin_2fa_pending_remember',
                'admin_2fa_pending_expires_at',
            ]);

            return null;
        }

        $admin = Admin::find($adminId);
        if (! $admin || ! $admin->is_active || ! $admin->hasTwoFactorEnabled()) {
            $request->session()->forget([
                'admin_2fa_pending_id',
                'admin_2fa_pending_remember',
                'admin_2fa_pending_expires_at',
            ]);

            return null;
        }

        return $admin;
    }

    private function decryptSecret(Admin $admin): ?string
    {
        if (empty($admin->two_factor_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString($admin->two_factor_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private function decryptRecoveryCodes(Admin $admin): array
    {
        if (empty($admin->two_factor_recovery_codes)) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($admin->two_factor_recovery_codes), true);

            return is_array($decoded) ? array_values($decoded) : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
