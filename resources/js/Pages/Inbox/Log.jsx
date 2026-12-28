import React, { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Check, CheckCheck, ChevronDown, Clock, Info, MessageSquare, Reply, Search, UserRound, XCircle } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Avatar, AvatarFallback } from '../../Components/ui/avatar';
import { Button } from '../../Components/ui/button';

const states = {
    '': ['Semua', MessageSquare, 'text-slate-600 bg-slate-100'],
    unread: ['Belum dibaca', Check, 'text-amber-800 bg-amber-50'],
    read: ['Dibaca', CheckCheck, 'text-blue-700 bg-blue-50'],
    replied: ['Dibalas', Reply, 'text-teal-700 bg-teal-50'],
    failed: ['Gagal', XCircle, 'text-red-700 bg-red-50'],
    pending: ['Lainnya', Clock, 'text-slate-600 bg-slate-100'],
};
const pending = { queued: 'Antrean', sending: 'Mengirim', simulated: 'Simulasi' };
const date = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'medium' });
const clock = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', timeStyle: 'short' });
const columns = 'items-center gap-x-4 px-4 @min-[880px]:grid-cols-[minmax(0,1.15fr)_minmax(0,1.8fr)_128px_100px_138px]';

function MessageRow({ message, name }) {
    const [expanded, setExpanded] = useState(false);
    const [label, Icon, color] = states[message.category];
    const created = new Date(message.created_at);
    const recipient = name || message.receiver_number;
    const initials = name?.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase();
    const events = [
        ['Terkirim', message.sent_at && !pending[message.status] && (message.status !== 'failed' || message.failed_at) && message.sent_at],
        ['Diterima', message.delivered_at],
        ['Dibaca', message.read_at],
        [message.reply_quoted ? 'Balasan langsung' : 'Balasan percakapan', message.replied_at],
        ['Gagal', message.failed_at],
    ].filter(([, value]) => value);
    const detailId = 'detail-' + message.id;

    return (
        <li className={expanded ? 'bg-blue-50/40' : 'hover:bg-slate-50/70'}>
            <div className={columns + ' grid grid-cols-[minmax(0,1fr)_auto] gap-y-3 py-3.5'}>
                <div className="flex min-w-0 items-center gap-2.5">
                    <Avatar className="hidden size-8 ring-0 @min-[350px]:flex">
                        <AvatarFallback className="bg-blue-50 font-semibold text-blue-700">
                            {initials || <UserRound size={15} />}
                        </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold" title={recipient}>{recipient}</p>
                        {name && <p className="truncate text-xs text-slate-500">{message.receiver_number}</p>}
                    </div>
                </div>
                <button type="button" aria-expanded={expanded} aria-controls={detailId} onClick={() => setExpanded(!expanded)}
                    className="col-span-2 row-start-2 min-w-0 cursor-pointer text-left @min-[880px]:col-span-1 @min-[880px]:row-auto">
                    <span className="line-clamp-2 text-[13px] leading-5 wrap-anywhere text-slate-700 hover:text-blue-700">
                        {message.content || 'Lampiran'}
                    </span>
                    {message.error_message && <span className="block truncate text-xs text-red-700">{message.error_message}</span>}
                </button>
                <span className={'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap justify-self-end @min-[880px]:justify-self-start ' + color}>
                    <Icon size={14} />{pending[message.status] || label}
                </span>
                <time dateTime={message.created_at} className="flex flex-wrap gap-x-2 text-xs leading-5 tabular-nums text-slate-600 @min-[880px]:flex-col">
                    <span>{date.format(created)}</span><span>{clock.format(created)}</span>
                </time>
                <div className="flex items-center justify-end gap-1.5">
                    <Button asChild variant="outline" size="sm" className="gap-1.5 px-2.5 shadow-none">
                        <Link href={'/inbox?phone=' + encodeURIComponent(message.receiver_number)}><MessageSquare /> Buka chat</Link>
                    </Button>
                    <Button variant="ghost" size="icon" aria-expanded={expanded} aria-controls={detailId}
                        aria-label={(expanded ? 'Tutup detail ' : 'Lihat detail ') + recipient} onClick={() => setExpanded(!expanded)}>
                        <ChevronDown className={expanded ? 'rotate-180' : ''} />
                    </Button>
                </div>
            </div>
            <div id={detailId} hidden={!expanded} className="px-4 pb-4">
                <div className="grid gap-5 rounded-lg border border-slate-200 bg-white p-4 text-sm @min-[680px]:grid-cols-[minmax(0,1fr)_300px]">
                    <div className="min-w-0 wrap-anywhere">
                        <h3 className="font-semibold">Pesan lengkap</h3>
                        <p className="mt-1 text-xs text-slate-500">{message.device?.name || 'Tanpa perangkat'}{message.campaign && ' · ' + message.campaign.name}</p>
                        <p className="mt-3 whitespace-pre-wrap text-slate-700">{message.content || 'Lampiran'}</p>
                        {message.error_message && <p className="mt-2 text-red-700">{message.error_message}</p>}
                    </div>
                    <div>
                        <h3 className="font-semibold">Riwayat status (WIB)</h3>
                        <dl className="mt-2 divide-y divide-slate-100 text-xs text-slate-600">
                            {[['Dibuat', message.created_at], ...events].map(([event, value]) => (
                                <div key={event} className="flex flex-wrap justify-between gap-1 py-2">
                                    <dt>{event}</dt>
                                    <dd className="tabular-nums">{date.format(new Date(value))} · {clock.format(new Date(value))}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </div>
            </div>
        </li>
    );
}

export default function MessageLog({ messages, contacts, counts, filters }) {
    const [query, setQuery] = useState(filters.q);
    const total = Object.values(counts).reduce((sum, n) => sum + Number(n), 0);
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (!document.hidden) router.reload({ only: ['messages', 'counts', 'contacts'] });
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
                        <p className="mt-1 text-xs text-slate-500">Diperbarui setiap 15 detik</p>
                    </div>
                    <form className="flex w-full gap-2 @min-[640px]:w-auto" onSubmit={event => { event.preventDefault(); filter(filters.state); }}>
                        <input type="search" maxLength={100} value={query} onChange={event => setQuery(event.target.value)}
                            aria-label="Cari nama, nomor, atau pesan" placeholder="Nama, nomor, atau isi pesan"
                            className="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 text-sm @min-[640px]:w-72" />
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
                    <div className="flex items-center justify-between gap-2 px-4 py-3">
                        <h2 className="text-sm font-semibold">{messages.total.toLocaleString('id-ID')} pesan</h2>
                        <details className="group text-xs">
                            <summary className="flex cursor-pointer items-center gap-1.5 text-slate-600 hover:text-blue-700">
                                <Info size={14} /> Arti status <ChevronDown size={14} className="group-open:rotate-180" />
                            </summary>
                        </details>
                    </div>
                    <p className="hidden px-4 pb-3 text-xs leading-5 text-slate-600 in-[section:has(details[open])]:block">
                        “Belum dibaca” berarti belum ada konfirmasi baca. Pelanggan bisa menonaktifkannya.
                        Balasan langsung mengutip pesan. Balasan percakapan diperkirakan dari pesan terakhir dalam 24 jam di perangkat yang sama.
                    </p>
                    <div className={columns + ' hidden border-y border-slate-200 bg-slate-50 py-2.5 text-xs font-semibold text-slate-600 @min-[880px]:grid'}>
                        <span>Penerima</span><span>Pesan</span><span>Status</span><span>Waktu (WIB)</span><span className="text-center">Tindakan</span>
                    </div>
                    <ul className="divide-y divide-slate-100">
                        {messages.data.map(message => <MessageRow key={message.id} message={message} name={contacts[message.receiver_number]} />)}
                    </ul>
                    {!messages.data.length && <p className="p-10 text-center text-sm text-slate-600">Tidak ada pesan untuk pilihan ini.</p>}
                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-4 py-3 text-xs text-slate-600">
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
