<?php

namespace App\Services\WhatsApp;

use App\Models\Device;
use App\Models\Message;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MessageTracker
{
    public function receipt(Device $device, string $externalId, string $status, ?string $error = null, ?int $timestamp = null): bool
    {
        if ($externalId === '' || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return false;
        }

        return DB::transaction(function () use ($device, $externalId, $status, $error, $timestamp): bool {
            $message = Message::where('workspace_id', $device->workspace_id)
                ->where('device_id', $device->id)->where('direction', 'outbound')
                ->where('external_id', $externalId)->lockForUpdate()->first();
            if (! $message) {
                return false;
            }

            if ($status === 'sent' || $message->status === 'failed') {
                return true;
            }

            $time = $timestamp ? Carbon::createFromTimestamp($timestamp, config('app.timezone')) : now();
            if ($status === 'failed') {
                if ($message->read_at || $message->delivered_at || $message->replied_at || $message->status === 'read') {
                    return true;
                }

                $message->failed_at = $time;
                $message->error_message = $error ?: 'WhatsApp melaporkan pengiriman gagal.';
                if ($message->campaign_id) {
                    $message->campaign()->where('workspace_id', $device->workspace_id)->where('sent_count', '>', 0)
                        ->decrement('sent_count', 1, ['failed_count' => DB::raw('failed_count + 1')]);
                    $campaign = $message->campaign;
                    if ($campaign?->completed_at) {
                        $campaign->update(['status' => $campaign->sent_count ? 'partially_delivered' : 'failed']);
                    }
                }
            } elseif ($status === 'read') {
                $message->read_at ??= $time;
            } else {
                $message->delivered_at ??= $time;
            }

            $message->status = $message->read_at || $message->status === 'read' ? 'read' : $status;
            $message->save();

            return true;
        });
    }

    public function reply(Message $incoming, ?string $quotedId, ?int $timestamp = null): void
    {
        $time = $timestamp ? Carbon::createFromTimestamp($timestamp, config('app.timezone')) : now();
        $phone = $incoming->receiver_number;
        $query = Message::where('workspace_id', $incoming->workspace_id)
            ->where('device_id', $incoming->device_id)->where('direction', 'outbound')
            ->whereIn('receiver_number', [$phone, '+'.ltrim($phone, '+'), ltrim($phone, '+')])
            ->whereIn('status', ['sent', 'delivered', 'read']);

        if ($quotedId) {
            $query->where('external_id', $quotedId);
        } else {
            $query->whereBetween('sent_at', [$time->copy()->subDay(), $time]);
        }

        $target = $query->latest('sent_at')->latest('id')->first();
        if ($target) {
            Message::whereKey($target->id)->whereNull('replied_at')->update([
                'replied_at' => $time,
                'reply_quoted' => (bool) $quotedId,
            ]);
        }
    }
}
