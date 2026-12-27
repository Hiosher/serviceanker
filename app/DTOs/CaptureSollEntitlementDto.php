<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmSollCaptureProvisionMode;

final readonly class CaptureSollEntitlementDto
{
    /**
     * @param list<string> $actorPermissions
     */
    public function __construct(
        public int $campaignId,
        public int $reviewerId,
        public string $recipientType, // 'position' | 'user'
        public int $entitlementId,
        public ?int $targetPositionId = null,
        public ?int $targetUserId = null,
        public IrmSollCaptureProvisionMode $provisionMode = IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
        public ?string $validUntil = null,
        public string $justification = '',
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI/Web',
        public array $actorPermissions = [],
        public string $actorRoleSlug = '',
    ) {}
}
