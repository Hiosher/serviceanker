<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Aggregierte Live-Vorschau für die Auto-Close-Steuerung auf /admin/transitions (F-112).
 * Enthält bewusst ausschließlich Kennzahlen ohne Ticketnummern oder vertrauliche Inhalte.
 */
final readonly class TicketAutoClosePreviewDto
{
    public function __construct(
        public int $totalResolvedCount,
        public int $dueForWarningCount,
        public int $dueForCloseCount,
        public int $blockedCount,
        public int $exemptCount,
    ) {}
}
