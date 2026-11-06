<?php
declare(strict_types=1);

namespace App\Models;

final readonly class CiTopologyEdge
{
    public function __construct(
        public int $sourceId,
        public int $targetId,
        public string $relationshipType,
        public string $direction = 'downstream',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source_id'         => $this->sourceId,
            'target_id'         => $this->targetId,
            'relationship_type' => $this->relationshipType,
            'direction'         => $this->direction,
        ];
    }
}

