import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { Lock, ArrowLeft } from 'lucide-react';
import PublicLayout from '../../Layouts/PublicLayout';

export default function Privacy({ plans = [], stats = {} }) {
    const sections = [
        {
            title: '1. Komitmen Perlindungan Data Pribadi (UU PDP)',
            body: 'SAPA berkomitmen melindungi data pribadi pengguna dan kontak pelanggan sesuai prinsip Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP) Republik Indonesia. Pemrosesan data dilakukan secara transparan, terbatas pada tujuan layanan, dan dilengkapi pengamanan teknis yang wajar.',
        },
        {
            title: '2. Data yang Kami Kumpulkan',
            body: 'Kami memproses informasi akun (nama, alamat email, nomor telepon, nama workspace), metadata perangkat gateway, daftar kontak yang diunggah pengguna, serta log pengiriman pesan yang diperlukan untuk menampilkan status pengiriman, kuota, dan dukungan teknis.',
        },
        {
            title: '3. Isolasi Multi-Tenant & Keamanan',
            body: 'Setiap workspace terisolasi secara logis pada tingkat basis data dan sesi gateway. API key disimpan dalam bentuk hash kriptografis (SHA-256), kata sandi disimpan dengan algoritma hashing standar industri (bcrypt), dan komunikasi web dilindungi oleh header keamanan HTTP serta enkripsi TLS pada lingkungan produksi.',
        },
        {
            title: '4. Pemrosesan oleh Pihak Ketiga (AI & Gateway)',
            body: 'Apabila pengguna mengaktifkan fitur asisten AI dengan API key milik sendiri, teks pesan yang diproses akan diteruskan ke layanan model bahasa terkait (seperti Google Gemini) melalui koneksi terenkripsi hanya untuk menghasilkan balasan yang diminta.',
        },
        {
            title: '5. Hak Subjek Data & Retensi',
            body: 'Pengguna berhak mengakses, memperbarui, mengekspor, atau meminta penghapusan data akun dan kontak pada workspace miliknya kapan saja melalui dashboard atau dengan menghubungi tim dukungan kami. Data akan disimpan selama akun aktif atau sesuai kewajiban hukum yang berlaku.',
        },
        {
            title: '6. Kontak Perlindungan Data',
            body: 'Untuk permintaan akses data, koreksi, penghapusan, atau pelaporan insiden keamanan, hubungi kami melalui email support@sapa.id dengan mencantumkan nama workspace terdaftar.',
        },
    ];

    return (
        <PublicLayout plans={plans} stats={stats}>
            <Head title="Kebijakan Privasi (UU PDP) — SAPA" />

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
                        <div className="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-center text-emerald-700">
                            <Lock className="w-5 h-5" />
                        </div>
                        <div>
                            <h1 className="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                                Kebijakan Privasi &amp; Perlindungan Data
                            </h1>
                            <p className="text-xs text-slate-500">
                                Terakhir diperbarui: Desember 2026 — Mengacu pada UU PDP Indonesia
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
                    Lihat juga{' '}
                    <Link href="/syarat-layanan" className="text-[#1e50ff] font-semibold hover:underline">
                        Syarat &amp; Ketentuan Layanan
                    </Link>
                    .
                </p>
            </section>
        </PublicLayout>
    );
}
