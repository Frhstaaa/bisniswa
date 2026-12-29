<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\User;
use App\Rules\TurnstileRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class AdminAuthController extends Controller
{
    /**
     * Show the Superadmin / SaaS Staff login page.
     */
    public function showLogin(): Response|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return Inertia::render('Admin/Auth/Login');
    }

    /**
     * Handle incoming admin login attempt.
     */
    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'turnstile_token' => [TurnstileRule::isEnabled() ? 'required' : 'nullable', 'string', new TurnstileRule($request->ip())],
        ], [
            'email.required' => 'Email administrator wajib diisi.',
            'email.email' => 'Format email administrator tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'turnstile_token.required' => 'Verifikasi keamanan CAPTCHA wajib diselesaikan.',
        ]);

        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        $admin = Admin::where('email', $credentials['email'])->first();

        if ($admin && Hash::check($credentials['password'], $admin->password)) {
            if (! $admin->is_active) {
                return back()->withErrors([
                    'email' => 'Akun Administrator Anda telah dinonaktifkan oleh Superadmin.',
                ])->onlyInput('email');
            }

            if ($admin->hasTwoFactorEnabled()) {
                $request->session()->put([
                    'admin_2fa_pending_id' => $admin->id,
                    'admin_2fa_pending_remember' => $request->boolean('remember'),
                    'admin_2fa_pending_expires_at' => now()->addMinutes(5)->timestamp,
                ]);

                return redirect()->route('admin.two-factor.challenge');
            }

            Auth::guard('admin')->login($admin, $request->boolean('remember'));
            $request->session()->regenerate();

            return redirect()->intended(route('admin.dashboard'))
                ->with('success', "Selamat datang di Portal Administrasi Sistem, {$admin->name}!");
        }

        // If email belongs to a tenant user, provide clear guidance
        if (User::where('email', $credentials['email'])->exists()) {
            return back()->withErrors([
                'email' => 'Akun ini terdaftar sebagai Klien / Tenant. Silakan masuk melalui halaman login klien di /login.',
            ])->onlyInput('email');
        }

        return back()->withErrors([
            'email' => 'Kredensial administrator (email atau kata sandi) tidak valid.',
        ])->onlyInput('email');
    }

    /**
     * Log the admin out of the session.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        Auth::guard('web')->logout();

        $request->session()->flush();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')
            ->with('success', 'Anda telah berhasil keluar dari Portal Administrasi.');
    }
}
