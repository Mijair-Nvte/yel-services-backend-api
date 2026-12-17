<?php

namespace App\Enums;

/**
 * Plataformas donde se puede compartir una carpeta de recursos.
 * El valor es lo que se guarda en folders.shared_platforms.
 */
enum SharePlatform: string
{
    case YelPro = 'yel_pro';
    case YelInvestor = 'yel_investor';
    case Crealo = 'crealo';
}
