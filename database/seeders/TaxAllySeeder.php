<?php

namespace Database\Seeders;

use App\Models\OrgAlly;
use App\Models\OrgCompany;
use App\Services\Allies\AllyService;
use Illuminate\Database\Seeder;

/**
 * Carga inicial del aliado de impuestos en la empresa de la tienda. Se puede repetir: si ya existe, no lo toca.
 * No incluye correos: se agregan desde el dashboard cuando el aliado deba empezar a recibir solicitudes.
 */
class TaxAllySeeder extends Seeder
{
    /** La empresa de la tienda: producción y local. */
    private const COMPANY_UIDS = ['wsk_01KFYBFC1P9ENY7CBWD2PBTE8A', 'wsk_01KHSFXMAHKBZK5YEHD87PT4HN'];

    private const ALLY = 'Ferguson Global Growth LLC';

    public function run(AllyService $allies): void
    {
        $company = OrgCompany::whereIn('uid', self::COMPANY_UIDS)->firstOrFail();

        if (OrgAlly::where('org_company_id', $company->id)->where('name', self::ALLY)->exists()) {
            return;
        }

        $ally = self::ALLY;
        $allies->save($company, new OrgAlly, [
            'name' => $ally,
            'topic' => 'Impuestos',
            'summary' => 'Prepara tus impuestos personales o de tu negocio, o renueva tu ITIN, con atención en español.',
            'keywords' => 'tax, taxes, impuesto, impuestos, declaración, declarar, reportar, IRS, ITIN',
            'notification_emails' => [],
            'disclosure' => "Este servicio lo presta {$ally}, una empresa externa. Al enviar, compartiremos tu nombre, teléfono, correo, estado y el servicio elegido con {$ally}, y su equipo te contactará directamente.",
            'terms' => <<<TEXT
                Texto provisional, pendiente de revisión.

                1. Quién presta el servicio. Los servicios de impuestos los presta {$ally}, un proveedor externo e independiente. Ya Estoy Listo recibe tu solicitud y se la envía; no prepara ni presenta impuestos.

                2. Qué datos compartimos. Compartimos con {$ally} tu nombre, teléfono, correo, estado y el servicio que elegiste, solo para atender tu solicitud.

                3. Qué sigue. El equipo de {$ally} te contactará directamente. El precio, los plazos y las condiciones del servicio los acuerdas con esa empresa.

                4. Documentos. No envíes documentos fiscales ni tu número de Seguro Social por este formulario ni por correo a Ya Estoy Listo. Si hacen falta, {$ally} te los pedirá por un canal seguro.

                5. Registro. Guardamos la fecha, la hora y la versión de los términos que aceptaste.
                TEXT,
            'is_active' => true,
            'recipient_ids' => [],
            'services' => [
                ['name' => 'Impuestos personales', 'description' => 'Tu declaración anual como persona o familia.', 'is_active' => true],
                ['name' => 'Impuestos de empresas', 'description' => 'La declaración anual de tu LLC, corporación o sociedad.', 'is_active' => true],
                ['name' => 'Renovación de ITIN', 'description' => 'Para seguir declarando si no tienes Seguro Social.', 'is_active' => true],
            ],
        ]);
    }
}
