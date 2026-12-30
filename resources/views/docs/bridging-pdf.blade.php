<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Panduan Bridging WhatsApp Gateway API — SAPA</title>
<style>
    @page {
        size: A4 portrait;
        margin: 16mm 16mm 16mm 16mm;
    }
    body {
        font-family: "Liberation Sans", "DejaVu Sans", Arial, sans-serif;
        font-size: 10pt;
        line-height: 1.5;
        color: #1e293b;
        margin: 0;
        padding: 0;
    }
    table.hero-tbl {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
    }
    table.hero-tbl td {
        background-color: #0f172a;
        color: #ffffff;
        padding: 16px 20px;
        border-left: 6px solid #1e50ff;
    }
    .hero-badge {
        font-size: 8pt;
        font-weight: bold;
        color: #93c5fd;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        margin-bottom: 4px;
    }
    .hero-title {
        font-size: 16pt;
        font-weight: bold;
        color: #ffffff;
        margin: 0 0 4px 0;
    }
    .hero-sub {
        font-size: 9.5pt;
        color: #cbd5e1;
        margin: 0;
    }
    table.meta-grid {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 14px;
        table-layout: fixed;
    }
    table.meta-grid td {
        width: 33.33%;
        background-color: #f8fafc;
        border: 1px solid #cbd5e1;
        padding: 8px 10px;
        vertical-align: top;
    }
    .meta-label {
        font-size: 7.5pt;
        text-transform: uppercase;
        font-weight: bold;
        color: #64748b;
        margin-bottom: 2px;
    }
    .meta-val {
        font-size: 9pt;
        font-weight: bold;
        color: #0f172a;
        word-wrap: break-word;
    }
    h2 {
        font-size: 11.5pt;
        font-weight: bold;
        color: #0f172a;
        border-bottom: 2px solid #1e50ff;
        padding-bottom: 3px;
        margin: 14px 0 8px 0;
        page-break-after: avoid;
    }
    h3 {
        font-size: 10pt;
        font-weight: bold;
        color: #1e293b;
        margin: 10px 0 4px 0;
        page-break-after: avoid;
    }
    p {
        margin: 0 0 7px 0;
    }
    ul, ol {
        margin: 0 0 8px 0;
        padding-left: 18px;
    }
    li {
        margin-bottom: 3px;
    }
    table.note-tbl {
        width: 100%;
        border-collapse: collapse;
        margin: 8px 0 12px 0;
    }
    table.note-tbl td {
        background-color: #eff6ff;
        border: 1px solid #bfdbfe;
        border-left: 4px solid #1e50ff;
        padding: 8px 12px;
        font-size: 9pt;
        color: #1e3a8a;
    }
    table.ep-tbl {
        width: 100%;
        border-collapse: collapse;
        margin: 6px 0 10px 0;
    }
    table.ep-tbl td.ep-head {
        background-color: #f1f5f9;
        border: 1px solid #cbd5e1;
        padding: 7px 10px;
        font-family: "Liberation Mono", "DejaVu Sans Mono", monospace;
        font-size: 9pt;
        font-weight: bold;
        color: #0f172a;
    }
    .badge-post {
        background-color: #1e50ff;
        color: #ffffff;
        padding: 2px 6px;
        font-size: 8pt;
        font-weight: bold;
        margin-right: 6px;
    }
    .badge-get {
        background-color: #059669;
        color: #ffffff;
        padding: 2px 6px;
        font-size: 8pt;
        font-weight: bold;
        margin-right: 6px;
    }
    table.spec {
        width: 100%;
        border-collapse: collapse;
        margin: 6px 0 10px 0;
        font-size: 8.8pt;
        table-layout: fixed;
    }
    table.spec th,
    table.spec td {
        border: 1px solid #cbd5e1;
        padding: 5px 8px;
        text-align: left;
        vertical-align: top;
        word-wrap: break-word;
    }
    table.spec th {
        background-color: #e2e8f0;
        color: #0f172a;
        font-weight: bold;
    }
    table.code-tbl {
        width: 100%;
        border-collapse: collapse;
        margin: 4px 0 10px 0;
    }
    table.code-tbl td {
        background-color: #f8fafc;
        border: 1px solid #cbd5e1;
        border-left: 3px solid #334155;
        padding: 8px 10px;
        font-family: "Liberation Mono", "DejaVu Sans Mono", monospace;
        font-size: 8.2pt;
        line-height: 1.4;
        color: #0f172a;
        white-space: pre-wrap;
    }
    code {
        font-family: "Liberation Mono", "DejaVu Sans Mono", monospace;
        font-size: 8.5pt;
        background-color: #f1f5f9;
        color: #0f172a;
        padding: 1px 3px;
    }
    .footer-note {
        margin-top: 14px;
        padding-top: 6px;
        border-top: 1px solid #cbd5e1;
        text-align: center;
        font-size: 8.5pt;
        color: #64748b;
    }
</style>
</head>
<body>

<table class="hero-tbl" width="100%" cellspacing="0" cellpadding="14" bgcolor="#eff6ff" border="1" bordercolor="#1e50ff">
    <tr>
        <td style="background-color:#eff6ff; color:#0f172a; border:2px solid #1e50ff; border-left:8px solid #1e50ff;">
            <div style="font-size:8pt; font-weight:bold; color:#1e50ff; text-transform:uppercase; margin-bottom:4px;">Official Developer Guide &bull; API v1.0</div>
            <div style="font-size:16pt; font-weight:bold; color:#0f172a; margin:0 0 4px 0;">Dokumentasi Bridging WhatsApp Gateway API</div>
            <div style="font-size:9.5pt; color:#334155; margin:0;">SAPA &mdash; Sistem Automisasi Pesan &amp; Alert (REST JSON over HTTP Bearer Token)</div>
        </td>
    </tr>
</table>

<table class="meta-grid">
    <tr>
        <td>
            <div class="meta-label">Base URL API</div>
            <div class="meta-val">{{ $baseUrl }}</div>
        </td>
        <td>
            <div class="meta-label">Autentikasi Header</div>
            <div class="meta-val">Authorization: Bearer bk_live_...</div>
        </td>
        <td>
            <div class="meta-label">Format &amp; Rate Limit</div>
            <div class="meta-val">JSON • 60–120 req/menit</div>
        </td>
    </tr>
</table>

<h2>1. Pendahuluan &amp; Alur Bridging</h2>
<p>
SAPA API memungkinkan integrasi pengiriman pesan WhatsApp otomatis dari sistem eksternal seperti <strong>SIAKAD Kampus, SIMAK, ERP, CRM, POS Kasir, E-Commerce</strong>, maupun backend kustom ke nomor WhatsApp pelanggan secara real-time.
</p>
<ol>
    <li><strong>Aplikasi Klien</strong> mengirim HTTP <code>POST</code> JSON dengan header <code>Authorization: Bearer &lt;API_KEY&gt;</code> ke endpoint SAPA.</li>
    <li><strong>SAPA Gateway</strong> memvalidasi API Key, kuota paket, dan meneruskan pesan melalui perangkat WhatsApp yang terikat pada token.</li>
    <li><strong>Penerima</strong> menerima pesan teks, OTP, atau dokumen PDF/gambar secara instan di WhatsApp.</li>
    <li><strong>Webhook (Opsional)</strong>: SAPA mengirimkan event callback <code>POST</code> JSON ke URL Webhook aplikasi Anda saat ada pesan masuk atau pembaruan status.</li>
</ol>

<table class="note-tbl">
    <tr>
        <td><strong>Header Wajib:</strong> Sertakan <code>Authorization: Bearer &lt;API_KEY_ANDA&gt;</code>, <code>Content-Type: application/json</code>, dan <code>Accept: application/json</code>. Untuk mencegah pengiriman ganda saat <em>retry</em> jaringan, tambahkan header opsional <code>Idempotency-Key: &lt;uuid-unik&gt;</code> (berlaku 24 jam).</td>
    </tr>
</table>

<h2>2. Spesifikasi Endpoint Resmi</h2>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-post">POST</span> {{ $baseUrl }}/api/v1/messages/send</td></tr>
</table>
<p>Mengirim pesan teks (OTP, notifikasi tagihan, alert). Setiap API Key otomatis terikat ke perangkat WhatsApp yang dipilih saat pembuatan token.</p>
<table class="spec">
    <thead>
        <tr>
            <th style="width:18%;">Parameter</th>
            <th style="width:14%;">Tipe</th>
            <th style="width:14%;">Status</th>
            <th style="width:54%;">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><code>phone</code></td>
            <td>string</td>
            <td><strong>Wajib</strong></td>
            <td>Nomor tujuan WhatsApp (format <code>08xxx</code>, <code>628xxx</code>, atau <code>+628xxx</code>).</td>
        </tr>
        <tr>
            <td><code>message</code></td>
            <td>string</td>
            <td><strong>Wajib</strong></td>
            <td>Isi teks pesan (mendukung baris baru <code>\n</code>, emoji, <code>*bold*</code>, <code>_italic_</code>, maks. 4.096 karakter).</td>
        </tr>
        <tr>
            <td><code>device_id</code></td>
            <td>integer</td>
            <td>Opsional</td>
            <td>ID perangkat pengirim (default mengikuti perangkat yang terikat pada API Key).</td>
        </tr>
    </tbody>
</table>

<h3>Contoh Payload JSON &amp; Response Sukses (HTTP 200)</h3>
<table class="code-tbl"><tr><td>{
  "phone": "08386012467",
  "message": "Halo! Kode verifikasi Anda adalah *918234*. Berlaku selama 5 menit."
}</td></tr></table>
<table class="code-tbl"><tr><td>{
  "status": true,
  "message": "Pesan berhasil diproses dan dikirim via WhatsApp Gateway",
  "data": {
    "message_id": 482,
    "phone": "+628386012467",
    "status": "delivered",
    "remaining_quota": 4999
  }
}</td></tr></table>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-post">POST</span> {{ $baseUrl }}/api/v1/messages/send-media</td></tr>
</table>
<p>Mengirim lampiran dokumen PDF (Invoice, KHS, Surat Tagihan) atau gambar (JPG/PNG) beserta caption.</p>
<table class="spec">
    <thead>
        <tr>
            <th style="width:18%;">Parameter</th>
            <th style="width:14%;">Tipe</th>
            <th style="width:14%;">Status</th>
            <th style="width:54%;">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><code>phone</code></td>
            <td>string</td>
            <td><strong>Wajib</strong></td>
            <td>Nomor tujuan WhatsApp.</td>
        </tr>
        <tr>
            <td><code>media_url</code></td>
            <td>string</td>
            <td><strong>Wajib</strong></td>
            <td>URL publik HTTPS file lampiran (PDF, JPG, PNG). Host lokal/internal ditolak.</td>
        </tr>
        <tr>
            <td><code>message</code></td>
            <td>string</td>
            <td>Opsional</td>
            <td>Teks caption pendamping file media.</td>
        </tr>
    </tbody>
</table>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-get">GET</span> {{ $baseUrl }}/api/v1/quota</td></tr>
</table>
<p>Memeriksa sisa kuota pesan bulanan, status paket aktif, dan ringkasan perangkat yang sedang terhubung.</p>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-get">GET</span> {{ $baseUrl }}/api/v1/devices</td></tr>
</table>
<p>Mengambil daftar perangkat WhatsApp beserta ID dan status koneksi (<code>connected</code> / <code>disconnected</code>) milik workspace.</p>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-get">GET</span> {{ $baseUrl }}/api/v1/messages/{id}</td></tr>
</table>
<p>Memeriksa status pengiriman pesan spesifik (<code>sent</code>, <code>delivered</code>, <code>read</code>, <code>failed</code>) beserta timestamp receipt.</p>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-post">POST</span> {{ $baseUrl }}/api/v1/broadcast/create</td></tr>
</table>
<p>Membuat kampanye broadcast terjadwal via API dengan deduplikasi nomor, filter blacklist, spintax, dan kontrol jeda anti-spam.</p>
<table class="code-tbl"><tr><td>{
  "campaign_name": "Pengumuman Tagihan",
  "recipients": ["081234567890", "081987654321"],
  "message": "{Halo|Hai} Kak @{{nama}}, tagihan Anda telah terbit.",
  "min_delay": 5,
  "max_delay": 15
}</td></tr></table>

<table class="ep-tbl">
    <tr><td class="ep-head"><span class="badge-get">GET</span> {{ $baseUrl }}/api/v1/broadcast/{id}</td></tr>
</table>
<p>Memantau progres kampanye broadcast beserta jumlah <code>pending</code>, <code>sent</code>, <code>delivered</code>, <code>read</code>, dan <code>failed</code>.</p>

<h2>3. Contoh Integrasi Kode (Siap Pakai)</h2>

<h3>A. cURL (Terminal / Testing)</h3>
<table class="code-tbl"><tr><td>curl -X POST {{ $baseUrl }}/api/v1/messages/send \
  -H "Authorization: Bearer bk_live_your_api_key_here" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "phone": "08386012467",
    "message": "Testing bridging WhatsApp API dari cURL."
  }'</td></tr></table>

<h3>B. PHP / Laravel HTTP Client</h3>
<table class="code-tbl"><tr><td>use Illuminate\Support\Facades\Http;

$response = Http::withToken('bk_live_your_api_key_here')
    -&gt;acceptJson()
    -&gt;post('{{ $baseUrl }}/api/v1/messages/send', [
        'phone'   =&gt; '08386012467',
        'message' =&gt; "Tagihan SPP Bulan Ini\nNominal: *Rp 1.500.000*",
    ]);

$result = $response-&gt;json();</td></tr></table>

<h3>C. Node.js (Axios)</h3>
<table class="code-tbl"><tr><td>const axios = require('axios');

await axios.post('{{ $baseUrl }}/api/v1/messages/send', {
  phone: '08386012467',
  message: 'Halo Kak! Pesanan #INV-102 sudah diproses.',
}, {
  headers: { Authorization: 'Bearer bk_live_your_api_key_here' },
});</td></tr></table>

<h3>D. Python (Requests)</h3>
<table class="code-tbl"><tr><td>import requests

res = requests.post(
    "{{ $baseUrl }}/api/v1/messages/send",
    headers={"Authorization": "Bearer bk_live_your_api_key_here"},
    json={"phone": "08386012467", "message": "Notifikasi sistem Python berhasil."},
)
print(res.json())</td></tr></table>

<h2>4. Spesifikasi Webhook Keluar, HMAC Signature &amp; Kode Status HTTP</h2>
<p>Daftarkan URL callback aplikasi Anda pada menu <strong>Kredensial API &amp; Webhook</strong>. Event dikirim secara asinkron (dengan retry backoff otomatis hingga 3x) untuk: <code>message.received</code>, <code>message.status</code>, <code>device.connected</code>, dan <code>device.disconnected</code>.</p>
<table class="code-tbl"><tr><td>Headers:
  X-SAPA-Event: message.received
  X-SAPA-Timestamp: 2026-12-30T04:45:00+00:00
  X-SAPA-Signature: sha256=&lt;hmac_sha256(raw_body, webhook_secret)&gt;

Body JSON:
{
  "event": "message.received",
  "workspace_id": 12,
  "timestamp": "2026-12-30T04:45:00+00:00",
  "data": {
    "message_id": 482,
    "device_id": 3,
    "sender": "+628386012467",
    "message": "Halo admin, saya ingin konfirmasi pembayaran."
  }
}</td></tr></table>

<h3>Verifikasi Tanda Tangan HMAC-SHA256 (PHP)</h3>
<table class="code-tbl"><tr><td>$raw = file_get_contents('php://input');
$expected = 'sha256=' . hash_hmac('sha256', $raw, $webhookSecret);
if (!hash_equals($expected, $_SERVER['HTTP_X_SAPA_SIGNATURE'] ?? '')) {
    http_response_code(401);
    exit('Invalid signature');
}</td></tr></table>

<table class="spec">
    <thead>
        <tr>
            <th style="width:28%;">Kode Status HTTP</th>
            <th style="width:72%;">Arti &amp; Penanganan</th>
        </tr>
    </thead>
    <tbody>
        <tr><td><code>200 OK</code></td><td>Pesan berhasil diproses dan dikirim ke perangkat WhatsApp.</td></tr>
        <tr><td><code>401 Unauthorized</code></td><td>API Key tidak valid, kosong, atau sudah dicabut.</td></tr>
        <tr><td><code>402 Payment Required</code></td><td>Kuota pesan bulanan habis atau masa aktif langganan berakhir.</td></tr>
        <tr><td><code>403 Forbidden</code></td><td>IP pemanggil tidak terdaftar pada whitelist API Key (<code>IP_NOT_ALLOWED</code>).</td></tr>
        <tr><td><code>422 Unprocessable Entity</code></td><td>Parameter/nomor tidak valid, batas broadcast harian tercapai, atau perangkat offline.</td></tr>
        <tr><td><code>429 Too Many Requests</code></td><td>Melebihi batas rate limit per menit sesuai paket langganan.</td></tr>
        <tr><td><code>500 Internal Server Error</code></td><td>Kendala koneksi atau timeout pada layanan gateway WhatsApp.</td></tr>
    </tbody>
</table>

<h2>5. Rekomendasi Produksi (Best Practices)</h2>
<ul>
    <li><strong>Gunakan Queue / Background Job:</strong> Bungkus pemanggilan API dalam antrean latar belakang agar transaksi utama aplikasi Anda tetap cepat.</li>
    <li><strong>Jitter Delay (Anti-Ban):</strong> Berikan jeda acak 8–18 detik bila mengirim notifikasi massal ke banyak nomor sekaligus.</li>
    <li><strong>Sanitasi Nomor:</strong> Bersihkan spasi, tanda kurung, atau karakter non-angka sebelum mengirim nomor ke API.</li>
</ul>

<div class="footer-note">
    Diterbitkan oleh SAPA — Sistem Automisasi Pesan &amp; Alert • {{ date('Y') }}
</div>

</body>
</html>
