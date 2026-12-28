<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\AppProcurementEmail;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use DateTimeImmutable;

/**
 * Domain-Event: Eine eingehende E-Mail-Antwort wurde einer Beschaffungsakte (APP#) zugeordnet (F-072).
 */
final readonly class ProcurementEmailReceivedEvent
{
    /**
     * @param list<string> $importedAttachmentNames
     */
    public function __construct(
        public AppProcurementRequest $procurement,
        public AppProcurementEmail $email,
        public ?AppProcurementGateInstance $gate,
        public ?int $parentSentByUserId,
        public array $importedAttachmentNames,
        public DateTimeImmutable $occurredAt,
        public bool $isInternal = false,
    ) {}
}
