<?php

namespace App\Services\Ai;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SapaHelpAssistantService
{
    public function __construct(
        protected SapaKnowledgeBaseService $kb
    ) {}

    /**
     * Answer an in-app SAPA question with strict topic guardrails, caching, per-user daily limits,
     * and global daily Gemini quota caps.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{
     *   reply: string,
     *   source: string,
     *   remaining_today: int,
     *   daily_limit: int,
     *   suggested_links: list<array{label: string, url: string}>
     * }
     */
    public function ask(string $question, string $actorKey, bool $isAuthenticated, array $history = []): array
    {
        $cfg = $this->getRuntimeConfig();
        $dailyLimit = $isAuthenticated ? $cfg['user_daily_limit'] : $cfg['guest_daily_limit'];

        $usedToday = $this->getActorUsageToday($actorKey);
        $remainingToday = max(0, $dailyLimit - $usedToday);

        if (! $cfg['enabled']) {
            return [
                'reply' => 'Asisten AI sedang dinonaktifkan sementara. Silakan baca panduan lengkap di halaman /docs atau /faq.',
                'source' => 'disabled',
                'remaining_today' => $remainingToday,
                'daily_limit' => $dailyLimit,
                'suggested_links' => [
                    ['label' => 'Buka Dokumentasi', 'url' => '/docs'],
                    ['label' => 'Lihat FAQ', 'url' => '/faq'],
                ],
            ];
        }

        $cleanQuestion = trim(preg_replace('/\s+/', ' ', $question) ?? '');

        // 1. Instant greeting reply (0 Gemini quota spent)
        if ($this->kb->isSimpleGreeting($cleanQuestion)) {
            return [
                'reply' => 'Halo! Aku **Sapin** (SAPA Pintar), asisten mungil SAPA. Aku siap bantu pertanyaan seputar fitur, paket & Free Trial, cara hubungkan WhatsApp QR, Broadcast, Auto-Reply, sampai REST API v1 & Webhook SAPA. Mau tanya apa nih?',
                'source' => 'greeting',
                'remaining_today' => $remainingToday,
                'daily_limit' => $dailyLimit,
                'suggested_links' => [
                    ['label' => 'Panduan Cepat (/docs)', 'url' => '/docs'],
                    ['label' => 'Paket & Harga', 'url' => '/harga'],
                ],
            ];
        }

        // 2. Block prompt injection & internal probing (0 Gemini quota spent)
        if ($this->kb->isPromptInjectionOrRestricted($cleanQuestion)) {
            return [
                'reply' => 'Maaf, saya hanya dapat menjawab pertanyaan seputar penggunaan fitur, paket, dan integrasi publik aplikasi SAPA.',
                'source' => 'out_of_scope',
                'remaining_today' => $remainingToday,
                'daily_limit' => $dailyLimit,
                'suggested_links' => [
                    ['label' => 'Dokumentasi SAPA', 'url' => '/docs'],
                    ['label' => 'FAQ', 'url' => '/faq'],
                ],
            ];
        }

        // 3. Enforce per-actor daily quota BEFORE invoking AI
        if ($remainingToday <= 0) {
            $hint = $isAuthenticated
                ? "Batas pertanyaan harian Anda ({$dailyLimit} pertanyaan/hari) telah tercapai. Kuota akan reset otomatis besok pukul 00.00 WIB."
                : "Batas pertanyaan tamu harian ({$dailyLimit} pertanyaan/hari) telah tercapai. Masuk ke akun SAPA untuk kuota lebih besar atau baca panduan di /docs.";

            return [
                'reply' => $hint,
                'source' => 'limit_reached',
                'remaining_today' => 0,
                'daily_limit' => $dailyLimit,
                'suggested_links' => [
                    ['label' => 'Buka Dokumentasi', 'url' => '/docs'],
                    ['label' => 'Lihat FAQ', 'url' => '/faq'],
                ],
            ];
        }

        // 4. Retrieve strictly relevant SAPA KB chunks (pre-filter off-topic with 0 Gemini quota!)
        $chunks = $this->kb->retrieveRelevantChunks($cleanQuestion, 3);
        if ($chunks === []) {
            return [
                'reply' => 'Maaf, pertanyaan tersebut berada di luar cakupan aplikasi SAPA. Saya hanya dapat membantu topik seputar fitur SAPA (WhatsApp QR, Broadcast, Kontak CSV, Auto-Reply, Inbox, Log Pesan, REST API v1, Webhook, dan paket langganan).',
                'source' => 'out_of_scope',
                'remaining_today' => $remainingToday,
                'daily_limit' => $dailyLimit,
                'suggested_links' => [
                    ['label' => 'Dokumentasi Lengkap', 'url' => '/docs'],
                    ['label' => 'Pusat FAQ', 'url' => '/faq'],
                ],
            ];
        }

        $suggestedLinks = array_values(array_map(
            fn (array $c): array => ['label' => $c['title'], 'url' => $c['url']],
            array_slice($chunks, 0, 2)
        ));

        // 5. Check normalized response cache (single-turn questions -> 0 Gemini API call)
        $normalizedKey = 'ai_help:cache:'.hash('sha256', mb_strtolower($cleanQuestion));
        if ($history === [] && Cache::has($normalizedKey)) {
            $cachedReply = (string) Cache::get($normalizedKey);

            return [
                'reply' => $cachedReply,
                'source' => 'cache',
                'remaining_today' => $remainingToday,
                'daily_limit' => $dailyLimit,
                'suggested_links' => $suggestedLinks,
            ];
        }

        // 6. Check global daily Gemini cap & API key availability -> graceful local KB fallback
        $apiKey = $cfg['api_key'];
        $globalLimit = $cfg['daily_global_limit'];
        $globalUsed = $this->getGlobalUsageToday();

        if ($apiKey === '' || $globalUsed >= $globalLimit) {
            $newRemaining = $this->consumeActorQuota($actorKey, $dailyLimit);

            return [
                'reply' => $this->kb->buildFallbackReply($chunks),
                'source' => 'kb_fallback',
                'remaining_today' => $newRemaining,
                'daily_limit' => $dailyLimit,
                'suggested_links' => $suggestedLinks,
            ];
        }

        // 7. Call Google Gemini API with strict context grounding & low temperature
        $aiReply = $this->callGemini($cleanQuestion, $chunks, $history, $apiKey, $cfg);

        if ($aiReply === null) {
            return [
                'reply' => $this->kb->buildFallbackReply($chunks),
                'source' => 'kb_fallback',
                'remaining_today' => $remainingToday,
                'daily_limit' => $dailyLimit,
                'suggested_links' => $suggestedLinks,
            ];
        }

        $this->incrementGlobalUsageToday();
        $newRemaining = $this->consumeActorQuota($actorKey, $dailyLimit);

        if ($history === []) {
            $ttl = (int) config('services.ai_help.cache_ttl_seconds', 21600);
            Cache::put($normalizedKey, $aiReply, $ttl);
        }

        return [
            'reply' => $aiReply,
            'source' => 'gemini',
            'remaining_today' => $newRemaining,
            'daily_limit' => $dailyLimit,
            'suggested_links' => $suggestedLinks,
        ];
    }

    /**
     * Return current quota status for the UI badge without consuming quota.
     *
     * @return array{enabled: bool, remaining_today: int, daily_limit: int}
     */
    public function quotaStatus(string $actorKey, bool $isAuthenticated): array
    {
        $cfg = $this->getRuntimeConfig();
        $dailyLimit = $isAuthenticated ? $cfg['user_daily_limit'] : $cfg['guest_daily_limit'];

        $used = $this->getActorUsageToday($actorKey);

        return [
            'enabled' => $cfg['enabled'],
            'remaining_today' => max(0, $dailyLimit - $used),
            'daily_limit' => $dailyLimit,
        ];
    }

    /**
     * Resolve effective runtime configuration (Superadmin SystemSetting overrides .env defaults).
     *
     * @return array{
     *   enabled: bool,
     *   api_key: string,
     *   model: string,
     *   daily_global_limit: int,
     *   guest_daily_limit: int,
     *   user_daily_limit: int,
     *   max_output_tokens: int,
     *   extra_context: string
     * }
     */
    public function getRuntimeConfig(): array
    {
        $dbValues = Cache::remember('ai_help:runtime_settings', 60, function (): array {
            try {
                return SystemSetting::whereIn('key', [
                    'ai_help_enabled',
                    'ai_help_gemini_api_key',
                    'ai_help_gemini_model',
                    'ai_help_daily_global_limit',
                    'ai_help_guest_daily_limit',
                    'ai_help_user_daily_limit',
                    'ai_help_max_output_tokens',
                    'ai_help_extra_context',
                ])->pluck('value', 'key')->all();
            } catch (\Throwable) {
                return [];
            }
        });

        $enabled = array_key_exists('ai_help_enabled', $dbValues)
            ? in_array(strtolower((string) $dbValues['ai_help_enabled']), ['1', 'true', 'yes', 'on'], true)
            : (bool) config('services.ai_help.enabled', true);

        $rawStoredKey = (string) ($dbValues['ai_help_gemini_api_key'] ?? '');
        $decryptedKey = '';
        if ($rawStoredKey !== '') {
            try {
                $decryptedKey = trim(Crypt::decryptString($rawStoredKey));
            } catch (\Throwable) {
                $decryptedKey = trim($rawStoredKey);
            }
        }
        $apiKey = $decryptedKey !== '' ? $decryptedKey : trim((string) config('services.gemini.help_key', ''));

        $model = trim((string) ($dbValues['ai_help_gemini_model'] ?? ''));
        if ($model === '') {
            $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        }

        return [
            'enabled' => $enabled,
            'api_key' => $apiKey,
            'model' => $model,
            'daily_global_limit' => isset($dbValues['ai_help_daily_global_limit']) && is_numeric($dbValues['ai_help_daily_global_limit'])
                ? max(0, (int) $dbValues['ai_help_daily_global_limit'])
                : (int) config('services.ai_help.daily_global_limit', 300),
            'guest_daily_limit' => isset($dbValues['ai_help_guest_daily_limit']) && is_numeric($dbValues['ai_help_guest_daily_limit'])
                ? max(1, (int) $dbValues['ai_help_guest_daily_limit'])
                : (int) config('services.ai_help.guest_daily_limit', 10),
            'user_daily_limit' => isset($dbValues['ai_help_user_daily_limit']) && is_numeric($dbValues['ai_help_user_daily_limit'])
                ? max(1, (int) $dbValues['ai_help_user_daily_limit'])
                : (int) config('services.ai_help.user_daily_limit', 30),
            'max_output_tokens' => isset($dbValues['ai_help_max_output_tokens']) && is_numeric($dbValues['ai_help_max_output_tokens'])
                ? max(80, min(800, (int) $dbValues['ai_help_max_output_tokens']))
                : (int) config('services.ai_help.max_output_tokens', 320),
            'extra_context' => mb_substr(trim((string) ($dbValues['ai_help_extra_context'] ?? '')), 0, 1000),
        ];
    }

    /**
     * Return safe admin summary for Superadmin Settings UI (never exposes raw API key).
     *
     * @return array<string, mixed>
     */
    public function getAdminOverview(): array
    {
        $cfg = $this->getRuntimeConfig();
        $key = $cfg['api_key'];
        $masked = '';
        if ($key !== '') {
            $masked = strlen($key) > 10
                ? substr($key, 0, 6).'••••••••'.substr($key, -4)
                : '••••••••';
        }

        return [
            'enabled' => $cfg['enabled'],
            'has_api_key' => $key !== '',
            'masked_api_key' => $masked,
            'model' => $cfg['model'],
            'daily_global_limit' => $cfg['daily_global_limit'],
            'guest_daily_limit' => $cfg['guest_daily_limit'],
            'user_daily_limit' => $cfg['user_daily_limit'],
            'max_output_tokens' => $cfg['max_output_tokens'],
            'extra_context' => $cfg['extra_context'],
            'global_used_today' => $this->getGlobalUsageToday(),
        ];
    }

    public function clearRuntimeCache(): void
    {
        Cache::forget('ai_help:runtime_settings');
    }

    /**
     * Test live connectivity to Google Gemini API using saved or provided API key.
     *
     * @return array{ok: bool, message: string, model: string, latency_ms: int}
     */
    public function testGeminiConnection(?string $overrideKey = null, ?string $overrideModel = null): array
    {
        $cfg = $this->getRuntimeConfig();
        $apiKey = trim((string) ($overrideKey ?: $cfg['api_key']));
        $model = trim((string) ($overrideModel ?: $cfg['model']));

        if ($apiKey === '') {
            return [
                'ok' => false,
                'message' => 'Gemini API Key belum diisi. Silakan masukkan API key lalu coba lagi.',
                'model' => $model,
                'latency_ms' => 0,
            ];
        }

        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".urlencode($apiKey);
        $start = microtime(true);

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->post($endpoint, [
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => 'Balas singkat: OK']]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.0,
                        'maxOutputTokens' => 10,
                    ],
                ]);

            $latency = (int) round((microtime(true) - $start) * 1000);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'message' => "Koneksi Gemini ({$model}) berhasil! Respons diterima dalam {$latency} ms.",
                    'model' => $model,
                    'latency_ms' => $latency,
                ];
            }

            $errMsg = (string) data_get($response->json(), 'error.message', 'API Key tidak valid atau kuota Gemini habis.');

            return [
                'ok' => false,
                'message' => "Gagal (HTTP {$response->status()}): {$errMsg}",
                'model' => $model,
                'latency_ms' => $latency,
            ];
        } catch (\Throwable $e) {
            $latency = (int) round((microtime(true) - $start) * 1000);

            return [
                'ok' => false,
                'message' => 'Tidak dapat terhubung ke server Google Gemini: '.$e->getMessage(),
                'model' => $model,
                'latency_ms' => $latency,
            ];
        }
    }

    /**
     * @param  list<array{id: string, title: string, url: string, content: string, score: int}>  $chunks
     * @param  list<array{role: string, text: string}>  $history
     * @param  array<string, mixed>  $cfg
     */
    protected function callGemini(string $question, array $chunks, array $history, string $apiKey, array $cfg): ?string
    {
        $model = (string) ($cfg['model'] ?? 'gemini-2.5-flash');
        $maxOutputTokens = (int) ($cfg['max_output_tokens'] ?? 320);

        $contextBlocks = [];
        foreach ($chunks as $chunk) {
            $contextBlocks[] = "[{$chunk['title']} ({$chunk['url']})]\n{$chunk['content']}";
        }
        if (! empty($cfg['extra_context'])) {
            $contextBlocks[] = "[Informasi Tambahan Resmi SAPA]\n{$cfg['extra_context']}";
        }
        $contextText = implode("\n\n", $contextBlocks);

        $systemPrompt = implode("\n", [
            'Anda adalah Sapin (SAPA Pintar), asisten resmi yang ramah dan ceria untuk aplikasi SAPA (Sistem Automisasi Pesan & Alert).',
            'ATURAN MUTLAK:',
            '1. Jawab HANYA berdasarkan KONTEKS RESMI SAPA di bawah ini. Jangan mengarang endpoint, harga, atau fitur yang tidak tertulis.',
            '2. Jika pertanyaan di luar aplikasi SAPA atau tidak terjawab di konteks, tolak dengan sopan dalam 1-2 kalimat dan arahkan ke /docs, /faq, atau support@sapa.id.',
            '3. Jangan pernah menyebut detail internal server, file .env, source code, atau rute admin rahasia.',
            '4. Jawab dalam Bahasa Indonesia yang jelas, ramah, ringkas (maksimal 5 kalimat atau poin pendek), dan langsung membantu.',
            '',
            '=== KONTEKS RESMI SAPA ===',
            $contextText,
        ]);

        $contents = [];
        foreach (array_slice($history, -3) as $turn) {
            $role = ($turn['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $text = mb_substr(trim((string) ($turn['text'] ?? '')), 0, 280);
            if ($text !== '') {
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $question]],
        ];

        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".urlencode($apiKey);

        try {
            $response = Http::timeout(12)
                ->acceptJson()
                ->post($endpoint, [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'topP' => 0.85,
                        'maxOutputTokens' => $maxOutputTokens,
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('SAPA Help AI Gemini non-2xx response', ['status' => $response->status()]);

                return null;
            }

            $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
            if ($text === '') {
                return null;
            }

            // Final output safety scrub
            $text = str_ireplace(['/admin/login', 'X-Internal-Secret'], ['[dibatasi]', '[dibatasi]'], $text);

            return $text;
        } catch (\Throwable $e) {
            Log::warning('SAPA Help AI Gemini exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function getActorUsageToday(string $actorKey): int
    {
        return (int) Cache::get($this->actorDailyCacheKey($actorKey), 0);
    }

    protected function consumeActorQuota(string $actorKey, int $dailyLimit): int
    {
        $key = $this->actorDailyCacheKey($actorKey);
        $used = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $used, now()->endOfDay()->addMinute());

        return max(0, $dailyLimit - $used);
    }

    protected function getGlobalUsageToday(): int
    {
        return (int) Cache::get($this->globalDailyCacheKey(), 0);
    }

    protected function incrementGlobalUsageToday(): void
    {
        $key = $this->globalDailyCacheKey();
        $used = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $used, now()->endOfDay()->addMinute());
    }

    protected function actorDailyCacheKey(string $actorKey): string
    {
        return 'ai_help:actor:'.now()->toDateString().':'.hash('sha256', $actorKey);
    }

    protected function globalDailyCacheKey(): string
    {
        return 'ai_help:global:'.now()->toDateString();
    }
}
