<?php

namespace App\Services\Academy;

use App\Models\OrgCompany;
use App\Models\OrgCourse;
use Illuminate\Support\Facades\Cache;
use OpenAI\Laravel\Facades\OpenAI;

/**
 * Chatbot de la app móvil Créalo by KCH (alumnos).
 * Independiente del ChatbotService de YEL PRO: distinto público, distinto prompt.
 */
class AcademyChatbotService
{
    /** Mensajes del historial que se envían a OpenAI (el resto se descarta). */
    public const MAX_HISTORY = 6;

    /** Caracteres máximos por mensaje. */
    public const MAX_MESSAGE_LENGTH = 500;

    /** Tokens máximos de la respuesta (respuestas cortas = menos gasto). */
    private const MAX_RESPONSE_TOKENS = 250;

    /** Minutos que se cachea el catálogo que se inyecta en el prompt. */
    private const CATALOG_CACHE_MINUTES = 10;

    /**
     * ⚠️ PROMPT PROVISIONAL
     * Reemplazar por el prompt definitivo. Mantener la instrucción de respuestas cortas.
     * {CATALOGO} se sustituye automáticamente por los cursos y clases publicados.
     */
    protected string $systemPrompt = <<<'EOT'
Eres el asistente virtual de la app "Créalo by KCH", una app de cursos y clases.

Ayudas a los usuarios con dudas sobre el uso de la app y les recomiendas contenido del catálogo.

REGLAS:
- Responde SIEMPRE en español, en máximo 3 o 4 frases. Ve directo al punto.
- Solo recomienda cursos o clases que aparezcan en el CATÁLOGO de abajo. Nunca inventes contenido, precios ni fechas.
- Si te preguntan algo fuera de la app o del catálogo, indica amablemente que solo puedes ayudar con temas de Créalo.
- Si no sabes la respuesta o el usuario tiene un problema con un pago o su cuenta, sugiérele contactar a soporte.

CATÁLOGO ACTUAL:
{CATALOGO}
EOT;

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function reply(OrgCompany $company, array $messages): string
    {
        $history = $this->sanitizeHistory($messages);

        array_unshift($history, [
            'role' => 'system',
            'content' => str_replace('{CATALOGO}', $this->catalogSummary($company), $this->systemPrompt),
        ]);

        $response = OpenAI::chat()->create([
            'model' => config('services.openai.academy_chatbot_model', 'gpt-4o-mini'),
            'messages' => $history,
            'temperature' => 0.4,
            'max_tokens' => self::MAX_RESPONSE_TOKENS,
        ]);

        return trim($response->choices[0]->message->content ?? '');
    }

    /**
     * Solo deja roles user/assistant, recorta longitud y conserva los últimos N mensajes.
     * Nunca se acepta un mensaje "system" desde el cliente.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array<int, array{role: string, content: string}>
     */
    private function sanitizeHistory(array $messages): array
    {
        $clean = array_values(array_filter(
            $messages,
            fn (array $m) => in_array($m['role'], ['user', 'assistant'], true) && trim($m['content']) !== ''
        ));

        $clean = array_slice($clean, -self::MAX_HISTORY);

        return array_map(fn (array $m) => [
            'role' => $m['role'],
            'content' => mb_substr(trim($m['content']), 0, self::MAX_MESSAGE_LENGTH),
        ], $clean);
    }

    /**
     * Lista corta (solo títulos) de cursos y clases publicados, cacheada.
     */
    private function catalogSummary(OrgCompany $company): string
    {
        return Cache::remember(
            "academy-chatbot:catalog:{$company->id}",
            now()->addMinutes(self::CATALOG_CACHE_MINUTES),
            function () use ($company) {
                $items = OrgCourse::where('org_company_id', $company->id)
                    ->where('status', 'published')
                    ->where('is_active', true)
                    ->orderBy('type')
                    ->orderBy('title')
                    ->get(['title', 'type', 'is_free']);

                if ($items->isEmpty()) {
                    return 'Por ahora no hay contenido publicado.';
                }

                return $items->map(function (OrgCourse $c) {
                    $kind = $c->type === OrgCourse::TYPE_CLASS ? 'Clase' : 'Curso';
                    $price = $c->is_free ? 'gratis' : 'de pago';

                    return "- {$kind}: {$c->title} ({$price})";
                })->implode("\n");
            }
        );
    }
}
