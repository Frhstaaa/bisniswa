<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Hash;

class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    private const DIGITS = 6;

    /**
     * Generate a cryptographically secure Base32-encoded TOTP secret.
     */
    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        $bytes = random_bytes($length);
        $alphabetLength = strlen(self::BASE32_ALPHABET);

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[ord($bytes[$i]) % $alphabetLength];
        }

        return $secret;
    }

    /**
     * Generate a 6-digit RFC 6238 TOTP code for the given Base32 secret and timestamp.
     */
    public function generateCode(string $secret, ?int $timestamp = null): string
    {
        $time = $timestamp ?? time();
        $counter = intdiv($time, self::PERIOD);
        $binarySecret = $this->base32Decode($secret);

        // Pack 64-bit big-endian counter
        $binaryCounter = pack('N2', ($counter >> 32) & 0xFFFFFFFF, $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $binaryCounter, $binarySecret, true);

        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $code = $truncated % (10 ** self::DIGITS);

        return str_pad((string) $code, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a user-supplied TOTP code with clock-drift tolerance (+/- $window steps).
     */
    public function verifyCode(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        $time = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            $expected = $this->generateCode($secret, $time + ($i * self::PERIOD));
            if (hash_equals($expected, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the otpauth:// URI compatible with Google Authenticator, Authy, and 1Password.
     */
    public function getProvisioningUri(string $issuer, string $accountName, string $secret): string
    {
        $encodedIssuer = rawurlencode($issuer);
        $encodedAccount = rawurlencode($accountName);

        return "otpauth://totp/{$encodedIssuer}:{$encodedAccount}?secret={$secret}&issuer={$encodedIssuer}&algorithm=SHA1&digits=".self::DIGITS.'&period='.self::PERIOD;
    }

    /**
     * Generate single-use plain recovery codes for one-time display.
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $partA = strtoupper(bin2hex(random_bytes(2)));
            $partB = strtoupper(bin2hex(random_bytes(2)));
            $codes[] = "{$partA}-{$partB}";
        }

        return $codes;
    }

    /**
     * Hash recovery codes before encrypted storage at rest.
     *
     * @param  list<string>  $plainCodes
     * @return list<string>
     */
    public function hashRecoveryCodes(array $plainCodes): array
    {
        return array_map(
            static fn (string $code): string => Hash::make(strtoupper(trim($code))),
            $plainCodes
        );
    }

    /**
     * Verify and consume a single-use recovery code.
     * Returns the remaining hashed codes when valid, or null when invalid.
     *
     * @param  list<string>  $hashedCodes
     * @return list<string>|null
     */
    public function consumeRecoveryCode(array $hashedCodes, string $inputCode): ?array
    {
        $normalized = strtoupper(trim($inputCode));
        if ($normalized === '') {
            return null;
        }

        foreach ($hashedCodes as $index => $hashed) {
            if (is_string($hashed) && Hash::check($normalized, $hashed)) {
                unset($hashedCodes[$index]);

                return array_values($hashedCodes);
            }
        }

        return null;
    }

    /**
     * Decode a Base32-encoded string into raw binary bytes.
     */
    private function base32Decode(string $secret): string
    {
        $cleaned = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $length = strlen($cleaned);
        for ($i = 0; $i < $length; $i++) {
            $value = strpos(self::BASE32_ALPHABET, $cleaned[$i]);
            if ($value === false) {
                continue;
            }

            $buffer = ($buffer << 5) | $value;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
