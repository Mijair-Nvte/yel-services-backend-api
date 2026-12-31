<?php

namespace App\Services\Community;

use App\Models\CommunityBannedWord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Detecta palabras ofensivas en publicaciones y comentarios de la Comunidad.
 * Lista base (config/community_filter.php) + palabras propias de cada empresa.
 */
class ProfanityFilter
{
    private const CACHE_MINUTES = 10;

    /** Números y símbolos que se usan para disfrazar letras (p3nd3jo, $hit, put@) */
    private const LOOKALIKES = ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's'];

    /**
     * Devuelve la primera palabra prohibida que encuentre, o null si el texto está limpio.
     */
    public function firstMatch(?string $text, int $companyId): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $clean = $this->normalize($text);

        foreach ($this->wordsFor($companyId) as $word) {
            // Palabra completa, con plural opcional
            if (preg_match('/(?<![a-z])'.preg_quote($word, '/').'(?:e?s)?(?![a-z])/u', $clean)) {
                return $word;
            }
        }

        return null;
    }

    public function isClean(?string $text, int $companyId): bool
    {
        return $this->firstMatch($text, $companyId) === null;
    }

    /**
     * Minúsculas, sin acentos (ñ → n), números disfrazados → letras y sin letras repetidas.
     * Los espacios y la puntuación se dejan como un solo espacio.
     */
    public function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii($text));
        $text = strtr($text, self::LOOKALIKES);
        $text = preg_replace('/[^a-z]+/', ' ', $text);
        $text = preg_replace('/([a-z])\1+/', '$1', $text);

        return trim($text);
    }

    /** @return list<string> Lista base + palabras de la empresa, ya normalizadas */
    public function wordsFor(int $companyId): array
    {
        return Cache::remember(self::cacheKey($companyId), now()->addMinutes(self::CACHE_MINUTES), function () use ($companyId) {
            $defaults = array_map(fn (string $w) => $this->normalize($w), config('community_filter.default_words', []));
            $custom = CommunityBannedWord::where('org_company_id', $companyId)->pluck('normalized')->all();

            return array_values(array_unique(array_filter([...$defaults, ...$custom])));
        });
    }

    public static function forget(int $companyId): void
    {
        Cache::forget(self::cacheKey($companyId));
    }

    private static function cacheKey(int $companyId): string
    {
        return "community:banned-words:{$companyId}";
    }
}
