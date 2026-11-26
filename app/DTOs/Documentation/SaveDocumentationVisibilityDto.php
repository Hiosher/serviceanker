<?php
declare(strict_types=1);

namespace App\DTOs\Documentation;

readonly class SaveDocumentationVisibilityDto
{
    /**
     * @param array<string, bool> $visibilityMap Zuordnung Dokumentpfad => sichtbar (true/false)
     */
    public function __construct(
        public array $visibilityMap,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
