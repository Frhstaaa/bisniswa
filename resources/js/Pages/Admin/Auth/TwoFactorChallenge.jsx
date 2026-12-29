import React, { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AuthShell, { darkInputClassName, primaryButtonClassName } from '../../../Components/AuthShell';

export default function TwoFactorChallenge() {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        recovery_code: '',
    });

    const handleSubmit = (event) => {
        event.preventDefault();
        post('/admin/two-factor-challenge');
    };

    const toggleMode = () => {
        reset();
        setUseRecovery((prev) => !prev);
    };

    return (
        <AuthShell
            title="Verifikasi 2FA Admin"
            heading="Verifikasi dua langkah"
            description={
                useRecovery
                    ? 'Masukkan salah satu kode pemulihan sekali pakai Anda.'
                    : 'Masukkan kode 6 digit dari Google Authenticator atau aplikasi TOTP Anda.'
            }
            dark
            noIndex
            footer={
                <Link href="/admin/login" className="hover:text-white hover:underline">
                    Kembali ke login admin
                </Link>
            }
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                {!useRecovery ? (
                    <div>
                        <label htmlFor="two-factor-code" className="text-sm font-medium text-slate-300">
                            Kode Authenticator (6 digit)
                        </label>
                        <input
                            id="two-factor-code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            placeholder="123456"
                            maxLength={6}
                            value={data.code}
                            onChange={(event) => setData('code', event.target.value.replace(/\D/g, '').slice(0, 6))}
                            className={`${darkInputClassName} font-mono tracking-[0.3em] text-center text-lg`}
                            autoFocus
                            required
                        />
                        {errors.code && <p className="mt-1.5 text-sm text-red-400">{errors.code}</p>}
                    </div>
                ) : (
                    <div>
                        <label htmlFor="recovery-code" className="text-sm font-medium text-slate-300">
                            Kode pemulihan
                        </label>
                        <input
                            id="recovery-code"
                            type="text"
                            autoComplete="off"
                            placeholder="XXXX-XXXX"
                            value={data.recovery_code}
                            onChange={(event) => setData('recovery_code', event.target.value.toUpperCase())}
                            className={`${darkInputClassName} font-mono tracking-widest text-center uppercase`}
                            autoFocus
                            required
                        />
                        {errors.recovery_code && <p className="mt-1.5 text-sm text-red-400">{errors.recovery_code}</p>}
                    </div>
                )}

                <button type="submit" disabled={processing} className={primaryButtonClassName}>
                    {processing ? 'Memverifikasi...' : 'Verifikasi & Masuk'}
                </button>

                <button
                    type="button"
                    onClick={toggleMode}
                    className="w-full text-center text-sm font-medium text-slate-400 hover:text-white transition-colors"
                >
                    {useRecovery ? 'Gunakan kode 6 digit Authenticator' : 'Tidak bisa akses aplikasi? Gunakan kode pemulihan'}
                </button>
            </form>
        </AuthShell>
    );
}
