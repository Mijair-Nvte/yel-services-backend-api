<?php

/*
| Textos legales de los consentimientos, por versión.
|
| La app y la web envían `consent_version` y aquí se guarda la copia exacta del
| texto que vio la persona. Si cambia una palabra, crea una versión nueva y deja
| la anterior: los registros viejos deben seguir apuntando a su texto.
*/

return [

    'current' => 'registration-2026-12',

    'versions' => [

        'registration-2026-12' => [
            'terms_privacy' => [
                'text' => 'Soy mayor de 18 años y acepto los Términos y Condiciones y la Política de Privacidad.',
                'document_urls' => [
                    'terms' => 'https://www.yaestoylisto.com/terms-and-conditions/',
                    'privacy' => 'https://www.yaestoylisto.com/privacy-policy/',
                ],
            ],
            'marketing_sms' => [
                'text' => 'Acepto recibir promociones de YEL Group LLC (Ya Estoy Listo) en mi número por SMS, WhatsApp y llamadas, incluso automatizadas o pregrabadas. No es requisito para registrarme ni comprar. La frecuencia varía y pueden aplicar tarifas de mensajes y datos. Responde STOP para cancelar o HELP para ayuda.',
            ],
            'marketing_email' => [
                'text' => 'Al enviar tus datos, también podrás recibir correos sobre nuestras clases, eventos y servicios. Puedes darte de baja cuando quieras.',
            ],
        ],

    ],

];
