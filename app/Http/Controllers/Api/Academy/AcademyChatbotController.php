<?php

namespace App\Http\Controllers\Api\Academy;

use App\Http\Controllers\Controller;
use App\Models\OrgCompany;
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

        // Límite diario por usuario (se reinicia a medianoche)
        $dailyKey = "academy-chatbot:daily:{$company->id}:{$user->id}:" . now()->toDateString();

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
}
