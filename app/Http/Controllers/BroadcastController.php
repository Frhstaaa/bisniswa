<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Device;
use App\Models\Message;
use App\Models\Subscription;
use App\Rules\SafePublicUrlRule;
use App\Services\Billing\SubscriptionService;
use App\Services\WhatsApp\AntiBanThrottleService;
use App\Services\WhatsApp\BroadcastDispatcher;
use App\Traits\HasWorkspaceContext;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BroadcastController extends Controller
{
    use HasWorkspaceContext;

    public function __construct(
        protected AntiBanThrottleService $throttleService,
        protected BroadcastDispatcher $dispatcher,
        protected SubscriptionService $subscriptionService
    ) {}

    public function index(Request $request): Response
    {
        $workspace = $this->getWorkspace($request);

        $devices = Device::where('workspace_id', $workspace->id)
            ->where('status', 'connected')
            ->get();

        if ($devices->isEmpty()) {
            $devices = Device::where('workspace_id', $workspace->id)->get();
        }

        $campaigns = Campaign::with('device')
            ->where('workspace_id', $workspace->id)
            ->latest('id')
            ->get();

        $groups = ContactGroup::where('workspace_id', $workspace->id)
            ->withCount('contacts')
            ->orderBy('name')
            ->get();

        $subscription = Subscription::where('workspace_id', $workspace->id)->first();

        return Inertia::render('Broadcast/Index', [
            'workspace' => $workspace,
            'devices' => $devices,
            'campaigns' => $campaigns,
            'groups' => $groups,
            'subscription' => $subscription,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $workspace = $this->getWorkspace($request);
        $subscription = Subscription::with('plan')->where('workspace_id', $workspace->id)->first();

        $restriction = $this->subscriptionService->getSendRestrictionReason($workspace->id);
        if ($restriction !== null) {
            return redirect()->back()
                ->with('error', $restriction)
                ->withErrors(['recipients_raw' => $restriction]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'device_id' => [
                'required',
                Rule::exists('devices', 'id')->where('workspace_id', $workspace->id),
            ],
            'message' => 'required|string|max:4096',
            'target_type' => 'required|in:manual,group',
            'group_id' => [
                'required_if:target_type,group',
                'nullable',
                Rule::exists('contact_groups', 'id')->where('workspace_id', $workspace->id),
            ],
            'recipients_raw' => 'required_if:target_type,manual|nullable|string',
            'media_url' => ['nullable', 'url', 'max:500', new SafePublicUrlRule],
            'media_file' => 'nullable|file|mimes:jpeg,png,jpg,webp,gif,pdf,doc,docx,xls,xlsx|max:25600',
            'min_delay' => 'required|integer|min:3|max:60',
            'max_delay' => 'required|integer|gte:min_delay|max:120',
            'schedule_option' => 'required|in:now,scheduled',
            'scheduled_at' => 'required_if:schedule_option,scheduled|nullable|date|after:now',
        ], [
            'name.required' => 'Nama kampanye wajib diisi.',
            'device_id.required' => 'Perangkat gateway WhatsApp wajib dipilih.',
            'message.required' => 'Isi pesan broadcast wajib diisi.',
            'group_id.required_if' => 'Grup kontak tujuan wajib dipilih.',
            'recipients_raw.required_if' => 'Daftar nomor penerima wajib diisi.',
            'max_delay.gte' => 'Jeda maksimal harus lebih besar atau sama dengan jeda minimal.',
            'scheduled_at.required_if' => 'Tanggal dan waktu jadwal wajib diisi.',
            'scheduled_at.after' => 'Waktu penjadwalan harus lebih dari waktu saat ini.',
        ]);

        $recipients = [];

        if ($validated['target_type'] === 'group' && ! empty($validated['group_id'])) {
            $contacts = Contact::where('workspace_id', $workspace->id)
                ->where('group_id', $validated['group_id'])
                ->where('is_blacklisted', false)
                ->get();

            foreach ($contacts as $c) {
                $recipients[] = [
                    'phone' => $c->phone,
                    'name' => $c->name,
                    'custom' => $c->custom_fields ?? [],
                ];
            }
        } else {
            $contactNumbers = [];
            foreach (preg_split('/[\r\n,]+/', (string) ($validated['recipients_raw'] ?? '')) as $number) {
                $number = trim($number);
                if ($number === '') {
                    continue;
                }
                $raw = preg_replace('/[\s-]/', '', $number);
                if (! preg_match('/^\+?[0-9]{8,15}$/D', $raw)) {
                    return back()->withErrors(['recipients_raw' => 'Gunakan nomor WhatsApp yang valid (8–15 digit).']);
                }

                $raw = ltrim($raw, '+');
                if (str_starts_with($raw, '0')) {
                    $raw = '62'.substr($raw, 1);
                } elseif (! str_starts_with($raw, '62') && strlen($raw) <= 12) {
                    $raw = '62'.$raw;
                }
                if (strlen($raw) > 15 || str_starts_with($raw, '620')) {
                    return back()->withErrors(['recipients_raw' => 'Format nomor WhatsApp tidak valid.']);
                }
                $phone = '+'.$raw;
                foreach (BroadcastDispatcher::contactNumbers($phone) as $alias) {
                    $contactNumbers[$alias] = $phone;
                }
                $recipients[$phone] = ['phone' => $phone, 'name' => 'Pelanggan '.substr($phone, -4), 'custom' => []];
            }

            $contacts = Contact::where('workspace_id', $workspace->id)->whereIn('phone', array_keys($contactNumbers))->get();
            foreach ($contacts as $contact) {
                $phone = $contactNumbers[$contact->phone];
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
        }

        $totalRecipients = count($recipients);

        if ($totalRecipients === 0) {
            return redirect()->back()->withErrors(['recipients_raw' => 'Pilih minimal satu penerima yang tidak diblokir.']);
        }

        if ($subscription && $subscription->remaining_message_quota < $totalRecipients) {
            return redirect()->back()->withErrors(['recipients_raw' => "Sisa kuota pesan ({$subscription->remaining_message_quota}) tidak mencukupi untuk broadcast ({$totalRecipients} nomor)."]);
        }

        $dailyLimit = $subscription?->effectiveDailyBroadcastLimit();
        if ($dailyLimit !== null && (int) $dailyLimit > 0) {
            $sentToday = Message::where('workspace_id', $workspace->id)
                ->whereNotNull('campaign_id')
                ->where('direction', 'outbound')
                ->whereDate('created_at', Carbon::today())
                ->count();

            if (($sentToday + $totalRecipients) > (int) $dailyLimit) {
                $remainingDaily = max(0, (int) $dailyLimit - $sentToday);

                return redirect()->back()->withErrors([
                    'recipients_raw' => "Batas broadcast harian paket Anda ({$dailyLimit} pesan/hari) tidak mencukupi. Sisa kuota hari ini: {$remainingDaily} pesan.",
                ]);
            }
        }

        // Handle Unggah Media (Foto / Dokumen PDF) atau URL Eksternal
        $mediaUrl = $validated['media_url'] ?? null;
        $mediaFilename = null;

        if ($request->hasFile('media_file')) {
            $file = $request->file('media_file');
            $mediaFilename = $file->getClientOriginalName();
            $allowedExtensions = ['jpeg', 'jpg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
            $detectedExtension = strtolower((string) ($file->extension() ?: $file->getClientOriginalExtension()));
            $extension = in_array($detectedExtension, $allowedExtensions, true) ? $detectedExtension : 'bin';
            $safeName = (Str::slug(pathinfo($mediaFilename, PATHINFO_FILENAME)) ?: 'media').'-'.Str::random(8).'.'.$extension;

            $uploadDir = public_path('uploads/broadcasts');
            if (! file_exists($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }

            $file->move($uploadDir, $safeName);

            $root = rtrim($request->root() ?: config('app.url', 'https://mardirawa.frahesta.com'), '/');
            $mediaUrl = $root.'/uploads/broadcasts/'.$safeName;
        } elseif (! empty($mediaUrl)) {
            $mediaFilename = basename(parse_url($mediaUrl, PHP_URL_PATH) ?? 'lampiran');
        }

        $isDoc = ! empty($mediaUrl) && (
            str_ends_with(strtolower($mediaUrl), '.pdf') ||
            str_ends_with(strtolower($mediaUrl), '.doc') ||
            str_ends_with(strtolower($mediaUrl), '.docx') ||
            str_ends_with(strtolower($mediaUrl), '.xls') ||
            str_ends_with(strtolower($mediaUrl), '.xlsx')
        );

        $isScheduled = ($validated['schedule_option'] === 'scheduled' && ! empty($validated['scheduled_at']));
        $scheduleTime = $isScheduled ? Carbon::parse($validated['scheduled_at']) : Carbon::now();

        $campaign = DB::transaction(function () use ($workspace, $validated, $mediaUrl, $totalRecipients, $scheduleTime, $recipients, $isDoc): Campaign {
            $campaign = Campaign::create([
                'workspace_id' => $workspace->id,
                'device_id' => $validated['device_id'],
                'name' => $validated['name'],
                'message' => $validated['message'],
                'media_url' => $mediaUrl,
                'total_recipients' => $totalRecipients,
                'sent_count' => 0,
                'failed_count' => 0,
                'min_delay_seconds' => $validated['min_delay'],
                'max_delay_seconds' => $validated['max_delay'],
                'status' => 'scheduled',
                'scheduled_at' => $scheduleTime,
                'completed_at' => null,
            ]);

            $first = true;
            foreach ($recipients as $recipient) {
                $personalized = $this->throttleService->resolveSpintax($validated['message']);
                $placeholders = array_merge([
                    'nama' => $recipient['name'],
                    'nomor' => $recipient['phone'],
                ], $recipient['custom']);

                $personalized = $this->throttleService->replacePlaceholders($personalized, $placeholders);

                Message::create([
                    'workspace_id' => $workspace->id,
                    'device_id' => $validated['device_id'],
                    'campaign_id' => $campaign->id,
                    'direction' => 'outbound',
                    'receiver_number' => $recipient['phone'],
                    'message_type' => ! empty($mediaUrl) ? ($isDoc ? 'document' : 'media') : 'text',
                    'content' => $personalized,
                    'media_url' => $mediaUrl,
                    'status' => 'queued',
                    'scheduled_at' => $first ? $scheduleTime : null,
                ]);
                $first = false;
            }

            return $campaign;
        });

        if ($isScheduled) {
            return back()->with('success', "Kampanye '{$campaign->name}' dijadwalkan pada {$scheduleTime->format('d M Y, H:i')} WIB untuk {$totalRecipients} penerima.");
        }

        $this->dispatcher->sendNext($campaign, $mediaFilename);
        $campaign->refresh();
        if ($campaign->status === 'failed') {
            return back()->with('error', $campaign->messages()->first()->error_message);
        }

        return back()->with('success', $campaign->status === 'completed'
            ? "Kampanye '{$campaign->name}' berhasil dikirim."
            : "Kampanye '{$campaign->name}' sedang diproses untuk {$totalRecipients} penerima.");
    }

    public function togglePause(Request $request, int $id): RedirectResponse
    {
        $workspace = $this->getWorkspace($request);
        $campaign = Campaign::where('workspace_id', $workspace->id)->findOrFail($id);

        if ($campaign->status === 'scheduled') {
            $campaign->update(['status' => 'paused']);
            $msg = 'Kampanye broadcast berhasil dijeda (paused).';
        } elseif ($campaign->status === 'paused') {
            $campaign->update(['status' => 'scheduled']);
            $msg = 'Kampanye broadcast dilanjutkan kembali (resumed).';
        } else {
            $msg = 'Status kampanye tidak dapat diubah.';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function exportCsv(Request $request, int $id): StreamedResponse
    {
        $workspace = $this->getWorkspace($request);
        $campaign = Campaign::where('workspace_id', $workspace->id)->findOrFail($id);
        $messages = Message::where('campaign_id', $campaign->id)->get();

        $sanitizeFormula = static function (?string $value): string {
            if ($value === null || $value === '') {
                return '';
            }
            if (in_array($value[0], ['=', '+', '-', '@'], true)) {
                return "'".$value;
            }

            return $value;
        };

        return response()->streamDownload(function () use ($messages, $sanitizeFormula) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Nomor WhatsApp', 'Status', 'Isi Pesan', 'Waktu Pengiriman']);

            foreach ($messages as $msg) {
                fputcsv($handle, [
                    $sanitizeFormula($msg->receiver_number),
                    strtoupper($msg->status),
                    $sanitizeFormula($msg->content),
                    $msg->sent_at ? $msg->sent_at->format('Y-m-d H:i:s') : '-',
                ]);
            }
            fclose($handle);
        }, 'Laporan_Broadcast_'.Str::slug($campaign->name).'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }
}
