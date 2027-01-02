import React, { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    X,
    Send,
    ArrowUpRight,
    Loader2,
    ShieldCheck,
} from 'lucide-react';

const QUICK_PROMPTS = [
    'Cara hubungkan WhatsApp QR',
    'Paket harga & Free Trial',
    'Endpoint REST API v1',
    'Cara atur Webhook & HMAC',
];

function DualChatBubbleIcon({ className = 'w-5 h-5' }) {
    return (
        <svg viewBox="0 0 28 24" fill="none" xmlns="http://www.w3.org/2000/svg" className={className} aria-hidden="true">
            {/* Front solid white bubble */}
            <path
                d="M11 2C5.477 2 1 5.582 1 10C1 11.98 1.9 13.79 3.39 15.19L2.2 18.8C2.08 19.16 2.45 19.48 2.79 19.31L6.68 17.44C8.01 17.8 9.47 18 11 18C16.523 18 21 14.418 21 10C21 5.582 16.523 2 11 2Z"
                fill="#ffffff"
            />
            <rect x="6.5" y="7.8" width="9" height="1.8" rx="0.9" fill="#1e50ff" />
            <rect x="6.5" y="11" width="6" height="1.8" rx="0.9" fill="#1e50ff" />
            {/* Back outlined white bubble */}
            <path
                d="M21.8 9.2C24.85 10.1 27 12.42 27 15.15C27 16.67 26.31 18.06 25.17 19.13L26.05 21.85C26.14 22.12 25.86 22.36 25.6 22.23L22.64 20.8C21.63 21.08 20.52 21.24 19.35 21.24C16.5 21.24 14 20.05 12.65 18.3"
                stroke="#ffffff"
                strokeWidth="1.9"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

function getCsrfToken() {
    if (typeof document === 'undefined') return '';
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta?.content) return meta.content;
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

function renderFormattedText(text) {
    const parts = String(text || '').split(/(\*\*[^*]+\*\*)/g);
    return parts.map((part, i) => {
        if (part.startsWith('**') && part.endsWith('**')) {
            return (
                <strong key={i} className="font-bold text-slate-900">
                    {part.slice(2, -2)}
                </strong>
            );
        }
        return <React.Fragment key={i}>{part}</React.Fragment>;
    });
}

const SOURCE_LABELS = {
    gemini: 'Sapin AI',
    cache: 'Sapin Kilat',
    kb_fallback: 'Catatan Sapin',
    greeting: 'Sapin · SAPA',
    out_of_scope: 'Sapin Khusus SAPA',
    limit_reached: 'Batas Kuota Sapin',
};

export default function HelpAssistantWidget({ aboveMobileDock = false }) {
    const [isOpen, setIsOpen] = useState(false);
    const [question, setQuestion] = useState('');
    const [loading, setLoading] = useState(false);
    const [quota, setQuota] = useState({ enabled: true, remaining_today: null, daily_limit: null });
    const [messages, setMessages] = useState([
        {
            id: 'welcome',
            role: 'assistant',
            text: 'Halo! Aku **Sapin** (SAPA Pintar), asisten ramah SAPA. Tanyakan apa saja seputar fitur, Free Trial, scan QR, Broadcast, Auto-Reply, atau REST API v1 SAPA ya!',
            source: 'greeting',
            suggested_links: [{ label: 'Buka Dokumentasi (/docs)', url: '/docs' }],
        },
    ]);

    const scrollRef = useRef(null);
    const inputRef = useRef(null);

    useEffect(() => {
        if (!isOpen) return;
        fetch('/assistant/quota', { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (data) setQuota(data);
            })
            .catch(() => {});
        setTimeout(() => inputRef.current?.focus(), 100);
    }, [isOpen]);

    useEffect(() => {
        if (scrollRef.current) {
            scrollRef.current.scrollTop = scrollRef.current.scrollHeight;
        }
    }, [messages, loading, isOpen]);

    if (quota.enabled === false) {
        return null;
    }

    const sendQuestion = async (rawText) => {
        const clean = String(rawText || '').trim();
        if (!clean || loading) return;

        const userMsg = {
            id: `u-${Date.now()}`,
            role: 'user',
            text: clean,
        };

        const recentHistory = messages
            .filter((m) => m.id !== 'welcome' && m.source !== 'out_of_scope' && m.source !== 'limit_reached')
            .slice(-3)
            .map((m) => ({ role: m.role, text: m.text.slice(0, 280) }));

        setMessages((prev) => [...prev, userMsg]);
        setQuestion('');
        setLoading(true);

        try {
            const csrf = getCsrfToken();
            const headers = {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            if (csrf) {
                headers['X-CSRF-TOKEN'] = csrf;
                headers['X-XSRF-TOKEN'] = csrf;
            }

            const res = await fetch('/assistant/ask', {
                method: 'POST',
                headers,
                credentials: 'same-origin',
                body: JSON.stringify({
                    question: clean.slice(0, 300),
                    history: recentHistory,
                }),
            });

            const data = await res.json().catch(() => ({}));

            if (typeof data.remaining_today === 'number' && typeof data.daily_limit === 'number') {
                setQuota((prev) => ({
                    ...prev,
                    remaining_today: data.remaining_today,
                    daily_limit: data.daily_limit,
                }));
            }

            const replyText =
                data.reply ||
                data.message ||
                'Waduh, Sapin lagi kesulitan memproses pertanyaanmu. Coba lagi sebentar atau cek /docs ya!';

            setMessages((prev) => [
                ...prev,
                {
                    id: `a-${Date.now()}`,
                    role: 'assistant',
                    text: replyText,
                    source: data.source || (res.status === 429 ? 'limit_reached' : 'kb_fallback'),
                    suggested_links: Array.isArray(data.suggested_links) ? data.suggested_links : [],
                },
            ]);
        } catch {
            setMessages((prev) => [
                ...prev,
                {
                    id: `err-${Date.now()}`,
                    role: 'assistant',
                    text: 'Sapin belum bisa terhubung ke server sekarang. Cek koneksi internetmu atau buka /docs ya!',
                    source: 'kb_fallback',
                    suggested_links: [{ label: 'Dokumentasi (/docs)', url: '/docs' }],
                },
            ]);
        } finally {
            setLoading(false);
        }
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        sendQuestion(question);
    };

    const positionClass = aboveMobileDock ? 'bottom-20 right-4 lg:bottom-5 lg:right-6' : 'bottom-4 right-4 sm:bottom-5 sm:right-5';
    const isQuotaExhausted = quota.remaining_today !== null && quota.remaining_today <= 0;

    return (
        <div className={`fixed z-50 flex flex-col items-end ${positionClass}`}>
            {isOpen && (
                <div className="mb-3 w-[360px] max-w-[calc(100vw-2rem)] h-[495px] max-h-[75vh] rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-900/15 flex flex-col overflow-hidden">
                    {/* Header */}
                    <div className="px-4 py-3 bg-gradient-to-r from-[#0f172a] via-[#172554] to-[#1e3a8a] text-white flex items-center justify-between gap-2 shrink-0">
                        <div className="flex items-center gap-2.5 min-w-0">
                            <div className="w-9 h-9 rounded-xl bg-white/10 border border-white/20 p-0.5 overflow-hidden shrink-0 flex items-center justify-center">
                                <img
                                    src="/images/sapin-avatar.png?v=2"
                                    alt="Sapin"
                                    className="w-full h-full object-contain"
                                />
                            </div>
                            <div className="min-w-0">
                                <div className="flex items-center gap-1.5">
                                    <p className="text-xs font-extrabold tracking-tight truncate">Sapin</p>
                                    <span className="inline-block w-1.5 h-1.5 rounded-full bg-emerald-400" />
                                </div>
                                <p className="text-[11px] text-blue-200 truncate">SAPA Pintar · Asisten khusus SAPA</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2 shrink-0">
                            {quota.remaining_today !== null && (
                                <span
                                    className="px-2 py-0.5 rounded-full bg-white/15 text-[10px] font-mono font-semibold text-blue-100"
                                    title="Sisa kuota pertanyaan hari ini"
                                >
                                    {quota.remaining_today}/{quota.daily_limit}
                                </span>
                            )}
                            <button
                                type="button"
                                onClick={() => setIsOpen(false)}
                                className="p-1 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 transition-colors cursor-pointer"
                                aria-label="Tutup Sapin"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    {/* Messages */}
                    <div ref={scrollRef} className="flex-1 overflow-y-auto p-3.5 space-y-3 bg-slate-50/70">
                        {messages.map((msg) => {
                            const isUser = msg.role === 'user';
                            return (
                                <div key={msg.id} className={`flex flex-col ${isUser ? 'items-end' : 'items-start'}`}>
                                    <div className={`flex items-end gap-2 max-w-[92%] ${isUser ? 'flex-row-reverse' : 'flex-row'}`}>
                                        {!isUser && (
                                            <div className="w-7 h-7 rounded-full bg-blue-50 border border-blue-200/80 p-0.5 overflow-hidden shrink-0 mb-0.5 flex items-center justify-center">
                                                <img
                                                    src="/images/sapin-avatar.png?v=2"
                                                    alt="Sapin"
                                                    className="w-full h-full object-contain"
                                                />
                                            </div>
                                        )}
                                        <div
                                            className={`rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line ${
                                                isUser
                                                    ? 'bg-[#1e50ff] text-white rounded-br-sm'
                                                    : 'bg-white text-slate-700 border border-slate-200/90 rounded-bl-sm shadow-2xs'
                                            }`}
                                        >
                                            {isUser ? msg.text : renderFormattedText(msg.text)}
                                        </div>
                                    </div>

                                    {!isUser && (
                                        <div className="mt-1.5 pl-9 flex flex-wrap items-center gap-1.5 max-w-[92%]">
                                            {msg.source && SOURCE_LABELS[msg.source] && (
                                                <span className="inline-flex items-center gap-1 text-[10px] font-medium text-slate-400">
                                                    <ShieldCheck className="w-3 h-3 text-[#1e50ff]" />
                                                    {SOURCE_LABELS[msg.source]}
                                                </span>
                                            )}
                                            {Array.isArray(msg.suggested_links) &&
                                                msg.suggested_links.map((lnk) => (
                                                    <Link
                                                        key={lnk.url + lnk.label}
                                                        href={lnk.url}
                                                        onClick={() => setIsOpen(false)}
                                                        className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-md bg-blue-50 hover:bg-blue-100 border border-blue-200/70 text-[10px] font-semibold text-[#1e50ff] transition-colors"
                                                    >
                                                        <span>{lnk.label}</span>
                                                        <ArrowUpRight className="w-2.5 h-2.5" />
                                                    </Link>
                                                ))}
                                        </div>
                                    )}
                                </div>
                            );
                        })}

                        {loading && (
                            <div className="flex items-end gap-2">
                                <div className="w-7 h-7 rounded-full bg-blue-50 border border-blue-200/80 p-0.5 overflow-hidden shrink-0 animate-bounce flex items-center justify-center">
                                    <img
                                        src="/images/sapin-avatar.png?v=2"
                                        alt="Sapin"
                                        className="w-full h-full object-contain"
                                    />
                                </div>
                                <div className="inline-flex items-center gap-2 rounded-2xl rounded-bl-sm bg-white border border-slate-200 px-3.5 py-2.5 text-xs text-slate-500">
                                    <Loader2 className="w-3.5 h-3.5 animate-spin text-[#1e50ff]" />
                                    <span>Sapin lagi cari jawabannya...</span>
                                </div>
                            </div>
                        )}

                        {messages.length === 1 && !loading && (
                            <div className="pt-1 pl-9 flex flex-wrap gap-1.5">
                                {QUICK_PROMPTS.map((prompt) => (
                                    <button
                                        key={prompt}
                                        type="button"
                                        onClick={() => sendQuestion(prompt)}
                                        className="px-2.5 py-1.5 rounded-xl bg-white hover:bg-blue-50 border border-slate-200 hover:border-blue-300 text-[11px] font-medium text-slate-700 hover:text-[#1e50ff] transition-colors cursor-pointer text-left"
                                    >
                                        {prompt}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Input */}
                    <form onSubmit={handleSubmit} className="p-3 border-t border-slate-200 bg-white shrink-0 space-y-1.5">
                        <div className="flex items-center gap-2">
                            <input
                                ref={inputRef}
                                type="text"
                                maxLength={300}
                                value={question}
                                onChange={(e) => setQuestion(e.target.value)}
                                disabled={loading || isQuotaExhausted}
                                placeholder={
                                    isQuotaExhausted
                                        ? 'Kuota tanya harian Sapin sudah habis'
                                        : 'Tanya Sapin soal fitur atau API SAPA...'
                                }
                                className="flex-1 h-9 px-3 rounded-xl border border-slate-300 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-[#1e50ff] focus:ring-2 focus:ring-[#1e50ff]/20 disabled:bg-slate-100"
                            />
                            <button
                                type="submit"
                                disabled={loading || isQuotaExhausted || question.trim().length < 2}
                                className="h-9 w-9 rounded-xl bg-[#1e50ff] hover:bg-[#153ec7] disabled:opacity-45 text-white flex items-center justify-center shrink-0 transition-colors cursor-pointer"
                                aria-label="Kirim pertanyaan ke Sapin"
                            >
                                <Send className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="flex items-center justify-between text-[10px] text-slate-400 px-0.5">
                            <span>Sapin hanya menjawab topik aplikasi SAPA</span>
                            <span className="font-mono">{question.length}/300</span>
                        </div>
                    </form>
                </div>
            )}

            {/* Compact 3D SAPA Logo Mascot + Glossy Pill Launcher */}
            {isOpen ? (
                <button
                    type="button"
                    onClick={() => setIsOpen(false)}
                    className="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-full bg-gradient-to-b from-[#2f6bff] via-[#1e50ff] to-[#123ad1] hover:brightness-110 text-white text-xs font-extrabold border border-[#7cb3ff]/65 shadow-[0_4px_0_rgba(15,23,42,0.22),0_6px_14px_rgba(30,80,255,0.32)] transition-all active:translate-y-0.5 cursor-pointer"
                    aria-label="Tutup Sapin"
                >
                    <X className="w-3.5 h-3.5" />
                    <span>Tutup Sapin</span>
                </button>
            ) : (
                <button
                    type="button"
                    onClick={() => setIsOpen(true)}
                    className="group relative flex flex-col items-center focus:outline-none cursor-pointer select-none"
                    aria-label="Chat Sapin — Asisten AI SAPA"
                >
                    {/* Compact 3D SAPA Logo Buddy perched above the pill */}
                    <img
                        src="/images/sapin-mascot.png?v=2"
                        alt="Sapin Asisten SAPA"
                        draggable={false}
                        className="w-[58px] sm:w-[64px] h-auto -mb-2.5 relative z-10 pointer-events-none drop-shadow-[0_4px_8px_rgba(15,23,42,0.22)] transition-transform duration-300 ease-out group-hover:-translate-y-1 group-hover:scale-105"
                    />
                    {/* Compact Glossy 3D Pill Button */}
                    <span className="relative z-0 inline-flex items-center gap-1.5 h-9 px-3.5 rounded-full bg-gradient-to-b from-[#2f6bff] via-[#1e50ff] to-[#123ad1] border border-[#7cb3ff]/65 shadow-[0_4px_0_rgba(15,23,42,0.22),0_8px_16px_rgba(30,80,255,0.34)] text-white text-xs font-extrabold tracking-tight transition-all duration-200 group-hover:brightness-110 group-active:translate-y-0.5">
                        <DualChatBubbleIcon className="w-4 h-4 shrink-0" />
                        <span>Chat Sapin</span>
                    </span>
                </button>
            )}
        </div>
    );
}
