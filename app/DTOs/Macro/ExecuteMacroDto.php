<?php
declare(strict_types=1);

namespace App\DTOs\Macro;

use App\Enums\UserRole;

/**
 * Typisiertes DTO zum atomaren Ausführen eines 1-Klick-Aktions-Makros auf einem Ticket (F-032).
 */
final readonly class ExecuteMacroDto
{
    /**
     * @param list<string>|null $actorPermissions
     */
    public function __construct(
        public int $ticketId,
        public int $macroId,
        public int $actorUserId,
        public UserRole $actorRole = UserRole::AGENT,
        public ?int $expectedVersion = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?array $actorPermissions = null,
    ) {}
}

