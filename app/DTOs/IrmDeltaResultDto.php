<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class IrmDeltaResultDto
{
    /**
     * @param list<int> $addedEntitlementIds
     * @param list<int> $revokedEntitlementIds
     * @param list<int> $queuedJobIds
     */
    public function __construct(
        public int $userId,
        public array $addedEntitlementIds = [],
        public array $revokedEntitlementIds = [],
        public array $queuedJobIds = [],
    ) {}
}
