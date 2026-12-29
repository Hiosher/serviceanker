<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * DTO für das Verschieben/Übertragen eines Tickets an ein anderes Service-Center (F-002).
 */
final readonly class TransferTicketServiceCenterDto
{
    public function __construct(
        public int $ticketId,
        public int $targetServiceCenterId,
        public ?int $targetAgentId,
        public string $transferReason,
        public int $actorUserId,
        public int $expectedVersion,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public bool $removeCoRequesters = false,
        public bool $keepCoRequestersAcknowledged = false,
        public bool $removeFollowUp = false,
    ) {}
}
