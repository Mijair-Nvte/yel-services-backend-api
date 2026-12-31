<?php

namespace App\Rules;

use App\Services\Community\ProfanityFilter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Rechaza textos de la Comunidad con palabras ofensivas. */
class CommunityCleanText implements ValidationRule
{
    public function __construct(private int $companyId) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! app(ProfanityFilter::class)->isClean($value, $this->companyId)) {
            $fail(config('community_filter.message'));
        }
    }
}
