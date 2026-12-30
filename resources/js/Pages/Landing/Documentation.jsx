import React, { useEffect, useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import PublicLayout, { usePublicAuth } from '../../Layouts/PublicLayout';
import CopyButton from '../../Components/ui/CopyButton';
import {
    BookOpen,
    Rocket,
    Smartphone,
    Layers,
    Code2,
    Webhook,
    CreditCard,
    HelpCircle,
    Search,
    ChevronRight,
    CheckCircle2,
    AlertTriangle,
    ArrowUpRight,
    Key,
    Radio,
    Users,
    Bot,
    Inbox,
    FileText,
    ExternalLink,
    ShieldCheck,
    Mail,
    Phone,
} from 'lucide-react';

const DOC_SECTIONS = [
    {
        id: 'mulai-cepat',
        title: 'Mulai Cepat (5 Menit)',
        shortTitle: 'Mulai Cepat',
        icon: Rocket,
        keywords: 'mulai cepat daftar akun workspace aktivasi langkah awal onboarding baru',
    },
    {
        id: 'perangkat',
        title: 'Hubungkan WhatsApp',
        shortTitle: 'Perangkat WA',
        icon: Smartphone,
        keywords: 'perangkat device qr code scan tautkan rescan koneksi terputus multi device',
    },
    {
        id: 'fitur-dashboard',
        title: 'Panduan Fitur Dashboard',
        shortTitle: 'Fitur Dashboard',
        icon: Layers,
        keywords: 'kontak grup csv crm broadcast jadwal spintax anti ban auto-reply ai gemini simulator inbox live chat log pesan dibaca',
    },
    {
        id: 'rest-api',
        title: 'Integrasi REST API v1',
        shortTitle: 'REST API',
        icon: Code2,
        keywords: 'api rest v1 bearer token key kirim pesan teks media pdf gambar kuota status curl laravel php nodejs python error code postman',
    },
    {
        id: 'webhook',
        title: 'Webhook & Notifikasi Event',
        shortTitle: 'Webhook',
        icon: Webhook,
        keywords: 'webhook callback event message.received message.status device.connected payload json receiver',
    },
    {
        id: 'langganan',
        title: 'Paket, Kuota & Pembayaran',
        shortTitle: 'Kuota & Paket',
        icon: CreditCard,
        keywords: 'paket harga langganan kuota pesan qris virtual account transfer invoice upgrade',
    },
    {
        id: 'bantuan',
        title: 'Solusi Kendala Umum',
        shortTitle: 'Bantuan',
        icon: HelpCircle,
        keywords: 'kendala masalah error 401 402 422 429 qr gagal format nomor bantuan support kontak',
    },
];

function CodeBlock({ title, lang = 'json', code }) {
    return (
        <div className="my-4 rounded-xl border border-slate-800 bg-[#0b1224] overflow-hidden shadow-xs">
            <div className="flex items-center justify-between px-4 py-2.5 bg-slate-900/90 border-b border-slate-800">
                <div className="flex items-center gap-2 min-w-0">
                    <span className="inline-block w-2 h-2 rounded-full bg-blue-500/80 shrink-0" />
                    <span className="text-xs font-mono font-medium text-slate-300 truncate">{title || lang}</span>
                </div>
                <CopyButton textToCopy={code} variant="dark" size="sm" />
            </div>
            <pre className="p-4 text-[13px] leading-relaxed font-mono text-slate-100 overflow-x-auto">
                <code>{code}</code>
            </pre>
        </div>
    );
}

function MethodBadge({ method }) {
    const styles = {
        GET: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        POST: 'bg-blue-50 text-blue-700 border-blue-200',
    };

    return (
        <span
            className={`inline-flex items-center justify-center px-2 py-0.5 rounded-md border text-[11px] font-mono font-bold tracking-wide ${
                styles[method] || 'bg-slate-100 text-slate-700 border-slate-200'
            }`}
        >
            {method}
        </span>
    );
}

function Callout({ type = 'info', title, children }) {
    const isWarn = type === 'warning';
    return (
        <div
            className={`my-4 rounded-xl border p-4 text-sm leading-relaxed flex items-start gap-3 ${
                isWarn
                    ? 'bg-amber-50/70 border-amber-200 text-amber-950'
                    : 'bg-blue-50/70 border-blue-200 text-slate-800'
            }`}
        >
            {isWarn ? (
                <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
            ) : (
                <CheckCircle2 className="w-4 h-4 text-[#1e50ff] shrink-0 mt-0.5" />
            )}
            <div className="min-w-0 space-y-1">
                {title && <p className="font-bold text-slate-900">{title}</p>}
                <div className="text-slate-700">{children}</div>
            </div>
        </div>
    );
}

function SectionHeading({ id, icon: Icon, eyebrow, title, description }) {
    return (
        <div id={id} className="scroll-mt-24 pb-4 border-b border-slate-200 mb-6">
            <div className="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-[#1e50ff] mb-2">
                <Icon className="w-3.5 h-3.5" />
                <span>{eyebrow}</span>
            </div>
            <h2 className="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">{title}</h2>
            {description && <p className="mt-2 text-sm sm:text-base text-slate-600 leading-relaxed">{description}</p>}
        </div>
    );
}

export default function Documentation({ plans = [] }) {
    const safePlans = Array.isArray(plans) ? plans : [];
    const { openRegisterModal } = usePublicAuth();

    const [activeSection, setActiveSection] = useState('mulai-cepat');
    const [searchQuery, setSearchQuery] = useState('');
    const [apiTab, setApiTab] = useState('send'); // 'send' | 'media' | 'quota'
    const [apiLang, setApiLang] = useState('curl'); // 'curl' | 'laravel' | 'php' | 'nodejs' | 'python'
    const [webhookLang, setWebhookLang] = useState('laravel'); // 'laravel' | 'nodejs'

    const origin =
        typeof window !== 'undefined' && window.location.origin
            ? window.location.origin
            : 'https://mardirawa.frahesta.com';
    const apiBaseUrl = `${origin}/api/v1`;

    const filteredSections = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return DOC_SECTIONS;
        return DOC_SECTIONS.filter(
            (s) =>
                s.title.toLowerCase().includes(q) ||
                s.shortTitle.toLowerCase().includes(q) ||
                s.keywords.toLowerCase().includes(q)
        );
    }, [searchQuery]);

    useEffect(() => {
        if (typeof window === 'undefined' || !('IntersectionObserver' in window)) return;

        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((e) => e.isIntersecting)
                    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
                if (visible.length > 0) {
                    setActiveSection(visible[0].target.id);
                }
            },
            { rootMargin: '-96px 0px -65% 0px', threshold: 0.05 }
        );

        DOC_SECTIONS.forEach(({ id }) => {
            const el = document.getElementById(id);
            if (el) observer.observe(el);
        });

        return () => observer.disconnect();
    }, []);

    const scrollToSection = (id) => {
        setActiveSection(id);
        const el = document.getElementById(id);
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (typeof window !== 'undefined') {
                window.history.replaceState(null, '', `#${id}`);
            }
        }
    };

    const apiSnippets = useMemo(() => {
        const send = {
            curl: `curl -X POST ${apiBaseUrl}/messages/send \\
  -H "Authorization: Bearer bk_live_your_api_key_here" \\
  -H "Content-Type: application/json" \\
  -H "Accept: application/json" \\
  -d '{
    "phone": "081234567890",
    "message": "Halo! Tagihan #INV-2026-001 telah terbit. Terima kasih."
  }'`,
            laravel: `use Illuminate\\Support\\Facades\\Http;

$response = Http::withToken(config('services.sapa.api_key'))
    ->acceptJson()
    ->post('${apiBaseUrl}/messages/send', [
        'phone' => '081234567890',
        'message' => 'Halo! Tagihan #INV-2026-001 telah terbit. Terima kasih.',
    ]);

if ($response->successful()) {
    $messageId = $response->json('data.message_id');
}`,
            php: `<?php
$ch = curl_init('${apiBaseUrl}/messages/send');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode([
        'phone'   => '081234567890',
        'message' => 'Halo! Tagihan #INV-2026-001 telah terbit. Terima kasih.',
    ]),
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer bk_live_your_api_key_here',
        'Content-Type: application/json',
        'Accept: application/json',
    ],
]);
$result = json_decode(curl_exec($ch), true);
curl_close($ch);`,
            nodejs: `import axios from 'axios';

const { data } = await axios.post(
  '${apiBaseUrl}/messages/send',
  {
    phone: '081234567890',
    message: 'Halo! Tagihan #INV-2026-001 telah terbit. Terima kasih.',
  },
  {
    headers: {
      Authorization: 'Bearer bk_live_your_api_key_here',
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
  }
);
console.log(data);`,
            python: `import requests

resp = requests.post(
    "${apiBaseUrl}/messages/send",
    headers={
        "Authorization": "Bearer bk_live_your_api_key_here",
        "Accept": "application/json",
    },
    json={
        "phone": "081234567890",
        "message": "Halo! Tagihan #INV-2026-001 telah terbit. Terima kasih.",
    },
    timeout=15,
)
print(resp.status_code, resp.json())`,
        };

        const media = {
            curl: `curl -X POST ${apiBaseUrl}/messages/send-media \\
  -H "Authorization: Bearer bk_live_your_api_key_here" \\
  -H "Content-Type: application/json" \\
  -H "Accept: application/json" \\
  -d '{
    "phone": "081234567890",
    "media_url": "https://domain-anda.com/files/invoice-2026.pdf",
    "caption": "Berikut lampiran invoice pembayaran Anda."
  }'`,
            laravel: `use Illuminate\\Support\\Facades\\Http;

$response = Http::withToken(config('services.sapa.api_key'))
    ->acceptJson()
    ->post('${apiBaseUrl}/messages/send-media', [
        'phone' => '081234567890',
        'media_url' => 'https://domain-anda.com/files/invoice-2026.pdf',
        'caption' => 'Berikut lampiran invoice pembayaran Anda.',
    ]);`,
            php: `<?php
$ch = curl_init('${apiBaseUrl}/messages/send-media');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode([
        'phone'     => '081234567890',
        'media_url' => 'https://domain-anda.com/files/invoice-2026.pdf',
        'caption'   => 'Berikut lampiran invoice pembayaran Anda.',
    ]),
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer bk_live_your_api_key_here',
        'Content-Type: application/json',
        'Accept: application/json',
    ],
]);
$result = json_decode(curl_exec($ch), true);
curl_close($ch);`,
            nodejs: `import axios from 'axios';

const { data } = await axios.post(
  '${apiBaseUrl}/messages/send-media',
  {
    phone: '081234567890',
    media_url: 'https://domain-anda.com/files/invoice-2026.pdf',
    caption: 'Berikut lampiran invoice pembayaran Anda.',
  },
  {
    headers: {
      Authorization: 'Bearer bk_live_your_api_key_here',
      Accept: 'application/json',
    },
  }
);`,
            python: `import requests

resp = requests.post(
    "${apiBaseUrl}/messages/send-media",
    headers={
        "Authorization": "Bearer bk_live_your_api_key_here",
        "Accept": "application/json",
    },
    json={
        "phone": "081234567890",
        "media_url": "https://domain-anda.com/files/invoice-2026.pdf",
        "caption": "Berikut lampiran invoice pembayaran Anda.",
    },
    timeout=20,
)`,
        };

        const quota = {
            curl: `curl -X GET ${apiBaseUrl}/quota \\
  -H "Authorization: Bearer bk_live_your_api_key_here" \\
  -H "Accept: application/json"`,
            laravel: `use Illuminate\\Support\\Facades\\Http;

$response = Http::withToken(config('services.sapa.api_key'))
    ->acceptJson()
    ->get('${apiBaseUrl}/quota');

$remaining = $response->json('quota.remaining');`,
            php: `<?php
$ch = curl_init('${apiBaseUrl}/quota');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer bk_live_your_api_key_here',
        'Accept: application/json',
    ],
]);
$quota = json_decode(curl_exec($ch), true);
curl_close($ch);`,
            nodejs: `import axios from 'axios';

const { data } = await axios.get('${apiBaseUrl}/quota', {
  headers: {
    Authorization: 'Bearer bk_live_your_api_key_here',
    Accept: 'application/json',
  },
});
console.log('Sisa kuota:', data.quota.remaining);`,
            python: `import requests

resp = requests.get(
    "${apiBaseUrl}/quota",
    headers={
        "Authorization": "Bearer bk_live_your_api_key_here",
        "Accept": "application/json",
    },
    timeout=10,
)
print(resp.json()["quota"])`,
        };

        return { send, media, quota };
    }, [apiBaseUrl]);

    const webhookReceiverSnippets = {
        laravel: `// routes/api.php di aplikasi Anda
Route::post('/sapa-webhook', function (Request $request) {
    $raw = $request->getContent();
    $expected = 'sha256=' . hash_hmac('sha256', $raw, config('services.sapa.webhook_secret'));

    if (!hash_equals($expected, (string) $request->header('X-SAPA-Signature'))) {
        return response()->json(['error' => 'Invalid signature'], 401);
    }

    $event = $request->input('event');
    $data = $request->input('data', []);

    if ($event === 'message.status') {
        logger()->info('Status pesan WA', $data);
    }

    if ($event === 'message.received') {
        $sender = $data['sender'] ?? null;
        $text = $data['message'] ?? null;
    }

    return response()->json(['received' => true]);
});`,
        nodejs: `// Express.js di aplikasi Anda (gunakan raw body parser)
import crypto from 'crypto';

app.post('/sapa-webhook', express.raw({ type: 'application/json' }), (req, res) => {
  const expected = 'sha256=' + crypto
    .createHmac('sha256', process.env.SAPA_WEBHOOK_SECRET)
    .update(req.body)
    .digest('hex');

  const sig = req.get('X-SAPA-Signature') || '';
  if (sig.length !== expected.length || !crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(expected))) {
    return res.status(401).json({ error: 'Invalid signature' });
  }

  const { event, data } = JSON.parse(req.body.toString('utf8'));
  if (event === 'message.status') {
    console.log('Update status pengiriman:', data.status);
  } else if (event === 'message.received') {
    console.log('Pesan masuk dari', data.sender, ':', data.message);
  }

  res.status(200).json({ received: true });
});`,
    };

    const quickSteps = [
        {
            num: '01',
            title: 'Buat Akun Workspace',
            desc: 'Daftar lewat tombol Mulai atau halaman /register. Akun langsung aktif lengkap dengan kuota pesan dan API Key pertama Anda.',
        },
        {
            num: '02',
            title: 'Hubungkan Nomor WhatsApp',
            desc: 'Buka menu Perangkat (/devices), klik Tambah Perangkat, lalu pindai kode QR dari aplikasi WhatsApp di ponsel Anda.',
        },
        {
            num: '03',
            title: 'Mulai Kirim atau Otomatisasi',
            desc: 'Kirim pengumuman massal di Broadcast, aktifkan Auto-Reply / AI Gemini, atau sambungkan sistem Anda lewat REST API.',
        },
        {
            num: '04',
            title: 'Pantau Status & Balasan',
            desc: 'Lihat status pesan terkirim, sampai, dan dibaca di menu Log Pesan (/message-log) serta balas pelanggan di Inbox (/inbox).',
        },
    ];

    const featureModules = [
        {
            icon: Users,
            name: 'Kontak & Grup Audiens',
            route: '/contacts',
            desc: 'Simpan data pelanggan, kelompokkan ke dalam grup (misalnya Pelanggan VIP, Mahasiswa, Orang Tua), dan impor massal lewat berkas CSV. Format nomor otomatis dirapikan ke +62.',
        },
        {
            icon: Radio,
            name: 'Broadcast & Penjadwalan',
            route: '/broadcast',
            desc: 'Kirim pesan massal dengan variasi teks Spintax ({Halo|Hai|Selamat pagi}), jeda kirim acak anti-ban (3–120 detik), jadwal kirim otomatis sesuai jam, tombol Jeda/Lanjut, serta ekspor laporan CSV.',
        },
        {
            icon: Bot,
            name: 'Auto-Reply & Asisten AI',
            route: '/auto-reply',
            desc: 'Balas chat otomatis 24 jam dengan aturan kata kunci (exact, contains, starts_with), Menu Layanan Sambutan bernomor, jadwal jam kerja, fallback AI Gemini, serta Simulator Bot untuk mengetes balasan.',
        },
        {
            icon: Inbox,
            name: 'Live Chat Inbox & Log Pesan',
            route: '/inbox & /message-log',
            desc: 'Kelola chat masuk bersama tim secara real-time di Inbox, dan pantau riwayat status pengiriman (sent, delivered, read) beserta balasan pelanggan secara rinci di halaman Log Pesan.',
        },
    ];

    const apiEndpoints = [
        {
            method: 'GET',
            path: '/api/v1/quota',
            desc: 'Melihat sisa kuota pesan, status paket aktif, perangkat terikat, dan jumlah perangkat terhubung.',
        },
        {
            method: 'GET',
            path: '/api/v1/status',
            desc: 'Alias dari /api/v1/quota untuk mengecek kesiapan koneksi sebelum mengirim pesan.',
        },
        {
            method: 'GET',
            path: '/api/v1/devices',
            desc: 'Daftar perangkat WhatsApp gateway dan status koneksinya milik workspace.',
        },
        {
            method: 'GET',
            path: '/api/v1/messages/{id}',
            desc: 'Cek status pengiriman pesan spesifik (sent, delivered, read, failed) beserta timestamp receipt.',
        },
        {
            method: 'POST',
            path: '/api/v1/messages/send',
            desc: 'Mengirim pesan teks (mendukung header Idempotency-Key untuk mencegah duplikasi saat retry).',
        },
        {
            method: 'POST',
            path: '/api/v1/messages/send-media',
            desc: 'Mengirim gambar atau dokumen PDF dari URL publik HTTPS beserta teks caption.',
        },
        {
            method: 'POST',
            path: '/api/v1/broadcast/create',
            desc: 'Membuat kampanye broadcast terjadwal dengan deduplikasi, filter blacklist, dan jeda anti-spam.',
        },
        {
            method: 'GET',
            path: '/api/v1/broadcast/{id}',
            desc: 'Memantau progres kampanye broadcast beserta breakdown pending, sent, delivered, read, dan failed.',
        },
    ];

    const errorCodes = [
        ['401', 'UNAUTHORIZED', 'Pastikan header Authorization: Bearer bk_live_... sudah benar dan API Key belum dihapus.'],
        ['402', 'QUOTA_EXHAUSTED', 'Kuota pesan habis atau masa aktif paket berakhir. Lakukan perpanjangan di menu Langganan.'],
        ['403', 'IP_NOT_ALLOWED', 'Alamat IP server pemanggil tidak terdaftar pada IP Whitelist API Key tersebut.'],
        ['422', 'INVALID_PHONE', 'Format nomor WhatsApp tidak valid. Gunakan 8–15 digit angka (08xx / 628xx / +628xx).'],
        ['422', 'EMPTY_MESSAGE_CONTENT', 'Isi minimal parameter message atau media_url pada body request JSON.'],
        ['422', 'DAILY_BROADCAST_LIMIT', 'Jumlah penerima broadcast melebihi batas harian paket langganan Anda.'],
        ['422', 'BOUND_DEVICE_DISCONNECTED', 'Perangkat yang terikat dengan API Key sedang offline. Buka /devices dan klik Rescan QR.'],
        ['422', 'NO_CONNECTED_DEVICE', 'Belum ada perangkat WhatsApp yang berstatus terhubung di workspace Anda.'],
        ['429', 'Too Many Requests', 'Melebihi batas rate limit per menit sesuai paket Anda. Tambahkan jeda sebelum retry.'],
        ['502', 'DISPATCH_FAILED', 'Pengiriman gagal di sisi jaringan WhatsApp. Kuota pesan Anda tidak dipotong saat gagal.'],
    ];

    const faqItems = [
        {
            q: 'Bagaimana format nomor WhatsApp yang benar untuk API maupun Impor CSV?',
            a: 'Anda bisa menulis format lokal (081234567890), kode negara (6281234567890), atau dengan tanda plus (+6281234567890). SAPA akan menormalkan nomor secara otomatis ke format internasional +62.',
        },
        {
            q: 'Kenapa status perangkat tiba-tiba terputus dan minta scan ulang?',
            a: 'Biasanya terjadi karena perangkat tertaut di-logout dari aplikasi WhatsApp HP atau ponsel tidak aktif cukup lama. Buka menu /devices, klik tombol Rescan QR, lalu pindai ulang dengan HP Anda.',
        },
        {
            q: 'Kenapa pesan Broadcast tidak langsung terkirim semua dalam 1 detik?',
            a: 'SAPA menerapkan jeda pengiriman acak (minimal 3 detik sampai 120 detik) agar pola pengiriman terlihat alami dan membantu melindungi nomor WhatsApp Anda dari pemblokiran. Jika Anda memasang jadwal kirim, pesan baru mulai berjalan tepat pada waktu yang ditentukan.',
        },
        {
            q: 'Apakah kuota pesan tetap terpotong jika pengiriman API gagal?',
            a: 'Tidak. Kuota pesan hanya dipotong apabila pesan berhasil diproses dan terkirim ke jaringan WhatsApp.',
        },
        {
            q: 'File apa saja yang bisa dikirim lewat endpoint /api/v1/messages/send-media?',
            a: 'Anda dapat mengirim tautan publik (HTTPS) menuju file gambar (JPG/PNG) maupun dokumen (PDF) yang dapat diakses langsung tanpa login. URL localhost atau IP privat otomatis ditolak demi keamanan.',
        },
    ];

    return (
        <PublicLayout
            title="Dokumentasi"
            description="Panduan penggunaan SAPA untuk pengguna dan developer: cara cepat hubungkan WhatsApp, Broadcast terjadwal, Auto-Reply AI, integrasi REST API v1, Webhook, dan pengelolaan kuota."
            plans={safePlans}
            activeMenu="docs"
        >
            {/* ================= HEADER BAND ================= */}
            <section className="pt-24 pb-8 bg-slate-50/80 border-b border-slate-200">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
                        <div className="max-w-3xl">
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-50 border border-blue-200 text-xs font-bold text-[#1e50ff] mb-3">
                                <BookOpen className="w-3.5 h-3.5" />
                                <span>Dokumentasi Pengguna & Developer</span>
                            </div>
                            <h1 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-slate-900">
                                Panduan Lengkap Penggunaan SAPA
                            </h1>
                            <p className="mt-2.5 text-sm sm:text-base text-slate-600 leading-relaxed">
                                Mulai dari menghubungkan WhatsApp dalam 5 menit, menjalankan Broadcast dan Auto-Reply AI,
                                hingga menghubungkan aplikasi Anda lewat REST API v1 dan Webhook.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            <Link
                                href="/api-access"
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#1e50ff] hover:bg-[#153ec7] text-white text-xs font-bold transition-colors shadow-xs"
                            >
                                <Key className="w-3.5 h-3.5" />
                                <span>Ambil API Key</span>
                                <ArrowUpRight className="w-3.5 h-3.5" />
                            </Link>
                            <Link
                                href="/rest-api"
                                className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-bold transition-colors"
                            >
                                <Code2 className="w-3.5 h-3.5 text-[#1e50ff]" />
                                <span>API Playground</span>
                            </Link>
                        </div>
                    </div>

                    {/* Search Bar */}
                    <div className="mt-6 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                        <div className="relative flex-1 max-w-md">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="search"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Cari panduan: QR, broadcast, CSV, API key, webhook, kuota..."
                                className="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1e50ff]/25 focus:border-[#1e50ff]"
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-medium">
                                REST API v1
                            </span>
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-medium">
                                Rate Limit 60/menit
                            </span>
                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-medium">
                                Format JSON
                            </span>
                        </div>
                    </div>

                    {/* Mobile Horizontal Jump Pills */}
                    <div className="mt-4 flex lg:hidden items-center gap-2 overflow-x-auto pb-1">
                        {filteredSections.map((sec) => {
                            const Icon = sec.icon;
                            const isActive = activeSection === sec.id;
                            return (
                                <button
                                    key={sec.id}
                                    type="button"
                                    onClick={() => scrollToSection(sec.id)}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap border transition-colors cursor-pointer ${
                                        isActive
                                            ? 'bg-[#1e50ff] text-white border-[#1e50ff]'
                                            : 'bg-white text-slate-700 border-slate-200 hover:border-slate-300'
                                    }`}
                                >
                                    <Icon className="w-3.5 h-3.5" />
                                    <span>{sec.shortTitle}</span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </section>

            {/* ================= MAIN TWO-COLUMN DOCS BODY ================= */}
            <section className="py-10">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-[260px_minmax(0,1fr)] gap-10 items-start">
                    {/* Left Sticky Sidebar */}
                    <aside className="hidden lg:block sticky top-24 space-y-6">
                        <nav aria-label="Daftar Isi Dokumentasi" className="space-y-1">
                            <p className="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Daftar Isi
                            </p>
                            {filteredSections.length === 0 ? (
                                <p className="px-3 py-2 text-xs text-slate-500">Topik tidak ditemukan.</p>
                            ) : (
                                filteredSections.map((sec) => {
                                    const Icon = sec.icon;
                                    const isActive = activeSection === sec.id;
                                    return (
                                        <button
                                            key={sec.id}
                                            type="button"
                                            onClick={() => scrollToSection(sec.id)}
                                            className={`w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-left text-xs font-semibold transition-colors cursor-pointer ${
                                                isActive
                                                    ? 'bg-blue-50 text-[#1e50ff] border border-blue-200/80'
                                                    : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100/80 border border-transparent'
                                            }`}
                                        >
                                            <span className="inline-flex items-center gap-2.5 truncate">
                                                <Icon className="w-3.5 h-3.5 shrink-0" />
                                                <span className="truncate">{sec.title}</span>
                                            </span>
                                            {isActive && <ChevronRight className="w-3.5 h-3.5 shrink-0" />}
                                        </button>
                                    );
                                })
                            )}
                        </nav>

                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2.5">
                            <p className="text-xs font-bold text-slate-900">Unduhan & Akses Cepat</p>
                            <ul className="space-y-2 text-xs text-slate-600">
                                <li>
                                    <a
                                        href="/api-access/download-docs"
                                        className="inline-flex items-center gap-1.5 hover:text-[#1e50ff] font-medium"
                                    >
                                        <FileText className="w-3.5 h-3.5 text-[#1e50ff]" />
                                        <span>Panduan PDF Bridging API</span>
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="/api-access/download-postman"
                                        className="inline-flex items-center gap-1.5 hover:text-[#1e50ff] font-medium"
                                    >
                                        <ExternalLink className="w-3.5 h-3.5 text-[#1e50ff]" />
                                        <span>Postman Collection (JSON)</span>
                                    </a>
                                </li>
                                <li>
                                    <button
                                        type="button"
                                        onClick={() => openRegisterModal()}
                                        className="inline-flex items-center gap-1.5 text-[#1e50ff] hover:underline font-semibold cursor-pointer"
                                    >
                                        <span>Daftar Workspace Baru</span>
                                        <ArrowUpRight className="w-3.5 h-3.5" />
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </aside>

                    {/* Right Documentation Article */}
                    <article className="min-w-0 space-y-16">
                        {/* ==================== 1. MULAI CEPAT ==================== */}
                        <div>
                            <SectionHeading
                                id="mulai-cepat"
                                icon={Rocket}
                                eyebrow="01 · Mulai Cepat"
                                title="Siap Pakai dalam 5 Menit"
                                description="Anda tidak perlu memasang server atau aplikasi tambahan di komputer. Cukup daftar akun SAPA, pindai kode QR WhatsApp Anda, dan seluruh fitur langsung bisa digunakan."
                            />

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                {quickSteps.map((step) => (
                                    <div key={step.num} className="rounded-xl border border-slate-200 p-4 bg-white">
                                        <div className="flex items-center gap-2.5 mb-2">
                                            <span className="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-blue-50 text-[#1e50ff] font-mono text-xs font-extrabold">
                                                {step.num}
                                            </span>
                                            <h3 className="font-bold text-sm text-slate-900">{step.title}</h3>
                                        </div>
                                        <p className="text-xs text-slate-600 leading-relaxed">{step.desc}</p>
                                    </div>
                                ))}
                            </div>

                            <Callout title="Yang Perlu Disiapkan">
                                Cukup siapkan <strong>alamat email aktif</strong> untuk mendaftar dan{' '}
                                <strong>nomor WhatsApp aktif di ponsel</strong> (WhatsApp biasa maupun WhatsApp
                                Business) untuk ditautkan lewat kode QR.
                            </Callout>
                        </div>

                        {/* ==================== 2. HUBUNGKAN WHATSAPP ==================== */}
                        <div>
                            <SectionHeading
                                id="perangkat"
                                icon={Smartphone}
                                eyebrow="02 · Perangkat WhatsApp"
                                title="Menghubungkan Nomor WhatsApp"
                                description="Satu workspace dapat menghubungkan satu atau beberapa nomor WhatsApp sekaligus sesuai kuota paket Anda."
                            />

                            <ol className="space-y-3 text-sm text-slate-700 list-decimal pl-5 leading-relaxed">
                                <li>
                                    Masuk ke Dashboard SAPA lalu buka menu <strong>Perangkat</strong> (
                                    <code className="px-1.5 py-0.5 rounded bg-slate-100 font-mono text-xs">/devices</code>).
                                </li>
                                <li>
                                    Klik tombol <strong>Tambah Perangkat</strong>, isi nama perangkat (misalnya{' '}
                                    <em>CS Toko Utama</em> atau <em>Notifikasi Kampus</em>) dan nomor WhatsApp Anda.
                                </li>
                                <li>
                                    Di ponsel, buka aplikasi <strong>WhatsApp → Menu (⋮) / Pengaturan → Perangkat Tertaut → Tautkan Perangkat</strong>.
                                </li>
                                <li>
                                    Arahkan kamera ke kode QR yang tampil di layar SAPA. Dalam beberapa detik, status
                                    perangkat otomatis berubah menjadi <strong>Connected</strong> (Terhubung).
                                </li>
                            </ol>

                            <Callout type="warning" title="Tips Menjaga Koneksi Tetap Stabil">
                                Jangan mengeluarkan (logout) sesi <em>Perangkat Tertaut</em> dari HP Anda. Jika suatu
                                saat koneksi terputus, cukup klik tombol <strong>Rescan QR</strong> di kartu perangkat
                                tanpa perlu menghapus data kontak maupun API Key.
                            </Callout>
                        </div>

                        {/* ==================== 3. PANDUAN FITUR DASHBOARD ==================== */}
                        <div>
                            <SectionHeading
                                id="fitur-dashboard"
                                icon={Layers}
                                eyebrow="03 · Fitur Dashboard"
                                title="Panduan Fitur Utama di Dashboard"
                                description="Semua alat komunikasi WhatsApp tersedia dalam satu tampilan web yang praktis untuk admin bisnis, klinik, maupun instansi."
                            />

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                                {featureModules.map((mod) => {
                                    const Icon = mod.icon;
                                    return (
                                        <div
                                            key={mod.name}
                                            className="rounded-xl border border-slate-200 bg-white p-5 hover:border-blue-300 transition-colors"
                                        >
                                            <div className="flex items-start justify-between gap-2 mb-2">
                                                <div className="flex items-center gap-2.5">
                                                    <div className="w-8 h-8 rounded-lg bg-blue-50 text-[#1e50ff] flex items-center justify-center shrink-0">
                                                        <Icon className="w-4 h-4" />
                                                    </div>
                                                    <h3 className="font-bold text-sm text-slate-900">{mod.name}</h3>
                                                </div>
                                                <span className="font-mono text-[11px] px-2 py-0.5 rounded bg-slate-100 text-slate-600 shrink-0">
                                                    {mod.route}
                                                </span>
                                            </div>
                                            <p className="text-xs text-slate-600 leading-relaxed">{mod.desc}</p>
                                        </div>
                                    );
                                })}
                            </div>

                            <h3 className="text-base font-bold text-slate-900 mb-2">Contoh Format CSV Impor Kontak</h3>
                            <p className="text-xs sm:text-sm text-slate-600 mb-2">
                                Saat mengimpor kontak di menu <strong>/contacts</strong>, gunakan berkas CSV sederhana
                                dengan kolom nama dan nomor WhatsApp seperti berikut:
                            </p>
                            <CodeBlock
                                title="contoh_kontak.csv"
                                code={`name,phone
Budi Santoso,081234567890
Siti Aminah,6285711223344
Ahmad Fauzi,+6281998877665`}
                            />
                        </div>

                        {/* ==================== 4. REST API v1 ==================== */}
                        <div>
                            <SectionHeading
                                id="rest-api"
                                icon={Code2}
                                eyebrow="04 · REST API v1"
                                title="Integrasi REST API untuk Aplikasi Anda"
                                description="Kirim OTP, invoice, pengingat pembayaran, atau notifikasi otomatis dari website, POS, SIAKAD, atau sistem internal Anda langsung ke WhatsApp pengguna."
                            />

                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-6">
                                <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                    <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">Base URL</p>
                                    <p className="mt-1 font-mono text-xs font-semibold text-slate-900 break-all">{apiBaseUrl}</p>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                    <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">Autentikasi</p>
                                    <p className="mt-1 font-mono text-xs font-semibold text-slate-900">
                                        Authorization: Bearer bk_live_...
                                    </p>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                    <p className="text-[11px] font-bold uppercase tracking-wider text-slate-400">Batas & Header Kuota</p>
                                    <p className="mt-1 text-xs font-semibold text-slate-900">
                                        60 req/menit · <span className="font-mono text-[11px]">X-Quota-Remaining</span>
                                    </p>
                                </div>
                            </div>

                            <Callout title="Cara Mendapatkan API Key">
                                Masuk ke dashboard lalu buka menu <strong>API & Webhook (/api-access)</strong>. Klik{' '}
                                <strong>Buat API Key</strong>, pilih perangkat WhatsApp yang ingin dipakai, lalu salin
                                token <code className="font-mono text-xs">bk_live_...</code> dan simpan dengan aman di
                                konfigurasi backend aplikasi Anda (jangan ditaruh di kode frontend publik).
                            </Callout>

                            <h3 className="text-base font-bold text-slate-900 mt-6 mb-3">Daftar Endpoint</h3>
                            <div className="overflow-x-auto rounded-xl border border-slate-200 mb-7">
                                <table className="w-full text-left text-xs sm:text-sm border-collapse">
                                    <thead>
                                        <tr className="bg-slate-50 border-b border-slate-200 text-slate-700">
                                            <th className="py-3 px-4 font-bold">Method</th>
                                            <th className="py-3 px-4 font-bold">Endpoint</th>
                                            <th className="py-3 px-4 font-bold">Kegunaan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 bg-white">
                                        {apiEndpoints.map((ep) => (
                                            <tr key={ep.path} className="align-top">
                                                <td className="py-3 px-4">
                                                    <MethodBadge method={ep.method} />
                                                </td>
                                                <td className="py-3 px-4 font-mono text-xs font-semibold text-slate-900 whitespace-nowrap">
                                                    {ep.path}
                                                </td>
                                                <td className="py-3 px-4 text-xs text-slate-600 leading-relaxed">
                                                    {ep.desc}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {/* Interactive Code Examples */}
                            <div className="flex flex-wrap items-center justify-between gap-3 mb-3">
                                <div className="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs font-semibold">
                                    {[
                                        { key: 'send', label: 'Kirim Teks' },
                                        { key: 'media', label: 'Kirim Media' },
                                        { key: 'quota', label: 'Cek Kuota' },
                                    ].map((t) => (
                                        <button
                                            key={t.key}
                                            type="button"
                                            onClick={() => setApiTab(t.key)}
                                            className={`px-3 py-1.5 rounded-md transition-colors cursor-pointer ${
                                                apiTab === t.key ? 'bg-white text-[#1e50ff] shadow-2xs' : 'text-slate-600'
                                            }`}
                                        >
                                            {t.label}
                                        </button>
                                    ))}
                                </div>

                                <div className="flex flex-wrap items-center gap-1">
                                    {[
                                        { key: 'curl', label: 'cURL' },
                                        { key: 'laravel', label: 'Laravel' },
                                        { key: 'php', label: 'PHP' },
                                        { key: 'nodejs', label: 'Node.js' },
                                        { key: 'python', label: 'Python' },
                                    ].map((l) => (
                                        <button
                                            key={l.key}
                                            type="button"
                                            onClick={() => setApiLang(l.key)}
                                            className={`px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer ${
                                                apiLang === l.key
                                                    ? 'bg-slate-900 text-white border-slate-900'
                                                    : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                                            }`}
                                        >
                                            {l.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <CodeBlock
                                title={`${apiTab === 'quota' ? 'GET /api/v1/quota' : apiTab === 'media' ? 'POST /api/v1/messages/send-media' : 'POST /api/v1/messages/send'} — ${apiLang.toUpperCase()}`}
                                code={apiSnippets[apiTab][apiLang]}
                            />

                            <h3 className="text-base font-bold text-slate-900 mt-6 mb-2">Contoh Respons Berhasil (HTTP 200)</h3>
                            <CodeBlock
                                title="JSON Response"
                                code={`{
  "status": true,
  "message": "Pesan berhasil diproses dan dikirim via SAPA Baileys Engine",
  "data": {
    "message_id": 148,
    "device_id": 1,
    "recipient": "+6281234567890",
    "status": "sent",
    "created_at": "2026-12-28T10:15:30+00:00"
  },
  "quota": {
    "monthly_total": 50000,
    "remaining": 49999,
    "used": 1,
    "percentage_remaining": 100
  }
}`}
                            />

                            <h3 className="text-base font-bold text-slate-900 mt-6 mb-3">Arti Kode Error API</h3>
                            <div className="overflow-x-auto rounded-xl border border-slate-200">
                                <table className="w-full text-left text-xs sm:text-sm border-collapse">
                                    <thead>
                                        <tr className="bg-slate-50 border-b border-slate-200 text-slate-700">
                                            <th className="py-3 px-4 font-bold">HTTP</th>
                                            <th className="py-3 px-4 font-bold">Kode Error</th>
                                            <th className="py-3 px-4 font-bold">Cara Mengatasi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 bg-white">
                                        {errorCodes.map(([code, errCode, reason]) => (
                                            <tr key={errCode} className="align-top">
                                                <td className="py-2.5 px-4 font-mono text-xs font-bold text-slate-900">
                                                    {code}
                                                </td>
                                                <td className="py-2.5 px-4 font-mono text-xs text-rose-600 whitespace-nowrap">
                                                    {errCode}
                                                </td>
                                                <td className="py-2.5 px-4 text-xs text-slate-600">{reason}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* ==================== 5. WEBHOOK ==================== */}
                        <div>
                            <SectionHeading
                                id="webhook"
                                icon={Webhook}
                                eyebrow="05 · Webhook"
                                title="Menerima Event Real-Time lewat Webhook"
                                description="Daftarkan URL HTTPS aplikasi Anda di menu /api-access agar SAPA dapat mengirimkan notifikasi otomatis saat ada pesan masuk atau perubahan status pengiriman."
                            />

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5">
                                {[
                                    ['message.received', 'Dipicu saat pelanggan membalas atau mengirim pesan masuk ke nomor WhatsApp Anda.'],
                                    ['message.status', 'Dipicu saat status pesan berubah menjadi sent, delivered, atau read.'],
                                    ['device.connected', 'Dipicu saat perangkat WhatsApp berhasil tersambung.'],
                                    ['device.disconnected', 'Dipicu saat koneksi perangkat terputus agar tim Anda bisa segera cek.'],
                                ].map(([ev, desc]) => (
                                    <div key={ev} className="rounded-xl border border-slate-200 bg-white p-4">
                                        <p className="font-mono text-xs font-bold text-[#1e50ff] mb-1">{ev}</p>
                                        <p className="text-xs text-slate-600 leading-relaxed">{desc}</p>
                                    </div>
                                ))}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 mb-2">
                                <h3 className="text-base font-bold text-slate-900">Contoh Penerima Webhook di Server Anda</h3>
                                <div className="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs font-semibold">
                                    <button
                                        type="button"
                                        onClick={() => setWebhookLang('laravel')}
                                        className={`px-3 py-1 rounded-md transition-colors cursor-pointer ${
                                            webhookLang === 'laravel' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'
                                        }`}
                                    >
                                        Laravel
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setWebhookLang('nodejs')}
                                        className={`px-3 py-1 rounded-md transition-colors cursor-pointer ${
                                            webhookLang === 'nodejs' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600'
                                        }`}
                                    >
                                        Node.js (Express)
                                    </button>
                                </div>
                            </div>
                            <CodeBlock
                                title={webhookLang === 'laravel' ? 'Laravel Webhook Handler' : 'Express.js Webhook Handler'}
                                code={webhookReceiverSnippets[webhookLang]}
                            />
                        </div>

                        {/* ==================== 6. PAKET, KUOTA & PEMBAYARAN ==================== */}
                        <div>
                            <SectionHeading
                                id="langganan"
                                icon={CreditCard}
                                eyebrow="06 · Langganan"
                                title="Paket, Kuota Pesan & Pembayaran"
                                description="Kelola masa aktif, upgrade paket, dan unduh bukti pembayaran langsung dari menu Paket & Kuota (/subscriptions)."
                            />

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-5">
                                <div className="rounded-xl border border-slate-200 bg-white p-4">
                                    <div className="flex items-center gap-2 font-bold text-sm text-slate-900 mb-1.5">
                                        <ShieldCheck className="w-4 h-4 text-[#1e50ff]" />
                                        <span>Kuota Transparan</span>
                                    </div>
                                    <p className="text-xs text-slate-600 leading-relaxed">
                                        Kuota hanya berkurang ketika pesan benar-benar berhasil dikirim. Anda juga bisa
                                        memantau sisa kuota lewat header <code className="font-mono text-[11px]">X-Quota-Remaining</code>.
                                    </p>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-white p-4">
                                    <div className="flex items-center gap-2 font-bold text-sm text-slate-900 mb-1.5">
                                        <CreditCard className="w-4 h-4 text-[#1e50ff]" />
                                        <span>Pembayaran Praktis</span>
                                    </div>
                                    <p className="text-xs text-slate-600 leading-relaxed">
                                        Mendukung pilihan siklus bulanan maupun tahunan via <strong>QRIS</strong>,{' '}
                                        <strong>Virtual Account</strong>, dan <strong>Transfer Bank</strong> lengkap
                                        dengan halaman Invoice resmi.
                                    </p>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-white p-4">
                                    <div className="flex items-center gap-2 font-bold text-sm text-slate-900 mb-1.5">
                                        <Smartphone className="w-4 h-4 text-[#1e50ff]" />
                                        <span>Upgrade Kapan Saja</span>
                                    </div>
                                    <p className="text-xs text-slate-600 leading-relaxed">
                                        Butuh lebih banyak nomor WhatsApp atau kuota pesan? Lihat perbandingan paket di{' '}
                                        <Link href="/harga" className="text-[#1e50ff] font-semibold hover:underline">
                                            halaman Harga
                                        </Link>{' '}
                                        dan upgrade langsung dari dashboard.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {/* ==================== 7. SOLUSI KENDALA UMUM ==================== */}
                        <div>
                            <SectionHeading
                                id="bantuan"
                                icon={HelpCircle}
                                eyebrow="07 · Bantuan"
                                title="Solusi Kendala Umum"
                                description="Jawaban cepat untuk hal-hal yang paling sering ditanyakan saat memakai dashboard maupun API SAPA."
                            />

                            <div className="space-y-3 mb-7">
                                {faqItems.map((item) => (
                                    <div
                                        key={item.q}
                                        className="rounded-xl border border-slate-200 bg-white p-4 space-y-1.5"
                                    >
                                        <p className="text-sm font-bold text-slate-900">{item.q}</p>
                                        <p className="text-xs text-slate-600 leading-relaxed">{item.a}</p>
                                    </div>
                                ))}
                            </div>

                            <div className="rounded-xl border border-slate-200 bg-slate-50 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div>
                                    <p className="text-sm font-bold text-slate-900">Masih butuh bantuan integrasi?</p>
                                    <p className="text-xs text-slate-600 mt-0.5">
                                        Tim dukungan SAPA siap membantu Senin – Jumat pukul 08.00 – 16.00 WIB.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-3 text-xs font-semibold">
                                    <a
                                        href="mailto:support@sapa.id"
                                        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-slate-200 text-slate-800 hover:border-blue-300 hover:text-[#1e50ff]"
                                    >
                                        <Mail className="w-3.5 h-3.5 text-[#1e50ff]" />
                                        <span>support@sapa.id</span>
                                    </a>
                                    <span className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-slate-200 text-slate-800">
                                        <Phone className="w-3.5 h-3.5 text-[#1e50ff]" />
                                        <span>+62 838-6012-467</span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Bottom CTA Strip */}
                        <div className="rounded-2xl border border-blue-200 bg-gradient-to-br from-blue-50 via-white to-slate-50 p-6 sm:p-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-5">
                            <div className="space-y-1.5 max-w-xl">
                                <h3 className="text-lg font-extrabold text-slate-900">
                                    Siap menghubungkan WhatsApp dengan sistem Anda?
                                </h3>
                                <p className="text-xs sm:text-sm text-slate-600">
                                    Buat workspace sekarang untuk langsung mencoba Broadcast terjadwal, Auto-Reply AI,
                                    dan REST API SAPA.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                                <button
                                    type="button"
                                    onClick={() => openRegisterModal()}
                                    className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#1e50ff] hover:bg-[#153ec7] text-white text-xs font-bold transition-colors shadow-xs cursor-pointer"
                                >
                                    <span>Mulai Sekarang</span>
                                    <ArrowUpRight className="w-3.5 h-3.5" />
                                </button>
                                <Link
                                    href="/faq"
                                    className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-bold transition-colors"
                                >
                                    <span>Lihat FAQ Lengkap</span>
                                </Link>
                            </div>
                        </div>
                    </article>
                </div>
            </section>
        </PublicLayout>
    );
}
