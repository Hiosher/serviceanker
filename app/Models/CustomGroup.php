<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/**
 * Repräsentiert eine benutzerdefinierte Gruppe (z.B. Support-Team, Fachgruppe) im System.
 */
final readonly class CustomGroup
{
    /**
     * @param list<int> $memberUserIds
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ?string $description = null,
        public bool $isActive = true,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
        public int $memberCount = 0,
        public array $memberUserIds = [],
    ) {}
}
