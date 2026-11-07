<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ProcurementAiPrefillResultDto
{
    /**
     * @param array<string, mixed> $suggestedFields Key-Value-Map der erkannten Feldwerte (Stammdaten + dynamische Felder)
     * @param array<string, string> $fieldSources Quellenbeleg / Zitat je Feld-Key (z. B. "TOMs.pdf: AES-256 Verschlüsselung")
     * @param list<int> $usedAttachmentIds
     */
    public function __construct(
        public bool $success,
        public array $suggestedFields,
        public array $fieldSources,
        public ?string $suggestedConditions,
        public ?string $analysisSummary,
        public string $modelUsed,
        public array $usedAttachmentIds = [],
        public ?string $error = null,
    ) {}
}

