import React, { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck, ShieldOff, KeyRound, Copy, Check, Download, RefreshCw, Lock } from 'lucide-react';
import AppLayout from '../../../Layouts/AppLayout';
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '../../../Components/ui/card';
import { Button } from '../../../Components/ui/button';
import { Alert, AlertDescription } from '../../../Components/ui/alert';

export default function TwoFactor({ twoFactor = {}, setup = null, newRecoveryCodes = null }) {
    const { flash = {} } = usePage().props;
    const [copiedSecret, setCopiedSecret] = useState(false);
    const [copiedCodes, setCopiedCodes] = useState(false);

    const confirmForm = useForm({ code: '' });
    const regenForm = useForm({ password: '' });
    const disableForm = useForm({ password: '' });

    const startSetup = () => {
        router.post('/admin/security/2fa/setup', {}, { preserveScroll: true });
    };

    const submitConfirm = (event) => {
        event.preventDefault();
        confirmForm.post('/admin/security/2fa/confirm', {
            preserveScroll: true,
            onSuccess: () => confirmForm.reset(),
        });
    };

    const submitRegenerate = (event) => {
        event.preventDefault();
        regenForm.post('/admin/security/2fa/recovery-codes', {
            preserveScroll: true,
            onSuccess: () => regenForm.reset(),
        });
    };

    const submitDisable = (event) => {
        event.preventDefault();
        disableForm.post('/admin/security/2fa/disable', {
            preserveScroll: true,
            onSuccess: () => disableForm.reset(),
        });
    };

    const copyText = (text, setter) => {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(text).then(() => {
            setter(true);
            setTimeout(() => setter(false), 2000);
        });
    };

    const downloadCodes = (codes) => {
        const content = [
            'SAPA Admin — Kode Pemulihan Two-Factor Authentication (2FA)',
            'Simpan berkas ini di tempat yang aman. Setiap kode hanya dapat dipakai sekali.',
            '',
            ...codes,
            '',
        ].join('\n');
        const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'sapa-admin-2fa-recovery-codes.txt';
        link.click();
        URL.revokeObjectURL(url);
    };

    const formattedDate = twoFactor.confirmed_at
        ? new Date(twoFactor.confirmed_at).toLocaleString('id-ID', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : null;

    return (
        <AppLayout title="Keamanan 2FA Admin">
            <Head title="Keamanan 2FA — Admin SAPA" />

            <div className="max-w-4xl space-y-6 pb-12">
                <div className="border-b border-[#e6ebf1] pb-4">
                    <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-[#262626]">
                        Two-Factor Authentication (2FA)
                    </h1>
                    <p className="mt-1 text-sm text-[#595959]">
                        Lindungi akses panel admin dengan kode TOTP sekali pakai dari Google Authenticator, Authy, atau 1Password.
                    </p>
                </div>

                {flash.success && (
                    <Alert variant="success">
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}
                {flash.error && (
                    <Alert variant="destructive">
                        <AlertDescription>{flash.error}</AlertDescription>
                    </Alert>
                )}

                {/* Status Card */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between gap-4 pb-4 border-b border-[#f0f0f0]">
                        <div className="flex items-center gap-3">
                            <div
                                className={`size-10 rounded-lg flex items-center justify-center border ${
                                    twoFactor.enabled
                                        ? 'bg-[#f6ffed] border-[#b7eb8f] text-[#52c41a]'
                                        : 'bg-[#fffbe6] border-[#ffe58f] text-[#d48806]'
                                }`}
                            >
                                {twoFactor.enabled ? <ShieldCheck className="size-5" /> : <ShieldOff className="size-5" />}
                            </div>
                            <div>
                                <CardTitle className="text-base font-bold text-[#262626]">
                                    Status: {twoFactor.enabled ? 'Aktif' : 'Belum Aktif'}
                                </CardTitle>
                                <CardDescription className="text-xs">
                                    {twoFactor.enabled
                                        ? `Diaktifkan pada ${formattedDate}. Sisa kode pemulihan: ${twoFactor.recovery_codes_count} kode.`
                                        : 'Sangat disarankan untuk seluruh akun Admin & Superadmin.'}
                                </CardDescription>
                            </div>
                        </div>

                        {!twoFactor.enabled && !setup && (
                            <Button
                                type="button"
                                onClick={startSetup}
                                className="bg-[#1677ff] hover:bg-[#0958d9] text-white"
                            >
                                <Lock className="size-4 mr-1.5" />
                                Aktifkan 2FA
                            </Button>
                        )}
                    </CardHeader>

                    {/* Pending Setup Flow */}
                    {!twoFactor.enabled && setup && (
                        <CardContent className="pt-6 space-y-6">
                            <div className="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
                                <div className="md:col-span-5 flex flex-col items-center gap-3 p-4 rounded-xl border border-[#e6ebf1] bg-white">
                                    <div
                                        className="rounded-lg overflow-hidden border border-[#f0f0f0] bg-white"
                                        dangerouslySetInnerHTML={{ __html: setup.qr_svg }}
                                    />
                                    <p className="text-xs text-center text-[#595959]">
                                        Pindai kode QR ini dengan Google Authenticator / Authy.
                                    </p>
                                </div>

                                <div className="md:col-span-7 space-y-5">
                                    <div className="space-y-2">
                                        <p className="text-xs font-semibold uppercase tracking-wider text-[#8c8c8c]">
                                            Atau masukkan kunci rahasia secara manual
                                        </p>
                                        <div className="flex items-center gap-2">
                                            <code className="flex-1 rounded-lg border border-[#d9d9d9] bg-[#fafafa] px-3 py-2 text-xs font-mono font-semibold text-[#262626] break-all select-all">
                                                {setup.secret}
                                            </code>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => copyText(setup.secret, setCopiedSecret)}
                                                className="shrink-0"
                                            >
                                                {copiedSecret ? <Check className="size-4 text-[#52c41a]" /> : <Copy className="size-4" />}
                                            </Button>
                                        </div>
                                    </div>

                                    <form onSubmit={submitConfirm} className="space-y-3 pt-2 border-t border-[#f0f0f0]">
                                        <label htmlFor="confirm-2fa-code" className="block text-sm font-semibold text-[#262626]">
                                            Konfirmasi dengan kode 6 digit
                                        </label>
                                        <div className="flex flex-col sm:flex-row gap-2">
                                            <input
                                                id="confirm-2fa-code"
                                                type="text"
                                                inputMode="numeric"
                                                maxLength={6}
                                                placeholder="123456"
                                                value={confirmForm.data.code}
                                                onChange={(event) =>
                                                    confirmForm.setData('code', event.target.value.replace(/\D/g, '').slice(0, 6))
                                                }
                                                className="h-10 flex-1 rounded-lg border border-[#d9d9d9] px-3 text-sm font-mono tracking-[0.25em] text-[#262626] focus:border-[#1677ff] focus:outline-none focus:ring-2 focus:ring-[#1677ff]/20"
                                                required
                                            />
                                            <Button
                                                type="submit"
                                                disabled={confirmForm.processing}
                                                className="h-10 bg-[#1677ff] hover:bg-[#0958d9] text-white"
                                            >
                                                {confirmForm.processing ? 'Memverifikasi...' : 'Verifikasi & Aktifkan'}
                                            </Button>
                                        </div>
                                        {confirmForm.errors.code && (
                                            <p className="text-xs text-red-600">{confirmForm.errors.code}</p>
                                        )}
                                    </form>
                                </div>
                            </div>
                        </CardContent>
                    )}
                </Card>

                {/* One-time Recovery Codes Display */}
                {Array.isArray(newRecoveryCodes) && newRecoveryCodes.length > 0 && (
                    <Card className="border-[#ffe58f] bg-[#fffbe6]">
                        <CardHeader className="pb-3">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <KeyRound className="size-4 text-[#d48806]" />
                                    <CardTitle className="text-sm font-bold text-[#262626]">
                                        Simpan Kode Pemulihan Sekarang (Hanya Ditampilkan Sekali)
                                    </CardTitle>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => copyText(newRecoveryCodes.join('\n'), setCopiedCodes)}
                                    >
                                        {copiedCodes ? <Check className="size-3.5 mr-1 text-[#52c41a]" /> : <Copy className="size-3.5 mr-1" />}
                                        {copiedCodes ? 'Disalin' : 'Salin'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => downloadCodes(newRecoveryCodes)}
                                    >
                                        <Download className="size-3.5 mr-1" />
                                        Unduh TXT
                                    </Button>
                                </div>
                            </div>
                            <CardDescription className="text-xs text-[#595959]">
                                Gunakan kode ini jika Anda kehilangan akses ke aplikasi Authenticator. Setiap kode hanya berlaku satu kali.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                {newRecoveryCodes.map((code) => (
                                    <code
                                        key={code}
                                        className="rounded-lg border border-[#d9d9d9] bg-white px-3 py-2 text-center font-mono text-xs font-bold text-[#262626] select-all"
                                    >
                                        {code}
                                    </code>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Management Controls when Enabled */}
                {twoFactor.enabled && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-sm font-bold text-[#262626] flex items-center gap-2">
                                    <RefreshCw className="size-4 text-[#1677ff]" />
                                    Buat Ulang Kode Pemulihan
                                </CardTitle>
                                <CardDescription className="text-xs">
                                    Sisa saat ini: <strong>{twoFactor.recovery_codes_count} kode</strong>. Membuat ulang akan membatalkan semua kode lama.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitRegenerate} className="space-y-3">
                                    <div>
                                        <label htmlFor="regen-password" className="block text-xs font-medium text-[#595959] mb-1">
                                            Kata sandi saat ini
                                        </label>
                                        <input
                                            id="regen-password"
                                            type="password"
                                            value={regenForm.data.password}
                                            onChange={(event) => regenForm.setData('password', event.target.value)}
                                            className="h-9 w-full rounded-lg border border-[#d9d9d9] px-3 text-sm text-[#262626] focus:border-[#1677ff] focus:outline-none focus:ring-2 focus:ring-[#1677ff]/20"
                                            required
                                        />
                                        {regenForm.errors.password && (
                                            <p className="mt-1 text-xs text-red-600">{regenForm.errors.password}</p>
                                        )}
                                    </div>
                                    <Button type="submit" variant="outline" disabled={regenForm.processing} className="w-full">
                                        {regenForm.processing ? 'Memproses...' : 'Buat Kode Pemulihan Baru'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-sm font-bold text-red-700 flex items-center gap-2">
                                    <ShieldOff className="size-4 text-red-600" />
                                    Nonaktifkan 2FA
                                </CardTitle>
                                <CardDescription className="text-xs">
                                    Mematikan 2FA akan menurunkan tingkat keamanan akun admin Anda. Konfirmasi dengan kata sandi.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitDisable} className="space-y-3">
                                    <div>
                                        <label htmlFor="disable-password" className="block text-xs font-medium text-[#595959] mb-1">
                                            Kata sandi saat ini
                                        </label>
                                        <input
                                            id="disable-password"
                                            type="password"
                                            value={disableForm.data.password}
                                            onChange={(event) => disableForm.setData('password', event.target.value)}
                                            className="h-9 w-full rounded-lg border border-[#d9d9d9] px-3 text-sm text-[#262626] focus:border-red-500 focus:outline-none focus:ring-2 focus:ring-red-500/20"
                                            required
                                        />
                                        {disableForm.errors.password && (
                                            <p className="mt-1 text-xs text-red-600">{disableForm.errors.password}</p>
                                        )}
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={disableForm.processing}
                                        className="w-full bg-red-600 hover:bg-red-700 text-white"
                                    >
                                        {disableForm.processing ? 'Memproses...' : 'Nonaktifkan 2FA'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
