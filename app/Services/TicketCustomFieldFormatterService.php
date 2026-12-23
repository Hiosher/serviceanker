<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\LocaleContext;
use App\Core\Translator;
use App\DTOs\FormattedCustomFieldDto;
use App\DTOs\TicketCustomFieldsViewDto;
use App\Enums\CustomFieldType;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmProvisioningQueueItem;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketAssetLink;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use Throwable;

/**
 * Löst rohe `tickets.custom_fields`-Werte (IDs, Enum-Codes, Datumsangaben und IRM-Metadaten)
 * für die Ticket-Detailansicht in menschenlesbare, lokalisierte Anzeigezeilen auf (F-015, F-037, F-074, F-100).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Bewahrt die maschinenlesbaren IDs (`ci_id`, `entitlement_id`, `target_position_id`, `irm_queue_item_id`, …)
 *   unverändert in der Persistenzschicht und übersetzt sie erst beim Lesen für die Darstellung.
 * - Behebt sowohl historische IRM-Tickets ohne gespeicherte Namens-Snapshots als auch neu angelegte Tickets
 *   konsistent (inkl. Deduplizierung technischer ID-/Namenspaare, Ausblenden leerer optionaler Felder und
 *   stabiler fachlicher Feldreihenfolge unabhängig von der MySQL-JSON-Schlüsselsortierung).
 * - Arbeitet strikt fehlertolerant (Graceful Degradation): schlägt eine Repository-Auflösung fehl oder wurde
 *   eine referenzierte Entität entfernt, greift der gespeicherte Snapshot bzw. ein lokalisierter `#ID`-Fallback.
 */
final readonly class TicketCustomFieldFormatterService
{
    public function __construct(
        private ?CmdbRepository $cmdbRepository = null,
        private ?IrmRepository $irmRepository = null,
        private ?UserRepository $userRepository = null,
    ) {}

    /**
     * Bereitet alle Zusatzfelder eines Service-Request-Tickets für die Anzeige auf.
     *
     * @param list<TicketAssetLink> $linkedAssets Bereits geladene CMDB-Verknüpfungen des Tickets als Primär-Cache
     */
    public function formatForTicket(
        Ticket $ticket,
        ?ServiceCatalogItem $catalogItem = null,
        array $linkedAssets = [],
        ?string $locale = null,
    ): TicketCustomFieldsViewDto {
        $raw = $ticket->customFields;
        if ($raw === null || $raw === []) {
            return new TicketCustomFieldsViewDto(
                contextLabel: $ticket->catalogItemName,
                fields:       [],
            );
        }

        $linkedAssetsById = [];
        foreach ($linkedAssets as $link) {
            if ($link instanceof TicketAssetLink && $link->ciId > 0) {
                $linkedAssetsById[$link->ciId] = $link;
            }
        }

        $schemaLabels = [];
        $schemaTypes  = [];
        $schemaOrder  = [];
        if ($catalogItem !== null) {
            foreach ($catalogItem->formSchema as $fDef) {
                $fName = (string) ($fDef['name'] ?? $fDef['key'] ?? '');
                if ($fName === '') {
                    continue;
                }
                $schemaOrder[] = $fName;
                if (isset($fDef['label']) && is_scalar($fDef['label']) && trim((string) $fDef['label']) !== '') {
                    $schemaLabels[$fName] = trim((string) $fDef['label']);
                }
                if (isset($fDef['type']) && is_scalar($fDef['type'])) {
                    $schemaTypes[$fName] = (string) $fDef['type'];
                }
            }
        }

        $ciDisplayCache = [];

        if ($this->isIrmProvisioningTicket($raw)) {
            return $this->formatIrmProvisioningFields(
                ticket:           $ticket,
                raw:              $raw,
                schemaLabels:     $schemaLabels,
                schemaTypes:      $schemaTypes,
                linkedAssetsById: $linkedAssetsById,
                ciDisplayCache:   $ciDisplayCache,
                locale:           $locale,
            );
        }

        if ($this->isIrmCertificationTicket($raw)) {
            return $this->formatIrmCertificationFields(
                ticket:           $ticket,
                raw:              $raw,
                schemaLabels:     $schemaLabels,
                schemaTypes:      $schemaTypes,
                linkedAssetsById: $linkedAssetsById,
                ciDisplayCache:   $ciDisplayCache,
                locale:           $locale,
            );
        }

        if ($this->isIrmAccessRequestTicket($ticket, $catalogItem, $raw)) {
            return $this->formatIrmAccessRequestFields(
                ticket:           $ticket,
                raw:              $raw,
                schemaLabels:     $schemaLabels,
                schemaTypes:      $schemaTypes,
                linkedAssetsById: $linkedAssetsById,
                ciDisplayCache:   $ciDisplayCache,
                locale:           $locale,
            );
        }

        return $this->formatGenericServiceRequestFields(
            ticket:           $ticket,
            raw:              $raw,
            schemaOrder:      $schemaOrder,
            schemaLabels:     $schemaLabels,
            schemaTypes:      $schemaTypes,
            linkedAssetsById: $linkedAssetsById,
            ciDisplayCache:   $ciDisplayCache,
            locale:           $locale,
        );
    }

    // =========================================================================
    // 1. IRM-BERECHTIGUNGSANTRAG (STELLE & EINZELPERSON)
    // =========================================================================

    /**
     * @param array<string, mixed> $raw
     * @param array<string, string> $schemaLabels
     * @param array<string, string> $schemaTypes
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function formatIrmAccessRequestFields(
        Ticket $ticket,
        array $raw,
        array $schemaLabels,
        array $schemaTypes,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): TicketCustomFieldsViewDto {
        $fields   = [];
        $consumed = [];

        // 1. Anwendung / System (CI)
        $ciId = $this->extractPositiveInt($raw['ci_id'] ?? null);
        $ciSnapshot = $this->extractNonEmptyString($raw['ci_name'] ?? null);
        if ($ciId !== null || $ciSnapshot !== null) {
            $ciDisplay = $this->resolveCiDisplay($ciId, $ciSnapshot, null, $linkedAssetsById, $ciDisplayCache, $locale);
            if ($ciDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'ci_id',
                    label: $this->irmLabel('ci_id', $locale),
                    value: $ciDisplay,
                );
            }
            $consumed['ci_id']   = true;
            $consumed['ci_name'] = true;
        }

        // 2. Gewünschte Berechtigung
        $entitlementId = $this->extractPositiveInt($raw['entitlement_id'] ?? null);
        $entitlementSnapshot = $this->extractNonEmptyString($raw['entitlement_name'] ?? null);
        if ($entitlementId !== null || $entitlementSnapshot !== null) {
            $entDisplay = $this->resolveEntitlementDisplay($entitlementId, $entitlementSnapshot, $locale);
            if ($entDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'entitlement_id',
                    label: $this->irmLabel('entitlement_id', $locale),
                    value: $entDisplay,
                );
            }
            $consumed['entitlement_id']   = true;
            $consumed['entitlement_name'] = true;
        }

        // 3. Empfängertyp
        $recipientType = $this->extractNonEmptyString($raw['recipient_type'] ?? null);
        if ($recipientType !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'recipient_type',
                label: $this->irmLabel('recipient_type', $locale),
                value: $this->formatRecipientType($recipientType, $locale),
            );
            $consumed['recipient_type'] = true;
        }

        // 4. Berechtigungsempfänger (Stelle oder Person – ID und Anzeigename dedupliziert)
        $targetPositionId = $this->extractPositiveInt($raw['target_position_id'] ?? null);
        $targetPositionSnapshot = $this->extractNonEmptyString($raw['target_position'] ?? null);
        if ($targetPositionId !== null || $targetPositionSnapshot !== null) {
            $posDisplay = $this->resolvePositionDisplay($targetPositionId, $targetPositionSnapshot, $locale);
            if ($posDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'target_position',
                    label: $this->irmLabel('target_position', $locale),
                    value: $posDisplay,
                );
            }
            $consumed['target_position']    = true;
            $consumed['target_position_id'] = true;
        }

        $targetUserId = $this->extractPositiveInt($raw['target_user_id'] ?? null);
        $targetUserSnapshot = $this->extractNonEmptyString($raw['target_user'] ?? null);
        if ($targetUserId !== null || $targetUserSnapshot !== null) {
            $userDisplay = $this->resolveUserDisplay($targetUserId, $targetUserSnapshot, $locale);
            if ($userDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'target_user',
                    label: $this->irmLabel('target_user', $locale),
                    value: $userDisplay,
                );
            }
            $consumed['target_user']    = true;
            $consumed['target_user_id'] = true;
        }

        // 5. Sonderberechtigung (Ausnahme)
        if (array_key_exists('is_exception', $raw) && $raw['is_exception'] !== null && $raw['is_exception'] !== '') {
            $fields[] = new FormattedCustomFieldDto(
                key:   'is_exception',
                label: $this->irmLabel('is_exception', $locale),
                value: $this->formatBooleanValue($raw['is_exception'], $locale),
            );
            $consumed['is_exception'] = true;
        }

        // 6. Gültigkeitsdauer
        $validityType = $this->extractNonEmptyString($raw['validity_type'] ?? null);
        if ($validityType !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'validity_type',
                label: $this->irmLabel('validity_type', $locale),
                value: $this->formatValidityType($validityType, $locale),
            );
            $consumed['validity_type'] = true;
        }

        // 7. Befristet bis (nur wenn tatsächlich gesetzt; bei Dauerhaft/null ausblenden)
        $validUntil = $this->extractNonEmptyString($raw['valid_until'] ?? null);
        if ($validUntil !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'valid_until',
                label: $this->irmLabel('valid_until', $locale),
                value: $this->formatCalendarDate($validUntil, $locale),
            );
        }
        $consumed['valid_until'] = true;

        // 8. Fachliche Begründung & ggf. gesonderte Ausnahmebegründung
        $justification = $this->extractNonEmptyString($raw['justification'] ?? null);
        if ($justification !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:         'justification',
                label:       $this->irmLabel('justification', $locale),
                value:       $justification,
                isMultiline: true,
            );
        }
        $consumed['justification'] = true;

        $exceptionJustification = $this->extractNonEmptyString($raw['exception_justification'] ?? null);
        if ($exceptionJustification !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:         'exception_justification',
                label:       $this->irmLabel('exception_justification', $locale),
                value:       $exceptionJustification,
                isMultiline: true,
            );
        }
        $consumed['exception_justification'] = true;

        // Etwaige zusätzliche benutzerdefinierte Katalogfelder anhängen
        $this->appendRemainingFields($fields, $raw, $consumed, $schemaLabels, $schemaTypes, $linkedAssetsById, $ciDisplayCache, $locale);

        $contextLabel = $ticket->catalogItemName !== null && trim($ticket->catalogItemName) !== ''
            ? $ticket->catalogItemName
            : Translator::trans('tickets.custom_fields.context_irm_access_request', [], $locale);

        return new TicketCustomFieldsViewDto(
            contextLabel: $contextLabel,
            fields:       $fields,
        );
    }

    // =========================================================================
    // 2. IRM-BEREITSTELLUNGSAUFTRAG (MANUELLE PROVISIONIERUNG / ESKALATION)
    // =========================================================================

    /**
     * @param array<string, mixed> $raw
     * @param array<string, string> $schemaLabels
     * @param array<string, string> $schemaTypes
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function formatIrmProvisioningFields(
        Ticket $ticket,
        array $raw,
        array $schemaLabels,
        array $schemaTypes,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): TicketCustomFieldsViewDto {
        $fields   = [];
        $consumed = [];

        $queueItemId = $this->extractPositiveInt($raw['irm_queue_item_id'] ?? null);
        $queueItem   = $this->loadQueueItemSafe($queueItemId);

        // 1. Aktion (grant / revoke)
        $actionRaw = $this->extractNonEmptyString($raw['action'] ?? null) ?? $queueItem?->action->value;
        if ($actionRaw !== null) {
            $actionEnum = IrmQueueAction::tryFrom($actionRaw);
            $fields[] = new FormattedCustomFieldDto(
                key:   'action',
                label: $this->irmLabel('action', $locale),
                value: $actionEnum !== null ? $actionEnum->label($locale) : $actionRaw,
            );
            $consumed['action'] = true;
        }

        // 2. Anwendung / System (CI)
        $ciId = $this->extractPositiveInt($raw['ci_id'] ?? null) ?? $queueItem?->ciId;
        $ciSnapshot = $this->extractNonEmptyString($raw['ci_name'] ?? null);
        if ($ciId !== null || $ciSnapshot !== null || ($queueItem?->ciName !== null && trim($queueItem->ciName) !== '')) {
            $ciDisplay = $this->resolveCiDisplay($ciId, $ciSnapshot, $queueItem?->ciName, $linkedAssetsById, $ciDisplayCache, $locale);
            if ($ciDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'ci_id',
                    label: $this->irmLabel('ci_id', $locale),
                    value: $ciDisplay,
                );
            }
            $consumed['ci_id']   = true;
            $consumed['ci_name'] = true;
        }

        // 3. Berechtigung (aus Snapshot, Entitlement-ID oder Queue-Job angereichert)
        $entitlementId = $this->extractPositiveInt($raw['entitlement_id'] ?? null);
        $entitlementSnapshot = $this->extractNonEmptyString($raw['entitlement_name'] ?? null)
            ?? $this->formatQueueItemEntitlement($queueItem);
        if ($entitlementId !== null || $entitlementSnapshot !== null) {
            $entDisplay = $this->resolveEntitlementDisplay($entitlementId, $entitlementSnapshot, $locale);
            if ($entDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'entitlement_name',
                    label: $this->irmLabel('entitlement_name', $locale),
                    value: $entDisplay,
                );
            }
            $consumed['entitlement_id']   = true;
            $consumed['entitlement_name'] = true;
        }

        // 4. Berechtigungsempfänger (Person)
        $targetUserId = $this->extractPositiveInt($raw['target_user_id'] ?? null) ?? $queueItem?->userId;
        $targetUserSnapshot = $this->extractNonEmptyString($raw['target_user'] ?? null)
            ?? $this->formatQueueItemUser($queueItem);
        if ($targetUserId !== null || $targetUserSnapshot !== null) {
            // Bei vorhandenem Snapshot mit E-Mail (aus Queue/Ticket) diesen bevorzugen, wenn keine Live-Auflösung vorliegt
            $userDisplay = $targetUserSnapshot ?? $this->resolveUserDisplay($targetUserId, null, $locale);
            if ($userDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'target_user',
                    label: $this->irmLabel('target_user', $locale),
                    value: $userDisplay,
                );
            }
            $consumed['target_user']    = true;
            $consumed['target_user_id'] = true;
        }

        // 5. Zielsystem-Kennung / Rolle
        $provisioningTarget = $this->extractNonEmptyString($raw['provisioning_target'] ?? null)
            ?? $this->extractNonEmptyString($queueItem?->provisioningTarget)
            ?? $this->extractNonEmptyString($queueItem?->entitlementIdentifier);
        if ($provisioningTarget !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'provisioning_target',
                label: $this->irmLabel('provisioning_target', $locale),
                value: $provisioningTarget,
            );
            $consumed['provisioning_target'] = true;
        }

        // 6. Bereitstellungsauftrag (Warteschlange)
        if ($queueItemId !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'irm_queue_item_id',
                label: $this->irmLabel('irm_queue_item_id', $locale),
                value: Translator::trans('tickets.custom_fields.values.id_reference', ['id' => $queueItemId], $locale),
            );
            $consumed['irm_queue_item_id'] = true;
        }

        // 7. Eskalation aus fehlgeschlagenem automatischem Job
        if (array_key_exists('escalated_from_failed', $raw) && $raw['escalated_from_failed'] !== null && $raw['escalated_from_failed'] !== '') {
            $fields[] = new FormattedCustomFieldDto(
                key:   'escalated_from_failed',
                label: $this->irmLabel('escalated_from_failed', $locale),
                value: $this->formatBooleanValue($raw['escalated_from_failed'], $locale),
            );
            $consumed['escalated_from_failed'] = true;
        }

        // 8. Ursprüngliche Bereitstellungsart (ldap_group / webhook / manual_ticket)
        $origProvRaw = $this->extractNonEmptyString($raw['original_provisioning_type'] ?? null);
        if ($origProvRaw !== null) {
            $provEnum = IrmProvisioningType::tryFrom($origProvRaw);
            $fields[] = new FormattedCustomFieldDto(
                key:   'original_provisioning_type',
                label: $this->irmLabel('original_provisioning_type', $locale),
                value: $provEnum !== null ? $provEnum->label($locale) : $origProvRaw,
            );
        }
        $consumed['original_provisioning_type'] = true;

        $this->appendRemainingFields($fields, $raw, $consumed, $schemaLabels, $schemaTypes, $linkedAssetsById, $ciDisplayCache, $locale);

        $contextLabel = $ticket->catalogItemName !== null && trim($ticket->catalogItemName) !== ''
            ? $ticket->catalogItemName
            : Translator::trans('tickets.custom_fields.context_irm_provisioning', [], $locale);

        return new TicketCustomFieldsViewDto(
            contextLabel: $contextLabel,
            fields:       $fields,
        );
    }

    // =========================================================================
    // 3. IRM-REZERTIFIZIERUNG (SOLL-IST ENTZUGS-TICKET)
    // =========================================================================

    /**
     * @param array<string, mixed> $raw
     * @param array<string, string> $schemaLabels
     * @param array<string, string> $schemaTypes
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function formatIrmCertificationFields(
        Ticket $ticket,
        array $raw,
        array $schemaLabels,
        array $schemaTypes,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): TicketCustomFieldsViewDto {
        $fields   = [];
        $consumed = [];

        $campaignId = $this->extractPositiveInt($raw['campaign_id'] ?? null);
        $certItemId = $this->extractPositiveInt($raw['cert_item_id'] ?? null);
        $campaign   = $this->loadCampaignSafe($campaignId);
        $certItem   = $this->loadCertificationItemSafe($certItemId);

        // 1. Anwendung / System (CI)
        $ciId = $this->extractPositiveInt($raw['ci_id'] ?? null) ?? $campaign?->ciId;
        $ciSnapshot = $this->extractNonEmptyString($raw['ci_name'] ?? null);
        if ($ciId !== null || $ciSnapshot !== null || ($campaign?->ciName !== null && trim($campaign->ciName) !== '')) {
            $ciDisplay = $this->resolveCiDisplay($ciId, $ciSnapshot, $campaign?->ciName, $linkedAssetsById, $ciDisplayCache, $locale);
            if ($ciDisplay !== null) {
                $fields[] = new FormattedCustomFieldDto(
                    key:   'ci_id',
                    label: $this->irmLabel('ci_id', $locale),
                    value: $ciDisplay,
                );
            }
            $consumed['ci_id']   = true;
            $consumed['ci_name'] = true;
        }

        // 2. Rezertifizierungs-Kampagne
        $campaignSnapshot = $this->extractNonEmptyString($raw['campaign_name'] ?? null);
        if ($campaignId !== null || $campaignSnapshot !== null) {
            $campaignName = $campaign !== null && trim($campaign->name) !== ''
                ? trim($campaign->name)
                : $campaignSnapshot;
            if ($campaignName !== null) {
                $campaignDisplay = $campaignId !== null ? "{$campaignName} (#{$campaignId})" : $campaignName;
            } else {
                $campaignDisplay = Translator::trans('tickets.custom_fields.values.campaign_fallback', ['id' => (int) $campaignId], $locale);
            }
            $fields[] = new FormattedCustomFieldDto(
                key:   'campaign_id',
                label: $this->irmLabel('campaign_id', $locale),
                value: $campaignDisplay,
            );
            $consumed['campaign_id']   = true;
            $consumed['campaign_name'] = true;
        }

        // 3. Soll-Ist-Abweichung (Delta-Status)
        $deltaRaw = $this->extractNonEmptyString($raw['delta_status'] ?? null) ?? $certItem?->deltaStatus->value;
        if ($deltaRaw !== null) {
            $deltaEnum = IrmDeltaStatus::tryFrom($deltaRaw);
            $fields[] = new FormattedCustomFieldDto(
                key:   'delta_status',
                label: $this->irmLabel('delta_status', $locale),
                value: $deltaEnum !== null ? $deltaEnum->label($locale) : $deltaRaw,
            );
            $consumed['delta_status'] = true;
        }

        // 4. Betroffener Benutzer / Konto
        $targetUser = $this->extractNonEmptyString($raw['target_user'] ?? null)
            ?? $this->formatCertificationItemUser($certItem);
        if ($targetUser !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'target_user',
                label: $this->irmLabel('target_user', $locale),
                value: $targetUser,
            );
            $consumed['target_user'] = true;
        }

        // 5. Betroffene Berechtigung
        $entitlementDisplay = $this->extractNonEmptyString($raw['entitlement_name'] ?? null)
            ?? $this->formatCertificationItemEntitlement($certItem);
        if ($entitlementDisplay !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'entitlement_name',
                label: $this->irmLabel('entitlement_name', $locale),
                value: $entitlementDisplay,
            );
            $consumed['entitlement_name'] = true;
        }

        // 6. Prüfungseintrag (ID)
        if ($certItemId !== null) {
            $fields[] = new FormattedCustomFieldDto(
                key:   'cert_item_id',
                label: $this->irmLabel('cert_item_id', $locale),
                value: Translator::trans('tickets.custom_fields.values.id_reference', ['id' => $certItemId], $locale),
            );
            $consumed['cert_item_id'] = true;
        }

        $this->appendRemainingFields($fields, $raw, $consumed, $schemaLabels, $schemaTypes, $linkedAssetsById, $ciDisplayCache, $locale);

        $contextLabel = $ticket->catalogItemName !== null && trim($ticket->catalogItemName) !== ''
            ? $ticket->catalogItemName
            : Translator::trans('tickets.custom_fields.context_irm_certification', [], $locale);

        return new TicketCustomFieldsViewDto(
            contextLabel: $contextLabel,
            fields:       $fields,
        );
    }

    // =========================================================================
    // 4. ALLGEMEINE SERVICE-CATALOG-ANFRAGEN
    // =========================================================================

    /**
     * @param array<string, mixed> $raw
     * @param list<string> $schemaOrder
     * @param array<string, string> $schemaLabels
     * @param array<string, string> $schemaTypes
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function formatGenericServiceRequestFields(
        Ticket $ticket,
        array $raw,
        array $schemaOrder,
        array $schemaLabels,
        array $schemaTypes,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): TicketCustomFieldsViewDto {
        $fields   = [];
        $consumed = [];

        // Zuerst Felder in der definierten Reihenfolge des Vorlagen-Schemas
        foreach ($schemaOrder as $key) {
            if (!array_key_exists($key, $raw)) {
                continue;
            }
            $formatted = $this->formatSingleGenericField(
                key:              $key,
                rawValue:         $raw[$key],
                schemaLabels:     $schemaLabels,
                schemaTypes:      $schemaTypes,
                linkedAssetsById: $linkedAssetsById,
                ciDisplayCache:   $ciDisplayCache,
                locale:           $locale,
            );
            if ($formatted !== null) {
                $fields[] = $formatted;
            }
            $consumed[$key] = true;
        }

        // Danach etwaige zusätzliche Schlüssel
        $this->appendRemainingFields($fields, $raw, $consumed, $schemaLabels, $schemaTypes, $linkedAssetsById, $ciDisplayCache, $locale);

        return new TicketCustomFieldsViewDto(
            contextLabel: $ticket->catalogItemName,
            fields:       $fields,
        );
    }

    /**
     * @param list<FormattedCustomFieldDto> $fields
     * @param array<string, mixed> $raw
     * @param array<string, bool> $consumed
     * @param array<string, string> $schemaLabels
     * @param array<string, string> $schemaTypes
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function appendRemainingFields(
        array &$fields,
        array $raw,
        array $consumed,
        array $schemaLabels,
        array $schemaTypes,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): void {
        foreach ($raw as $key => $val) {
            $keyStr = (string) $key;
            if (isset($consumed[$keyStr])) {
                continue;
            }
            $formatted = $this->formatSingleGenericField(
                key:              $keyStr,
                rawValue:         $val,
                schemaLabels:     $schemaLabels,
                schemaTypes:      $schemaTypes,
                linkedAssetsById: $linkedAssetsById,
                ciDisplayCache:   $ciDisplayCache,
                locale:           $locale,
            );
            if ($formatted !== null) {
                $fields[] = $formatted;
            }
        }
    }

    /**
     * @param array<string, string> $schemaLabels
     * @param array<string, string> $schemaTypes
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function formatSingleGenericField(
        string $key,
        mixed $rawValue,
        array $schemaLabels,
        array $schemaTypes,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): ?FormattedCustomFieldDto {
        if ($rawValue === null || (is_string($rawValue) && trim($rawValue) === '')) {
            return null;
        }

        $label = $schemaLabels[$key] ?? $key;
        $type  = $schemaTypes[$key] ?? '';

        if (is_bool($rawValue) || $type === 'boolean' || $type === 'checkbox') {
            return new FormattedCustomFieldDto(
                key:   $key,
                label: $label,
                value: $this->formatBooleanValue($rawValue, $locale),
            );
        }

        if ($type === CustomFieldType::CMDB_CI->value || $type === 'cmdb_ci') {
            $ciId = $this->extractPositiveInt($rawValue);
            if ($ciId !== null) {
                $ciDisplay = $this->resolveCiDisplay($ciId, null, null, $linkedAssetsById, $ciDisplayCache, $locale);
                if ($ciDisplay !== null) {
                    return new FormattedCustomFieldDto(
                        key:   $key,
                        label: $label,
                        value: $ciDisplay,
                    );
                }
            }
        }

        if ($type === 'date' && is_scalar($rawValue)) {
            return new FormattedCustomFieldDto(
                key:   $key,
                label: $label,
                value: $this->formatCalendarDate(trim((string) $rawValue), $locale),
            );
        }

        if (is_array($rawValue)) {
            $items = array_filter(
                array_map(
                    static fn(mixed $v): string => is_scalar($v) ? trim((string) $v) : (string) json_encode($v, JSON_UNESCAPED_UNICODE),
                    $rawValue
                ),
                static fn(string $v): bool => $v !== ''
            );
            if ($items === []) {
                return null;
            }
            return new FormattedCustomFieldDto(
                key:   $key,
                label: $label,
                value: implode(', ', $items),
            );
        }

        $strVal = is_scalar($rawValue) ? trim((string) $rawValue) : (string) json_encode($rawValue, JSON_UNESCAPED_UNICODE);
        if ($strVal === '') {
            return null;
        }

        $isMultiline = $type === 'textarea' || str_contains($strVal, "\n");

        return new FormattedCustomFieldDto(
            key:         $key,
            label:       $label,
            value:       $strVal,
            isMultiline: $isMultiline,
        );
    }

    // =========================================================================
    // 5. KONTEXT-ERKENNUNG, ENTITÄTS-AUFLÖSUNG & FORMATIERUNGS-HELPER
    // =========================================================================

    /**
     * @param array<string, mixed> $raw
     */
    private function isIrmProvisioningTicket(array $raw): bool
    {
        return array_key_exists('irm_queue_item_id', $raw);
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function isIrmCertificationTicket(array $raw): bool
    {
        return array_key_exists('cert_item_id', $raw)
            || (array_key_exists('campaign_id', $raw) && array_key_exists('delta_status', $raw));
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function isIrmAccessRequestTicket(Ticket $ticket, ?ServiceCatalogItem $catalogItem, array $raw): bool
    {
        if ($catalogItem !== null && $catalogItem->slug === 'irm-access-request') {
            return true;
        }

        if (
            array_key_exists('entitlement_id', $raw)
            || array_key_exists('recipient_type', $raw)
            || array_key_exists('target_position_id', $raw)
            || array_key_exists('target_position', $raw)
            || array_key_exists('is_exception', $raw)
            || array_key_exists('exception_justification', $raw)
        ) {
            return true;
        }

        return str_starts_with($ticket->ticketNumber, 'IRM#');
    }

    /**
     * @param array<int, TicketAssetLink> $linkedAssetsById
     * @param array<int, string> $ciDisplayCache
     */
    private function resolveCiDisplay(
        ?int $ciId,
        ?string $snapshotName,
        ?string $secondaryName,
        array $linkedAssetsById,
        array &$ciDisplayCache,
        ?string $locale,
    ): ?string {
        if ($ciId !== null && $ciId > 0) {
            if (isset($ciDisplayCache[$ciId])) {
                return $ciDisplayCache[$ciId];
            }

            if (isset($linkedAssetsById[$ciId]) && trim($linkedAssetsById[$ciId]->ciName) !== '') {
                $link = $linkedAssetsById[$ciId];
                $display = trim($link->ciName) . ($link->ciNumber !== '' ? ' (' . $link->ciNumber . ')' : '');
                $ciDisplayCache[$ciId] = $display;
                return $display;
            }

            if ($this->cmdbRepository !== null) {
                try {
                    $ci = $this->cmdbRepository->findById($ciId);
                    if ($ci !== null && trim($ci->name) !== '') {
                        $display = trim($ci->name) . ($ci->ciNumber !== '' ? ' (' . $ci->ciNumber . ')' : '');
                        $ciDisplayCache[$ciId] = $display;
                        return $display;
                    }
                } catch (Throwable) {
                    // Fallback auf Snapshot oder ID
                }
            }
        }

        if ($snapshotName !== null) {
            return $snapshotName;
        }

        if ($secondaryName !== null && trim($secondaryName) !== '') {
            return trim($secondaryName);
        }

        if ($ciId !== null && $ciId > 0) {
            return Translator::trans('tickets.custom_fields.values.ci_fallback', ['id' => $ciId], $locale);
        }

        return null;
    }

    private function resolveEntitlementDisplay(?int $entitlementId, ?string $snapshotName, ?string $locale): ?string
    {
        if ($entitlementId !== null && $entitlementId > 0 && $this->irmRepository !== null) {
            try {
                $ent = $this->irmRepository->findEntitlementById($entitlementId);
                if ($ent !== null && trim($ent->name) !== '') {
                    $name = trim($ent->name);
                    $ident = trim($ent->identifier);
                    return ($ident !== '' && $ident !== $name) ? "{$name} ({$ident})" : $name;
                }
            } catch (Throwable) {
                // Fallback auf Snapshot oder ID
            }
        }

        if ($snapshotName !== null) {
            return $snapshotName;
        }

        if ($entitlementId !== null && $entitlementId > 0) {
            return Translator::trans('tickets.custom_fields.values.entitlement_fallback', ['id' => $entitlementId], $locale);
        }

        return null;
    }

    private function resolvePositionDisplay(?int $positionId, ?string $snapshotName, ?string $locale): ?string
    {
        if ($positionId !== null && $positionId > 0 && $this->irmRepository !== null) {
            try {
                $pos = $this->irmRepository->findPositionById($positionId);
                if ($pos !== null && trim($pos->name) !== '') {
                    $name = trim($pos->name);
                    $code = trim($pos->code);
                    return $code !== '' ? "{$name} ({$code})" : $name;
                }
            } catch (Throwable) {
                // Fallback auf Snapshot oder ID
            }
        }

        if ($snapshotName !== null) {
            return $snapshotName;
        }

        if ($positionId !== null && $positionId > 0) {
            return Translator::trans('tickets.custom_fields.values.position_fallback', ['id' => $positionId], $locale);
        }

        return null;
    }

    private function resolveUserDisplay(?int $userId, ?string $snapshotName, ?string $locale): ?string
    {
        if ($userId !== null && $userId > 0 && $this->userRepository !== null) {
            try {
                $user = $this->userRepository->findById($userId);
                if ($user !== null && trim($user->fullName()) !== '') {
                    $full = trim($user->fullName());
                    $username = trim($user->username);
                    return $username !== '' ? "{$full} ({$username})" : $full;
                }
            } catch (Throwable) {
                // Fallback auf Snapshot oder ID
            }
        }

        if ($snapshotName !== null) {
            return $snapshotName;
        }

        if ($userId !== null && $userId > 0) {
            return Translator::trans('tickets.custom_fields.values.user_fallback', ['id' => $userId], $locale);
        }

        return null;
    }

    private function loadQueueItemSafe(?int $queueItemId): ?IrmProvisioningQueueItem
    {
        if ($queueItemId === null || $queueItemId <= 0 || $this->irmRepository === null) {
            return null;
        }

        try {
            return $this->irmRepository->findQueueItemById($queueItemId);
        } catch (Throwable) {
            return null;
        }
    }

    private function loadCampaignSafe(?int $campaignId): ?IrmCertificationCampaign
    {
        if ($campaignId === null || $campaignId <= 0 || $this->irmRepository === null) {
            return null;
        }

        try {
            return $this->irmRepository->findCampaignById($campaignId);
        } catch (Throwable) {
            return null;
        }
    }

    private function loadCertificationItemSafe(?int $certItemId): ?IrmCertificationItem
    {
        if ($certItemId === null || $certItemId <= 0 || $this->irmRepository === null) {
            return null;
        }

        try {
            return $this->irmRepository->findCertificationItemById($certItemId);
        } catch (Throwable) {
            return null;
        }
    }

    private function formatQueueItemEntitlement(?IrmProvisioningQueueItem $item): ?string
    {
        if ($item === null || $item->entitlementName === null || trim($item->entitlementName) === '') {
            return null;
        }

        $name = trim($item->entitlementName);
        $ident = $item->entitlementIdentifier !== null ? trim($item->entitlementIdentifier) : '';

        return ($ident !== '' && $ident !== $name) ? "{$name} ({$ident})" : $name;
    }

    private function formatQueueItemUser(?IrmProvisioningQueueItem $item): ?string
    {
        if ($item === null || $item->userName === null || trim($item->userName) === '') {
            return null;
        }

        $name = trim($item->userName);
        $email = $item->userEmail !== null ? trim($item->userEmail) : '';

        return ($email !== '' && $email !== $name) ? "{$name} ({$email})" : $name;
    }

    private function formatCertificationItemUser(?IrmCertificationItem $item): ?string
    {
        if ($item === null) {
            return null;
        }

        $name = $this->extractNonEmptyString($item->userName) ?? $this->extractNonEmptyString($item->targetUserIdentifier);
        if ($name === null) {
            return null;
        }

        $email = $this->extractNonEmptyString($item->userEmail);
        return ($email !== null && $email !== $name) ? "{$name} ({$email})" : $name;
    }

    private function formatCertificationItemEntitlement(?IrmCertificationItem $item): ?string
    {
        if ($item === null) {
            return null;
        }

        $name = $this->extractNonEmptyString($item->entitlementName) ?? $this->extractNonEmptyString($item->targetEntitlementIdentifier);
        if ($name === null) {
            return null;
        }

        $ident = $this->extractNonEmptyString($item->entitlementIdentifier);
        return ($ident !== null && $ident !== $name) ? "{$name} ({$ident})" : $name;
    }

    private function irmLabel(string $key, ?string $locale): string
    {
        return Translator::trans('tickets.custom_fields.labels.' . $key, [], $locale);
    }

    private function formatRecipientType(string $value, ?string $locale): string
    {
        return match (strtolower($value)) {
            'position' => Translator::trans('tickets.custom_fields.values.recipient_position', [], $locale),
            'user'     => Translator::trans('tickets.custom_fields.values.recipient_user', [], $locale),
            default    => $value,
        };
    }

    private function formatValidityType(string $value, ?string $locale): string
    {
        return match (strtolower($value)) {
            'permanent' => Translator::trans('tickets.custom_fields.values.validity_permanent', [], $locale),
            'temporary' => Translator::trans('tickets.custom_fields.values.validity_temporary', [], $locale),
            default     => $value,
        };
    }

    private function formatBooleanValue(mixed $value, ?string $locale): string
    {
        $truthy = is_bool($value)
            ? $value
            : in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'ja', 'on'], true);

        return Translator::trans($truthy ? 'common.yes' : 'common.no', [], $locale);
    }

    private function formatCalendarDate(string $value, ?string $locale): string
    {
        // Reines Kalenderdatum (YYYY-MM-DD) ohne Zeitzonen-Shift in das Anzeigeformat der Locale überführen
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($parsed !== false && $parsed->format('Y-m-d') === $value) {
            return $parsed->format(LocaleContext::manifest($locale)->dateFormat);
        }

        return $value;
    }

    private function extractPositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && trim($value) !== '' && ctype_digit(trim($value))) {
            $intVal = (int) trim($value);
            return $intVal > 0 ? $intVal : null;
        }
        if (is_float($value) && $value > 0 && floor($value) === $value) {
            return (int) $value;
        }

        return null;
    }

    private function extractNonEmptyString(mixed $value): ?string
    {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed !== '' ? $trimmed : null;
    }
}
