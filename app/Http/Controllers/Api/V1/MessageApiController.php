<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Device;
use App\Models\Message;
use App\Models\Subscription;
use App\Rules\SafePublicUrlRule;
use App\Services\Billing\SubscriptionService;
use App\Services\WhatsApp\AntiBanThrottleService;
use App\Services\WhatsApp\BroadcastDispatcher;
use App\Services\WhatsApp\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MessageApiController extends Controller
{
    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected WhatsAppGatewayService $gatewayService,
        protected AntiBanThrottleService $throttleService,
    ) {}

    /**
     * Authenticate Bearer token to ApiKey with workspace & subscription, and enforce optional IP whitelist.
     *
     * @return array{api_key: ApiKey|null, error: JsonResponse|null}
     */
    protected function authenticateApiKey(Request $request): array
    {
        $token = $request->bearerToken();
        if (! $token) {
            return [
                'api_key' => null,
                'error' => response()->json([
                    'status' => false,
                    'message' => 'Unauthorized: API Key tidak valid atau belum disertakan pada header Authorization.',
                    'error_code' => 'UNAUTHORIZED',
                ], 401),
            ];
        }

        $keyHash = hash('sha256', $token);
        $apiKey = ApiKey::with(['workspace.subscription.plan', 'device'])->where('key_hash', $keyHash)->first();

        if (! $apiKey || ! $apiKey->workspace || ! $apiKey->workspace->is_active) {
            return [
                'api_key' => null,
                'error' => response()->json([
                    'status' => false,
                    'message' => 'Unauthorized: API Key tidak valid atau workspace tidak aktif.',
                    'error_code' => 'UNAUTHORIZED',
                ], 401),
            ];
        }

        $whitelist = is_array($apiKey->ip_whitelist)
            ? array_values(array_filter(array_map('trim', $apiKey->ip_whitelist)))
            : [];

        if (! empty($whitelist) && ! in_array($request->ip(), $whitelist, true)) {
            $this->recordLog($apiKey, $request, 403, 0, ['error' => 'IP_NOT_ALLOWED']);

            return [
                'api_key' => null,
                'error' => response()->json([
                    'status' => false,
                    'message' => 'Forbidden: Alamat IP Anda tidak terdaftar pada whitelist API Key ini.',
                    'error_code' => 'IP_NOT_ALLOWED',
                ], 403),
            ];
        }

        return ['api_key' => $apiKey, 'error' => null];
    }

    /**
     * Record a real API request log entry without storing secrets or bearer tokens.
     *
     * @param  array<string, mixed>  $summary
     */
    protected function recordLog(ApiKey $apiKey, Request $request, int $statusCode, float $startedAt, array $summary = []): void
    {
        try {
            $latencyMs = $startedAt > 0 ? (int) round((microtime(true) - $startedAt) * 1000) : 0;
            $encoded = ! empty($summary)
                ? json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                : null;

            ApiRequestLog::create([
                'workspace_id' => $apiKey->workspace_id,
                'api_key_id' => $apiKey->id,
                'endpoint' => '/'.ltrim($request->path(), '/'),
                'method' => strtoupper($request->method()),
                'status_code' => $statusCode,
                'latency_ms' => max(0, $latencyMs),
                'ip_address' => $request->ip(),
                'payload_summary' => $encoded ? Str::limit($encoded, 280) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed recording API request log: '.$e->getMessage());
        }
    }

    /**
     * Normalize Indonesian/international phone number and validate digit length (8-15).
     */
    protected function normalizePhone(string $rawPhone): ?string
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', $rawPhone) ?? '';
        if ($cleanPhone === '') {
            return null;
        }

        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62'.substr($cleanPhone, 1);
        } elseif (! str_starts_with($cleanPhone, '62') && strlen($cleanPhone) <= 12) {
            $cleanPhone = '62'.$cleanPhone;
        }

        if (strlen($cleanPhone) < 8 || strlen($cleanPhone) > 15 || str_starts_with($cleanPhone, '620')) {
            return null;
        }

        return '+'.$cleanPhone;
    }

    /**
     * Build standard quota HTTP headers.
     *
     * @return array<string, string>
     */
    protected function quotaHeaders(int $monthly, int $remaining): array
    {
        return [
            'X-Quota-Limit' => (string) $monthly,
            'X-Quota-Remaining' => (string) $remaining,
            'X-Quota-Used' => (string) max(0, $monthly - $remaining),
        ];
    }

    /**
     * Check workspace quota & subscription status.
     * GET /api/v1/quota
     * GET /api/v1/status
     */
    public function quota(Request $request): JsonResponse
    {
        $started = microtime(true);
        ['api_key' => $apiKey, 'error' => $error] = $this->authenticateApiKey($request);
        if ($error) {
            return $error;
        }

        $workspace = $apiKey->workspace;
        $subscription = $workspace->subscription;

        $monthlyQuota = (int) ($subscription?->monthly_message_quota ?? 0);
        $remainingQuota = (int) ($subscription?->remaining_message_quota ?? 0);
        $usedQuota = max(0, $monthlyQuota - $remainingQuota);

        $connectedDevices = Device::where('workspace_id', $workspace->id)
            ->where('status', 'connected')
            ->count();
        $totalDevices = Device::where('workspace_id', $workspace->id)->count();

        $boundDeviceData = null;
        if ($apiKey->device) {
            $d = $apiKey->device;
            $boundDeviceData = [
                'id' => $d->id,
                'name' => $d->name,
                'phone_number' => $d->phone_number,
                'server' => 'baileys',
                'server_label' => 'SAPA Baileys Engine',
                'status' => $d->status,
                'is_connected' => $d->status === 'connected',
            ];
        }

        $apiKey->update(['last_used_at' => now()]);
        $this->recordLog($apiKey, $request, 200, $started, [
            'remaining' => $remainingQuota,
            'connected_devices' => $connectedDevices,
        ]);

        return response()->json([
            'status' => true,
            'workspace' => [
                'id' => $workspace->id,
                'name' => $workspace->name,
            ],
            'api_key' => [
                'name' => $apiKey->name,
                'prefix' => $apiKey->prefix,
                'bound_device' => $boundDeviceData,
            ],
            'plan' => [
                'name' => $subscription?->plan?->name ?? 'Starter Lite',
                'status' => $subscription?->status ?? 'active',
                'ends_at' => $subscription?->ends_at?->toIso8601String(),
                'days_remaining' => $subscription?->daysRemaining() ?? 0,
            ],
            'quota' => [
                'monthly_total' => $monthlyQuota,
                'remaining' => $remainingQuota,
                'used' => $usedQuota,
                'percentage_remaining' => $monthlyQuota > 0 ? round(($remainingQuota / $monthlyQuota) * 100, 2) : 0,
                'can_send' => $this->subscriptionService->canSend($workspace->id),
            ],
            'devices' => [
                'total' => $totalDevices,
                'connected' => $connectedDevices,
            ],
        ], 200, $this->quotaHeaders($monthlyQuota, $remainingQuota));
    }

    /**
     * List workspace WhatsApp gateway devices and live status.
     * GET /api/v1/devices
     */
    public function devices(Request $request): JsonResponse
    {
        $started = microtime(true);
        ['api_key' => $apiKey, 'error' => $error] = $this->authenticateApiKey($request);
        if ($error) {
            return $error;
        }

        $devicesQuery = Device::where('workspace_id', $apiKey->workspace_id)->orderByDesc('status')->orderBy('id');
        if ($apiKey->device_id) {
            $devicesQuery->where('id', $apiKey->device_id);
        }

        $devices = $devicesQuery->get()->map(fn (Device $device): array => [
            'id' => $device->id,
            'name' => $device->name,
            'phone_number' => $device->phone_number,
            'status' => $device->status,
            'is_connected' => $device->status === 'connected',
            'engine' => 'baileys',
            'last_connected_at' => $device->last_connected_at?->toIso8601String(),
        ])->values();

        $apiKey->update(['last_used_at' => now()]);
        $this->recordLog($apiKey, $request, 200, $started, ['devices_count' => $devices->count()]);

        return response()->json([
            'status' => true,
            'data' => $devices,
        ]);
    }

    /**
     * Inspect delivery status of a specific message in the authenticated workspace.
     * GET /api/v1/messages/{id}
     */
    public function showMessage(Request $request, int $id): JsonResponse
    {
        $started = microtime(true);
        ['api_key' => $apiKey, 'error' => $error] = $this->authenticateApiKey($request);
        if ($error) {
            return $error;
        }

        $message = Message::where('workspace_id', $apiKey->workspace_id)->find($id);
        if (! $message) {
            $this->recordLog($apiKey, $request, 404, $started, ['message_id' => $id, 'error' => 'NOT_FOUND']);

            return response()->json([
                'status' => false,
                'message' => 'Pesan tidak ditemukan di workspace Anda.',
                'error_code' => 'MESSAGE_NOT_FOUND',
            ], 404);
        }

        $apiKey->update(['last_used_at' => now()]);
        $this->recordLog($apiKey, $request, 200, $started, ['message_id' => $message->id, 'status' => $message->status]);

        return response()->json([
            'status' => true,
            'data' => [
                'id' => $message->id,
                'device_id' => $message->device_id,
                'campaign_id' => $message->campaign_id,
                'direction' => $message->direction,
                'recipient' => $message->receiver_number,
                'message_type' => $message->message_type,
                'status' => $message->status,
                'error_message' => $message->error_message,
                'external_id' => $message->external_id,
                'sent_at' => $message->sent_at?->toIso8601String(),
                'delivered_at' => $message->delivered_at?->toIso8601String(),
                'read_at' => $message->read_at?->toIso8601String(),
                'failed_at' => $message->failed_at?->toIso8601String(),
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Dispatch WhatsApp message via API Gateway and atomically deduct quota upon successful delivery.
     * POST /api/v1/messages/send
     * POST /api/v1/messages/send-media
     */
    public function send(Request $request): JsonResponse
    {
        $started = microtime(true);

        // 1. Authenticate via Bearer Token (Hashed SHA-256)
        ['api_key' => $apiKey, 'error' => $error] = $this->authenticateApiKey($request);
        if ($error) {
            return $error;
        }

        // 2. Validate Input
        $validated = $request->validate([
            'phone' => 'required|string|max:30',
            'message' => 'nullable|string|max:4096',
            'caption' => 'nullable|string|max:4096',
            'device_id' => 'nullable|integer',
            'media_url' => ['nullable', 'url', 'max:500', new SafePublicUrlRule],
        ]);

        $messageContent = $validated['message'] ?? $validated['caption'] ?? '';
        if (empty($messageContent) && empty($validated['media_url'])) {
            $this->recordLog($apiKey, $request, 422, $started, ['error' => 'EMPTY_MESSAGE_CONTENT']);

            return response()->json([
                'status' => false,
                'message' => 'Parameter message atau media_url wajib diisi.',
                'error_code' => 'EMPTY_MESSAGE_CONTENT',
            ], 422);
        }

        $normalizedPhone = $this->normalizePhone($validated['phone']);
        if ($normalizedPhone === null) {
            $this->recordLog($apiKey, $request, 422, $started, ['error' => 'INVALID_PHONE']);

            return response()->json([
                'status' => false,
                'message' => 'Format nomor WhatsApp tidak valid. Gunakan 8–15 digit angka (contoh: 081234567890 atau +6281234567890).',
                'error_code' => 'INVALID_PHONE',
            ], 422);
        }

        $workspace = $apiKey->workspace;
        $subscription = $workspace->subscription;

        // 2b. Optional Idempotency-Key replay guard (prevents duplicate OTP/invoice sends on client retry)
        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        $idempotencyCacheKey = null;
        if ($idempotencyKey !== '') {
            $idempotencyCacheKey = 'api_idem:'.$workspace->id.':'.hash('sha256', substr($idempotencyKey, 0, 120));
            $cached = Cache::get($idempotencyCacheKey);
            if (is_array($cached) && isset($cached['body'], $cached['headers'])) {
                $this->recordLog($apiKey, $request, 200, $started, [
                    'phone' => $normalizedPhone,
                    'idempotent_replay' => true,
                ]);

                return response()->json(
                    $cached['body'],
                    200,
                    array_merge($cached['headers'], ['X-Idempotency-Replayed' => 'true'])
                );
            }
        }

        // 3. Verify Subscription & Quota
        if (! $subscription || ! $this->subscriptionService->canSend($workspace->id)) {
            $monthly = (int) ($subscription?->monthly_message_quota ?? 0);
            $remaining = (int) ($subscription?->remaining_message_quota ?? 0);
            $reason = $this->subscriptionService->getSendRestrictionReason($workspace->id)
                ?? 'Payment Required: Langganan tidak aktif, expired, atau sisa kuota pesan telah habis.';
            $this->recordLog($apiKey, $request, 402, $started, ['phone' => $normalizedPhone, 'error' => 'QUOTA_EXHAUSTED']);

            return response()->json([
                'status' => false,
                'message' => $reason,
                'error_code' => 'QUOTA_EXHAUSTED',
                'quota' => [
                    'monthly_total' => $monthly,
                    'remaining' => $remaining,
                    'used' => max(0, $monthly - $remaining),
                    'can_send' => false,
                ],
            ], 402, $this->quotaHeaders($monthly, $remaining));
        }

        // 4. Find Connected Device (Bound Device or Auto-Routed)
        if ($apiKey->device_id) {
            $device = Device::where('workspace_id', $workspace->id)
                ->where('id', $apiKey->device_id)
                ->first();

            if (! $device) {
                $this->recordLog($apiKey, $request, 422, $started, ['error' => 'BOUND_DEVICE_NOT_FOUND']);

                return response()->json([
                    'status' => false,
                    'message' => 'Perangkat WhatsApp yang dialokasikan untuk API Key ini tidak ditemukan di workspace Anda.',
                    'error_code' => 'BOUND_DEVICE_NOT_FOUND',
                ], 422);
            }

            if ($device->status !== 'connected') {
                $this->recordLog($apiKey, $request, 422, $started, ['device_id' => $device->id, 'error' => 'BOUND_DEVICE_DISCONNECTED']);

                return response()->json([
                    'status' => false,
                    'message' => "Perangkat WhatsApp terikat ({$device->name} - {$device->phone_number} via SAPA Baileys Engine) sedang tidak aktif/terhubung. Pastikan sesi WhatsApp aktif di Manajemen Gateway.",
                    'error_code' => 'BOUND_DEVICE_DISCONNECTED',
                    'data' => [
                        'device_id' => $device->id,
                        'device_name' => $device->name,
                        'phone_number' => $device->phone_number,
                        'server' => 'baileys',
                        'status' => $device->status,
                    ],
                ], 422);
            }
        } else {
            $deviceQuery = Device::where('workspace_id', $workspace->id)->where('status', 'connected');
            if (! empty($validated['device_id'])) {
                $deviceQuery->where('id', $validated['device_id']);
            }
            $device = $deviceQuery->first();

            if (! $device) {
                $this->recordLog($apiKey, $request, 422, $started, ['error' => 'NO_CONNECTED_DEVICE']);

                return response()->json([
                    'status' => false,
                    'message' => 'Tidak ada perangkat WhatsApp yang aktif/terhubung di workspace ini.',
                    'error_code' => 'NO_CONNECTED_DEVICE',
                ], 422);
            }
        }

        // 5. Dispatch Message through WhatsApp Gateway Service
        $dispatch = $this->gatewayService->sendMessage($device, $normalizedPhone, $messageContent, $validated['media_url'] ?? null);
        $isSuccess = ($dispatch['status'] ?? '') !== 'failed' && ($dispatch['success'] ?? true);

        // 6. Create Message Record
        $message = Message::create([
            'workspace_id' => $workspace->id,
            'device_id' => $device->id,
            'direction' => 'outbound',
            'receiver_number' => $normalizedPhone,
            'message_type' => ! empty($validated['media_url']) ? 'media' : 'text',
            'content' => $messageContent,
            'media_url' => $validated['media_url'] ?? null,
            'status' => $isSuccess ? ($dispatch['status'] ?? 'sent') : 'failed',
            'error_message' => $isSuccess ? null : ($dispatch['error'] ?? 'Pengiriman gagal dari server WhatsApp.'),
            'external_id' => $dispatch['message_id'] ?? null,
            'failed_at' => $isSuccess ? null : now(),
            'sent_at' => $isSuccess ? now() : null,
        ]);

        $monthlyQuota = (int) $subscription->monthly_message_quota;

        // 7. Handle Dispatch Failure: Do NOT deduct quota on failure
        if (! $isSuccess) {
            $remainingQuota = (int) $subscription->remaining_message_quota;
            $usedQuota = max(0, $monthlyQuota - $remainingQuota);
            $this->recordLog($apiKey, $request, 502, $started, [
                'phone' => $normalizedPhone,
                'device_id' => $device->id,
                'error' => 'DISPATCH_FAILED',
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Gagal mengirim pesan: '.($dispatch['error'] ?? 'Server WhatsApp tidak dapat dihubungi.'),
                'error_code' => 'DISPATCH_FAILED',
                'data' => [
                    'message_id' => $message->id,
                    'device_id' => $device->id,
                    'status' => 'failed',
                ],
                'quota' => [
                    'monthly_total' => $monthlyQuota,
                    'remaining' => $remainingQuota,
                    'used' => $usedQuota,
                    'percentage_remaining' => $monthlyQuota > 0 ? round(($remainingQuota / $monthlyQuota) * 100, 2) : 0,
                ],
            ], 502, $this->quotaHeaders($monthlyQuota, $remainingQuota));
        }

        // 8. On Success: Atomically decrement remaining quota to prevent race-condition over-sending
        Subscription::where('id', $subscription->id)
            ->where('remaining_message_quota', '>', 0)
            ->decrement('remaining_message_quota');

        $subscription->refresh();
        $apiKey->update(['last_used_at' => now()]);

        $remainingQuota = (int) $subscription->remaining_message_quota;
        $usedQuota = max(0, $monthlyQuota - $remainingQuota);

        $this->recordLog($apiKey, $request, 200, $started, [
            'phone' => $normalizedPhone,
            'device_id' => $device->id,
            'has_media' => ! empty($validated['media_url']),
        ]);

        $responseBody = [
            'status' => true,
            'message' => 'Pesan berhasil diproses dan dikirim via SAPA Baileys Engine',
            'data' => [
                'message_id' => $message->id,
                'device_id' => $device->id,
                'engine' => 'baileys',
                'server' => 'baileys',
                'recipient' => $message->receiver_number,
                'status' => $message->status,
                'created_at' => $message->created_at->toIso8601String(),
            ],
            'quota' => [
                'monthly_total' => $monthlyQuota,
                'remaining' => $remainingQuota,
                'used' => $usedQuota,
                'percentage_remaining' => $monthlyQuota > 0 ? round(($remainingQuota / $monthlyQuota) * 100, 2) : 0,
            ],
        ];
        $headers = $this->quotaHeaders($monthlyQuota, $remainingQuota);

        if ($idempotencyCacheKey !== null) {
            Cache::put($idempotencyCacheKey, [
                'body' => $responseBody,
                'headers' => $headers,
            ], now()->addHours(24));
        }

        return response()->json($responseBody, 200, $headers);
    }

    /**
     * Check broadcast campaign progress and delivery breakdown.
     * GET /api/v1/broadcast/{id}
     */
    public function showBroadcast(Request $request, int $id): JsonResponse
    {
        $started = microtime(true);
        ['api_key' => $apiKey, 'error' => $error] = $this->authenticateApiKey($request);
        if ($error) {
            return $error;
        }

        $campaign = Campaign::where('workspace_id', $apiKey->workspace_id)->find($id);
        if (! $campaign) {
            $this->recordLog($apiKey, $request, 404, $started, ['campaign_id' => $id, 'error' => 'NOT_FOUND']);

            return response()->json([
                'status' => false,
                'message' => 'Kampanye broadcast tidak ditemukan di workspace Anda.',
                'error_code' => 'CAMPAIGN_NOT_FOUND',
            ], 404);
        }

        $counts = Message::where('workspace_id', $apiKey->workspace_id)
            ->where('campaign_id', $campaign->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $pendingCount = (int) ($counts['pending'] ?? 0);
        $sentCount = (int) ($counts['sent'] ?? 0);
        $deliveredCount = (int) ($counts['delivered'] ?? 0);
        $readCount = (int) ($counts['read'] ?? 0);
        $failedCount = (int) ($counts['failed'] ?? 0);

        $apiKey->update(['last_used_at' => now()]);
        $this->recordLog($apiKey, $request, 200, $started, ['campaign_id' => $campaign->id, 'status' => $campaign->status]);

        return response()->json([
            'status' => true,
            'data' => [
                'campaign_id' => $campaign->id,
                'name' => $campaign->name,
                'device_id' => $campaign->device_id,
                'status' => $campaign->status,
                'total_recipients' => (int) $campaign->total_recipients,
                'breakdown' => [
                    'pending' => $pendingCount,
                    'sent' => $sentCount,
                    'delivered' => $deliveredCount,
                    'read' => $readCount,
                    'failed' => $failedCount,
                ],
                'scheduled_at' => $campaign->scheduled_at?->toIso8601String(),
                'completed_at' => $campaign->completed_at?->toIso8601String(),
                'created_at' => $campaign->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Create and schedule a broadcast campaign via REST API.
     * POST /api/v1/broadcast/create
     */
    public function createBroadcast(Request $request): JsonResponse
    {
        $started = microtime(true);
        ['api_key' => $apiKey, 'error' => $error] = $this->authenticateApiKey($request);
        if ($error) {
            return $error;
        }

        $validated = $request->validate([
            'campaign_name' => 'nullable|string|max:150',
            'name' => 'nullable|string|max:150',
            'device_id' => 'nullable|integer',
            'recipients' => 'required|array|min:1|max:1000',
            'recipients.*' => 'required|string|max:30',
            'message' => 'required|string|max:4096',
            'media_url' => ['nullable', 'url', 'max:500', new SafePublicUrlRule],
            'min_delay' => 'nullable|integer|min:3|max:60',
            'max_delay' => 'nullable|integer|min:3|max:120',
            'scheduled_at' => 'nullable|date|after:now',
        ]);

        $campaignName = trim((string) ($validated['campaign_name'] ?? $validated['name'] ?? 'API Broadcast '.now()->format('Y-m-d H:i')));
        $minDelay = (int) ($validated['min_delay'] ?? 5);
        $maxDelay = max($minDelay, (int) ($validated['max_delay'] ?? 15));

        $workspace = $apiKey->workspace;
        $subscription = $workspace->subscription;

        // Resolve device
        $deviceId = $apiKey->device_id ?: ($validated['device_id'] ?? null);
        $deviceQuery = Device::where('workspace_id', $workspace->id)->where('status', 'connected');
        if ($deviceId) {
            $deviceQuery->where('id', $deviceId);
        }
        $device = $deviceQuery->first();

        if (! $device) {
            $this->recordLog($apiKey, $request, 422, $started, ['error' => 'NO_CONNECTED_DEVICE']);

            return response()->json([
                'status' => false,
                'message' => 'Tidak ada perangkat WhatsApp yang terhubung untuk menjalankan broadcast ini.',
                'error_code' => 'NO_CONNECTED_DEVICE',
            ], 422);
        }

        // Normalize and deduplicate recipients while checking blacklist
        $recipients = [];
        $contactAliases = [];
        foreach ($validated['recipients'] as $rawNumber) {
            $phone = $this->normalizePhone($rawNumber);
            if ($phone === null) {
                $this->recordLog($apiKey, $request, 422, $started, ['error' => 'INVALID_RECIPIENT_PHONE']);

                return response()->json([
                    'status' => false,
                    'message' => "Nomor penerima tidak valid: {$rawNumber}",
                    'error_code' => 'INVALID_PHONE',
                ], 422);
            }

            foreach (BroadcastDispatcher::contactNumbers($phone) as $alias) {
                $contactAliases[$alias] = $phone;
            }
            $recipients[$phone] = [
                'phone' => $phone,
                'name' => 'Pelanggan '.substr($phone, -4),
                'custom' => [],
            ];
        }

        $contacts = Contact::where('workspace_id', $workspace->id)
            ->whereIn('phone', array_keys($contactAliases))
            ->get();

        foreach ($contacts as $contact) {
            $phone = $contactAliases[$contact->phone];
            if (! isset($recipients[$phone])) {
                continue;
            }
            if ($contact->is_blacklisted) {
                unset($recipients[$phone]);
            } else {
                $recipients[$phone]['name'] = $contact->name;
                $recipients[$phone]['custom'] = $contact->custom_fields ?? [];
            }
        }

        $totalRecipients = count($recipients);
        if ($totalRecipients === 0) {
            $this->recordLog($apiKey, $request, 422, $started, ['error' => 'NO_ELIGIBLE_RECIPIENTS']);

            return response()->json([
                'status' => false,
                'message' => 'Seluruh nomor penerima berada dalam daftar blokir (blacklist).',
                'error_code' => 'NO_ELIGIBLE_RECIPIENTS',
            ], 422);
        }

        if (! $subscription || ! $this->subscriptionService->canSend($workspace->id) || $subscription->remaining_message_quota < $totalRecipients) {
            $monthly = (int) ($subscription?->monthly_message_quota ?? 0);
            $remaining = (int) ($subscription?->remaining_message_quota ?? 0);
            $reason = $this->subscriptionService->getSendRestrictionReason($workspace->id)
                ?? 'Kuota pesan bulanan tidak mencukupi atau langganan tidak aktif.';
            $this->recordLog($apiKey, $request, 402, $started, ['recipients' => $totalRecipients, 'error' => 'QUOTA_EXHAUSTED']);

            return response()->json([
                'status' => false,
                'message' => $reason,
                'error_code' => 'QUOTA_EXHAUSTED',
            ], 402, $this->quotaHeaders($monthly, $remaining));
        }

        $dailyLimit = $subscription->effectiveDailyBroadcastLimit();
        if ($dailyLimit !== null && (int) $dailyLimit > 0) {
            $sentToday = Message::where('workspace_id', $workspace->id)
                ->whereNotNull('campaign_id')
                ->where('direction', 'outbound')
                ->whereDate('created_at', Carbon::today())
                ->count();

            if (($sentToday + $totalRecipients) > (int) $dailyLimit) {
                $remainingDaily = max(0, (int) $dailyLimit - $sentToday);
                $this->recordLog($apiKey, $request, 422, $started, ['recipients' => $totalRecipients, 'error' => 'DAILY_BROADCAST_LIMIT']);

                return response()->json([
                    'status' => false,
                    'message' => "Batas broadcast harian ({$dailyLimit} pesan/hari) tidak mencukupi. Sisa hari ini: {$remainingDaily} pesan.",
                    'error_code' => 'DAILY_BROADCAST_LIMIT',
                ], 422);
            }
        }

        $mediaUrl = $validated['media_url'] ?? null;
        $isDoc = ! empty($mediaUrl) && (bool) preg_match('/\.(pdf|docx?|xlsx?)$/i', parse_url($mediaUrl, PHP_URL_PATH) ?? '');
        $scheduleTime = ! empty($validated['scheduled_at']) ? Carbon::parse($validated['scheduled_at']) : Carbon::now();

        $campaign = DB::transaction(function () use ($workspace, $device, $campaignName, $validated, $mediaUrl, $totalRecipients, $minDelay, $maxDelay, $scheduleTime, $recipients, $isDoc): Campaign {
            $campaign = Campaign::create([
                'workspace_id' => $workspace->id,
                'device_id' => $device->id,
                'name' => $campaignName,
                'message' => $validated['message'],
                'media_url' => $mediaUrl,
                'total_recipients' => $totalRecipients,
                'sent_count' => 0,
                'failed_count' => 0,
                'min_delay_seconds' => $minDelay,
                'max_delay_seconds' => $maxDelay,
                'status' => 'scheduled',
                'scheduled_at' => $scheduleTime,
                'completed_at' => null,
            ]);

            foreach ($recipients as $recipient) {
                $personalized = $this->throttleService->resolveSpintax($validated['message']);
                $placeholders = array_merge([
                    'nama' => $recipient['name'],
                    'nomor' => $recipient['phone'],
                ], $recipient['custom']);
                $personalized = $this->throttleService->replacePlaceholders($personalized, $placeholders);

                Message::create([
                    'workspace_id' => $workspace->id,
                    'device_id' => $device->id,
                    'campaign_id' => $campaign->id,
                    'direction' => 'outbound',
                    'receiver_number' => $recipient['phone'],
                    'message_type' => ! empty($mediaUrl) ? ($isDoc ? 'document' : 'media') : 'text',
                    'content' => $personalized,
                    'media_url' => $mediaUrl,
                    'status' => 'pending',
                    'scheduled_at' => $scheduleTime,
                ]);
            }

            return $campaign;
        });

        $apiKey->update(['last_used_at' => now()]);
        $this->recordLog($apiKey, $request, 201, $started, [
            'campaign_id' => $campaign->id,
            'recipients_count' => $totalRecipients,
            'device_id' => $device->id,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Kampanye broadcast berhasil dijadwalkan.',
            'data' => [
                'campaign_id' => $campaign->id,
                'name' => $campaign->name,
                'device_id' => $device->id,
                'total_recipients' => $totalRecipients,
                'min_delay' => $minDelay,
                'max_delay' => $maxDelay,
                'status' => $campaign->status,
                'scheduled_at' => $scheduleTime->toIso8601String(),
            ],
        ], 201, $this->quotaHeaders((int) $subscription->monthly_message_quota, (int) $subscription->remaining_message_quota));
    }
}
