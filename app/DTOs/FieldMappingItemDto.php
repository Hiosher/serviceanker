<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class FieldMappingItemDto
{
    public function __construct(
        public string $sourceColumn,
        public string $targetField,
        public ?string $defaultValue = null,
        public bool $isRequired = false,
        public bool $isIdentifier = false
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            sourceColumn: trim((string) ($data['source_column'] ?? $data['sourceColumn'] ?? '')),
            targetField: trim((string) ($data['target_field'] ?? $data['targetField'] ?? '')),
            defaultValue: isset($data['default_value']) && trim((string) $data['default_value']) !== ''
                ? trim((string) $data['default_value'])
                : (isset($data['defaultValue']) && trim((string) $data['defaultValue']) !== '' ? trim((string) $data['defaultValue']) : null),
            isRequired: (bool) ($data['is_required'] ?? $data['isRequired'] ?? false),
            isIdentifier: (bool) ($data['is_identifier'] ?? $data['isIdentifier'] ?? false)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source_column' => $this->sourceColumn,
            'target_field'  => $this->targetField,
            'default_value' => $this->defaultValue,
            'is_required'   => $this->isRequired,
            'is_identifier' => $this->isIdentifier,
        ];
    }
}
