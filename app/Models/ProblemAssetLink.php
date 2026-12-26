<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiStatus;
use App\Enums\CiType;
use DateTimeImmutable;

final readonly class ProblemAssetLink
{
    public function __construct(
        public int $id,
        public int $problemId,
        public int $ciItemId,
        public DateTimeImmutable $createdAt,
        public ?string $ciName = null,
        public CiType|CustomCiType|null $ciType = null,
        public ?CiStatus $ciStatus = null,
        public ?string $assetTag = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $type = isset($data['ci_type']) && is_string($data['ci_type'])
            ? CustomCiType::resolveOptional(
                $data['ci_type'],
                isset($data['ci_type_label']) ? (string) $data['ci_type_label'] : null,
                isset($data['ci_type_icon']) ? (string) $data['ci_type_icon'] : null,
            )
            : null;

        $status = isset($data['ci_status']) && is_string($data['ci_status'])
            ? CiStatus::tryFrom($data['ci_status'])
            : null;

        return new self(
            id: (int) $data['id'],
            problemId: (int) $data['problem_id'],
            ciItemId: (int) $data['ci_item_id'],
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            ciName: isset($data['ci_name']) ? (string) $data['ci_name'] : null,
            ciType: $type,
            ciStatus: $status,
            assetTag: isset($data['asset_tag']) ? (string) $data['asset_tag'] : null,
        );
    }
}
