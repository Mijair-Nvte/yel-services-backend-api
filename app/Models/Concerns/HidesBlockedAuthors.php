<?php

namespace App\Models\Concerns;

use App\Models\CommunityBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Para contenido con author_id dentro de una empresa. */
trait HidesBlockedAuthors
{
    /** Quita lo que escribieron las personas que $viewer bloqueó. */
    public function scopeVisibleTo(Builder $query, User $viewer, int $companyId): Builder
    {
        $blocked = CommunityBlock::where('org_company_id', $companyId)
            ->where('user_id', $viewer->id)
            ->pluck('blocked_user_id');

        return $query->when(
            $blocked->isNotEmpty(),
            fn (Builder $q) => $q->where(fn (Builder $author) => $author->whereNull('author_id')->orWhereNotIn('author_id', $blocked))
        );
    }
}
