import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { ShieldAlert, ArrowLeft } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';

export default function Terms({ plans = [], stats = {} }) {
    const sections = [
        {
            title: '1. Ruang Lingkup Layanan',
            body: 'SAPA (Sistem Automisasi Pesan & Alert) menyediakan platform manajemen gateway WhatsApp berbasis WebSocket, pengiriman pesan terjadwal, auto-reply berbasis kata kunci/AI, serta antarmuka REST API untuk kebutuhan operasional bisnis dan institusi.',
        },
        {
            title: '2. Ketentuan Penggunaan & Kebijakan Anti-Spam',
            body: 'Pengguna wajib memastikan setiap penerima pesan telah memberikan persetujuan (opt-in) untuk dihubungi. SAPA melarang keras pengiriman pesan spam, penipuan, phishing, konten melanggar hukum, ujaran kebencian, perjudian, maupun distribusi massal tanpa izin. Pelanggaran dapat mengakibatkan penangguhan sementara atau pemutusan akses workspace tanpa pengembalian dana.',
        },
        {
            title: '3. Kepatuhan terhadap Kebijakan Pihak Ketiga',
            body: 'Koneksi WhatsApp menggunakan sesi perangkat tertaut. Pengguna memahami bahwa perubahan kebijakan atau pembatasan otomatis dari penyedia platform pihak ketiga (WhatsApp/Meta) berada di luar kendali SAPA. Pengguna bertanggung jawab menjaga jeda pengiriman dan kualitas interaksi nomornya.',
        },
        {
            title: '4. Paket Langganan, Kuota, dan Pembayaran',
            body: 'Setiap akun baru menerima masa uji coba (trial) sesuai ketentuan yang berlaku. Aktivasi paket berbayar dilakukan setelah pembayaran diverifikasi oleh sistem atau tim administrasi. Batas jumlah perangkat, kontak, broadcast harian, kuota pesan bulanan, dan rate limit API mengikuti spesifikasi paket aktif.',
        },
        {
            title: '5. Keamanan Akun & Kredensial API',
            body: 'Pengguna bertanggung jawab penuh atas kerahasiaan kata sandi, API key, dan akses perangkat yang ditautkan ke workspace. Segala aktivitas yang dilakukan menggunakan kredensial workspace dianggap sebagai tindakan sah pemilik akun.',
        },
        {
            title: '6. Perubahan Ketentuan',
            body: 'SAPA dapat memperbarui Syarat & Ketentuan ini sewaktu-waktu untuk menyesuaikan regulasi atau peningkatan layanan. Perubahan signifikan akan diinformasikan melalui halaman ini atau notifikasi sistem.',
        },
    ];

    return (
        <PublicLayout plans={plans} stats={stats}>
            <Head title="Syarat & Ketentuan Layanan — SAPA" />

            <section className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 space-y-8">
                <div className="space-y-3">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#1e50ff] hover:underline"
                    >
                        <ArrowLeft className="w-3.5 h-3.5" />
                        <span>Kembali ke Beranda</span>
                    </Link>
                    <div className="flex items-center gap-3">
                        <div className="w-10 h-10 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-center text-[#1e50ff]">
                            <ShieldAlert className="w-5 h-5" />
                        </div>
                        <div>
                            <h1 className="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                                Syarat &amp; Ketentuan Layanan
                            </h1>
                            <p className="text-xs text-slate-500">
                                Terakhir diperbarui: Desember 2026 — Termasuk Kebijakan Anti-Spam
                            </p>
                        </div>
                    </div>
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 space-y-6 shadow-xs">
                    {sections.map((section) => (
                        <div key={section.title} className="space-y-2">
                            <h2 className="text-base font-bold text-slate-900">{section.title}</h2>
                            <p className="text-sm text-slate-600 leading-relaxed">{section.body}</p>
                        </div>
                    ))}
                </div>

                <p className="text-xs text-slate-500 text-center">
                    Pertanyaan mengenai ketentuan ini dapat dikirim ke{' '}
                    <a href="mailto:support@sapa.id" className="text-[#1e50ff] font-semibold hover:underline">
                        support@sapa.id
                    </a>
                    . Lihat juga{' '}
                    <Link href="/kebijakan-privasi" className="text-[#1e50ff] font-semibold hover:underline">
                        Kebijakan Privasi (UU PDP)
                    </Link>
                    .
                </p>
            </section>
        </PublicLayout>
    );
}
