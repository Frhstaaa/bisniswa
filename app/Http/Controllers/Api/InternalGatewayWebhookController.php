<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Device;
use App\Models\Message;
use App\Services\AutoReplyService;
use App\Services\WhatsApp\MessageTracker;
use App\Services\WhatsApp\WebhookDispatcher;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InternalGatewayWebhookController extends Controller
{
    public function __construct(
        protected AutoReplyService $autoReplyService,
        private MessageTracker $tracker,
        private WebhookDispatcher $webhookDispatcher,
    ) {}

    public function messageStatus(Request $request): JsonResponse
    {
        if (! $this->verifySecret($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'device_id' => 'required|integer',
            'message_id' => 'required|string|max:191',
            'status' => 'required|in:sent,delivered,read,failed',
            'error' => 'nullable|string|max:1000',
        ]);
        $device = Device::findOrFail($data['device_id']);
        $found = $this->tracker->receipt($device, $data['message_id'], $data['status'], $data['error'] ?? null);

        if ($found) {
            $this->webhookDispatcher->dispatch($device->workspace_id, 'message.status', [
                'device_id' => $device->id,
                'external_id' => $data['message_id'],
                'status' => $data['status'],
                'error' => $data['error'] ?? null,
            ]);
        }

        return response()->json(['success' => $found], $found ? 200 : 404);
    }

    protected function verifySecret(Request $request): bool
    {
        $secret = (string) $request->header('X-Internal-Secret', '');
        $expected = (string) config('services.whatsapp_node.secret', '');

        if ($expected === '' || $expected === 'internal_secret_token' || $secret === '') {
            return false;
        }

        return hash_equals($expected, $secret);
    }

    /**
     * Webhook for device status & QR changes from Node Gateway
     */
    public function deviceStatusWebhook(Request $request): JsonResponse
    {
        if (! $this->verifySecret($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $deviceId = $request->input('device_id');
        $device = Device::find($deviceId);

        if (! $device) {
            return response()->json(['error' => 'Device not found'], 404);
        }

        $updates = [];

        if ($request->has('status')) {
            $updates['status'] = $request->input('status');
        }

        if ($request->has('qr_code')) {
            $updates['qr_code'] = $request->input('qr_code');
        }

        if ($request->has('phone_number') && ! empty($request->input('phone_number'))) {
            $updates['phone_number'] = $request->input('phone_number');
        }

        if ($request->input('status') === 'connected') {
            $phoneToCheck = $updates['phone_number'] ?? $device->phone_number;
            if (! empty($phoneToCheck)) {
                $conflictingDevice = Device::where('id', '!=', $device->id)
                    ->where('workspace_id', '!=', $device->workspace_id)
                    ->where('status', 'connected')
                    ->where('phone_number', $phoneToCheck)
                    ->first();

                if ($conflictingDevice) {
                    Log::warning("Cross-Tenant Phone Conflict: Device {$deviceId} (Workspace {$device->workspace_id}) attempted to connect with {$phoneToCheck}, but it is already active on Device {$conflictingDevice->id} (Workspace {$conflictingDevice->workspace_id}). Rejecting connection.");

                    $device->update([
                        'status' => 'disconnected',
                        'qr_code' => null,
                    ]);

                    return response()->json([
                        'success' => false,
                        'error' => 'PHONE_CONFLICT',
                        'message' => 'Nomor WhatsApp sudah aktif di workspace/tenant lain.',
                    ], 409);
                }
            }

            $updates['qr_code'] = null;
            $updates['last_connected_at'] = Carbon::now();
            if ($request->has('battery_level')) {
                $updates['battery_level'] = $request->input('battery_level');
            }
        }

        if (! empty($updates)) {
            $device->update($updates);
            Log::info("Device {$deviceId} status updated via Gateway Webhook: {$device->status}");

            if (in_array($device->status, ['connected', 'disconnected'], true)) {
                $this->webhookDispatcher->dispatch($device->workspace_id, "device.{$device->status}", [
                    'device_id' => $device->id,
                    'name' => $device->name,
                    'phone_number' => $device->phone_number,
                    'status' => $device->status,
                ]);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Webhook for receiving incoming WhatsApp messages from customers
     */
    public function receiveMessageWebhook(Request $request): JsonResponse
    {
        if (! $this->verifySecret($request)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $deviceId = $request->input('device_id');
        $sender = $request->input('sender') ?? $request->input('from');
        $body = $request->input('message') ?? $request->input('text');
        $senderName = $request->input('sender_name') ?? $request->input('push_name') ?? $request->input('from_name');
        $mediaUrl = $request->input('media_url');

        if (! $deviceId || ! $sender || ($body === null && empty($mediaUrl))) {
            return response()->json(['error' => 'Invalid payload'], 400);
        }

        $device = Device::find($deviceId);
        if (! $device) {
            return response()->json(['error' => 'Device not found'], 404);
        }

        $workspaceId = $device->workspace_id;

        if (! $device->workspace || ! $device->workspace->is_active) {
            return response()->json(['error' => 'Workspace inactive or not found'], 403);
        }

        $messageContent = $body ?? ($mediaUrl ? '[Media File]' : '');

        $incoming = Message::where('workspace_id', $workspaceId)
            ->where('device_id', $device->id)
            ->where('direction', 'inbound')
            ->where('receiver_number', $sender);
        $recentDuplicate = $request->filled('message_id')
            ? $incoming->where('external_id', $request->input('message_id'))->first()
            : $incoming->where('content', $messageContent)->where('created_at', '>=', now()->subSeconds(10))->first();

        if ($recentDuplicate) {
            Log::info("Ignored duplicate inbound message from {$sender} for Device {$device->id}");

            return response()->json([
                'success' => true,
                'message_id' => $recentDuplicate->id,
                'duplicate' => true,
            ]);
        }

        // Save incoming message to Live Chat Inbox
        $message = Message::create([
            'workspace_id' => $workspaceId,
            'device_id' => $device->id,
            'direction' => 'inbound',
            'external_id' => $request->input('message_id'),
            'receiver_number' => $sender,
            'message_type' => ! empty($mediaUrl) ? 'media' : 'text',
            'content' => $messageContent,
            'media_url' => $mediaUrl,
            'status' => 'delivered',
            'sent_at' => Carbon::now(),
        ]);

        if (! $request->boolean('is_group')) {
            $this->tracker->reply($message, $request->input('quoted_id'), $request->integer('sent_timestamp') ?: null);
        }

        // Auto-save to contacts without overwriting manually edited contact names
        $cleanDigits = preg_replace('/[^0-9]/', '', $sender);
        if (strlen($cleanDigits) >= 8 && strlen($cleanDigits) <= 15 && ! str_contains($sender, '@g.us') && ! str_contains($sender, '@broadcast') && ! str_contains($sender, '@lid')) {
            $contactName = ! empty($senderName) ? trim($senderName) : 'Pelanggan '.substr($sender, -4);
            $contact = Contact::firstOrCreate(
                ['workspace_id' => $workspaceId, 'phone' => $sender],
                ['name' => $contactName]
            );
            if (! empty($senderName) && ($contact->name === '' || str_starts_with($contact->name, 'Pelanggan '))) {
                $contact->update(['name' => trim($senderName)]);
            }
        }

        Log::info("Inbound WhatsApp message from {$sender} recorded for Workspace {$workspaceId}");

        $this->webhookDispatcher->dispatch($workspaceId, 'message.received', [
            'message_id' => $message->id,
            'external_id' => $message->external_id,
            'device_id' => $device->id,
            'sender' => $sender,
            'sender_name' => $senderName,
            'message' => $messageContent,
            'media_url' => $mediaUrl,
            'is_group' => $request->boolean('is_group'),
        ]);

        // Automatically trigger Auto-Reply / Gemini AI bot with personalization
        $replyResult = null;
        try {
            $replyResult = $this->autoReplyService->handleInboundMessage($device, $sender, $body, $senderName);
        } catch (\Throwable $e) {
            Log::error("Failed executing auto-reply for {$sender}: {$e->getMessage()}");
        }

        return response()->json([
            'success' => true,
            'message_id' => $message->id,
            'auto_reply' => $replyResult,
        ]);
    }
}
