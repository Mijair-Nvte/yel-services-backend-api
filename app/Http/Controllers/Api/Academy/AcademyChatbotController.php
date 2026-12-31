<?php

namespace App\Http\Controllers\Api\Academy;

use App\Http\Controllers\Controller;
use App\Models\AiReplyReport;
use App\Models\OrgCompany;
use App\Models\User;
use App\Models\UserConsent;
use App\Services\Academy\AcademyChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AcademyChatbotController extends Controller
{
    /** Mensajes permitidos por usuario al día. */
    private const DAILY_LIMIT = 30;

    /**
     * POST /academy/companies/{companyUid}/chatbot/ask
     */
    public function ask(Request $request, string $companyUid, AcademyChatbotService $chatbot): JsonResponse
    {
        $validated = $request->validate([
            'messages' => 'required|array|min:1|max:20',
            'messages.*.role' => 'required|in:user,assistant',
            'messages.*.content' => 'required|string|max:2000',
        ]);

        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();
        $user = $request->user();

        // Sin el permiso del aviso no se manda nada a OpenAI
        if (config('consents.ai_assistant.enforce') && ! $this->hasAiConsent($user)) {
            return response()->json([
                'success' => false,
                'code' => 'AI_CONSENT_REQUIRED',
                'message' => 'Para usar el asistente, primero acepta el aviso.',
            ], 403);
        }

        // Límite diario por usuario (se reinicia a medianoche)
        $dailyKey = "academy-chatbot:daily:{$company->id}:{$user->id}:".now()->toDateString();

        if (RateLimiter::tooManyAttempts($dailyKey, self::DAILY_LIMIT)) {
            return response()->json([
                'success' => false,
                'code' => 'DAILY_LIMIT_REACHED',
                'message' => 'Llegaste al límite de mensajes de hoy. Vuelve mañana.',
                'remaining' => 0,
            ], 429);
        }

        RateLimiter::hit($dailyKey, (int) now()->diffInSeconds(now()->endOfDay()) + 1);

        try {
            $reply = $chatbot->reply($company, $validated['messages'], $user->name);

            return response()->json([
                'success' => true,
                'reply' => $reply,
                'remaining' => RateLimiter::remaining($dailyKey, self::DAILY_LIMIT),
            ]);
        } catch (\Throwable $e) {
            // No cobramos el intento si OpenAI falló
            RateLimiter::decrement($dailyKey);

            Log::error('AcademyChatbot error', [
                'company_id' => $company->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'code' => 'CHATBOT_UNAVAILABLE',
                'message' => 'El asistente no está disponible en este momento. Intenta más tarde.',
            ], 503);
        }
    }

    /**
     * GET /academy/companies/{companyUid}/chatbot/consent
     * Dice si la persona ya aceptó el aviso vigente, y el texto que hay que mostrar.
     */
    public function consent(Request $request, string $companyUid): JsonResponse
    {
        OrgCompany::where('uid', $companyUid)->firstOrFail();
        $version = config('consents.ai_assistant.current');

        return response()->json([
            'success' => true,
            'accepted' => $this->hasAiConsent($request->user()),
            'version' => $version,
            'text' => config("consents.ai_assistant.versions.{$version}.text"),
        ]);
    }

    /**
     * POST /academy/companies/{companyUid}/chatbot/consent
     * Guarda el "Acepto". El "Ahora no" no se guarda: el aviso vuelve a salir la próxima vez.
     */
    public function acceptConsent(Request $request, string $companyUid): JsonResponse
    {
        $validated = $request->validate([
            'version' => 'required|string|in:'.implode(',', array_keys(config('consents.ai_assistant.versions', []))),
            'source' => 'nullable|string|max:30',
        ]);

        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();
        $user = $request->user();

        if (! $this->hasAiConsent($user, $validated['version'])) {
            $user->consents()->create([
                'org_company_id' => $company->id,
                'type' => UserConsent::TYPE_AI_ASSISTANT,
                'granted' => true,
                'method' => UserConsent::METHOD_BUTTON,
                'version' => $validated['version'],
                'text' => config("consents.ai_assistant.versions.{$validated['version']}.text"),
                'source' => $validated['source'] ?? 'app',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'recorded_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'accepted' => $this->hasAiConsent($user),
        ]);
    }

    /**
     * POST /academy/companies/{companyUid}/chatbot/report
     * Reporta una respuesta del asistente. Solo se guarda esa respuesta y el motivo.
     */
    public function report(Request $request, string $companyUid): JsonResponse
    {
        $validated = $request->validate([
            'reply' => 'required|string|max:4000',
            'reason' => 'required|string|in:'.implode(',', AiReplyReport::REASONS),
            'comment' => 'nullable|string|max:500',
            'source' => 'nullable|string|max:30',
        ]);

        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();

        AiReplyReport::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'org_company_id' => $company->id,
            'source' => $validated['source'] ?? 'app',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Gracias. El equipo va a revisar esta respuesta.',
        ], 201);
    }

    /** Tiene el permiso de la versión indicada (por defecto, la vigente) y no lo retiró */
    private function hasAiConsent(User $user, ?string $version = null): bool
    {
        return $user->consents()
            ->active()
            ->where('type', UserConsent::TYPE_AI_ASSISTANT)
            ->where('version', $version ?? config('consents.ai_assistant.current'))
            ->exists();
    }
}
