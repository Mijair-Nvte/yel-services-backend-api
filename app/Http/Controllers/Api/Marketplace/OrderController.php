<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\Marketplace\OrderResource;
use App\Models\OrgCompany;
use App\Services\Marketplace\OrderService;
use Illuminate\Http\Request;

/**
 * "Mis servicios" del portal. Cada persona solo ve los suyos.
 */
class OrderController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private readonly OrderService $orders) {}

    public function index(string $companyUid, Request $request)
    {
        return OrderResource::collection(
            $this->orders->paginate($this->company($companyUid), $request->user(), self::PER_PAGE)
        );
    }

    public function show(string $companyUid, string $orderUid, Request $request)
    {
        return OrderResource::make(
            $this->orders->findOrFail($this->company($companyUid), $request->user(), $orderUid)
        );
    }

    private function company(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }
}
