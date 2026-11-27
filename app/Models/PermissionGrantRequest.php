<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use DateTimeImmutable;

final readonly class PermissionGrantRequest
{
    public function __construct(
        public int $id,
        public ?string $permissionSlug,
        public ?int $roleId,
        public int $requestedByUserId,
        public PermissionGrantStatus $status,
        public ?string $reason,
        public ?int $reviewedByUserId,
        public ?DateTimeImmutable $reviewedAt,
        public ?string $reviewComment,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public PermissionGrantType $grantType = PermissionGrantType::PERMISSION,
        public ?int $targetUserId = null,
        public ?string $targetUserName = null,
        public ?string $roleName = null,
        public ?string $roleSlug = null,
        public ?string $requesterName = null,
        public ?string $reviewerName = null,
        public ?string $permissionDescription = null,
    ) {}
}
