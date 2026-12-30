import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { AlertTriangle, ShieldCheck, X } from 'lucide-react';
import ModalPortal from './ModalPortal';
import { Button } from './button';

const ConfirmContext = createContext(null);

export function ConfirmProvider({ children }) {
    const [dialog, setDialog] = useState(null);
    const resolverRef = useRef(null);

    const confirm = useCallback((options) => {
        const normalized =
            typeof options === 'string'
                ? { title: 'Konfirmasi Tindakan', description: options }
                : options || {};

        return new Promise((resolve) => {
            resolverRef.current = resolve;
            setDialog({
                title: normalized.title || 'Konfirmasi Tindakan',
                description: normalized.description || 'Apakah Anda yakin ingin melanjutkan tindakan ini?',
                confirmLabel: normalized.confirmLabel || 'Ya, Lanjutkan',
                cancelLabel: normalized.cancelLabel || 'Batal',
                variant: normalized.variant || 'danger', // 'danger' | 'primary'
            });
        });
    }, []);

    const handleClose = useCallback((accepted) => {
        setDialog(null);
        const resolve = resolverRef.current;
        resolverRef.current = null;
        if (resolve) resolve(Boolean(accepted));
    }, []);

    useEffect(() => {
        if (!dialog) return undefined;
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                handleClose(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [dialog, handleClose]);

    const isDanger = dialog?.variant !== 'primary';

    return (
        <ConfirmContext.Provider value={confirm}>
            {children}
            <ModalPortal isOpen={Boolean(dialog)} onClose={() => handleClose(false)}>
                {dialog && (
                    <div
                        className="fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/50 backdrop-blur-[2px] p-4"
                        onClick={() => handleClose(false)}
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="confirm-dialog-title"
                    >
                        <div
                            className="w-full max-w-md rounded-xl border border-[#e6ebf1] bg-white p-6 shadow-xl"
                            onClick={(event) => event.stopPropagation()}
                        >
                            <div className="flex items-start gap-3.5">
                                <div
                                    className={`flex size-10 shrink-0 items-center justify-center rounded-lg border ${
                                        isDanger
                                            ? 'border-rose-200 bg-rose-50 text-rose-600'
                                            : 'border-[#91caff] bg-[#e6f4ff] text-[#1677ff]'
                                    }`}
                                >
                                    {isDanger ? (
                                        <AlertTriangle className="size-5" />
                                    ) : (
                                        <ShieldCheck className="size-5" />
                                    )}
                                </div>
                                <div className="min-w-0 flex-1 space-y-1">
                                    <h3
                                        id="confirm-dialog-title"
                                        className="text-base font-bold text-[#262626] leading-snug"
                                    >
                                        {dialog.title}
                                    </h3>
                                    <p className="text-sm text-[#595959] leading-relaxed">
                                        {dialog.description}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => handleClose(false)}
                                    className="rounded-md p-1 text-[#8c8c8c] hover:bg-slate-100 hover:text-[#262626] transition-colors cursor-pointer"
                                    aria-label="Tutup"
                                >
                                    <X className="size-4" />
                                </button>
                            </div>

                            <div className="mt-6 flex items-center justify-end gap-2.5">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => handleClose(false)}
                                    className="h-9 px-4 text-xs font-semibold rounded-lg border-[#d9d9d9] text-[#595959] hover:bg-slate-50 cursor-pointer"
                                >
                                    {dialog.cancelLabel}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => handleClose(true)}
                                    className={`h-9 px-4 text-xs font-semibold rounded-lg text-white cursor-pointer ${
                                        isDanger
                                            ? 'bg-rose-600 hover:bg-rose-700'
                                            : 'bg-[#1677ff] hover:bg-[#0958d9]'
                                    }`}
                                >
                                    {dialog.confirmLabel}
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </ModalPortal>
        </ConfirmContext.Provider>
    );
}

export function useConfirm() {
    const context = useContext(ConfirmContext);
    if (!context) {
        return (options) =>
            Promise.resolve(
                typeof window !== 'undefined'
                    ? window.confirm(typeof options === 'string' ? options : options?.description || 'Lanjutkan?')
                    : false
            );
    }
    return context;
}
