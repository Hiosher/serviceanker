<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes Ergebnis eines Inbound-Thread-Matchings für Change & Beschaffung (F-118).
 */
final readonly class InboundThreadActionResultDto
{
    public const ACTION_COMMENTED   = 'commented';
    public const ACTION_QUARANTINED = 'quarantined';

    public function __construct(
        public string $action,
        public int $entityId,
        public string $entityType,
        public ?int $serviceCenterId = null,
        public ?int $emailId = null,
        public int $attachmentsImported = 0,
        public string $matchedVia = 'subject_tag',
        public bool $isInternal = false,
        public ?string $quarantineReason = null,
    ) {}
}
