<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ServiceCenterSupportLevel;

/**
 * DTO für das Erstellen und Bearbeiten eines Service-Centers inkl. Agent- & Gruppenzuweisung (F-002).
 */
final readonly class SaveServiceCenterDto
{
    /**
     * @param list<int> $agentUserIds
     * @param list<int> $customGroupIds
     * @param list<string> $ldapGroupNames
     * @param list<int> $leadUserIds
     * @param list<int> $leadCustomGroupIds
     * @param list<string> $leadLdapGroupNames
     */
    public function __construct(
        public ?int $id,
        public string $slug,
        public string $codePrefix,
        public string $name,
        public ?string $description = null,
        public ?string $contactEmail = null,
        public ?int $defaultSlaProfileId = null,
        public bool $isConfidential = false,
        public bool $isActive = true,
        public bool $isCsatEnabled = false,
        public bool $aiEnabled = true,
        public array $agentUserIds = [],
        public ?int $primaryUserId = null,
        public array $customGroupIds = [],
        public array $ldapGroupNames = [],
        public array $leadUserIds = [],
        public array $leadCustomGroupIds = [],
        public array $leadLdapGroupNames = [],
        public bool $allowRequesterCoRequesters = true,
        public ServiceCenterSupportLevel $supportLevel = ServiceCenterSupportLevel::FIRST_LEVEL,
    ) {}
}
