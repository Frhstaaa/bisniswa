<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionService;
use App\Services\WhatsApp\WhatsAppGatewayService;
use App\Traits\HasWorkspaceContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    use HasWorkspaceContext;

    public function __construct(
        protected WhatsAppGatewayService $gatewayService,
        protected SubscriptionService $subscriptionService
    ) {}

    public function index(Request $request): Response
    {
        $workspace = $this->getWorkspace($request);

        $subscription = Subscription::with('plan')->where('workspace_id', $workspace->id)->first();
        $plan = $subscription?->plan;
        $maxDevices = $subscription?->effectiveMaxDevices() ?? 1;
        $canUseWorkspace = $this->subscriptionService->canUseWorkspace($workspace->id);

        $devices = Device::where('workspace_id', $workspace->id)
            ->withCount(['messages' => function ($q) {
                $q->whereDate('created_at', today());
            }])
            ->get();

        return Inertia::render('Devices/Index', [
            'workspace' => $workspace,
            'devices' => $devices,
            'subscription' => $subscription,
            'plan' => $plan,
            'maxDevices' => $maxDevices,
            'canAddDevice' => $canUseWorkspace && $devices->count() < $maxDevices,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $workspace = $this->getWorkspace($request);

        $restriction = $this->subscriptionService->getWorkspaceRestrictionReason($workspace->id);
        if ($restriction !== null) {
            if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->isJson())) {
                return response()->json([
                    'success' => false,
                    'message' => $restriction,
                    'error' => 'subscription_restricted',
                ], 402);
            }

            return redirect()->back()
                ->with('error', $restriction)
                ->withErrors(['device_limit' => $restriction]);
        }

        $subscription = Subscription::with('plan')->where('workspace_id', $workspace->id)->first();
        $plan = $subscription?->plan;
        $maxDevices = $subscription?->effectiveMaxDevices() ?? 1;

        $currentDevicesCount = Device::where('workspace_id', $workspace->id)->count();

        // Enforce max device limit for the subscription plan (or trial cap)
        if ($currentDevicesCount >= $maxDevices) {
            $planLabel = $subscription?->isTrial() ? 'Free Trial 7 Hari' : ($plan?->name ?? 'Starter Lite');
            $errorMessage = "Batas kuota perangkat untuk paket {$planLabel} ({$maxDevices} perangkat) telah tercapai. Silakan upgrade paket di menu Langganan untuk menambah slot perangkat WhatsApp.";

            if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->isJson())) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'error' => 'device_limit_reached',
                    'current_count' => $currentDevicesCount,
                    'max_devices' => $maxDevices,
                ], 422);
            }

            return redirect()->back()
                ->with('error', $errorMessage)
                ->withErrors(['device_limit' => $errorMessage]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'engine' => 'nullable|string',
            'phone_number' => ['nullable', 'string', 'max:30', 'regex:/^[\+]?[0-9\s\-]{8,20}$/'],
            'meta_phone_number_id' => 'nullable|string|max:100',
            'meta_access_token' => 'nullable|string',
            'meta_waba_id' => 'nullable|string|max:100',
            'meta_verify_token' => 'nullable|string|max:100',
        ], [
            'name.required' => 'Nama perangkat wajib diisi.',
            'phone_number.regex' => 'Nomor WhatsApp harus berisi 8–20 digit angka yang valid.',
        ]);

        $phoneNumber = $validated['phone_number'] ?? null;

        if (! empty($phoneNumber)) {
            $conflictingConnectedDevice = Device::where('workspace_id', '!=', $workspace->id)
                ->where('status', 'connected')
                ->where('phone_number', $phoneNumber)
                ->exists();

            if ($conflictingConnectedDevice) {
                $conflictMessage = "Nomor WhatsApp {$phoneNumber} sedang aktif terhubung pada tenant/workspace lain. Harap gunakan nomor lain.";
                if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->isJson())) {
                    return response()->json([
                        'success' => false,
                        'message' => $conflictMessage,
                        'error' => 'duplicate_phone_conflict',
                    ], 422);
                }

                return redirect()->back()
                    ->with('error', $conflictMessage)
                    ->withErrors(['phone_number' => $conflictMessage]);
            }
        }

        $engine = 'baileys';
        $status = 'initializing';

        $device = Device::create([
            'workspace_id' => $workspace->id,
            'name' => $validated['name'],
            'engine' => $engine,
            'phone_number' => $phoneNumber,
            'meta_phone_number_id' => $validated['meta_phone_number_id'] ?? null,
            'meta_access_token' => $validated['meta_access_token'] ?? null,
            'meta_waba_id' => $validated['meta_waba_id'] ?? null,
            'meta_verify_token' => $validated['meta_verify_token'] ?? null,
            'status' => $status,
        ]);

        // Request real WhatsApp session from Gateway
        $session = $this->gatewayService->initializeDeviceSession($device);

        if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->isJson())) {
            return response()->json([
                'success' => true,
                'device' => $device,
                'session' => $session,
            ]);
        }

        return redirect()->back()
            ->with('success', "Perangkat '{$device->name}' berhasil didaftarkan (Baileys WebSocket Native Engine).")
            ->with('created_device', [
                'id' => $device->id,
                'name' => $device->name,
                'engine' => 'baileys',
                'status' => $session['status'] ?? 'qr_ready',
                'qr' => $session['qr'] ?? null,
            ]);
    }

    /**
     * Live Polling Endpoint for QR Code & Connection Status
     */
    public function status(Request $request, int $id): JsonResponse
    {
        $workspace = $this->getWorkspace($request);
        $device = Device::where('workspace_id', $workspace->id)->findOrFail($id);

        $sessionStatus = $this->gatewayService->getSessionStatus($device);

        return response()->json([
            'status' => $sessionStatus['status'] ?? $device->status,
            'qr' => $sessionStatus['qr'] ?? $device->qr_code,
            'phone_number' => $sessionStatus['phone_number'] ?? $device->phone_number,
            'device_id' => $device->id,
            'engine' => $device->engine,
        ]);
    }

    public function rescanQr(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $workspace = $this->getWorkspace($request);
        $device = Device::where('workspace_id', $workspace->id)->findOrFail($id);

        $device->update([
            'status' => 'qr_ready',
            'qr_code' => null,
        ]);

        $session = $this->gatewayService->initializeDeviceSession($device);

        if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->isJson())) {
            return response()->json([
                'success' => true,
                'device' => $device->fresh(),
                'session' => $session,
            ]);
        }

        return redirect()->back()->with('success', "QR code baru untuk '{$device->name}' berhasil dimuat. Silakan pindai dengan WhatsApp di HP Anda.");
    }

    public function simulateConnect(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $workspace = $this->getWorkspace($request);
        $device = Device::where('workspace_id', $workspace->id)->findOrFail($id);

        $result = $this->gatewayService->connectDevice($device);

        if (! $request->header('X-Inertia') && ($request->wantsJson() || $request->isJson())) {
            return response()->json([
                'success' => true,
                'status' => 'connected',
                'device' => $device->fresh(),
            ]);
        }

        return redirect()->back()->with('success', "Perangkat {$device->name} berhasil terhubung ({$result['phone_number']}).");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $workspace = $this->getWorkspace($request);
        $device = Device::where('workspace_id', $workspace->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'nullable|string|max:100',
            'phone_number' => 'nullable|string|max:30',
            'engine' => 'nullable|string',
            'meta_phone_number_id' => 'nullable|string|max:100',
            'meta_access_token' => 'nullable|string',
            'meta_waba_id' => 'nullable|string|max:100',
            'meta_verify_token' => 'nullable|string|max:100',
            'battery_level' => 'nullable|integer|min:0|max:100',
            'use_cloud_mode' => 'nullable|boolean',
        ]);

        $updates = [];
        foreach (['name', 'phone_number', 'engine', 'meta_phone_number_id', 'meta_access_token', 'meta_waba_id', 'meta_verify_token'] as $field) {
            if ($request->has($field)) {
                $updates[$field] = $validated[$field];
            }
        }

        if ($request->has('engine') && $validated['engine'] === 'cloud_api') {
            $updates['status'] = ! empty($validated['meta_access_token'] ?? $device->meta_access_token) ? 'connected' : 'disconnected';
            $updates['qr_code'] = null;
        }

        if ($request->boolean('use_cloud_mode')) {
            $updates['battery_level'] = null;
        } elseif (array_key_exists('battery_level', $validated)) {
            $updates['battery_level'] = $validated['battery_level'];
        }

        if (! empty($updates)) {
            $device->update($updates);
        }

        return redirect()->back()->with('success', "Informasi perangkat '{$device->name}' berhasil diperbarui.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $workspace = $this->getWorkspace($request);
        $device = Device::where('workspace_id', $workspace->id)->findOrFail($id);

        $this->gatewayService->destroyDeviceSession($device);
        $device->delete();

        return redirect()->back()->with('success', 'Perangkat berhasil diputuskan dan dihapus.');
    }
}
