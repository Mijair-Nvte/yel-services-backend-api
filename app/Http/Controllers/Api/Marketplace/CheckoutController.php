<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\CheckoutRequest;
use App\Http\Resources\Marketplace\PurchaseResource;
use App\Models\OrgCompany;
use App\Services\Marketplace\CheckoutService;
use App\Services\Marketplace\PurchaseService;
use Illuminate\Http\Request;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;

/**
 * Pago del carrito. Requiere sesión.
 */
class CheckoutController extends Controller
{
    public function store(string $companyUid, CheckoutRequest $request, CheckoutService $checkout)
    {
        try {
            $url = $checkout->start(
                $this->company($companyUid),
                $request->user(),
                $request->validated('state'),
                $request->validated('service_uids'),
                $request->validated('referral_code'),
            );
        } catch (ApiErrorException $e) {
            report($e);

            return response()->json(['message' => 'No pudimos abrir el pago. Intenta de nuevo en unos minutos.'], 502);
        }

        return response()->json(['data' => ['url' => $url]], 201);
    }

    /** Resultado del pago, al volver de Stripe. */
    public function show(string $companyUid, string $sessionId, Request $request, PurchaseService $purchases)
    {
        try {
            $sales = $purchases->find($this->company($companyUid), $request->user(), $sessionId);
        } catch (InvalidRequestException) {
            abort(404); // Stripe no conoce esa sesión.
        } catch (ApiErrorException $e) {
            report($e);

            return response()->json(['message' => 'No pudimos consultar tu pago. Intenta de nuevo en unos minutos.'], 502);
        }

        abort_if($sales === null, 404);

        return PurchaseResource::make($sales);
    }

    private function company(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }
}
