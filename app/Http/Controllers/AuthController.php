<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\ApiKey;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionAudit;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\TurnstileRule;
use App\Rules\ValidDeliverableEmailRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(): Response|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'turnstile_token' => [TurnstileRule::isEnabled() ? 'required' : 'nullable', 'string', new TurnstileRule($request->ip())],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'turnstile_token.required' => 'Verifikasi keamanan CAPTCHA wajib diselesaikan.',
        ]);

        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        if (Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::guard('web')->user();

            if ($user->is_active === false) {
                Auth::guard('web')->logout();

                return back()->withErrors([
                    'email' => 'Akun Anda telah dinonaktifkan oleh Administrator.',
                ])->onlyInput('email');
            }

            $request->session()->regenerate();

            return redirect()->intended('/dashboard')->with('success', 'Selamat datang kembali, '.$user->name.'!');
        }

        // Keep the administrator entry point undisclosed on the public login flow.
        if (Admin::where('email', $credentials['email'])->exists()) {
            return back()->withErrors([
                'email' => 'Akun ini tidak dapat digunakan pada portal pengguna.',
            ])->onlyInput('email');
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan tidak sesuai.',
        ])->onlyInput('email');
    }

    public function showRegister(Request $request): Response
    {
        $plans = Plan::where('is_active', true)->orderBy('price_monthly', 'asc')->get();
        $defaultSlug = $plans->firstWhere('slug', 'free-trial-7d')?->slug ?? 'enterprise-pro';
        $selectedPlanSlug = preg_replace('/[^a-zA-Z0-9\-_]/', '', (string) $request->query('plan', $defaultSlug));

        return Inertia::render('Auth/Register', [
            'plans' => $plans,
            'selectedPlanSlug' => $selectedPlanSlug,
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'string', 'max:150', 'unique:users,email', new ValidDeliverableEmailRule],
            'password' => ['required', 'confirmed', Password::min(6)],
            'workspace_name' => 'required|string|max:150',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[\+]?[0-9\s\-]{8,20}$/'],
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'billing_cycle' => 'nullable|in:monthly,annually',
            'turnstile_token' => [TurnstileRule::isEnabled() ? 'required' : 'nullable', 'string', new TurnstileRule($request->ip())],
        ], [
            'turnstile_token.required' => 'Verifikasi keamanan CAPTCHA wajib diselesaikan.',
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.unique' => 'Alamat email ini sudah terdaftar. Silakan masuk atau gunakan email lain.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'workspace_name.required' => 'Nama workspace / bisnis wajib diisi.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'phone.regex' => 'Nomor WhatsApp harus berisi 8–20 digit angka yang valid.',
        ]);

        $cleanName = strip_tags(trim($validated['name']));
        $cleanWorkspace = strip_tags(trim($validated['workspace_name']));
        $digitsOnly = preg_replace('/\D/', '', trim($validated['phone'])) ?? '';
        if (str_starts_with($digitsOnly, '0')) {
            $digitsOnly = '62'.substr($digitsOnly, 1);
        } elseif (! str_starts_with($digitsOnly, '62') && strlen($digitsOnly) <= 12) {
            $digitsOnly = '62'.$digitsOnly;
        }
        $cleanPhone = '+'.$digitsOnly;
        $phoneVariants = array_values(array_unique(array_filter([
            $cleanPhone,
            $digitsOnly,
            str_starts_with($digitsOnly, '62') ? '0'.substr($digitsOnly, 2) : null,
            trim($validated['phone']),
        ])));

        if (
            User::whereIn('phone', $phoneVariants)->exists()
            || Workspace::whereIn('phone', $phoneVariants)->exists()
        ) {
            return back()
                ->withErrors([
                    'phone' => 'Nomor WhatsApp ini sudah terdaftar pada akun lain. Masa uji coba gratis 7 hari hanya berlaku satu kali per akun/nomor.',
                ])
                ->withInput($request->except('password', 'password_confirmation'));
        }

        $baseSlug = Str::slug($cleanWorkspace);
        if (empty($baseSlug)) {
            $baseSlug = 'workspace-'.rand(1000, 9999);
        }
        $slug = $baseSlug.'-'.rand(100, 999);

        // 1. Create Workspace
        $workspace = Workspace::create([
            'uuid' => (string) Str::uuid(),
            'name' => $cleanWorkspace,
            'slug' => $slug,
            'phone' => $cleanPhone,
            'is_active' => true,
        ]);

        // 2. Create User
        $user = User::create([
            'name' => $cleanName,
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => 'owner',
            'workspace_id' => $workspace->id,
            'phone' => $cleanPhone,
        ]);

        // 3. Create Limited 7-Day Trial Subscription (Strict expiry: 0 grace days; paid plans require verified payment)
        $plan = Plan::findOrFail($validated['plan_id']);
        $isTrialPromo = $plan->isTrialPromo();
        $trialDays = $plan->trialDays();
        $trialQuota = $isTrialPromo
            ? max(1, (int) ($plan->limits['monthly_message_quota'] ?? 500))
            : 500;

        $subscription = Subscription::create([
            'workspace_id' => $workspace->id,
            'plan_id' => $plan->id,
            'status' => 'trial',
            'starts_at' => now(),
            'ends_at' => now()->addDays($trialDays),
            'grace_period_days' => 0,
            'monthly_message_quota' => $trialQuota,
            'remaining_message_quota' => $trialQuota,
        ]);

        // 4. Record Audit
        SubscriptionAudit::create([
            'subscription_id' => $subscription->id,
            'admin_user_id' => $user->id,
            'action' => 'REGISTRATION_TRIAL',
            'previous_value' => [],
            'new_value' => ['plan' => $plan->name, 'status' => 'trial', 'duration_days' => $trialDays, 'quota' => $trialQuota],
            'reason' => 'Pendaftaran akun baru — masa uji coba gratis '.$trialDays.' hari ('.$trialQuota.' pesan)',
        ]);

        // 5. Generate Initial API Key for Client Integration
        $plainApiKey = 'bk_live_'.Str::random(32);
        ApiKey::create([
            'workspace_id' => $workspace->id,
            'name' => 'Default Production API Key',
            'key_hash' => hash('sha256', $plainApiKey),
            'prefix' => substr($plainApiKey, 0, 8),
            'scopes' => ['messages:send', 'devices:read', 'contacts:sync'],
        ]);

        // 6. Log the user in
        Auth::login($user);
        $request->session()->regenerate();

        $welcomeMessage = $isTrialPromo
            ? "Selamat datang! Promo {$plan->name} ({$trialQuota} pesan) Anda sudah aktif. Silakan uji fitur SAPA sekarang."
            : "Akun berhasil dibuat! Anda mendapatkan masa uji coba gratis {$trialDays} hari ({$trialQuota} pesan). Silakan selesaikan pembayaran untuk mengaktifkan penuh paket {$plan->name}.";

        return redirect('/dashboard')
            ->with('success', $welcomeMessage)
            ->with('new_api_key', $plainApiKey);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        Auth::guard('admin')->logout();

        $request->session()->flush();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Anda telah berhasil keluar dari akun.');
    }
}
