<?php
declare(strict_types=1);

namespace App\DTOs\Navigation;

/**
 * Request-/Benutzerkontext für den Aufbau der Navigation (F-054).
 */
final readonly class NavigationContextDto
{
    public function __construct(
        public string $currentPath,
        public string $currentTab,
        public string $roleSlug,
        public int $userId,
        public bool $isReadOnlyRevisor = false,
        public int $pendingDualControlCount = 0,
        public int $openContractViolationsCount = 0,
        public int $dueFollowUpsCount = 0,
    ) {}
}
