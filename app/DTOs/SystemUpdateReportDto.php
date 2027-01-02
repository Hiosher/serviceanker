<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\LocaleFormatter;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Aggregierter Gesamtbericht der Versions-, Docker-Drift- und Online-Update-Prüfung (F-137).
 */
final readonly class SystemUpdateReportDto
{
    /**
     * @param list<SystemUpdateComponentDto> $components
     * @param list<array{label: string, command: string, note: string}> $recommendedCommands
     */
    public function __construct(
        public bool $isDocker,
        public bool $isProductionCompose,
        public string $runtimeMode,
        public string $overallStatus,
        public string $overallLabel,
        public bool $hasOnlineCheck,
        public bool $fromCache,
        public ?string $onlineCheckedAt,
        public int $updatesAvailableCount,
        public int $rebuildRequiredCount,
        public int $optionalUpdatesCount,
        public int $unreachableCount,
        public bool $onlineCheckAllowed,
        public bool $corporateProxyConfigured,
        public array $components,
        public array $recommendedCommands = [],
    ) {}

    private static function formatCheckedAt(?string $isoTimestamp): ?string
    {
        if ($isoTimestamp === null || $isoTimestamp === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($isoTimestamp, new DateTimeZone('UTC'));
            return LocaleFormatter::formatDateTime($dt, true);
        } catch (Throwable) {
            return $isoTimestamp;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'is_docker'                  => $this->isDocker,
            'is_production_compose'      => $this->isProductionCompose,
            'runtime_mode'               => $this->runtimeMode,
            'overall_status'             => $this->overallStatus,
            'overall_label'              => $this->overallLabel,
            'has_online_check'           => $this->hasOnlineCheck,
            'from_cache'                 => $this->fromCache,
            'online_checked_at'          => $this->onlineCheckedAt,
            'online_checked_at_display'  => self::formatCheckedAt($this->onlineCheckedAt),
            'updates_available_count'    => $this->updatesAvailableCount,
            'rebuild_required_count'     => $this->rebuildRequiredCount,
            'optional_updates_count'     => $this->optionalUpdatesCount,
            'unreachable_count'          => $this->unreachableCount,
            'online_check_allowed'       => $this->onlineCheckAllowed,
            'corporate_proxy_configured' => $this->corporateProxyConfigured,
            'components'                 => array_map(
                static fn(SystemUpdateComponentDto $component): array => $component->toArray(),
                $this->components
            ),
            'recommended_commands'       => $this->recommendedCommands,
        ];
    }
}
