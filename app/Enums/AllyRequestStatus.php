<?php

namespace App\Enums;

/** Seguimiento interno de una solicitud. El servicio lo presta el aliado. */
enum AllyRequestStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
