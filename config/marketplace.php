<?php

/*
| Ajustes de la tienda (yel-market).
| Después de cambiarlos en producción hay que ejecutar: php artisan config:cache
*/

return [

    'insurance' => [
        // Monto fijo en dólares por cada referido con la cobertura emitida y activa.
        'commission' => 60,

        // Valor que se guarda => texto que ve el cliente.
        // Los valores son los mismos de YEL Pro e Investor para que los reportes los agrupen.
        'types' => [
            'general' => 'Seguro general',
            'Seguro de Casa' => 'Seguro de casa',
            'Seguro de Inversión' => 'Seguro de inversión',
            'Seguro de Auto' => 'Seguro de auto',
            'Seguro Personalizado' => 'Seguro personalizado',
        ],
    ],

];
