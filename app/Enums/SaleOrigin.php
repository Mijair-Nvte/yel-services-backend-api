<?php

namespace App\Enums;

use App\Models\OrgSale;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dónde se hizo una venta, según `source_type` y `customer_origin`.
 * Un origen nuevo (por ejemplo, una importación) se agrega aquí.
 */
enum SaleOrigin: string
{
    case Store = 'store';
    case YelPro = 'yel_pro';
    case Investor = 'investor';
    case Course = 'course';
    case PaymentLink = 'payment_link';
    case Form = 'form';
    case Other = 'other';

    /** Las compras de la tienda y las de YEL Pro llegan por Stripe con el mismo `source_type`. */
    private const STRIPE = 'stripe_ecommerce';

    public const STORE_NAME = 'Tienda Ya Estoy Listo';

    public function label(): string
    {
        return match ($this) {
            self::Store => 'Tienda',
            self::YelPro => 'YEL Pro',
            self::Investor => 'Investor',
            self::Course => 'Web de cursos',
            self::PaymentLink => 'Enlace de pago',
            self::Form => 'Formulario',
            self::Other => 'Otro',
        };
    }

    public static function of(OrgSale $sale): self
    {
        if ($sale->source_type === self::STRIPE) {
            return $sale->customer_origin === self::STORE_NAME ? self::Store : self::YelPro;
        }

        foreach (self::cases() as $origin) {
            if (in_array($sale->source_type, $origin->sourceTypes(), true)) {
                return $origin;
            }
        }

        return self::Other;
    }

    public function filter(Builder $sales): Builder
    {
        return match ($this) {
            self::Store => $sales->where('source_type', self::STRIPE)->where('customer_origin', self::STORE_NAME),
            self::YelPro => $sales->where('source_type', self::STRIPE)
                ->where(fn (Builder $query) => $query->whereNull('customer_origin')->orWhere('customer_origin', '!=', self::STORE_NAME)),
            self::Other => $sales->where(fn (Builder $query) => $query->whereNull('source_type')->orWhereNotIn('source_type', [
                self::STRIPE,
                ...array_merge(...array_map(fn (self $origin) => $origin->sourceTypes(), self::cases())),
            ])),
            default => $sales->whereIn('source_type', $this->sourceTypes()),
        };
    }

    /** @return list<string> */
    private function sourceTypes(): array
    {
        return match ($this) {
            self::Investor => ['stripe_investor_portal', 'yel_investor_portal'],
            self::Course => ['stripe_course_checkout'],
            self::PaymentLink => ['payment_link'],
            self::Form => ['service_form', 'html_service_form'],
            default => [],
        };
    }
}
