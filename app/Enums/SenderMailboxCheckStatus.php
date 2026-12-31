<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Ergebnisstatus der Prüfung, ob für eine Standard-Absender-Adresse ein
 * aktives Postfach für den eingehenden E-Mail-Abruf eingerichtet ist.
 */
enum SenderMailboxCheckStatus: string
{
    case ACTIVE   = 'active';
    case INACTIVE = 'inactive';
    case MISSING  = 'missing';
    case INVALID  = 'invalid';
}
