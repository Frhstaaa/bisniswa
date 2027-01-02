<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Services\Billing\SubscriptionService;
use App\Services\PaymentService;
use App\Traits\HasWorkspaceContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SubscriptionController extends Controller
{
    use HasWorkspaceContext;

    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected PaymentService $paymentService
    ) {}

    public function index(Request $request): Response
    {
        $workspace = $this->getWorkspace($request);

        $subscription = Subscription::with(['plan', 'audits.admin'])
            ->where('workspace_id', $workspace->id)
            ->first();

        $plans = Plan::where('is_active', true)
            ->where('price_monthly', '>', 0)
            ->orderBy('price_monthly', 'asc')
            ->get();

        $payments = Payment::with('plan')
            ->where('workspace_id', $workspace->id)
            ->latest('id')
            ->limit(10)
            ->get();

        $subscriptionMeta = [
            'is_trial' => $subscription?->isTrial() ?? false,
            'is_expired' => $subscription?->isExpired() ?? false,
            'is_in_grace_period' => $subscription?->isInGracePeriod() ?? false,
            'is_usable' => $subscription?->isUsable() ?? false,
            'days_remaining' => $subscription?->daysRemaining() ?? 0,
            'total_duration_days' => $subscription?->totalDurationDays() ?? 30,
            'effective_max_devices' => $subscription?->effectiveMaxDevices() ?? 1,
            'effective_daily_broadcast_limit' => $subscription?->effectiveDailyBroadcastLimit(),
            'effective_max_contacts' => $subscription?->effectiveMaxContacts(),
            'restriction_reason' => $this->subscriptionService->getSendRestrictionReason($workspace->id),
        ];

        return Inertia::render('Subscriptions/Index', [
            'workspace' => $workspace,
            'subscription' => $subscription,
            'subscriptionMeta' => $subscriptionMeta,
            'plans' => $plans,
            'payments' => $payments,
            'audits' => $subscription?->audits()->latest('id')->limit(10)->get() ?? [],
        ]);
    }

    public function checkout(Request $request): RedirectResponse
    {
        $workspace = $this->getWorkspace($request);

        $validated = $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'payment_method' => 'required|in:qris,bca_va,bank_transfer',
            'billing_cycle' => 'nullable|in:monthly,annually',
        ]);

        $billingCycle = $validated['billing_cycle'] ?? 'monthly';
        $plan = Plan::findOrFail($validated['plan_id']);

        if ($plan->isTrialPromo()) {
            return redirect()->back()->withErrors([
                'plan_id' => 'Paket Free Trial 7 Hari hanya berlaku satu kali untuk pengguna baru saat pendaftaran. Silakan pilih paket berbayar untuk melanjutkan.',
            ]);
        }

        $invoiceNumber = 'INV-'.strtoupper(Str::random(8));
        $amount = $billingCycle === 'annually' ? $plan->price_annually : $plan->price_monthly;

        $payment = Payment::create([
            'workspace_id' => $workspace->id,
            'plan_id' => $plan->id,
            'subscription_id' => $workspace->subscription?->id,
            'invoice_number' => $invoiceNumber,
            'amount' => $amount,
            'payment_method' => $validated['payment_method'],
            'billing_cycle' => $billingCycle,
            'status' => 'pending',
        ]);

        // All payment methods require verified payment confirmation (signed gateway webhook or admin approval)
        $methodLabel = strtoupper(str_replace('_', ' ', $validated['payment_method']));

        return redirect()->back()->with(
            'success',
            "Invoice {$invoiceNumber} ({$methodLabel}) diterbitkan dan menunggu verifikasi pembayaran. Paket {$plan->name} akan aktif otomatis setelah pembayaran terkonfirmasi."
        );
    }

    public function adjustDuration(Request $request): RedirectResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses ditolak. Fitur penyesuaian langganan hanya untuk Super Administrator.');
        }

        $validated = $request->validate([
            'subscription_id' => 'required|exists:subscriptions,id',
            'days' => 'required|integer',
            'reason' => 'required|string|max:255',
        ]);

        $this->subscriptionService->adjustDuration(
            subscriptionId: $validated['subscription_id'],
            days: $validated['days'],
            reason: $validated['reason'],
            adminId: auth()->id()
        );

        return redirect()->back()->with('success', 'Masa aktif langganan berhasil disesuaikan.');
    }

    public function setCustomDates(Request $request): RedirectResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses ditolak. Fitur penyesuaian tanggal hanya untuk Super Administrator.');
        }

        $validated = $request->validate([
            'subscription_id' => 'required|exists:subscriptions,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:255',
        ]);

        $this->subscriptionService->setCustomDates(
            subscriptionId: $validated['subscription_id'],
            startDate: $validated['start_date'],
            endDate: $validated['end_date'],
            reason: $validated['reason'],
            adminId: auth()->id()
        );

        return redirect()->back()->with('success', 'Tanggal mulai dan berakhir langganan berhasil diperbarui.');
    }

    public function topupQuota(Request $request): RedirectResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses ditolak. Fitur penambahan bonus kuota hanya untuk Super Administrator.');
        }

        $validated = $request->validate([
            'subscription_id' => 'required|exists:subscriptions,id',
            'additional_quota' => 'required|integer|min:1',
            'reason' => 'required|string|max:255',
        ]);

        $this->subscriptionService->topupQuota(
            subscriptionId: $validated['subscription_id'],
            additionalQuota: $validated['additional_quota'],
            reason: $validated['reason'],
            adminId: auth()->id()
        );

        return redirect()->back()->with('success', 'Bonus kuota berhasil ditambahkan ke akun.');
    }

    public function togglePause(Request $request): RedirectResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses ditolak. Fitur pembekuan akun hanya untuk Super Administrator.');
        }

        $validated = $request->validate([
            'subscription_id' => 'required|exists:subscriptions,id',
            'reason' => 'required|string|max:255',
        ]);

        $this->subscriptionService->togglePause(
            subscriptionId: $validated['subscription_id'],
            reason: $validated['reason'],
            adminId: auth()->id()
        );

        return redirect()->back()->with('success', 'Status pembekuan langganan berhasil diubah.');
    }

    public function showInvoice(Request $request, string $invoice_number): Response
    {
        $workspace = $this->getWorkspace($request);
        $user = $request->user();

        $query = Payment::with(['plan', 'workspace'])
            ->where('invoice_number', $invoice_number);

        // IDOR Prevention: regular clients may only view their own workspace invoices
        if (! $user?->isSuperAdmin()) {
            $query->where('workspace_id', $workspace->id);
        }

        $payment = $query->firstOrFail();

        return Inertia::render('Subscriptions/Invoice', [
            'payment' => $payment,
            'workspace' => $payment->workspace,
        ]);
    }
}
