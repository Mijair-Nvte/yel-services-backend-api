<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deja los niveles externos como la guía de comisiones: el primero empieza en $0
 * y los nombres son los mismos que ya usan los internos. No cambia los porcentajes.
 */
return new class extends Migration
{
    private const NAMES = [
        'Nivel 1' => 'Nivel 1 — Arranque',
        'Nivel 2' => 'Nivel 2 — Crecimiento',
        'Nivel 3' => 'Nivel 3 — Élite',
    ];

    public function up(): void
    {
        $externalTypes = DB::table('org_seller_types')->where('slug', 'external')->pluck('id');
        $tiers = fn () => DB::table('org_partner_tiers')->whereIn('org_seller_type_id', $externalTypes);

        $tiers()->where('name', 'Nivel 1')->update(['min_sales_volume' => 0]);

        foreach (self::NAMES as $old => $new) {
            $tiers()->where('name', $old)->update(['name' => $new]);
        }
    }

    public function down(): void
    {
        // Solo se corrigieron datos: no hay estructura que deshacer.
    }
};
