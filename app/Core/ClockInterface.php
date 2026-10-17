<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * PSR-20 kompatibles Clock-Interface zur Entkopplung der Systemzeit (Architekturregel 6).
 */
interface ClockInterface
{
    public function now(): DateTimeImmutable;
}
