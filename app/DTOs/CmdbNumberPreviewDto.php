<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use App\Models\CustomCiType;

final readonly class CmdbNumberPreviewDto
{
    public function __construct(
        public CiType|CustomCiType $ciType,
        public bool $ciNumberHasPattern,
        public ?string $ciNumberPattern,
        public ?string $ciNumberNext,
        public bool $ciNumberAllowManual,
        public CmdbNumberResetPeriod $ciNumberResetPeriod,
        public int $ciNumberCurrentCounter,
        public bool $assetTagHasPattern,
        public ?string $assetTagPattern,
        public ?string $assetTagNext,
        public bool $assetTagAllowManual,
        public bool $assetTagAutoChannels,
        public CmdbNumberResetPeriod $assetTagResetPeriod,
        public CmdbNumberCounterScope $assetTagCounterScope,
        public int $assetTagCurrentCounter,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ci_type'                   => $this->ciType->value,
            'ci_number_has_pattern'     => $this->ciNumberHasPattern,
            'ci_number_pattern'         => $this->ciNumberPattern,
            'ci_number_next'            => $this->ciNumberNext,
            'ci_number_allow_manual'    => $this->ciNumberAllowManual,
            'ci_number_reset_period'    => $this->ciNumberResetPeriod->value,
            'ci_number_current_counter' => $this->ciNumberCurrentCounter,
            'asset_tag_has_pattern'     => $this->assetTagHasPattern,
            'asset_tag_pattern'         => $this->assetTagPattern,
            'asset_tag_next'            => $this->assetTagNext,
            'asset_tag_allow_manual'    => $this->assetTagAllowManual,
            'asset_tag_auto_channels'   => $this->assetTagAutoChannels,
            'asset_tag_reset_period'    => $this->assetTagResetPeriod->value,
            'asset_tag_counter_scope'   => $this->assetTagCounterScope->value,
            'asset_tag_current_counter' => $this->assetTagCurrentCounter,
        ];
    }
}
