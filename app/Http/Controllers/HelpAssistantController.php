<?php

namespace App\Http\Controllers;

use App\Services\Ai\SapaHelpAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HelpAssistantController extends Controller
{
    public function __construct(
        protected SapaHelpAssistantService $assistant
    ) {}

    public function quota(Request $request): JsonResponse
    {
        [$actorKey, $isAuthenticated] = $this->resolveActor($request);

        return response()->json($this->assistant->quotaStatus($actorKey, $isAuthenticated));
    }

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => 'required|string|min:2|max:300',
            'history' => 'nullable|array|max:4',
            'history.*.role' => 'required_with:history|in:user,assistant',
            'history.*.text' => 'required_with:history|string|max:300',
        ], [
            'question.required' => 'Pertanyaan tidak boleh kosong.',
            'question.min' => 'Pertanyaan minimal 2 karakter.',
            'question.max' => 'Pertanyaan maksimal 300 karakter agar respon tetap cepat dan hemat kuota.',
        ]);

        [$actorKey, $isAuthenticated] = $this->resolveActor($request);

        $result = $this->assistant->ask(
            question: $validated['question'],
            actorKey: $actorKey,
            isAuthenticated: $isAuthenticated,
            history: $validated['history'] ?? []
        );

        $statusCode = $result['source'] === 'limit_reached' ? 429 : 200;

        return response()->json($result, $statusCode);
    }

    /**
     * @return array{0: string, 1: bool}
     */
    protected function resolveActor(Request $request): array
    {
        $user = $request->user('web');
        if ($user) {
            return ['user:'.$user->id, true];
        }

        $sessionId = $request->hasSession() ? $request->session()->getId() : '';

        return ['guest:'.$request->ip().'|'.$sessionId, false];
    }
}
