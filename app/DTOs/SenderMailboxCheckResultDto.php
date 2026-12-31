<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\SenderMailboxCheckStatus;

/**
 * Typisiertes Diagnose-Ergebnis für die Prüfung, ob zu einer Absender-Adresse
 * ein aktives E-Mail-Postfach zum Abruf eingehender Nachrichten existiert.
 */
final readonly class SenderMailboxCheckResultDto
{
    public function __construct(
        public string $email,
        public SenderMailboxCheckStatus $status,
        public ?int $accountId = null,
        public ?string $accountName = null,
        public ?string $accountEmail = null,
        public ?string $providerType = null,
        public ?string $providerLabel = null,
        public bool $isIngestEnabled = false,
        public bool $isOutboundEnabled = false,
        public bool $matchedViaGraphUpn = false,
        public ?string $lastPollStatus = null,
    ) {}

    public function isInboundActive(): bool
    {
        return $this->status === SenderMailboxCheckStatus::ACTIVE;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'email'                 => $this->email,
            'status'                => $this->status->value,
            'account_id'            => $this->accountId,
            'account_name'          => $this->accountName,
            'account_email'         => $this->accountEmail,
            'provider_type'         => $this->providerType,
            'provider_label'        => $this->providerLabel,
            'is_ingest_enabled'     => $this->isIngestEnabled,
            'is_outbound_enabled'   => $this->isOutboundEnabled,
            'matched_via_graph_upn' => $this->matchedViaGraphUpn,
            'last_poll_status'      => $this->lastPollStatus,
        ];
    }
}
