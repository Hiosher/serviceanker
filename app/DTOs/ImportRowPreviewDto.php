<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ImportRowPreviewDto
{
    /**
     * @param array<string, mixed> $mappedData
     * @param list<string> $errors
     */
    public function __construct(
        public int $rowNumber,
        public string $action, // 'insert', 'update', 'skip', 'error'
        public ?string $identifierValue,
        public array $mappedData,
        public array $errors
    ) {}

    public function isValid(): bool
    {
        return empty($this->errors);
    }
}
