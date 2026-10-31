<?php
declare(strict_types=1);

namespace App\DTOs\Macro;

use App\Enums\MacroActionType;

/**
 * Typisiertes DTO für die Definition eines Einzelschritts beim Anlegen/Aktualisieren eines Makros (F-032).
 */
final readonly class MacroActionDefinitionDto
{
    /**
     * @param array<string, mixed> $actionValue
     */
    public function __construct(
        public MacroActionType $actionType,
        public array $actionValue,
        public int $sortOrder = 0,
    ) {}
}

