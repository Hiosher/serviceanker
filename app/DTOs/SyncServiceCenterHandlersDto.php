<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes DTO zur atomaren Synchronisation von Teamleads, Bearbeitern und Gruppen eines Service-Centers (F-095).
 */
final readonly class SyncServiceCenterHandlersDto
{
    /**
     * @param list<int> $leadUserIds
     * @param list<int> $agentUserIds
     * @param list<int> $customGroupIds
     * @param list<int> $leadCustomGroupIds
     * @param list<string> $ldapGroupNames
     * @param list<string> $leadLdapGroupNames
     */
    public function __construct(
        public int $centerId,
        public array $leadUserIds,
        public array $agentUserIds,
        public array $customGroupIds,
        public array $ldapGroupNames,
        public int $actorUserId,
        public array $leadCustomGroupIds = [],
        public array $leadLdapGroupNames = [],
        public ?int $primaryUserId = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
