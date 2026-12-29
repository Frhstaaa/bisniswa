# SAPA

SAPA — **Sistem Automisasi Pesan & Alert**.

Platform SaaS otomasi pesan WhatsApp multi-tenant berbasis **Pure Baileys WebSocket**, dilengkapi Auto-Reply berbasis kata kunci (*keyword rules*), Menu Layanan Interaktif, fallback asisten **Google Gemini 2.5 Flash**, kampanye broadcast terjadwal, Shared Team Live Chat Inbox, serta REST API & Webhook terisolasi.

---

## Fitur Utama

- **Pure Baileys WebSocket Gateway**: Ringan, cepat, dan hemat memori tanpa ketergantungan browser Chromium. Mendukung multi-device terisolasi, *message retry cache*, dan resolusi `@lid` otomatis.
- **Auto-Reply & Asisten AI**:
  - Respon otomatis berbasis kata kunci (*exact*, *contains*, *starts_with*).
  - Menu Layanan Sambutan (*Greeting Menu*) interaktif.
  - Sakelar Utama Global (*Master Toggle*) & status per-aturan.
  - Fallback cerdas dengan **Google Gemini 2.5 Flash** (API key dikirim melalui header `x-goog-api-key`).
  - Simulator interaktif WhatsApp Bot di dashboard.
- **Shared Live Chat & Inbox**: Kotak masuk tim terpusat dengan sinkronisasi pesan berkala.
- **Kampanye Broadcast**: Pengiriman terjadwal dengan jeda anti-spam, spintax, dan penegakan kuota harian/bulanan sesuai paket.
- **Manajemen Kontak & CRM**: Pengelompokan kontak, import CSV, dan pembatasan kapasitas sesuai paket (`max_contacts`).
- **REST API & Webhooks**: Autentikasi Bearer token (hash SHA-256), rate limit dinamis per paket (`api_rate_limit_per_minute`), serta panduan bridging PDF.
- **Keamanan & Kepatuhan**:
  - Isolasi multi-tenant dan validasi `WHATSAPP_NODE_SECRET` wajib kuat di production.
  - Halaman legal [Syarat & Ketentuan](/syarat-layanan) dan [Kebijakan Privasi (UU PDP)](/kebijakan-privasi).
  - Command jadwal otomatis `subscriptions:check-expired` untuk transisi masa tenggang dan penangguhan langganan.

---

## Persyaratan Sistem

- PHP >= 8.3
- Node.js >= 20
- PostgreSQL >= 15 (atau MySQL/MariaDB untuk produksi)
- Composer & NPM

---

## Panduan Instalasi Lokal

1. **Clone Repository**:
   ```bash
   git clone https://github.com/Frhstaaa/bisniswa.git
   cd bisniswa
   ```

2. **Setup Dependensi PHP & Environment**:
   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```
   Isi `WHATSAPP_NODE_SECRET` pada `.env` dengan string acak kuat:
   ```bash
   openssl rand -hex 32
   ```

3. **Setup Database & Seeder (Development)**:
   ```bash
   php artisan migrate --seed
   ```
   > Catatan: `DatabaseSeeder` otomatis diblokir pada environment `production` agar akun demo tidak pernah dibuat di server produksi.

4. **Setup Frontend & Node.js Gateway**:
   ```bash
   npm install
   npm run build

   cd gateway-node
   npm install
   cd ..
   ```

5. **Menjalankan Layanan**:
   ```bash
   # Terminal 1: Laravel Web Server
   php artisan serve --port=8001

   # Terminal 2: WhatsApp Baileys Gateway Microservice
   PORT=3001 node gateway-node/server.js

   # Terminal 3: Scheduler (broadcast terjadwal & cek kedaluwarsa langganan)
   php artisan schedule:work

   # Terminal 4: Queue Worker
   php artisan queue:work --tries=3
   ```

---

## Pengujian & Deployment Produksi

- Jalankan style check: `vendor/bin/pint --test`
- Jalankan pengujian: `php artisan test --compact`
- Konfigurasi Supervisor dan Systemd untuk Octane, Baileys Gateway, dan Scheduler tersedia pada direktori [`deploy/`](deploy/).
