<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class MailMonitorStatsDto
{
    public function __construct(
        public int $queuedCount,
        public int $sendingCount,
        public int $sentCount24h,
        public int $failedCount,
        public int $cancelledCount,
        public int $ingestTotal24h,
        public int $ingestSuppressed24h,
        public int $ingestCreated24h,
    ) {}

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'queued_count'          => $this->queuedCount,
            'sending_count'         => $this->sendingCount,
            'sent_count_24h'        => $this->sentCount24h,
            'failed_count'          => $this->failedCount,
            'cancelled_count'       => $this->cancelledCount,
            'ingest_total_24h'      => $this->ingestTotal24h,
            'ingest_suppressed_24h' => $this->ingestSuppressed24h,
            'ingest_created_24h'    => $this->ingestCreated24h,
        ];
    }
}
