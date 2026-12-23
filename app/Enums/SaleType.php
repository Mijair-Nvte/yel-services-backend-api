<?php

namespace App\Enums;

use App\Models\OrgSale;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qué se vendió. Dónde se vendió lo dice `SaleOrigin`.
 * Si los cursos se empiezan a vender en otro lugar (por ejemplo, la app móvil), su `source_type` se agrega aquí.
 */
enum SaleType: string
{
    case Service = 'service';
    case Course = 'course';

    private const COURSE_SOURCES = ['stripe_course_checkout'];

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Servicio',
            self::Course => 'Curso',
        };
    }

    public static function of(OrgSale $sale): self
    {
        return in_array($sale->source_type, self::COURSE_SOURCES, true) ? self::Course : self::Service;
    }

    public function filter(Builder $sales): Builder
    {
        return match ($this) {
            self::Course => $sales->whereIn('source_type', self::COURSE_SOURCES),
            self::Service => $sales->where(fn (Builder $query) => $query
                ->whereNull('source_type')
                ->orWhereNotIn('source_type', self::COURSE_SOURCES)),
        };
    }
}
