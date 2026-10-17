<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiRelationType;

/**
 * Data Transfer Object zum Erstellen einer CI-Abhängigkeit im CMDB-Graphen.
 */
final readonly class CreateCiRelationshipDto
{
    public function __construct(
        public int $parentCiId,
        public int $childCiId,
        public CiRelationType $relationType,
        public int $userId,
    ) {}
}
