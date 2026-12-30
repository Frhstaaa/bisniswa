<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\Device;
use App\Models\Webhook;
use App\Rules\SafePublicUrlRule;
use App\Services\WhatsApp\WebhookDispatcher;
use App\Traits\HasWorkspaceContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApiController extends Controller
{
    use HasWorkspaceContext;

    public function index(Request $request): Response
    {
        $workspace = $this->getWorkspace($request);

        $apiKeys = ApiKey::with('device')->where('workspace_id', $workspace->id)->latest('id')->get();
        $webhooks = Webhook::where('workspace_id', $workspace->id)->latest('id')->get();
        $devices = Device::where('workspace_id', $workspace->id)->orderByDesc('status')->get();

        $apiLogs = ApiRequestLog::where('workspace_id', $workspace->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (ApiRequestLog $log): array => [
                'id' => $log->id,
                'endpoint' => $log->endpoint,
                'method' => $log->method,
                'status_code' => $log->status_code,
                'latency_ms' => $log->latency_ms,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
                'payload_summary' => $log->payload_summary,
            ])
            ->values();

        $baseUrl = rtrim($request->root() ?: config('app.url', 'https://mardirawa.frahesta.com'), '/').'/api/v1';

        return Inertia::render('Api/Index', [
            'workspace' => $workspace,
            'apiKeys' => $apiKeys,
            'webhooks' => $webhooks,
            'devices' => $devices,
            'apiLogs' => $apiLogs,
            'baseUrl' => $baseUrl,
        ]);
    }

    public function generateApiKey(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'device_id' => 'nullable|integer|exists:devices,id',
            'ip_whitelist' => 'nullable|string|max:500',
        ]);

        $workspace = $this->getWorkspace($request);
        $deviceId = null;
        if (! empty($validated['device_id'])) {
            $device = Device::where('workspace_id', $workspace->id)->findOrFail($validated['device_id']);
            $deviceId = $device->id;
        }

        $ipWhitelist = null;
        if (! empty($validated['ip_whitelist'])) {
            $ips = array_values(array_filter(array_map('trim', explode(',', $validated['ip_whitelist']))));
            $validIps = array_values(array_filter($ips, static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false));
            $ipWhitelist = ! empty($validIps) ? $validIps : null;
        }

        $plainKey = 'bk_live_'.Str::random(32);
        $keyHash = hash('sha256', $plainKey);

        ApiKey::create([
            'workspace_id' => $workspace->id,
            'device_id' => $deviceId,
            'name' => $validated['name'],
            'key_hash' => $keyHash,
            'prefix' => substr($plainKey, 0, 8),
            'scopes' => ['messages:send', 'devices:read', 'contacts:sync', 'broadcast:create'],
            'ip_whitelist' => $ipWhitelist,
        ]);

        return redirect()->back()->with('new_api_key', $plainKey);
    }

    public function deleteApiKey(Request $request, int $id): RedirectResponse
    {
        $workspace = $this->getWorkspace($request);
        $apiKey = ApiKey::where('workspace_id', $workspace->id)->findOrFail($id);
        $apiKey->delete();

        return redirect()->back()->with('success', 'API Key berhasil dihapus/dicabut.');
    }

    public function saveWebhook(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'url', 'max:500', new SafePublicUrlRule],
            'events' => ['nullable', 'array'],
            'events.*' => ['string', 'in:message.received,message.status,device.connected,device.disconnected'],
            'rotate_secret' => ['nullable', 'boolean'],
        ], [
            'url.required' => 'URL Webhook wajib diisi.',
            'url.url' => 'Format URL Webhook tidak valid.',
        ]);

        $workspace = $this->getWorkspace($request);
        $existing = Webhook::where('workspace_id', $workspace->id)->first();
        $secret = ($existing && ! empty($existing->secret) && ! $request->boolean('rotate_secret'))
            ? $existing->secret
            : Str::random(32);

        $events = ! empty($validated['events'])
            ? array_values(array_unique($validated['events']))
            : ['message.received', 'message.status', 'device.connected', 'device.disconnected'];

        Webhook::updateOrCreate(
            ['workspace_id' => $workspace->id],
            [
                'url' => $validated['url'],
                'secret' => $secret,
                'events' => $events,
                'is_active' => true,
            ]
        );

        return redirect()->back()->with('success', 'Endpoint Webhook berhasil disimpan.');
    }

    public function testWebhookPing(Request $request, WebhookDispatcher $webhookDispatcher): JsonResponse
    {
        $workspace = $this->getWorkspace($request);
        $webhook = Webhook::where('workspace_id', $workspace->id)->first();

        if (! $webhook || empty($webhook->url)) {
            return response()->json([
                'success' => false,
                'message' => 'Silakan konfigurasikan URL Webhook terlebih dahulu.',
            ], 422);
        }

        $result = $webhookDispatcher->sendToWebhook($webhook, 'ping.test', [
            'message' => 'Pengujian koneksi webhook dari dashboard SAPA.',
            'workspace_name' => $workspace->name,
        ]);

        return response()->json($result, $result['success'] ? 200 : 502);
    }

    public function downloadPostmanCollection(Request $request): StreamedResponse
    {
        $baseUrl = rtrim($request->root() ?: config('app.url', 'https://mardirawa.frahesta.com'), '/');

        $collection = [
            'info' => [
                'name' => 'SAPA Gateway & Broadcast Enterprise API',
                '_postman_id' => (string) Str::uuid(),
                'description' => 'Koleksi resmi endpoint REST API SAPA.',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => [
                'type' => 'bearer',
                'bearer' => [
                    [
                        'key' => 'token',
                        'value' => '{{apiKey}}',
                        'type' => 'string',
                    ],
                ],
            ],
            'variable' => [
                [
                    'key' => 'baseUrl',
                    'value' => $baseUrl,
                    'type' => 'string',
                ],
                [
                    'key' => 'apiKey',
                    'value' => 'bk_live_your_api_key_here',
                    'type' => 'string',
                ],
            ],
            'item' => [
                [
                    'name' => 'Cek Sisa Kuota & Status',
                    'request' => [
                        'method' => 'GET',
                        'header' => [
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/quota',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'quota'],
                        ],
                    ],
                ],
                [
                    'name' => 'Daftar Perangkat WhatsApp',
                    'request' => [
                        'method' => 'GET',
                        'header' => [
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/devices',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'devices'],
                        ],
                    ],
                ],
                [
                    'name' => 'Kirim Pesan Teks (OTP / Notifikasi)',
                    'request' => [
                        'method' => 'POST',
                        'header' => [
                            ['key' => 'Content-Type', 'value' => 'application/json'],
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'body' => [
                            'mode' => 'raw',
                            'raw' => json_encode([
                                'phone' => '+6281234567890',
                                'message' => 'Kode OTP Verifikasi Anda: 918234. Jangan berikan kepada siapapun.',
                                'device_id' => 1,
                            ], JSON_PRETTY_PRINT),
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/messages/send',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'messages', 'send'],
                        ],
                    ],
                ],
                [
                    'name' => 'Kirim Pesan Media (PDF / Gambar)',
                    'request' => [
                        'method' => 'POST',
                        'header' => [
                            ['key' => 'Content-Type', 'value' => 'application/json'],
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'body' => [
                            'mode' => 'raw',
                            'raw' => json_encode([
                                'phone' => '+6281987654321',
                                'caption' => 'Faktur Tagihan Resmi SAPA #INV-290',
                                'media_url' => 'https://storage.kampus.ac.id/invoices/290.pdf',
                            ], JSON_PRETTY_PRINT),
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/messages/send-media',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'messages', 'send-media'],
                        ],
                    ],
                ],
                [
                    'name' => 'Cek Status Pengiriman Pesan',
                    'request' => [
                        'method' => 'GET',
                        'header' => [
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/messages/1',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'messages', '1'],
                        ],
                    ],
                ],
                [
                    'name' => 'Buat Kampanye Broadcast Massal',
                    'request' => [
                        'method' => 'POST',
                        'header' => [
                            ['key' => 'Content-Type', 'value' => 'application/json'],
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'body' => [
                            'mode' => 'raw',
                            'raw' => json_encode([
                                'campaign_name' => 'Pengumuman Ujian Semester',
                                'recipients' => ['+6281234567890', '+6281987654321'],
                                'message' => '{Halo|Hai|Selamat siang} Kak {{nama}}, jadwal ujian telah terbit.',
                                'min_delay' => 8,
                                'max_delay' => 18,
                            ], JSON_PRETTY_PRINT),
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/broadcast/create',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'broadcast', 'create'],
                        ],
                    ],
                ],
                [
                    'name' => 'Cek Status & Progres Broadcast',
                    'request' => [
                        'method' => 'GET',
                        'header' => [
                            ['key' => 'Accept', 'value' => 'application/json'],
                        ],
                        'url' => [
                            'raw' => '{{baseUrl}}/api/v1/broadcast/1',
                            'host' => ['{{baseUrl}}'],
                            'path' => ['api', 'v1', 'broadcast', '1'],
                        ],
                    ],
                ],
            ],
        ];

        return response()->streamDownload(function () use ($collection) {
            echo json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }, 'SAPA_Postman_Collection.json', [
            'Content-Type' => 'application/json',
        ]);
    }

    public function downloadDocs(Request $request): BinaryFileResponse|StreamedResponse
    {
        $baseUrl = rtrim($request->root() ?: config('app.url', 'https://mardirawa.frahesta.com'), '/');
        $cacheDir = storage_path('app/docs_cache');
        File::ensureDirectoryExists($cacheDir);

        $hash = md5($baseUrl.'|'.filemtime(resource_path('views/docs/bridging-pdf.blade.php')));
        $htmlPath = "{$cacheDir}/bridging_{$hash}.html";
        $pdfPath = "{$cacheDir}/bridging_{$hash}.pdf";

        if (! File::exists($pdfPath)) {
            $html = view('docs.bridging-pdf', ['baseUrl' => $baseUrl])->render();
            File::put($htmlPath, $html);

            Process::timeout(20)->run([
                'libreoffice',
                '--headless',
                '--infilter=HTML (StarWriter)',
                '--convert-to',
                'pdf',
                '--outdir',
                $cacheDir,
                $htmlPath,
            ]);
        }

        if (File::exists($pdfPath)) {
            return response()->download($pdfPath, 'SAPA_Panduan_Bridging_API.pdf', [
                'Content-Type' => 'application/pdf',
            ]);
        }

        $content = $this->getBridgingDocsMarkdown($baseUrl);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, 'SAPA_Dokumentasi_Bridging_API.md', [
            'Content-Type' => 'text/markdown; charset=UTF-8',
        ]);
    }

    protected function getBridgingDocsMarkdown(?string $baseUrl = null): string
    {
        $baseUrl = $baseUrl ?: rtrim(config('app.url', 'https://mardirawa.frahesta.com'), '/');

        return <<<MD
# DOKUMENTASI RESMI BRIDGING WHATSAPP GATEWAY API
**SAPA — Sistem Automisasi Pesan & Alert**
*Versi API: v1.0 (REST JSON over HTTP Bearer Token)*

---

## 1. PENDAHULUAN & ARSITEKTUR BRIDGING
SAPA API memungkinkan integrasi pengiriman pesan WhatsApp secara otomatis dari aplikasi client (seperti SIAKAD, SIMAK Kampus, ERP, CRM, POS Kasir, E-Commerce, maupun script backend kustom) ke nomor WhatsApp pelanggan atau mahasiswa.

### Alur Komunikasi:
1. **Aplikasi Klien** mengirim HTTP POST JSON dengan header `Authorization: Bearer <API_KEY>` ke endpoint SAPA.
2. **SAPA Gateway** memvalidasi kuota dan meneruskan pesan melalui server aktif (**Server 1 WhatsApp** atau **Server 2 WhatsApp**).
3. **Penerima** menerima pesan secara instan di aplikasi WhatsApp.
4. **Webhook (Opsional)**: Jika penerima membalas chat atau pesan telah sampai (*delivered*), server SAPA memancarkan HTTP POST balik ke URL Webhook aplikasi Anda.

---

## 2. KREDENSIAL & AUTENTIKASI

- **Base URL API**: `{$baseUrl}`
- **Format Header HTTP Wajib**:
  ```http
  Authorization: Bearer <API_KEY_ANDA>
  Content-Type: application/json
  Accept: application/json
  ```
- **API Key**: Token rahasia yang di-generate dari menu **Kredensial API & Webhook** (berawalan `bk_live_...`).

---

## 3. SPESIFIKASI ENDPOINT RESMI

### ENDPOINT 1: KIRIM PESAN TEKS (OTP, Notifikasi, Alert)
- **Method**: `POST`
- **URL**: `{$baseUrl}/api/v1/messages/send`
- **Catatan Routing**: Setiap API Key terikat secara eksklusif ke nomor WhatsApp & server yang Anda pilih saat pembuatan token di dashboard. Pesan otomatis dikirim melalui nomor tersebut tanpa wajib menyertakan `device_id`.

#### Parameter Request (JSON Body):
| Parameter | Tipe | Status | Keterangan |
| :--- | :--- | :--- | :--- |
| `phone` | string | **Wajib** | Nomor tujuan WhatsApp (`08xxx`, `628xxx`, atau `+628xxx`). |
| `message` | string | **Wajib** | Teks pesan (mendukung newline `\\n`, emoji, `*bold*`, `_italic_`). |
| `device_id` | integer | *Opsional* | ID perangkat pengirim (opsional, default ke nomor WA yang terikat pada API Key). |

#### Contoh Payload JSON:
```json
{
  "phone": "08386012467",
  "message": "Halo! Kode verifikasi Anda adalah *918234*. Berlaku selama 5 menit."
}
```

#### Contoh Response Sukses (HTTP 200 OK):
```json
{
  "status": true,
  "message": "Pesan berhasil diproses dan dikirim via Server 1 WhatsApp",
  "data": {
    "message_id": 142,
    "device_id": 6,
    "server": "server_1",
    "recipient": "+628386012467",
    "status": "delivered",
    "created_at": "2026-10-26T14:20:00+07:00"
  },
  "quota": {
    "monthly_total": 5000,
    "remaining": 4951,
    "used": 49,
    "percentage_remaining": 99.02
  }
}
```
*Response Header*:
- `X-Quota-Limit`: Batas total kuota bulanan (misal: `5000`).
- `X-Quota-Remaining`: Sisa saldo kuota aktif (misal: `4951`).
- `X-Quota-Used`: Jumlah kuota yang telah digunakan (misal: `49`).

---

### ENDPOINT 2: KIRIM MEDIA / DOKUMEN (Invoice PDF, Gambar, Surat)
- **Method**: `POST`
- **URL**: `{$baseUrl}/api/v1/messages/send` atau `{$baseUrl}/api/v1/messages/send-media`

#### Parameter Request (JSON Body):
| Parameter | Tipe | Status | Keterangan |
| :--- | :--- | :--- | :--- |
| `phone` | string | **Wajib** | Nomor tujuan WhatsApp. |
| `media_url` | string | **Wajib** | URL publik file dokumen atau gambar (PDF, JPG, PNG). |
| `message` / `caption` | string | *Opsional* | Teks pengantar yang menyertai file media. |
| `device_id` | integer | *Opsional* | ID perangkat pengirim tertentu. |

#### Contoh Payload JSON:
```json
{
  "phone": "08386012467",
  "media_url": "https://storage.kampus.ac.id/invoices/INV-2026-001.pdf",
  "message": "Yth. Budi Santoso, berikut terlampir Faktur Tagihan Resmi Pembayaran SPP #INV-2026-001."
}
```

---

### ENDPOINT 3: CEK SISA KUOTA & STATUS WORKSPACE
Gunakan endpoint ini untuk memantau sisa kuota, status masa aktif paket, dan ketersediaan perangkat WhatsApp tanpa perlu mengirim pesan.
- **Method**: `GET`
- **URL**: `{$baseUrl}/api/v1/quota` atau `{$baseUrl}/api/v1/status`

#### Contoh Response Sukses (HTTP 200 OK):
```json
{
  "status": true,
  "workspace": {
    "id": 7,
    "name": "SAPA Alert System"
  },
  "plan": {
    "name": "Starter Lite",
    "status": "active",
    "ends_at": "2026-11-25T08:41:36Z",
    "days_remaining": 29
  },
  "quota": {
    "monthly_total": 5000,
    "remaining": 4951,
    "used": 49,
    "percentage_remaining": 99.02,
    "can_send": true
  },
  "devices": {
    "total": 1,
    "connected": 1
  }
}
```

---

## 4. CONTOH KODE BRIDGING LINTAS BAHASA PEMROGRAMAN

### A. PHP / Laravel (Http Client)
```php
use Illuminate\\Support\\Facades\\Http;

\$response = Http::withToken('bk_live_your_api_key_here')
    ->acceptJson()
    ->post('{$baseUrl}/api/v1/messages/send', [
        'phone' => '08386012467',
        'message' => "Halo Kak Budi,\\nTagihan semester #INV-290 telah terbit dan siap dibayar.",
    ]);

if (\$response->successful()) {
    \$result = \$response->json();
}
```

### B. PHP Native (cURL)
```php
<?php
\$payload = json_encode([
    'phone' => '08386012467',
    'message' => 'Pesanan #INV-290 telah kami proses dan segera dikirim.',
]);

\$ch = curl_init('{$baseUrl}/api/v1/messages/send');
curl_setopt_array(\$ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => \$payload,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer bk_live_your_api_key_here',
        'Content-Type: application/json',
        'Accept: application/json',
    ],
]);

\$response = curl_exec(\$ch);
curl_close(\$ch);
echo \$response;
```

### C. Node.js (Axios)
```javascript
import axios from 'axios';

async function sendNotification(phone, message) {
  const res = await axios.post(
    '{$baseUrl}/api/v1/messages/send',
    { phone, message },
    {
      headers: {
        'Authorization': 'Bearer bk_live_your_api_key_here',
        'Content-Type': 'application/json',
      },
    }
  );
  return res.data;
}

sendNotification('08386012467', 'Halo dari Node.js!');
```

### D. Python (Requests)
```python
import requests

url = "{$baseUrl}/api/v1/messages/send"
headers = {
    "Authorization": "Bearer bk_live_your_api_key_here",
    "Content-Type": "application/json",
}
payload = {
    "phone": "08386012467",
    "message": "Pemberitahuan: Jadwal Sidang telah dijadwalkan pada hari Kamis pkl 09:00 WIB.",
}

response = requests.post(url, json=payload, headers=headers)
print(response.status_code, response.json())
```

### E. cURL (Terminal / Bash)
```bash
curl -X POST {$baseUrl}/api/v1/messages/send \\
  -H "Authorization: Bearer bk_live_your_api_key_here" \\
  -H "Content-Type: application/json" \\
  -d '{
    "phone": "08386012467",
    "message": "Testing bridging WhatsApp API dari cURL."
  }'
```

---

## 5. SPESIFIKASI WEBHOOK MASUK (TWO-WAY BRIDGING)
Daftarkan URL callback aplikasi Anda di menu **Kredensial API & Webhook** untuk menerima event realtime:

### 1. Event Chat Balasan Masuk (`message.inbound`)
```json
{
  "event": "message.inbound",
  "sender": "+628386012467",
  "message": "Halo admin, saya ingin konfirmasi pembayaran.",
  "timestamp": "2026-10-26T14:20:00Z"
}
```

### 2. Event Laporan Terkirim (`message.delivered`)
```json
{
  "event": "message.delivered",
  "message_id": 142,
  "timestamp": "2026-10-26T14:20:02Z"
}
```

---

## 6. TABEL KODE STATUS HTTP
- `200 OK`: Pesan berhasil diproses dan dikirim ke server WhatsApp.
- `401 Unauthorized`: API Key hilang, salah, atau telah dihapus.
- `402 Payment Required`: Kuota pesan habis atau langganan kedaluwarsa.
- `422 Unprocessable Entity`: Parameter `phone`/`message` kosong atau tidak ada perangkat WhatsApp yang sedang berstatus `connected`.
- `429 Too Many Requests`: Melebihi batas rate limit 60 request/menit.
- `500 Internal Server Error`: Kendala timeout jaringan gateway.

---

## 7. REKOMENDASI PRODUKSI (BEST PRACTICES)
1. **Gunakan Queue / Background Jobs**: Bungkus proses pengiriman WhatsApp ke antrean latar belakang (Laravel Queue, BullMQ, Celery) agar proses transaksi utama pengguna tidak terhambat.
2. **Jitter Delay (Anti-Ban)**: Jika mengirim pesan dalam jumlah banyak, berikan jeda acak 8–18 detik antar nomor agar ritme pengiriman menyerupai interaksi manusia asli.
3. **Sanitasi Nomor**: Pastikan karakter spasi, strip, atau tanda kurung telah dihilangkan sebelum data dikirim ke API.

---
*Diterbitkan oleh SAPA Alert System — 2026.*
MD;
    }
}
