<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserConsent;
use Illuminate\Http\Request;

/**
 * Guarda los consentimientos del registro con la copia del texto que vio la persona.
 */
class ConsentRecorder
{
    /** Versiones de texto válidas, para la regla `in:` de la validación */
    public static function versions(): array
    {
        return array_keys(config('consents.versions', []));
    }

    /**
     * Registra términos (obligatorio), SMS (sí o no) y el aviso de correo.
     * Se guarda también el "no" del SMS: es la prueba de que se ofreció y no se aceptó.
     */
    public function recordRegistration(User $user, Request $request, ?int $companyId): void
    {
        $version = $request->string('consent_version')->toString();
        $texts = config("consents.versions.{$version}");
        $smsGranted = $request->boolean('sms_consent');

        $base = [
            'org_company_id' => $companyId,
            'version' => $version,
            'source' => $request->input('source'),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'recorded_at' => now(),
        ];

        $user->consents()->createMany([
            [
                ...$base,
                'type' => UserConsent::TYPE_TERMS,
                'granted' => true,
                'method' => UserConsent::METHOD_CHECKBOX,
                'text' => $texts[UserConsent::TYPE_TERMS]['text'],
                'document_urls' => $texts[UserConsent::TYPE_TERMS]['document_urls'] ?? null,
            ],
            [
                ...$base,
                'type' => UserConsent::TYPE_MARKETING_SMS,
                'granted' => $smsGranted,
                'method' => UserConsent::METHOD_CHECKBOX,
                'phone' => $smsGranted ? $request->input('phone') : null,
                'text' => $texts[UserConsent::TYPE_MARKETING_SMS]['text'],
            ],
            [
                ...$base,
                'type' => UserConsent::TYPE_MARKETING_EMAIL,
                'granted' => true,
                'method' => UserConsent::METHOD_NOTICE,
                'text' => $texts[UserConsent::TYPE_MARKETING_EMAIL]['text'],
            ],
        ]);
    }
}
