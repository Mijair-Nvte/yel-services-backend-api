<?php

namespace App\Services\Sales;

use App\Models\OrgCompany;
use App\Models\OrgSale;
use App\Models\User;
use App\Services\Marketplace\Referrals\ReferralLevels;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sección "Comisiones" del dashboard: cuánto se debe, a quién y cuándo se paga. */
class CommissionService
{
    private const ACTIVE_SALE = "payment_status NOT IN ('failed', 'refunded')";

    /** Pestañas de la pantalla. Cada comisión está en una sola. */
    public const VIEWS = [
        'pending' => "commission_status = 'pending' AND seller_id IS NOT NULL AND ".self::ACTIVE_SALE,
        'paid' => "commission_status = 'paid' AND payment_status <> 'refunded'",
        // Se pagó y después el cliente recibió un reembolso.
        'to_deduct' => "commission_status = 'paid' AND payment_status = 'refunded'",
        // Tienen comisión, pero nadie a quien pagarle.
        'unassigned' => "commission_status = 'pending' AND seller_id IS NULL AND ".self::ACTIVE_SALE,
        'not_applicable' => "(commission_status = 'not_applicable' OR (commission_status = 'pending' AND payment_status IN ('failed', 'refunded')))",
    ];

    private const PAID_DATE = 'COALESCE(commission_paid_at, seller_payout_date)';

    public function __construct(private readonly SaleFilters $filters) {}

    public function list(OrgCompany $company, array $filters): LengthAwarePaginator
    {
        return $this->query($company, $filters)->paginate($filters['per_page'] ?? 20);
    }

    /** La misma consulta de la tabla: la usan también el Excel y el PDF. */
    public function query(OrgCompany $company, array $filters): Builder
    {
        $view = $filters['view'] ?? 'pending';
        // En las pagadas importa cuándo se pagó; en las demás, cuándo toca pagar.
        $date = in_array($view, ['paid', 'to_deduct'], true) ? self::PAID_DATE : 'seller_payout_date';

        return $this->commissions($company, $filters)
            ->with(['customer', 'seller:id,name,email', 'seller.partnerProfile.sellerType'])
            ->whereRaw(self::VIEWS[$view])
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereRaw("DATE({$date}) >= ?", [$from]))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereRaw("DATE({$date}) <= ?", [$to]))
            ->when($filters['schedule'] ?? null, fn (Builder $query, string $schedule) => $schedule === 'overdue'
                ? $query->whereRaw('DATE(seller_payout_date) < ?', [today()->toDateString()])
                : $query->whereNull('seller_payout_date'))
            ->when($view === 'pending', fn (Builder $query) => $query->orderByRaw('seller_payout_date IS NULL, seller_payout_date'))
            ->when($view === 'paid', fn (Builder $query) => $query->orderByRaw(self::PAID_DATE.' DESC'))
            ->latest()->latest('id');
    }

    /** Totales y pestañas. Respetan vendedor, tipo y búsqueda, no la pestaña ni las fechas. */
    public function summary(OrgCompany $company, array $filters): array
    {
        $today = today()->toDateString();
        $pending = self::VIEWS['pending'];
        $columns = [];
        foreach (self::VIEWS as $view => $condition) {
            $columns[] = "COUNT(CASE WHEN {$condition} THEN 1 END) AS {$view}_count";
            $columns[] = "COALESCE(SUM(CASE WHEN {$condition} THEN commission_amount END), 0) AS {$view}_total";
        }
        $totals = $this->commissions($company, $filters)->toBase()->selectRaw(implode(', ', [
            ...$columns,
            "COUNT(DISTINCT CASE WHEN {$pending} AND commission_amount > 0 THEN seller_id END) AS pending_sellers",
            "COUNT(CASE WHEN {$pending} AND DATE(seller_payout_date) < ? THEN 1 END) AS overdue_count",
            "COALESCE(SUM(CASE WHEN {$pending} AND DATE(seller_payout_date) < ? THEN commission_amount END), 0) AS overdue_total",
            "COUNT(CASE WHEN {$pending} AND seller_payout_date IS NULL THEN 1 END) AS unscheduled_count",
            "MIN(CASE WHEN {$pending} AND DATE(seller_payout_date) >= ? THEN DATE(seller_payout_date) END) AS next_date",
        ]), [$today, $today, $today])->first();

        $next = $totals->next_date ? $this->commissions($company, $filters)
            ->whereRaw($pending)
            ->whereRaw('DATE(seller_payout_date) = ?', [$totals->next_date])
            ->toBase()
            ->selectRaw('COUNT(*) AS count, SUM(commission_amount) AS total')
            ->first() : null;

        return [
            'views' => collect(self::VIEWS)->keys()->mapWithKeys(fn (string $view) => [$view => [
                'count' => (int) $totals->{"{$view}_count"},
                'total' => (float) $totals->{"{$view}_total"},
            ]])->all(),
            'pending_sellers' => (int) $totals->pending_sellers,
            'overdue' => ['count' => (int) $totals->overdue_count, 'total' => (float) $totals->overdue_total],
            'unscheduled_count' => (int) $totals->unscheduled_count,
            'next_payout' => $next ? ['date' => $totals->next_date, 'count' => (int) $next->count, 'total' => (float) $next->total] : null,
        ];
    }

    /** Quiénes venden más, por lo cobrado en el periodo: month, year o all. */
    public function topSellers(OrgCompany $company, string $period): array
    {
        $since = match ($period) {
            'month' => now()->startOfMonth(),
            'year' => now()->startOfYear(),
            default => null,
        };
        $rows = $this->filters->sales($company, [])
            ->whereNotNull('seller_id')
            ->where('payment_status', 'paid')
            ->when($since, fn (Builder $query) => $query->where(DB::raw(ReferralLevels::paidDate()), '>=', $since->toDateTimeString()))
            ->toBase()
            ->selectRaw("seller_id, COUNT(*) AS sales, SUM(total_amount) AS total, SUM(CASE WHEN commission_status <> 'not_applicable' THEN commission_amount ELSE 0 END) AS commission")
            ->groupBy('seller_id')
            ->orderByDesc('total')->orderBy('seller_id')
            ->limit(5)
            ->get();
        $names = User::whereIn('id', $rows->pluck('seller_id'))->pluck('name', 'id');

        return $rows->map(fn (object $row) => [
            'id' => (int) $row->seller_id,
            'name' => $names[$row->seller_id] ?? 'Cuenta eliminada',
            'sales' => (int) $row->sales,
            'total' => (float) $row->total,
            'commission' => (float) $row->commission,
        ])->all();
    }

    /** Ajuste a mano de una comisión: porcentaje o monto fijo, estado y fechas. */
    public function update(OrgSale $sale, array $data): OrgSale
    {
        return DB::transaction(function () use ($sale, $data) {
            $sale = OrgSale::lockForUpdate()->findOrFail($sale->id);
            $wasPaid = $sale->commission_status === 'paid';
            $sale->commission_status = $data['status'] ?? $sale->commission_status;
            $isPaid = $sale->commission_status === 'paid';

            if ($change = $this->amountChange($sale, $data)) {
                if ($wasPaid && $isPaid) {
                    $this->fail('commission_amount', 'Esta comisión ya se pagó. Pásala a pendiente para cambiar el monto.');
                }
                $sale->fill([...$change, 'commission_is_manual' => true]);
            }
            if (array_key_exists('seller_payout_date', $data)) {
                $sale->seller_payout_date = $data['seller_payout_date'];
            }
            if ($isPaid) {
                if (! $wasPaid) {
                    $this->assertPayable($sale);
                }
                $sale->commission_paid_at = $data['commission_paid_at'] ?? $sale->commission_paid_at ?? ($wasPaid ? null : today());
            } else {
                $sale->commission_paid_at = null;
            }
            $sale->save();

            return $sale->load(['customer', 'seller:id,name,email', 'seller.partnerProfile.sellerType']);
        });
    }

    /**
     * Paga varias juntas. Si una no se puede pagar, no se paga ninguna.
     *
     * @param  list<int>  $ids
     */
    public function pay(OrgCompany $company, array $ids, string $paidAt): array
    {
        return $this->bulk($company, $ids, function (OrgSale $sale) use ($paidAt) {
            $this->assertPayable($sale);
            $sale->update(['commission_status' => 'paid', 'commission_paid_at' => $paidAt]);
        });
    }

    /** @param  list<int>  $ids */
    public function schedule(OrgCompany $company, array $ids, string $date): array
    {
        return $this->bulk($company, $ids, fn (OrgSale $sale) => $sale->update(['seller_payout_date' => $date]));
    }

    private function bulk(OrgCompany $company, array $ids, callable $change): array
    {
        return DB::transaction(function () use ($company, $ids, $change) {
            /** @var Collection<int, OrgSale> $sales */
            $sales = OrgSale::where('org_company_id', $company->id)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($sales->count() !== count($ids) || $sales->contains(fn (OrgSale $sale) => $sale->commission_status !== 'pending')) {
                $this->fail('sale_ids', 'Alguna comisión cambió mientras la revisabas. Actualiza la lista e intenta de nuevo.');
            }
            $sales->each($change);

            return ['count' => $sales->count(), 'total' => round((float) $sales->sum('commission_amount'), 2)];
        });
    }

    /** Un porcentaje se guarda como tal; un monto fijo deja el porcentaje vacío. */
    private function amountChange(OrgSale $sale, array $data): ?array
    {
        if (isset($data['commission_percentage'])) {
            $percentage = round((float) $data['commission_percentage'], 2);
            $change = [
                'commission_percentage' => $percentage,
                'commission_amount' => round((float) $sale->total_amount * $percentage / 100, 2),
            ];

            return $sale->commission_percentage !== null
                && (float) $sale->commission_percentage === $percentage
                && (float) $sale->commission_amount === $change['commission_amount'] ? null : $change;
        }
        if (isset($data['commission_amount']) && round((float) $data['commission_amount'], 2) !== (float) $sale->commission_amount) {
            return ['commission_percentage' => null, 'commission_amount' => round((float) $data['commission_amount'], 2)];
        }

        return null;
    }

    private function assertPayable(OrgSale $sale): void
    {
        $reason = match (true) {
            ! $sale->seller_id => 'no tiene vendedor',
            in_array($sale->payment_status, ['failed', 'refunded'], true) => 'es de una compra reembolsada o fallida',
            (float) $sale->commission_amount <= 0 => 'está en $0',
            default => null,
        };
        if ($reason) {
            $this->fail('sale_ids', "No se puede pagar la comisión de \"{$sale->product_name}\": {$reason}.");
        }
    }

    /** Ventas con vendedor, más las que tienen una comisión escrita sin vendedor. */
    private function commissions(OrgCompany $company, array $filters): Builder
    {
        return $this->filters->sales($company, $filters)
            ->where(fn (Builder $query) => $query->whereNotNull('seller_id')->orWhere('commission_amount', '>', 0))
            ->when($filters['seller_type'] ?? null, fn (Builder $query, string $type) => $this->filters->ofSellerType($query, $company, $type));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
