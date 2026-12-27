<?php
declare(strict_types=1);

namespace App\DTOs\Macro;

use App\Enums\UserRole;

/**
 * Typisiertes DTO zum Erstellen eines 1-Klick-Aktions-Makros samt Aktionskette (F-032).
 */
final readonly class CreateTicketMacroDto
{
    /**
     * @param list<MacroActionDefinitionDto> $actions
     */
    public function __construct(
        public ?int $serviceCenterId,
        public string $name,
        public ?string $description,
        public array $actions,
        public int $actorUserId,
        public UserRole $actorRole = UserRole::REQUESTER,
        public bool $isActive = true,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}

