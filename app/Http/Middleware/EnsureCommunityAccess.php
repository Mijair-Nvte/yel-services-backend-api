<?php

namespace App\Http\Middleware;

use App\Models\OrgCompany;
use App\Services\Community\CommunityMembershipService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comunidad de la app: basta con tener cuenta en la empresa (no hace falta ningún curso).
 * Deja la empresa validada en $request->attributes->get('company').
 */
class EnsureCommunityAccess
{
    public function __construct(private CommunityMembershipService $memberships) {}

    public function handle(Request $request, Closure $next): Response
    {
        $company = OrgCompany::where('uid', $request->route('companyUid'))->firstOrFail();

        abort_unless(
            $this->memberships->belongsToCompany($request->user(), $company),
            403,
            'Tu cuenta no pertenece a esta empresa.'
        );

        $request->attributes->set('company', $company);

        return $next($request);
    }
}
