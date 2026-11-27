<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class AnalyzeProcurementDocumentsRequestDto
{
    /**
     * @param list<array<string, mixed>> $targetFormSchema
     * @param list<int> $attachmentIds
     */
    public function __construct(
        public ?int $procurementId,
        public ?int $blueprintId,
        public ?int $gateInstanceId,
        public string $targetContext,
        public array $targetFormSchema,
        public array $attachmentIds = [],
        public ?string $inlineDocumentText = null,
        public ?string $inlineDocumentName = null,
        public ?int $serviceCenterId = null,
    ) {}
}

