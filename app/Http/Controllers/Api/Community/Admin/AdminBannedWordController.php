<?php

namespace App\Http\Controllers\Api\Community\Admin;

use App\Models\CommunityBannedWord;
use App\Services\Community\ProfanityFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Palabras no permitidas en la Comunidad: lista base (solo lectura) y las de la empresa. */
class AdminBannedWordController extends AdminCommunityController
{
    public function __construct(private ProfanityFilter $filter) {}

    public function index(string $uid): JsonResponse
    {
        $company = $this->findCompany($uid);

        return response()->json([
            'data' => [
                'default_words' => config('community_filter.default_words', []),
                'words' => CommunityBannedWord::where('org_company_id', $company->id)
                    ->orderBy('word')
                    ->get(['id', 'word', 'created_at']),
            ],
        ]);
    }

    public function store(Request $request, string $uid): JsonResponse
    {
        $company = $this->findCompany($uid);
        $data = $request->validate(['word' => ['required', 'string', 'max:100']]);

        $word = trim($data['word']);
        $normalized = $this->filter->normalize($word);

        if ($normalized === '' || mb_strlen($normalized) < 2) {
            throw ValidationException::withMessages(['word' => 'Escribe una palabra de al menos 2 letras.']);
        }

        $defaults = array_map(fn (string $w) => $this->filter->normalize($w), config('community_filter.default_words', []));
        $exists = in_array($normalized, $defaults, true)
            || CommunityBannedWord::where('org_company_id', $company->id)->where('normalized', $normalized)->exists();

        if ($exists) {
            throw ValidationException::withMessages(['word' => 'Esa palabra ya está en la lista.']);
        }

        $banned = CommunityBannedWord::create([
            'org_company_id' => $company->id,
            'word' => $word,
            'normalized' => $normalized,
            'created_by' => $request->user()?->id,
        ]);

        ProfanityFilter::forget($company->id);

        return response()->json(['data' => $banned->only(['id', 'word', 'created_at'])], 201);
    }

    public function destroy(string $uid, int $wordId): JsonResponse
    {
        $company = $this->findCompany($uid);

        CommunityBannedWord::where('org_company_id', $company->id)->findOrFail($wordId)->delete();
        ProfanityFilter::forget($company->id);

        return response()->json(['success' => true]);
    }
}
