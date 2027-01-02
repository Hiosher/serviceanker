<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SaveRoleDataAccessPoliciesDto
{
    /**
     * @param list<DataAccessPolicyEntryDto> $entries
     */
    public function __construct(
        public int $roleId,
        public array $entries,
        public int $actorUserId,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'Web',
    ) {}
}
