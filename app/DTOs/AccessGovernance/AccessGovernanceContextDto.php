<?php
declare(strict_types=1);

namespace App\DTOs\AccessGovernance;

/**
 * Laufzeitkontext des anfragenden Benutzers für die Zugriffs- & Organisations-Analyse (F-132).
 *
 * @param list<string> $actorPermissions
 */
final readonly class AccessGovernanceContextDto
{
    /**
     * @param list<string> $actorPermissions
     */
    public function __construct(
        public int $actorUserId,
        public string $actorRoleSlug,
        public array $actorPermissions,
        public bool $actorIsRevisor = false,
        public bool $irmModuleEnabled = true,
        public bool $procurementModuleEnabled = true,
        public bool $changeModuleEnabled = true,
        public bool $cmdbModuleEnabled = true,
        public bool $ticketingModuleEnabled = true,
        public bool $scimModuleEnabled = false,
    ) {}

    public function isSystemAdmin(): bool
    {
        return !$this->actorIsRevisor && strtolower(trim($this->actorRoleSlug)) === 'admin';
    }

    public function hasPermission(string $slug): bool
    {
        if ($this->isSystemAdmin()) {
            return true;
        }
        return in_array($slug, $this->actorPermissions, true);
    }
}
