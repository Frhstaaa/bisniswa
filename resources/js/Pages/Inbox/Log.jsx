import React, { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Check, CheckCheck, Clock, MessageSquare, Reply, Search, XCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Button } from '../../Components/ui/button';

const states = {
    '': ['Semua', MessageSquare, 'text-slate-600 bg-slate-100'],
    unread: ['Belum dibaca', Check, 'text-amber-800 bg-amber-50 border-amber-200/70'],
    read: ['Sudah dibaca', CheckCheck, 'text-blue-700 bg-blue-50 border-blue-200/70'],
    replied: ['Dibalas', Reply, 'text-teal-700 bg-teal-50 border-teal-200/70'],
    failed: ['Gagal', XCircle, 'text-red-700 bg-red-50 border-red-200/70'],
    pending: ['Lainnya', Clock, 'text-slate-600 bg-slate-100 border-slate-200'],
};
const pending = { queued: 'Antrean', sending: 'Mengirim', simulated: 'Simulasi' };

function MessageRow({ message }) {
    const [label, Icon, color] = states[message.category] || states.pending;

    return (
        <li className="flex items-center justify-between gap-4 px-5 py-3.5 hover:bg-slate-50/70 transition-colors">
            <span className="min-w-0 truncate font-mono text-sm font-semibold tabular-nums text-slate-800">
                {message.receiver_number}
            </span>
            <span className={'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium whitespace-nowrap ' + color}>
                <Icon size={14} />
                {pending[message.status] || label}
            </span>
        </li>
    );
}

export default function MessageLog({ messages, counts, filters }) {
    const [query, setQuery] = useState(filters.q);
    const total = Object.values(counts).reduce((sum, n) => sum + Number(n), 0);
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (!document.hidden) router.reload({ only: ['messages', 'counts'] });
        }, 15000);
        return () => window.clearInterval(timer);
    }, []);

    function filter(state) {
        router.get('/message-log', { q: query.trim(), state }, { preserveScroll: true });
    }

    return (
        <AppLayout title="Log Pesan">
            <Head title="Log Pesan — SAPA" />
            <div className="@container space-y-5 text-slate-900">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Log pesan keluar</h1>
                        <p className="mt-1 text-xs text-slate-500">Diperbarui otomatis setiap 15 detik</p>
                    </div>
                    <form className="flex w-full gap-2 @min-[640px]:w-auto" onSubmit={event => { event.preventDefault(); filter(filters.state); }}>
                        <input type="search" maxLength={100} value={query} onChange={event => setQuery(event.target.value)}
                            aria-label="Cari nomor kontak" placeholder="Cari nomor kontak..."
                            className="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 text-sm @min-[640px]:w-64" />
                        <Button><Search /> Cari</Button>
                    </form>
                </div>

                <div className="grid grid-cols-2 gap-2 @min-[340px]:grid-cols-3 @min-[880px]:grid-cols-6">
                    {Object.entries(states).map(([key, [label, Icon, color]]) => (
                        <button key={key} onClick={() => filter(key)} aria-pressed={filters.state === key}
                            className="flex cursor-pointer flex-col items-start justify-between gap-2 rounded-xl border border-slate-200 bg-white p-2.5 text-left hover:border-blue-400 aria-pressed:border-blue-600 aria-pressed:bg-blue-50/60 aria-pressed:ring-1 aria-pressed:ring-blue-600 @min-[560px]:p-3.5">
                            <span className="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                                <Icon className={'hidden size-6 rounded-md p-1 @min-[560px]:block ' + color} />{label}
                            </span>
                            <strong className="text-xl leading-6 tabular-nums">{Number(key ? counts[key] || 0 : total).toLocaleString('id-ID')}</strong>
                        </button>
                    ))}
                </div>

                <section className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div className="flex items-center justify-between gap-2 px-5 py-3">
                        <h2 className="text-sm font-semibold">{messages.total.toLocaleString('id-ID')} kontak</h2>
                    </div>
                    <div className="flex items-center justify-between border-y border-slate-200 bg-slate-50 px-5 py-2.5 text-xs font-semibold text-slate-600">
                        <span>Nomor Kontak</span>
                        <span>Status</span>
                    </div>
                    <ul className="divide-y divide-slate-100">
                        {messages.data.map(message => <MessageRow key={message.id} message={message} />)}
                    </ul>
                    {!messages.data.length && <p className="p-10 text-center text-sm text-slate-600">Tidak ada data untuk pilihan ini.</p>}
                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 text-xs text-slate-600">
                        <span>Halaman {messages.current_page} dari {messages.last_page}</span>
                        <div className="flex gap-2">
                            {messages.prev_page_url && <Button asChild size="sm" variant="outline"><Link href={messages.prev_page_url}>Sebelumnya</Link></Button>}
                            {messages.next_page_url && <Button asChild size="sm" variant="outline"><Link href={messages.next_page_url}>Berikutnya</Link></Button>}
                        </div>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
