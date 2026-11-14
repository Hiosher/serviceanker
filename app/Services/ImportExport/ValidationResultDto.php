<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

/**
 * Unveränderliches Ergebnis-DTO einer Einzelzeilen-Validierung beim Datenimport (F-019).
 *
 * Kapselt den Validierungsstatus, aufgetretene Fehlermeldungen, die normalisierten Nutzdaten
 * sowie die geplante Zielaktion (`insert`, `update`, `skip`, `error`).
 */
final readonly class ValidationResultDto
{
    /**
     * @param list<string> $errors
     * @param array<string, mixed> $normalizedData
     */
    public function __construct(
        public bool $isValid,
        public array $errors,
        public array $normalizedData,
        public ?int $existingId = null,
        public string $action = 'insert' // 'insert', 'update', 'skip', 'error'
    ) {}

    /**
     * @param array<string, mixed> $normalizedData
     */
    public static function success(string $action, array $normalizedData, ?int $existingId = null): self
    {
        return new self(
            isValid: true,
            errors: [],
            normalizedData: $normalizedData,
            existingId: $existingId,
            action: $action
        );
    }

    /**
     * @param list<string> $errors
     * @param array<string, mixed> $rawOrPartialData
     */
    public static function error(array $errors, array $rawOrPartialData = [], ?int $existingId = null): self
    {
        return new self(
            isValid: false,
            errors: $errors,
            normalizedData: $rawOrPartialData,
            existingId: $existingId,
            action: 'error'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function skip(string $reason, array $data = [], ?int $existingId = null): self
    {
        return new self(
            isValid: true,
            errors: [],
            normalizedData: $data,
            existingId: $existingId,
            action: 'skip'
        );
    }
}
