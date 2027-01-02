<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\LocaleFormatter;
use App\Enums\SystemUpdateStatus;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Typisierter Versions- und Update-Status einer einzelnen Systemkomponente (F-137).
 */
final readonly class SystemUpdateComponentDto
{
    public function __construct(
        public string $key,
        public string $label,
        public string $category,
        public SystemUpdateStatus $status,
        public ?string $runningVersion = null,
        public ?string $pinnedImage = null,
        public ?string $pinnedVersion = null,
        public ?string $pinnedDigest = null,
        public ?string $latestVersion = null,
        public ?string $latestTag = null,
        public ?string $latestDigest = null,
        public ?string $publishedAt = null,
        public ?string $releaseUrl = null,
        public ?string $sourceLabel = null,
        public ?string $note = null,
        public ?string $updateCommand = null,
        public bool $runtimeDrift = false,
        public bool $digestDrift = false,
        public bool $isOptionalDevTool = false,
    ) {}

    public function shortPinnedDigest(): ?string
    {
        return self::shortenDigest($this->pinnedDigest);
    }

    public function shortLatestDigest(): ?string
    {
        return self::shortenDigest($this->latestDigest);
    }

    private static function shortenDigest(?string $digest): ?string
    {
        if ($digest === null || $digest === '') {
            return null;
        }
        if (str_starts_with($digest, 'sha256:') && strlen($digest) > 19) {
            return substr($digest, 0, 19) . '…';
        }
        return $digest;
    }

    private static function formatPublishedDate(?string $isoDate): ?string
    {
        if ($isoDate === null || $isoDate === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($isoDate, new DateTimeZone('UTC'));
            return LocaleFormatter::formatDate($dt);
        } catch (Throwable) {
            return $isoDate;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key'                 => $this->key,
            'label'               => $this->label,
            'category'            => $this->category,
            'status'              => $this->status->value,
            'status_label'        => $this->status->label(),
            'badge_class'         => $this->status->badgeClass(),
            'is_actionable'       => $this->status->isActionable(),
            'running_version'     => $this->runningVersion,
            'pinned_image'        => $this->pinnedImage,
            'pinned_version'      => $this->pinnedVersion,
            'pinned_digest'       => $this->pinnedDigest,
            'short_pinned_digest' => $this->shortPinnedDigest(),
            'latest_version'      => $this->latestVersion,
            'latest_tag'          => $this->latestTag,
            'latest_digest'       => $this->latestDigest,
            'short_latest_digest' => $this->shortLatestDigest(),
            'published_at'         => $this->publishedAt,
            'published_at_display' => self::formatPublishedDate($this->publishedAt),
            'release_url'          => $this->releaseUrl,
            'source_label'        => $this->sourceLabel,
            'note'                => $this->note,
            'update_command'      => $this->updateCommand,
            'runtime_drift'       => $this->runtimeDrift,
            'digest_drift'        => $this->digestDrift,
            'is_optional_dev'     => $this->isOptionalDevTool,
        ];
    }
}
