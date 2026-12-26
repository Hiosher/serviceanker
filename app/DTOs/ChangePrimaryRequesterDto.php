<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

/**
 * DTO zum nachträglichen Wechseln des Hauptmelders durch berechtigte Bearbeiter (F-114).
 */
final readonly class ChangePrimaryRequesterDto
{
    public function __construct(
        public int $ticketId,
        public int $newRequesterUserId,
        public int $actorUserId,
        public UserRole $actorRole,
        public bool $keepPreviousAsCoRequester = true,
        public bool $confidentialAcknowledged = false,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = '',
    ) {}
}
