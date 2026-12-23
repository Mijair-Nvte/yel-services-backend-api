<?php

namespace App\Services\Marketplace;

use App\Enums\SaleOrigin;
use App\Mail\Marketplace\PurchaseConfirmationMail;
use App\Mail\Store\InternalSaleNotificationMail;
use App\Models\OrgCompany;
use App\Models\OrgCustomer;
use App\Models\OrgSale;
use App\Models\OrgService;
use App\Models\User;
use App\Services\Marketplace\Referrals\ReferralCommission;
use App\Services\Marketplace\Referrals\ReferralProgram;
use App\Services\SalesProcessing\SaleProcessingService;
use App\Traits\HandlesCustomers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Lleva a org_sales lo que Stripe dice de un pago de la tienda: una venta por servicio,
 * todas con el mismo `source_id` (la sesión de Stripe).
 * Se puede llamar varias veces con el mismo pago: solo la primera registra las ventas.
 */
class PurchaseService
{
    use HandlesCustomers;

    public function __construct(
        private readonly StripeCheckout $stripe,
        private readonly SaleProcessingService $sales,
        private readonly ReferralProgram $referrals,
        private readonly ReferralCommission $commission,
    ) {}

    /**
     * Ventas de una compra de esta persona. Consulta a Stripe si su aviso todavía no llega.
     *
     * @return Collection<int, OrgSale>|null null si la compra no existe o es de otra persona
     */
    public function find(OrgCompany $company, User $user, string $sessionId): ?Collection
    {
        $sales = $this->salesOf($company, $sessionId)->with(['service', 'customer'])->get();

        if ($sales->isEmpty() || $sales->contains('payment_status', 'pending')) {
            $session = $this->stripe->find($sessionId);
            if (! $this->belongsTo($session, $company, $user)) {
                return null;
            }

            $this->sync($session);

            return $this->salesOf($company, $sessionId)->with('service')->get();
        }

        return $sales->first()->customer?->user_id === $user->id ? $sales : null;
    }

    /** @param  array  $session  Sesión de Checkout tal como la entrega Stripe */
    public function sync(array $session): void
    {
        $company = OrgCompany::with('owner')->where('uid', $session['metadata']['company_uid'] ?? null)->first();
        if (! $company) {
            Log::warning('Pago de la tienda de una empresa que no está en esta base de datos.', ['session_id' => $session['id']]);

            return;
        }

        // Una sesión abierta o vencida es un carrito abandonado, no una venta.
        if (($session['status'] ?? null) !== 'complete') {
            return;
        }

        $isPaid = $session['payment_status'] !== 'unpaid';
        $paid = DB::transaction(fn () => $this->record($company, $session, $isPaid));

        if ($paid->isNotEmpty()) {
            $this->notify($company, $paid, $session['customer_details'] ?? []);
        }
    }

    /** El banco rechazó un pago que estaba por confirmarse. */
    public function markAsFailed(array $session): void
    {
        OrgSale::where('source_id', $session['id'])->where('payment_status', 'pending')->update(['payment_status' => 'failed']);
    }

    /** Solo reembolsos completos: uno parcial no dice a qué servicio corresponde. */
    public function markAsRefunded(array $charge): void
    {
        if (! ($charge['refunded'] ?? false) || empty($charge['payment_intent'])) {
            return;
        }

        DB::transaction(function () use ($charge) {
            $sales = OrgSale::where('stripe_payment_intent_id', $charge['payment_intent'])->lockForUpdate()->get();

            foreach ($sales as $sale) {
                $sale->update(['payment_status' => 'refunded']);
                $this->commission->reverse($sale);
            }
        });
    }

    /** @return Collection<int, OrgSale> Las ventas que quedaron pagadas en esta llamada */
    private function record(OrgCompany $company, array $session, bool $isPaid): Collection
    {
        // Dos avisos simultáneos esperan aquí su turno: no pueden registrar la venta dos veces.
        OrgCompany::whereKey($company->id)->lockForUpdate()->value('id');

        // Incluye las borradas desde el panel, para que un aviso repetido no las vuelva a crear.
        $sales = $this->salesOf($company, $session['id'])->withTrashed()->get();
        $paid = new Collection;

        if ($sales->isEmpty()) {
            $sales = $this->createSales($company, $session, $isPaid ? 'paid' : 'pending');
            $paid = $isPaid ? $sales : $paid;
        } elseif ($isPaid) {
            $paid = $sales->whereIn('payment_status', ['pending', 'failed'])->values();
            $paid->each->update(['payment_status' => 'paid', 'paid_at' => now()]);
        }

        $this->commission->earn($company, $paid);

        foreach ($paid as $sale) {
            if ($sale->service) {
                $this->sales->createServiceOrder($sale, $sale->service, $sale->org_customer_id, $company->id);
            }
        }

        return $paid;
    }

    /** @return Collection<int, OrgSale> */
    private function createSales(OrgCompany $company, array $session, string $status): Collection
    {
        $items = $this->stripe->items($session);
        $customer = $this->customerFor($company, $session);
        $seller = $this->referrals->partnerByCode(
            $company, $session['metadata']['referral_code'] ?? null, (int) ($session['metadata']['user_id'] ?? 0)
        );
        $services = OrgService::withTrashed()
            ->where('org_company_id', $company->id)
            ->whereIn('uid', $items->keys())
            ->get()
            ->keyBy('uid');

        return new Collection($items->map(fn (array $item, string $uid) => OrgSale::create([
            'org_company_id' => $company->id,
            'org_customer_id' => $customer->id,
            'org_service_id' => $services->get($uid)?->id,
            'source_type' => 'stripe_ecommerce',
            'source_id' => $session['id'],
            'stripe_payment_intent_id' => $session['payment_intent'] ?? null,
            'customer_origin' => SaleOrigin::STORE_NAME,
            'customer_state' => $session['metadata']['customer_state'] ?? null,
            'product_name' => $item['name'],
            'total_amount' => $item['price'],
            'payment_status' => $status,
            'paid_at' => $status === 'paid' ? now() : null,
            // La comisión se calcula cuando el pago se confirma.
            'commission_status' => 'not_applicable',
            ...($seller ? ['seller_id' => $seller->user_id, 'referral_code' => $seller->referral_code] : []),
        ]))->values()->all());
    }

    /**
     * El cliente es quien inició sesión. Si su cuenta aún no tiene ficha, se busca o se crea
     * por correo con HandlesCustomers, igual que en el resto del sistema.
     */
    private function customerFor(OrgCompany $company, array $session): OrgCustomer
    {
        $details = $session['customer_details'] ?? [];
        $phone = $details['phone'] ?? null;
        $user = User::find($session['metadata']['user_id'] ?? null);

        $customer = $user ? OrgCustomer::where('org_company_id', $company->id)->where('user_id', $user->id)->first() : null;

        // Sin teléfono: una familia puede compartirlo y la compra quedaría en la ficha de otra persona.
        $customer ??= OrgCustomer::findOrFail($this->findOrCreateCustomer(
            $company->id,
            $user?->name ?? $details['name'] ?? 'Cliente',
            $user?->email ?? $details['email'] ?? null,
            null,
        ));

        // La ficha con ese correo ya es de otra cuenta: usarla le mostraría a ella esta compra.
        if ($user && $customer->user_id && $customer->user_id !== $user->id) {
            $customer = $customer->replicate(['uid', 'user_id', 'contact_id', 'phone', 'metadata']);
        }

        $customer->user_id ??= $user?->id;
        $customer->phone ??= $phone;
        $customer->save();

        return $customer;
    }

    /**
     * La venta ya está guardada: si un correo o el CRM falla, no se pierde.
     *
     * @param  Collection<int, OrgSale>  $sales
     */
    private function notify(OrgCompany $company, Collection $sales, array $details): void
    {
        $customer = $sales->first()->customer;
        $name = trim("{$customer->first_name} {$customer->last_name}");

        if ($customer->email) {
            $this->attempt(fn () => Mail::to($customer->email)->send(new PurchaseConfirmationMail($sales, $name)));
        }

        foreach ($sales as $sale) {
            if ($company->owner) {
                $this->attempt(fn () => Mail::to($company->owner->email)->send(
                    new InternalSaleNotificationMail($sale, $company->owner->name, 'Administrador')
                ));
            }
            if ($sale->service) {
                $this->attempt(fn () => $this->sales->dispatchToGHL(
                    $sale, $sale->service, $name, $customer->email, $details['phone'] ?? $customer->phone
                ));
            }
        }
    }

    private function salesOf(OrgCompany $company, string $sessionId): Builder
    {
        return OrgSale::where('org_company_id', $company->id)->where('source_id', $sessionId)->orderBy('id');
    }

    private function belongsTo(array $session, OrgCompany $company, User $user): bool
    {
        $metadata = $session['metadata'] ?? [];

        return ($metadata['type'] ?? null) === StripeCheckout::PURCHASE_TYPE
            && $metadata['company_uid'] === $company->uid
            && (int) $metadata['user_id'] === $user->id;
    }

    private function attempt(callable $task): void
    {
        try {
            $task();
        } catch (Throwable $e) {
            Log::error('Falló un aviso de una venta de la tienda (la venta sí se guardó).', ['error' => $e->getMessage()]);
        }
    }
}
