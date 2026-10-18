<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * DTO für das Erstellen und Bearbeiten einer benutzerdefinierten Gruppe inkl. Mitgliedern.
 */
final readonly class SaveCustomGroupDto
{
    /**
     * @param list<int> $memberUserIds
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $slug,
        public ?string $description = null,
        public bool $isActive = true,
        public array $memberUserIds = [],
    ) {}
}
