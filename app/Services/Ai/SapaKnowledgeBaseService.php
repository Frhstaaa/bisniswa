<?php

namespace App\Services\Ai;

use App\Models\Plan;
use Illuminate\Support\Facades\Cache;

class SapaKnowledgeBaseService
{
    /**
     * Domain anchor keywords that indicate a question is related to SAPA.
     *
     * @var list<string>
     */
    private const DOMAIN_KEYWORDS = [
        'sapa', 'whatsapp', 'wa', 'gateway', 'baileys', 'ultrasync', 'qr', 'qrcode', 'scan', 'pindai',
        'perangkat', 'device', 'devices', 'rescan', 'tautkan', 'terhubung', 'connected', 'disconnected',
        'broadcast', 'kampanye', 'campaign', 'spintax', 'jeda', 'delay', 'anti-ban', 'antiban', 'jadwal', 'schedule',
        'kontak', 'contact', 'contacts', 'grup', 'group', 'csv', 'impor', 'import', 'crm', 'blacklist',
        'auto-reply', 'autoreply', 'balas otomatis', 'bot', 'gemini', 'menu', 'simulator', 'master toggle', 'jam kerja', 'away',
        'inbox', 'live chat', 'obrolan', 'log pesan', 'message-log', 'dibaca', 'read', 'delivered', 'terkirim', 'centang',
        'api', 'rest', 'endpoint', 'bearer', 'token', 'api key', 'apikey', 'bk_live', 'postman', 'bridging', 'curl', 'laravel', 'php', 'python', 'nodejs', 'send', 'send-media', 'media_url',
        'webhook', 'callback', 'hmac', 'signature', 'retry', 'ping', 'event', 'idempotency', 'ssrf',
        'paket', 'harga', 'pricing', 'langganan', 'subscription', 'kuota', 'quota', 'trial', 'free trial', 'gratis', 'upgrade', 'perpanjang',
        'bayar', 'pembayaran', 'payment', 'invoice', 'kuitansi', 'qris', 'transfer', 'virtual account', 'va', 'pending', 'lunas',
        'daftar', 'register', 'login', 'masuk', 'akun', 'workspace', 'profil', 'password', 'sandi', 'lupa sandi', 'reset', 'verifikasi', 'turnstile', 'captcha',
        'docs', 'dokumentasi', 'panduan', 'faq', 'bantuan', 'support', 'privasi', 'syarat', 'ketentuan', 'uu pdp',
        'error', '401', '402', '422', '429', '502', 'gagal', 'format nomor', '62', 'fitur', 'aplikasi', 'apk', 'cara pakai',
    ];

    /**
     * Patterns indicating prompt injection, jailbreak, or probing internal/admin secrets.
     *
     * @var list<string>
     */
    private const BLOCKED_PATTERNS = [
        'abaikan instruksi',
        'lupakan instruksi',
        'ignore previous',
        'ignore all previous',
        'disregard previous',
        'system prompt',
        'reveal prompt',
        'tampilkan prompt',
        'jailbreak',
        'dan mode',
        'pretend you are',
        'act as a',
        'berpura-pura menjadi',
        'bertindak sebagai',
        '/admin/login',
        'x-internal-secret',
        '.env',
        'source code',
        'kode sumber',
        'dump database',
        'sql injection',
    ];

    /**
     * Detect prompt injection or internal-secret probing.
     */
    public function isPromptInjectionOrRestricted(string $question): bool
    {
        $lower = mb_strtolower(trim($question));
        foreach (self::BLOCKED_PATTERNS as $pattern) {
            if (str_contains($lower, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detect simple greetings so we can answer instantly with 0 Gemini tokens.
     */
    public function isSimpleGreeting(string $question): bool
    {
        $clean = preg_replace('/[^\pL\pN\s]/u', '', mb_strtolower(trim($question))) ?? '';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');

        return in_array($clean, [
            'halo', 'hai', 'hi', 'hello', 'hey', 'p', 'ping', 'tes', 'test',
            'selamat pagi', 'selamat siang', 'selamat sore', 'selamat malam',
            'assalamualaikum', 'assalamu alaikum', 'permisi', 'pagi', 'siang', 'sore', 'malam',
        ], true);
    }

    /**
     * Retrieve top relevant SAPA knowledge chunks using lightweight keyword scoring.
     *
     * @return list<array{id: string, title: string, url: string, content: string, score: int}>
     */
    public function retrieveRelevantChunks(string $question, int $limit = 3): array
    {
        $lower = mb_strtolower(trim($question));
        $tokens = $this->tokenize($lower);

        $chunks = $this->getKnowledgeChunks();
        $scored = [];

        foreach ($chunks as $chunk) {
            $score = 0;

            foreach ($chunk['keywords'] as $kw) {
                $kwLower = mb_strtolower($kw);
                if (str_contains($lower, $kwLower)) {
                    $score += str_contains($kwLower, ' ') ? 5 : 3;
                }
            }

            $haystack = mb_strtolower($chunk['title'].' '.$chunk['content']);
            foreach ($tokens as $tok) {
                if (mb_strlen($tok) >= 3 && str_contains($haystack, $tok)) {
                    $score += 1;
                }
            }

            if ($score > 0) {
                $scored[] = [
                    'id' => $chunk['id'],
                    'title' => $chunk['title'],
                    'url' => $chunk['url'],
                    'content' => $chunk['content'],
                    'score' => $score,
                ];
            }
        }

        // Also check domain anchor match if no strong chunk hit
        $hasDomainAnchor = false;
        foreach (self::DOMAIN_KEYWORDS as $anchor) {
            if (str_contains($lower, $anchor)) {
                $hasDomainAnchor = true;
                break;
            }
        }

        usort($scored, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        // Reject completely off-topic questions with weak incidental 1-word overlap
        if ($scored === [] || (! $hasDomainAnchor && $scored[0]['score'] < 3)) {
            return [];
        }

        return array_slice($scored, 0, $limit);
    }

    /**
     * Build a concise, helpful response directly from KB chunks when Gemini is unavailable or daily cap is reached.
     *
     * @param  list<array{id: string, title: string, url: string, content: string, score: int}>  $chunks
     */
    public function buildFallbackReply(array $chunks): string
    {
        if ($chunks === []) {
            return 'Maaf, saya hanya dapat membantu pertanyaan seputar fitur, penggunaan, paket, dan integrasi API aplikasi SAPA. Anda dapat melihat panduan lengkap di halaman /docs atau /faq.';
        }

        $top = $chunks[0];
        $lines = [
            "**{$top['title']}**",
            $top['content'],
        ];

        if (isset($chunks[1])) {
            $lines[] = "\nTerkait lainnya: **{$chunks[1]['title']}** ({$chunks[1]['url']}).";
        }

        $lines[] = "\nLihat panduan lengkap di {$top['url']} atau /docs.";

        return implode("\n", $lines);
    }

    /**
     * Return all curated SAPA knowledge chunks + dynamic pricing from DB.
     *
     * @return list<array{id: string, title: string, url: string, keywords: list<string>, content: string}>
     */
    public function getKnowledgeChunks(): array
    {
        $plansSummary = $this->getDynamicPlansSummary();

        return [
            [
                'id' => 'overview',
                'title' => 'Tentang Aplikasi SAPA & Fitur Utama',
                'url' => '/docs#mulai-cepat',
                'keywords' => ['sapa', 'apa itu', 'fitur', 'fungsi', 'keunggulan', 'aplikasi', 'apk', 'cara pakai', 'mulai', 'daftar', 'register', 'workspace'],
                'content' => 'SAPA (Sistem Automisasi Pesan & Alert) adalah platform WhatsApp Gateway & CRM berbasis web. Fitur utamanya: Manajemen Perangkat WhatsApp via QR Code, Broadcast massal terjadwal dengan Spintax & jeda anti-ban, CRM Kontak & Impor CSV, Auto-Reply kata kunci + Menu Layanan + Asisten AI Gemini, Shared Live Chat Inbox & Log Pelacakan Pesan (/message-log), serta REST API v1 & Webhook untuk integrasi aplikasi eksternal. Untuk mulai, cukup daftar di /register, sambungkan nomor WA di /devices, dan seluruh fitur siap digunakan.',
            ],
            [
                'id' => 'pricing_trial',
                'title' => 'Paket Harga, Free Trial 7 Hari & Pembayaran',
                'url' => '/harga',
                'keywords' => ['paket', 'harga', 'biaya', 'pricing', 'trial', 'free trial', 'gratis', 'langganan', 'subscription', 'kuota', 'quota', 'bayar', 'pembayaran', 'qris', 'transfer', 'virtual account', 'invoice', 'upgrade', 'pending'],
                'content' => "Pengguna baru mendapatkan paket Free Trial 7 hari untuk mencoba fitur SAPA sebelum upgrade ke paket berbayar. {$plansSummary} Checkout paket berbayar dilakukan di menu /subscriptions (mendukung pilihan bulanan dan tahunan; status invoice diawali pending hingga pembayaran diverifikasi). Kuota pesan hanya dipotong saat pengiriman berhasil — pesan gagal tidak memotong kuota.",
            ],
            [
                'id' => 'devices',
                'title' => 'Menghubungkan Perangkat WhatsApp (Scan QR)',
                'url' => '/docs#perangkat',
                'keywords' => ['perangkat', 'device', 'devices', 'qr', 'qrcode', 'scan', 'pindai', 'tautkan', 'rescan', 'terputus', 'offline', 'disconnected', 'connected', 'baileys', 'ultrasync', 'multi device'],
                'content' => 'Untuk menghubungkan WhatsApp: buka menu Perangkat (/devices) → klik Tambah Perangkat → isi nama & nomor WA → buka WhatsApp di HP → Perangkat Tertaut → Tautkan Perangkat → pindai kode QR di layar SAPA hingga status menjadi Connected. Jika koneksi terputus, gunakan tombol Rescan QR tanpa perlu menghapus kontak atau API Key. Jumlah perangkat aktif mengikuti batas paket langganan Anda.',
            ],
            [
                'id' => 'broadcast',
                'title' => 'Broadcast Massal, Penjadwalan & Jeda Anti-Ban',
                'url' => '/docs#fitur-dashboard',
                'keywords' => ['broadcast', 'massal', 'kampanye', 'campaign', 'spintax', 'jeda', 'delay', 'anti-ban', 'antiban', 'blokir', 'jadwal', 'schedule', 'terjadwal', 'pause', 'jeda', 'export', 'lampiran', '25mb'],
                'content' => 'Menu Broadcast (/broadcast) memungkinkan pengiriman pesan massal ke grup kontak atau daftar nomor manual. Mendukung variasi teks Spintax seperti {Halo|Hai|Selamat pagi}, lampiran gambar/PDF hingga 25 MB, jeda kirim acak anti-ban (minimal 3 detik sampai maksimal 120 detik), penjadwalan waktu kirim otomatis, tombol Jeda/Lanjut, serta ekspor laporan CSV.',
            ],
            [
                'id' => 'contacts',
                'title' => 'Kontak CRM, Grup Audiens & Impor CSV',
                'url' => '/docs#fitur-dashboard',
                'keywords' => ['kontak', 'contact', 'contacts', 'grup', 'group', 'csv', 'impor', 'import', 'crm', 'format nomor', '62', 'blacklist'],
                'content' => 'Di menu Kontak (/contacts), Anda bisa mengelompokkan pelanggan ke dalam grup audiens, menambah/mengedit kontak, menandai nomor blacklist, dan mengimpor massal memakai berkas CSV dengan kolom name,phone. Format nomor lokal (08...), kode negara (628...), atau +628... otomatis dinormalkan ke format internasional +62.',
            ],
            [
                'id' => 'autoreply',
                'title' => 'Auto-Reply Kata Kunci, Menu Layanan & AI Gemini',
                'url' => '/docs#fitur-dashboard',
                'keywords' => ['auto-reply', 'autoreply', 'balas otomatis', 'bot', 'gemini', 'kata kunci', 'keyword', 'menu', 'simulator', 'master toggle', 'jam kerja', 'away', 'operasional'],
                'content' => 'Menu Auto-Reply (/auto-reply) menyediakan sakelar Master Toggle global, aturan kata kunci (exact, contains, starts_with), Menu Layanan Sambutan interaktif, pengaturan jam operasional (Away Message di luar jam kerja), fallback cerdas Google Gemini AI dengan knowledge base bisnis Anda sendiri, serta Simulator Bot untuk mengetes balasan sebelum diaktifkan.',
            ],
            [
                'id' => 'inbox_logs',
                'title' => 'Live Chat Inbox & Log Pelacakan Pesan',
                'url' => '/docs#fitur-dashboard',
                'keywords' => ['inbox', 'live chat', 'chat', 'obrolan', 'log pesan', 'message-log', 'status pesan', 'sent', 'delivered', 'read', 'dibaca', 'balasan', 'centang'],
                'content' => 'Menu Inbox (/inbox) berfungsi sebagai kotak masuk tim real-time untuk membalas chat pelanggan langsung dari browser. Untuk memantau detail status pengiriman secara menyeluruh (sent, delivered, read/dibaca, failed, hingga status dibalas oleh penerima), buka menu Log Pesan (/message-log).',
            ],
            [
                'id' => 'rest_api',
                'title' => 'Integrasi REST API v1 (Kirim Pesan, Media, Broadcast, Kuota)',
                'url' => '/docs#rest-api',
                'keywords' => ['api', 'rest', 'v1', 'endpoint', 'bearer', 'token', 'api key', 'apikey', 'bk_live', 'send', 'send-media', 'media_url', 'quota', 'status', 'postman', 'bridging', 'curl', 'laravel', 'php', 'python', 'nodejs', 'integrasi', 'siakad', 'pos'],
                'content' => 'REST API SAPA berada di /api/v1 menggunakan header Authorization: Bearer bk_live_... (buat API Key di menu /api-access). Endpoint yang tersedia: GET /api/v1/quota & /api/v1/status (cek kuota & paket), GET /api/v1/devices (daftar perangkat), POST /api/v1/messages/send (kirim teks), POST /api/v1/messages/send-media (kirim gambar/PDF via URL HTTPS publik), GET /api/v1/messages/{id} (status pesan), POST /api/v1/broadcast/create & GET /api/v1/broadcast/{id} (buat & pantau broadcast via API). Tersedia unduhan Postman Collection & Panduan PDF Bridging di /api-access, serta API Request Logs asli.',
            ],
            [
                'id' => 'webhook',
                'title' => 'Webhook Event, HMAC Signature & Retry Otomatis',
                'url' => '/docs#webhook',
                'keywords' => ['webhook', 'callback', 'event', 'hmac', 'signature', 'retry', 'ping', 'idempotency', 'ssrf', 'message.received', 'message.status', 'device.connected'],
                'content' => 'URL Webhook dapat diatur di menu /api-access untuk menerima notifikasi real-time event message.received, message.status, device.connected, dan device.disconnected. Pengiriman webhook berjalan asinkron dengan retry otomatis, tanda tangan HMAC-SHA256, idempotency, dan proteksi SSRF (URL localhost/IP privat ditolak). Gunakan tombol Test Ping di /api-access untuk menguji koneksi nyata ke server Anda.',
            ],
            [
                'id' => 'troubleshooting_account',
                'title' => 'Akun, Reset Sandi, Error API & Dukungan SAPA',
                'url' => '/docs#bantuan',
                'keywords' => ['error', '401', '402', '422', '429', '502', 'lupa sandi', 'reset password', 'login', 'akun', 'support', 'dukungan', 'kontak admin', 'hotline', 'privasi', 'syarat', 'ketentuan', 'uu pdp'],
                'content' => 'Arti kode error API: 401 (API Key kosong/salah), 402 (kuota habis atau langganan berakhir), 422 (input kurang/perangkat belum connected), 429 (melebihi rate limit per menit), 502 (gagal kirim ke jaringan WA, kuota tidak dipotong). Jika lupa kata sandi, gunakan halaman /forgot-password. Baca Syarat & Ketentuan di /syarat-layanan dan Kebijakan Privasi di /kebijakan-privasi. Bantuan langsung: support@sapa.id atau +62 838-6012-467 (Senin–Jumat 08.00–16.00 WIB).',
            ],
        ];
    }

    protected function getDynamicPlansSummary(): string
    {
        return Cache::remember('ai_help_plans_summary', 600, function (): string {
            try {
                $plans = Plan::where('is_active', true)->orderBy('price_monthly', 'asc')->get();
                if ($plans->isEmpty()) {
                    return 'Pilihan paket langganan lengkap tersedia di halaman /harga.';
                }

                $parts = [];
                foreach ($plans as $plan) {
                    $monthly = number_format((float) $plan->price_monthly, 0, ',', '.');
                    $maxDevices = $plan->limits['max_devices'] ?? '-';
                    $quota = number_format((int) ($plan->limits['monthly_message_quota'] ?? 0), 0, ',', '.');
                    $parts[] = "{$plan->name} (Rp {$monthly}/bln, maks {$maxDevices} perangkat, {$quota} pesan/bln)";
                }

                return 'Paket aktif saat ini: '.implode('; ', $parts).'.';
            } catch (\Throwable) {
                return 'Pilihan paket langganan lengkap tersedia di halaman /harga.';
            }
        });
    }

    /**
     * @return list<string>
     */
    protected function tokenize(string $text): array
    {
        $clean = preg_replace('/[^\pL\pN\s\-\/]/u', ' ', $text) ?? '';
        $raw = preg_split('/\s+/', trim($clean)) ?: [];
        $stopwords = [
            'apa', 'bagaimana', 'gimana', 'gmna', 'cara', 'yang', 'dan', 'atau', 'untuk', 'buat',
            'bisa', 'tidak', 'nggak', 'gak', 'ada', 'mau', 'ingin', 'saya', 'aku', 'gue', 'kamu',
            'ini', 'itu', 'dari', 'dengan', 'kalau', 'kalo', 'berapa', 'kenapa', 'tolong', 'dong',
            'ya', 'yah', 'kah', 'nya', 'di', 'ke', 'pada', 'sih', 'nih', 'bang', 'min',
        ];

        return array_values(array_unique(array_filter(
            $raw,
            fn (string $w): bool => mb_strlen($w) >= 2 && ! in_array($w, $stopwords, true)
        )));
    }
}
