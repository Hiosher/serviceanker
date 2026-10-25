<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateTargetSystemSnapshotDto
{
    /**
     * @param list<array{
     *     raw_user_identifier: string,
     *     raw_entitlement_identifier: string,
     *     raw_account_name: ?string,
     *     raw_account_status: ?string,
     *     raw_valid_until: ?string,
     *     matched_user_id: ?int,
     *     matched_entitlement_id: ?int
     * }> $records
     */
    public function __construct(
        public int $ciId,
        public ?int $importTemplateId,
        public string $name,
        public string $snapshotDate, // Y-m-d
        public string $filename,
        public ?string $notes = null,
        public array $records = [],
    ) {}
}
