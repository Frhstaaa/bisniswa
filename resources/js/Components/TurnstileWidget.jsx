import React, { useEffect, useRef } from 'react';
import { usePage } from '@inertiajs/react';

const SCRIPT_ID = 'cf-turnstile-script';

export default function TurnstileWidget({ onVerify, onExpire, error, theme = 'light' }) {
    const { turnstile = {} } = usePage().props;
    const containerRef = useRef(null);
    const widgetIdRef = useRef(null);

    const enabled = Boolean(turnstile?.enabled && turnstile?.site_key);
    const siteKey = turnstile?.site_key || '';

    useEffect(() => {
        if (!enabled || !containerRef.current) {
            return undefined;
        }

        let cancelled = false;

        const renderWidget = () => {
            if (cancelled || !containerRef.current || !window.turnstile) {
                return;
            }

            if (widgetIdRef.current !== null) {
                try {
                    window.turnstile.remove(widgetIdRef.current);
                } catch {
                    // ignore cleanup race
                }
                widgetIdRef.current = null;
            }

            widgetIdRef.current = window.turnstile.render(containerRef.current, {
                sitekey: siteKey,
                theme,
                callback: (token) => {
                    onVerify?.(token || '');
                },
                'expired-callback': () => {
                    onVerify?.('');
                    onExpire?.();
                },
                'error-callback': () => {
                    onVerify?.('');
                },
            });
        };

        if (window.turnstile) {
            renderWidget();
        } else {
            let script = document.getElementById(SCRIPT_ID);
            if (!script) {
                script = document.createElement('script');
                script.id = SCRIPT_ID;
                script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
                script.async = true;
                script.defer = true;
                document.head.appendChild(script);
            }
            script.addEventListener('load', renderWidget);

            return () => {
                cancelled = true;
                script.removeEventListener('load', renderWidget);
                if (widgetIdRef.current !== null && window.turnstile) {
                    try {
                        window.turnstile.remove(widgetIdRef.current);
                    } catch {
                        // ignore cleanup race
                    }
                    widgetIdRef.current = null;
                }
            };
        }

        return () => {
            cancelled = true;
            if (widgetIdRef.current !== null && window.turnstile) {
                try {
                    window.turnstile.remove(widgetIdRef.current);
                } catch {
                    // ignore cleanup race
                }
                widgetIdRef.current = null;
            }
        };
    }, [enabled, siteKey, theme]);

    if (!enabled) {
        return null;
    }

    return (
        <div className="space-y-1.5">
            <div ref={containerRef} />
            {error && (
                <p className={`text-sm ${theme === 'dark' ? 'text-red-400' : 'text-red-600'}`}>
                    {error}
                </p>
            )}
        </div>
    );
}
