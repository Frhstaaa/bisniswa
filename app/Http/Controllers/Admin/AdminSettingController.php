<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Services\Ai\SapaHelpAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;

class AdminSettingController extends Controller
{
    public function __construct(
        protected SettingRepositoryInterface $settingRepo,
        protected SapaHelpAssistantService $helpAssistant
    ) {}

    public function index(): Response
    {
        $settings = $this->settingRepo->getAllGrouped();

        // Never leak encrypted/raw Gemini API key to browser settings payload
        unset($settings['ai_help']['ai_help_gemini_api_key']);

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
            'aiHelp' => $this->helpAssistant->getAdminOverview(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'settings' => 'required|array',
            'settings.ai_help_daily_global_limit' => 'nullable|integer|min:0|max:100000',
            'settings.ai_help_guest_daily_limit' => 'nullable|integer|min:1|max:500',
            'settings.ai_help_user_daily_limit' => 'nullable|integer|min:1|max:1000',
            'settings.ai_help_max_output_tokens' => 'nullable|integer|min:80|max:800',
            'settings.ai_help_gemini_model' => 'nullable|string|in:gemini-2.5-flash,gemini-2.5-flash-lite,gemini-2.0-flash',
            'settings.ai_help_extra_context' => 'nullable|string|max:1000',
        ], [
            'settings.ai_help_daily_global_limit.integer' => 'Batas harian global AI harus berupa angka.',
            'settings.ai_help_guest_daily_limit.min' => 'Batas tamu minimal 1 pertanyaan per hari.',
            'settings.ai_help_user_daily_limit.min' => 'Batas user login minimal 1 pertanyaan per hari.',
            'settings.ai_help_max_output_tokens.min' => 'Maksimal output token minimal 80.',
            'settings.ai_help_max_output_tokens.max' => 'Maksimal output token tidak boleh melebihi 800.',
        ]);

        $aiKeys = [
            'ai_help_enabled',
            'ai_help_gemini_model',
            'ai_help_daily_global_limit',
            'ai_help_guest_daily_limit',
            'ai_help_user_daily_limit',
            'ai_help_max_output_tokens',
            'ai_help_extra_context',
        ];

        $clearApiKey = ! empty($validated['settings']['clear_ai_help_api_key']);

        foreach ($validated['settings'] as $key => $value) {
            if ($key === 'clear_ai_help_api_key') {
                continue;
            }

            if ($key === 'ai_help_gemini_api_key') {
                if ($clearApiKey) {
                    SystemSetting::where('key', 'ai_help_gemini_api_key')->delete();
                } elseif (is_string($value) && trim($value) !== '') {
                    SystemSetting::updateOrCreate(
                        ['key' => 'ai_help_gemini_api_key'],
                        [
                            'value' => Crypt::encryptString(trim($value)),
                            'group' => 'ai_help',
                            'description' => 'Encrypted Google Gemini API key for Sapin website help assistant',
                        ]
                    );
                }

                continue;
            }

            $stringValue = is_bool($value)
                ? ($value ? 'true' : 'false')
                : (is_array($value) ? json_encode($value) : (string) $value);

            $payload = ['value' => $stringValue];
            if (in_array($key, $aiKeys, true)) {
                $payload['group'] = 'ai_help';
            }

            SystemSetting::updateOrCreate(['key' => $key], $payload);
        }

        $this->helpAssistant->clearRuntimeCache();

        return back()->with('success', 'Konfigurasi sistem produksi & Asisten AI Website (Sapin) berhasil disimpan.');
    }

    public function testAiConnection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => 'nullable|string|max:255',
            'model' => 'nullable|string|in:gemini-2.5-flash,gemini-2.5-flash-lite,gemini-2.0-flash',
        ]);

        $result = $this->helpAssistant->testGeminiConnection(
            overrideKey: $validated['api_key'] ?? null,
            overrideModel: $validated['model'] ?? null
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
