<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;

final readonly class ReclassifyTicketDto
{
    public function __construct(
        public int $ticketId,
        public TicketType $targetType,
        public string $reason,
        public int $actorUserId,
        public UserRole $actorRole,
        public int $expectedVersion,
        public ?string $category = null,
        public ?int $catalogItemId = null,
        public ?Impact $impact = null,
        public ?Urgency $urgency = null,
        public bool $notifyRequester = true,
        public bool $addPublicComment = true,
        public bool $aiAssisted = false,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
