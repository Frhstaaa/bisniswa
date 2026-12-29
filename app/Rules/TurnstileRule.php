<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Translation\PotentiallyTranslatedString;

class TurnstileRule implements ValidationRule
{
    public function __construct(
        protected ?string $remoteIp = null
    ) {}

    /**
     * Check whether Cloudflare Turnstile verification is actively configured.
     */
    public static function isEnabled(): bool
    {
        return ! empty(config('services.turnstile.site_key'))
            && ! empty(config('services.turnstile.secret_key'));
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isEnabled()) {
            return;
        }

        $token = is_string($value) ? trim($value) : '';
        if ($token === '') {
            $fail('Verifikasi keamanan CAPTCHA wajib diselesaikan.');

            return;
        }

        try {
            $payload = [
                'secret' => (string) config('services.turnstile.secret_key'),
                'response' => $token,
            ];

            if (! empty($this->remoteIp)) {
                $payload['remoteip'] = $this->remoteIp;
            }

            $response = Http::asForm()
                ->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', $payload);

            if (! $response->successful() || ! (bool) $response->json('success', false)) {
                $fail('Verifikasi keamanan CAPTCHA gagal atau sudah kedaluwarsa. Silakan coba lagi.');
            }
        } catch (\Throwable $e) {
            Log::warning('Cloudflare Turnstile verification error: '.$e->getMessage());
            $fail('Layanan verifikasi keamanan sedang tidak dapat dijangkau. Silakan coba beberapa saat lagi.');
        }
    }
}
