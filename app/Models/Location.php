<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\LocationType;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Repräsentiert einen Knoten in der hierarchischen Standortstruktur (Standort -> Gebäude -> Etage -> Raum, F-126).
 */
final readonly class Location
{
    public function __construct(
        public int $id,
        public ?int $parentId,
        public LocationType $type,
        public string $name,
        public ?string $code,
        public ?string $description,
        public int $sortOrder,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public string $fullPath = '',
        public int $depth = 0,
        public int $childCount = 0,
        public int $ciCount = 0,
        public int $userCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromDatabaseRow(
        array $row,
        string $fullPath = '',
        int $depth = 0,
        int $childCount = 0,
        int $ciCount = 0,
        int $userCount = 0,
    ): self {
        $utc = new DateTimeZone('UTC');
        $type = LocationType::tryFrom((string) ($row['type'] ?? '')) ?? LocationType::SITE;
        $name = (string) ($row['name'] ?? '');
        $codeRaw = isset($row['code']) ? trim((string) $row['code']) : '';
        $descRaw = isset($row['description']) ? trim((string) $row['description']) : '';

        return new self(
            id:          (int) ($row['id'] ?? 0),
            parentId:    isset($row['parent_id']) && $row['parent_id'] !== null && (int) $row['parent_id'] > 0
                ? (int) $row['parent_id']
                : null,
            type:        $type,
            name:        $name,
            code:        $codeRaw !== '' ? $codeRaw : null,
            description: $descRaw !== '' ? $descRaw : null,
            sortOrder:   (int) ($row['sort_order'] ?? 100),
            isActive:    (bool) ((int) ($row['is_active'] ?? 1)),
            createdAt:   new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $utc),
            updatedAt:   new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $utc),
            fullPath:    $fullPath !== '' ? $fullPath : $name,
            depth:       max(0, $depth),
            childCount:  max(0, $childCount),
            ciCount:     max(0, $ciCount),
            userCount:   max(0, $userCount),
        );
    }

    public function displayLabel(): string
    {
        return $this->code !== null && $this->code !== ''
            ? $this->name . ' (' . $this->code . ')'
            : $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id'        => $this->id,
            'parent_id' => $this->parentId,
            'type'      => $this->type->value,
            'name'      => $this->name,
            'code'      => $this->code,
            'full_path' => $this->fullPath !== '' ? $this->fullPath : $this->name,
            'depth'     => $this->depth,
        ];
    }
}
