<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

/**
 * DTO zum Entfernen eines Mitmelders (durch Hauptmelder, Staff oder Selbst-Austritt, F-114).
 */
final readonly class RemoveTicketCoRequesterDto
{
    public function __construct(
        public int $ticketId,
        public int $targetUserId,
        public int $actorUserId,
        public UserRole $actorRole,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = '',
    ) {}
}
