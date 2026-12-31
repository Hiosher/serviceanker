<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Translator;
use App\DTOs\ResolvedIncidentRoutingDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ServiceCenterSupportLevel;
use App\Enums\TicketType;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Models\ConfigurationItem;
use App\Models\IncidentIntakeArea;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Repositories\IncidentIntakeAreaRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use PDO;
use Throwable;

/**
 * Zentrale Routing- und Datensparsamkeits-Engine für die geführte Störungserfassung (F-127).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Ermittelt für den jeweiligen Benutzer ausschließlich zulässige CIs ohne Offenlegung interner
 *   Infrastruktur an Endanwender (eigene Geräte -> Standort-Geräte -> explizit freigegebene Systeme).
 * - Löst das effektive Service-Center eines CIs inkl. Vererbung über `CmdbTypeTemplate` auf
 *   (1st-Level zuerst; nur wenn 1st-Level leer ist, greift 2nd-Level).
 * - Erzwingt serverseitig die verbindliche Vorrangregel beim Störungs-Routing:
 *   `CI 1st-Level -> CI 2nd-Level (wenn 1st leer) -> Vorlage -> Manuelle Auswahl (Melder nur 1st-Level) -> Bereichs-Standard -> Routing-Regel -> Fallback`.
 */
class IncidentIntakeService
{
    private CmdbRepository $cmdbRepository;
    private CmdbTypeTemplateRepository $cmdbTemplateRepository;
    private ServiceCenterRepository $serviceCenterRepository;
    private IncidentIntakeAreaRepository $intakeAreaRepository;
    private TicketRepository $ticketRepository;
    private ?SlaRepository $slaRepository;

    public function __construct(
        private PDO $pdo,
        ?CmdbRepository $cmdbRepository = null,
        ?CmdbTypeTemplateRepository $cmdbTemplateRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?IncidentIntakeAreaRepository $intakeAreaRepository = null,
        ?TicketRepository $ticketRepository = null,
        ?SlaRepository $slaRepository = null,
    ) {
        $this->cmdbRepository          = $cmdbRepository ?? new CmdbRepository($this->pdo);
        $this->cmdbTemplateRepository  = $cmdbTemplateRepository ?? new CmdbTypeTemplateRepository($this->pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $this->intakeAreaRepository    = $intakeAreaRepository ?? new IncidentIntakeAreaRepository($this->pdo);
        $this->ticketRepository        = $ticketRepository ?? new TicketRepository($this->pdo);
        $this->slaRepository           = $slaRepository;
    }

    /**
     * Löst das effektive 1st-/2nd-Level-Routing für ein CI inkl. Vererbung aus dessen CMDB-Typ-Vorlage auf.
     *
     * @param array<string, CmdbTypeTemplate> $templatesByType
     * @param array<int, ServiceCenter>       $activeCentersById
     * @return array{
     *     first_level_id: ?int,
     *     first_level_name: ?string,
     *     first_level_inherited: bool,
     *     second_level_id: ?int,
     *     second_level_name: ?string,
     *     second_level_inherited: bool,
     *     effective_service_center_id: ?int,
     *     effective_service_center_name: ?string,
     *     effective_source: ?string,
     *     effective_support_level: ?string
     * }
     */
    public function resolveEffectiveCiRouting(
        ConfigurationItem $ci,
        array $templatesByType,
        array $activeCentersById,
    ): array {
        $tpl = $templatesByType[$ci->type->value] ?? null;

        $directFirst = $ci->firstLevelServiceCenterId;
        $inheritedFirst = $tpl?->defaultFirstLevelServiceCenterId;
        $firstId = null;
        $firstInherited = false;
        if ($directFirst !== null && isset($activeCentersById[$directFirst])) {
            $firstId = $directFirst;
        } elseif ($inheritedFirst !== null && isset($activeCentersById[$inheritedFirst])) {
            $firstId = $inheritedFirst;
            $firstInherited = true;
        }

        $directSecond = $ci->secondLevelServiceCenterId;
        $inheritedSecond = $tpl?->defaultSecondLevelServiceCenterId;
        $secondId = null;
        $secondInherited = false;
        if ($directSecond !== null && isset($activeCentersById[$directSecond])) {
            $secondId = $directSecond;
        } elseif ($inheritedSecond !== null && isset($activeCentersById[$inheritedSecond])) {
            $secondId = $inheritedSecond;
            $secondInherited = true;
        }

        // Verbindliche Regel: erst immer 1st-Level; ist 1st-Level leer und 2nd-Level gepflegt -> 2nd-Level
        $effectiveId = null;
        $effectiveSource = null;
        if ($firstId !== null) {
            $effectiveId = $firstId;
            $effectiveSource = 'ci_first_level';
        } elseif ($secondId !== null) {
            $effectiveId = $secondId;
            $effectiveSource = 'ci_second_level';
        }

        $effectiveSc = $effectiveId !== null ? ($activeCentersById[$effectiveId] ?? null) : null;

        return [
            'first_level_id'                => $firstId,
            'first_level_name'              => $firstId !== null ? $activeCentersById[$firstId]->name : null,
            'first_level_inherited'         => $firstInherited,
            'second_level_id'               => $secondId,
            'second_level_name'             => $secondId !== null ? $activeCentersById[$secondId]->name : null,
            'second_level_inherited'        => $secondInherited,
            'effective_service_center_id'   => $effectiveId,
            'effective_service_center_name' => $effectiveSc?->name,
            'effective_source'              => $effectiveSource,
            'effective_support_level'       => $effectiveSc?->supportLevel->value,
        ];
    }

    /**
     * Prüft fail-closed, ob ein Benutzer ein bestimmtes CI in der Störungserfassung auswählen darf (Anti-IDOR).
     */
    public function canUserSelectCi(int $ciId, ?User $user, bool $canViewAllCmdb): ?ConfigurationItem
    {
        if ($ciId <= 0) {
            return null;
        }

        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null || $ci->status === CiStatus::DECOMMISSIONED) {
            return null;
        }

        if ($canViewAllCmdb) {
            return $ci;
        }

        if ($user === null) {
            return null;
        }

        // 1. Persönlich zugewiesenes oder eigenes Gerät
        if ($ci->assignedUserId === $user->id || $ci->ownerId === $user->id) {
            return $ci;
        }

        // 2. Explizite CI-Steuerung (0 = ausgeblendet, 1 = auswählbar)
        if ($ci->incidentSelectable === false) {
            return null;
        }
        if ($ci->incidentSelectable === true) {
            return $ci;
        }

        // 3. Gerät am Arbeitsplatz-Standort des Melders (sofern nicht jemand anderem persönlich zugewiesen)
        if ($user->locationId !== null && $ci->locationId === $user->locationId && $ci->assignedUserId === null) {
            return $ci;
        }

        // 4. Typ-Vorlagen-Freigabe (z. B. Software, Cloud-Services)
        $templates = $this->loadTemplatesSafe();
        $tpl = $templates[$ci->type->value] ?? null;
        if ($this->isTypeVisibleForRequesters($ci->type->value, $tpl)) {
            return $ci;
        }

        return null;
    }

    /**
     * Liefert die datensparsamen, gruppierten CI-Optionen für das Störungsformular (F-127).
     *
     * @return list<array{
     *     id: int,
     *     ci_number: string,
     *     name: string,
     *     type: string,
     *     type_label: string,
     *     icon: string,
     *     location_path: ?string,
     *     group: string,
     *     effective_service_center_id: ?int,
     *     effective_service_center_name: ?string,
     *     effective_source: ?string,
     *     effective_support_level: ?string,
     *     second_level_service_center_id: ?int,
     *     second_level_service_center_name: ?string
     * }>
     */
    public function getSelectableCisForUser(?User $user, bool $canViewAllCmdb, ?ConfigurationItem $forceSelectedCi = null): array
    {
        $allActive = $this->cmdbRepository->findActiveForIncidentIntake(1000);
        if ($forceSelectedCi !== null && $forceSelectedCi->status !== CiStatus::DECOMMISSIONED) {
            $found = false;
            foreach ($allActive as $existing) {
                if ($existing->id === $forceSelectedCi->id) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $allActive[] = $forceSelectedCi;
            }
        }

        if ($allActive === []) {
            return [];
        }

        $templates = $this->loadTemplatesSafe();
        $activeCentersById = $this->loadActiveCentersByIdSafe();
        $userId = $user?->id ?? 0;
        $userLocationId = $user?->locationId;

        $grouped = [
            'mine'     => [],
            'location' => [],
            'shared'   => [],
            'all'      => [],
        ];

        foreach ($allActive as $ci) {
            $isMine = $userId > 0 && ($ci->assignedUserId === $userId || $ci->ownerId === $userId);
            $group = null;

            if ($isMine) {
                $group = 'mine';
            } elseif ($canViewAllCmdb) {
                if ($userLocationId !== null && $ci->locationId === $userLocationId && $ci->assignedUserId === null) {
                    $group = 'location';
                } else {
                    $group = 'all';
                }
            } else {
                // Strikt datensparsame Melder-Sicht (kein Infrastruktur-Leak)
                if ($ci->incidentSelectable === false) {
                    continue;
                }
                if ($userLocationId !== null && $ci->locationId === $userLocationId && $ci->assignedUserId === null) {
                    $group = 'location';
                } else {
                    $tpl = $templates[$ci->type->value] ?? null;
                    if ($ci->incidentSelectable === true || $this->isTypeVisibleForRequesters($ci->type->value, $tpl)) {
                        $group = 'shared';
                    }
                }
            }

            if ($group === null) {
                continue;
            }

            $routing = $this->resolveEffectiveCiRouting($ci, $templates, $activeCentersById);

            // Bewusst datensparsamer Payload: keine IP-Adressen, Seriennummern, Attribute oder Owner
            $grouped[$group][] = [
                'id'                               => $ci->id,
                'ci_number'                        => $ci->ciNumber,
                'name'                             => $ci->name,
                'type'                             => $ci->type->value,
                'type_label'                       => $ci->type->label(),
                'icon'                             => $ci->type->iconKey(),
                'location_path'                    => $ci->displayLocation(),
                'group'                            => $group,
                'effective_service_center_id'      => $routing['effective_service_center_id'],
                'effective_service_center_name'    => $routing['effective_service_center_name'],
                'effective_source'                 => $routing['effective_source'],
                'effective_support_level'          => $routing['effective_support_level'],
                'second_level_service_center_id'   => $routing['second_level_id'],
                'second_level_service_center_name' => $routing['second_level_name'],
            ];
        }

        return array_merge($grouped['mine'], $grouped['location'], $grouped['shared'], $grouped['all']);
    }

    /**
     * Ermittelt das zuständige Service-Center für eine neue Störung nach verbindlicher F-127-Vorrangregel:
     * 1. CI 1st-Level (direkt oder von Typ-Vorlage geerbt)
     * 2. CI 2nd-Level (wenn 1st-Level am CI & Typ-Vorlage leer)
     * 3. Vorlagen-Service-Center (`default_service_center_id`)
     * 4. Manuelle Auswahl (Melder fail-closed auf aktive 1st-Level-SC beschränkt; Staff alle aktiven SC)
     * 5. Optionales Bereichs-Standard-SC (`incident_intake_areas.default_service_center_id`)
     * 6. Bei `$requireExplicitServiceCenter === true` (Portal-Formular): wenn >= 2 für den Nutzer wählbare
     *    Service-Center existieren und bis hierher keines aufgelöst wurde, wird eine `ValidationException`
     *    geworfen (bewusste Auswahl); bei genau 1 wählbarem Center greift dieses automatisch.
     * 7. Aktive Routing-Regeln (`routing_rules`) & Fallback (für nicht-interaktive Kanäle wie E-Mail-Ingest)
     */
    public function resolveRouting(
        ?int $ciId,
        ?int $catalogItemId,
        ?int $intakeAreaId,
        ?int $manualServiceCenterId,
        ?string $category,
        bool $isStaffCreator,
        ?User $requesterUser,
        bool $canViewAllCmdb,
        bool $requireExplicitServiceCenter = false,
    ): ResolvedIncidentRoutingDto {
        $activeCentersById = $this->loadActiveCentersByIdSafe();
        $firstLevelIds = [];
        foreach ($activeCentersById as $sc) {
            if ($sc->isFirstLevel()) {
                $firstLevelIds[$sc->id] = true;
            }
        }

        $validatedCiId = null;
        $validatedCatalogId = null;
        $validatedAreaId = null;
        $secondLevelHintId = null;
        $catalogSlug = null;
        $effectiveCategory = trim((string) ($category ?? ''));

        // 1. & 2. CI-Routing prüfen (CI gewinnt vor Vorlage!)
        if ($ciId !== null && $ciId > 0) {
            $ci = $this->canUserSelectCi($ciId, $requesterUser, $canViewAllCmdb);
            if ($ci !== null) {
                $validatedCiId = $ci->id;
                $templates = $this->loadTemplatesSafe();
                $ciRouting = $this->resolveEffectiveCiRouting($ci, $templates, $activeCentersById);
                $secondLevelHintId = $ciRouting['second_level_id'];

                if ($ciRouting['effective_service_center_id'] !== null && $ciRouting['effective_source'] !== null) {
                    $resolvedCatId = $this->validateIncidentCatalogItemId($catalogItemId);
                    $resolvedAreaId = $this->validateIntakeAreaId($intakeAreaId);
                    return new ResolvedIncidentRoutingDto(
                        serviceCenterId:            $ciRouting['effective_service_center_id'],
                        routingSource:              $ciRouting['effective_source'],
                        ciId:                       $validatedCiId,
                        catalogItemId:              $resolvedCatId,
                        intakeAreaId:               $resolvedAreaId,
                        secondLevelServiceCenterId: $secondLevelHintId,
                        serviceCenterName:          $ciRouting['effective_service_center_name'],
                    );
                }
            }
        }

        // 3. Störungsvorlage prüfen (wenn CI kein Service-Center vorgibt)
        if ($catalogItemId !== null && $catalogItemId > 0) {
            try {
                $catItem = $this->ticketRepository->findCatalogItemById($catalogItemId);
                if ($catItem !== null && $catItem->isActive && $catItem->templateType === TicketType::INCIDENT) {
                    $validatedCatalogId = $catItem->id;
                    $catalogSlug = $catItem->slug;
                    if ($effectiveCategory === '' && $catItem->category !== '') {
                        $effectiveCategory = $catItem->category;
                    }
                    if ($catItem->defaultServiceCenterId !== null && isset($activeCentersById[$catItem->defaultServiceCenterId])) {
                        $resolvedAreaId = $this->validateIntakeAreaId($intakeAreaId ?? $catItem->intakeAreaId);
                        return new ResolvedIncidentRoutingDto(
                            serviceCenterId:            $catItem->defaultServiceCenterId,
                            routingSource:              'template',
                            ciId:                       $validatedCiId,
                            catalogItemId:              $validatedCatalogId,
                            intakeAreaId:               $resolvedAreaId,
                            secondLevelServiceCenterId: $secondLevelHintId,
                            serviceCenterName:          $activeCentersById[$catItem->defaultServiceCenterId]->name,
                        );
                    }
                }
            } catch (Throwable) {
                // Minimal-Schema tolerieren
            }
        }

        // Einstiegsbereich validieren
        $area = null;
        if ($intakeAreaId !== null && $intakeAreaId > 0) {
            $candidateArea = $this->intakeAreaRepository->findById($intakeAreaId);
            if ($candidateArea !== null && $candidateArea->isActive) {
                $area = $candidateArea;
                $validatedAreaId = $candidateArea->id;
            }
        }

        // 4. Manuelle Auswahl durch Melder (fail-closed nur 1st-Level!) oder Staff (alle aktiven SC)
        if ($manualServiceCenterId !== null && $manualServiceCenterId > 0) {
            if ($activeCentersById === []) {
                // Minimal-Testschema ohne service_centers-Tabelle: explizite DTO-ID durchreichen
                return new ResolvedIncidentRoutingDto(
                    serviceCenterId:            $manualServiceCenterId,
                    routingSource:              'manual',
                    ciId:                       $validatedCiId,
                    catalogItemId:              $validatedCatalogId,
                    intakeAreaId:               $validatedAreaId,
                    secondLevelServiceCenterId: $secondLevelHintId,
                );
            }

            if (isset($activeCentersById[$manualServiceCenterId])) {
                $allowedForActor = $isStaffCreator
                    || $firstLevelIds === []
                    || isset($firstLevelIds[$manualServiceCenterId]);
                if ($allowedForActor) {
                    return new ResolvedIncidentRoutingDto(
                        serviceCenterId:            $manualServiceCenterId,
                        routingSource:              'manual',
                        ciId:                       $validatedCiId,
                        catalogItemId:              $validatedCatalogId,
                        intakeAreaId:               $validatedAreaId,
                        secondLevelServiceCenterId: $secondLevelHintId,
                        serviceCenterName:          $activeCentersById[$manualServiceCenterId]->name,
                    );
                }
            }

            if ($requireExplicitServiceCenter) {
                $msg = Translator::trans('tickets.messages.service_center_required');
                throw new ValidationException($msg, ['service_center_id' => $msg]);
            }
        }

        // 5. Optionales Standard-Service-Center des gewählten Einstiegsbereichs
        if ($area !== null && $area->defaultServiceCenterId !== null && isset($activeCentersById[$area->defaultServiceCenterId])) {
            return new ResolvedIncidentRoutingDto(
                serviceCenterId:            $area->defaultServiceCenterId,
                routingSource:              'intake_area_default',
                ciId:                       $validatedCiId,
                catalogItemId:              $validatedCatalogId,
                intakeAreaId:               $validatedAreaId,
                secondLevelServiceCenterId: $secondLevelHintId,
                serviceCenterName:          $activeCentersById[$area->defaultServiceCenterId]->name,
            );
        }

        // Portal-Pflichtprüfung (F-127): Bei >= 2 wählbaren Service-Centern bewusste Auswahl erzwingen,
        // statt stillschweigend auf Routing-Regeln oder ein Standard-Service-Center zurückzufallen.
        if ($requireExplicitServiceCenter && $activeCentersById !== []) {
            $selectableCenters = $isStaffCreator
                ? array_values($activeCentersById)
                : ($firstLevelIds !== []
                    ? array_values(array_filter($activeCentersById, static fn(ServiceCenter $sc): bool => $sc->isFirstLevel()))
                    : array_values($activeCentersById));

            if (count($selectableCenters) === 1) {
                $onlySc = $selectableCenters[0];
                return new ResolvedIncidentRoutingDto(
                    serviceCenterId:            $onlySc->id,
                    routingSource:              'fallback',
                    ciId:                       $validatedCiId,
                    catalogItemId:              $validatedCatalogId,
                    intakeAreaId:               $validatedAreaId,
                    secondLevelServiceCenterId: $secondLevelHintId,
                    serviceCenterName:          $onlySc->name,
                );
            }

            if (count($selectableCenters) > 1) {
                $msg = Translator::trans('tickets.messages.service_center_required');
                throw new ValidationException($msg, ['service_center_id' => $msg]);
            }
        }

        // 6. Bestehende aktive Routing-Regeln prüfen
        if ($this->slaRepository !== null && ($catalogSlug !== null || $effectiveCategory !== '')) {
            try {
                foreach ($this->slaRepository->findActiveRoutingRules() as $rule) {
                    $matchesCatalog = $catalogSlug !== null && $rule->matchCatalogSlug !== null && $rule->matchCatalogSlug === $catalogSlug;
                    $matchesCategory = $effectiveCategory !== '' && $rule->matchCategory !== null && $rule->matchCatalogSlug === null && strcasecmp($rule->matchCategory, $effectiveCategory) === 0;
                    if (($matchesCatalog || $matchesCategory) && $rule->targetServiceCenterId !== null) {
                        return new ResolvedIncidentRoutingDto(
                            serviceCenterId:            $rule->targetServiceCenterId,
                            routingSource:              'routing_rule',
                            ciId:                       $validatedCiId,
                            catalogItemId:              $validatedCatalogId,
                            intakeAreaId:               $validatedAreaId,
                            secondLevelServiceCenterId: $secondLevelHintId,
                            serviceCenterName:          $activeCentersById[$rule->targetServiceCenterId]->name ?? null,
                        );
                    }
                }
            } catch (Throwable) {
                // Tolerant
            }
        }

        // 7. Fallback: IT / erstes aktives 1st-Level-Service-Center / ID 1
        $fallbackId = $this->resolveFallbackServiceCenterId($activeCentersById);
        return new ResolvedIncidentRoutingDto(
            serviceCenterId:            $fallbackId,
            routingSource:              'fallback',
            ciId:                       $validatedCiId,
            catalogItemId:              $validatedCatalogId,
            intakeAreaId:               $validatedAreaId,
            secondLevelServiceCenterId: $secondLevelHintId,
            serviceCenterName:          $activeCentersById[$fallbackId]->name ?? null,
        );
    }

    /**
     * Liefert für die Ticket-Detailansicht den zuständigen 2nd-Level-Hinweis aus verknüpften CIs,
     * sofern das Ticket aktuell in einem anderen Service-Center liegt (Hilfe für 1st-Level-Agents, F-127).
     *
     * @param list<ConfigurationItem> $linkedCis
     * @return array{ci_name: string, ci_number: string, service_center_id: int, service_center_name: string}|null
     */
    public function getSecondLevelEscalationHint(array $linkedCis, int $currentTicketServiceCenterId): ?array
    {
        if ($linkedCis === []) {
            return null;
        }
        $templates = $this->loadTemplatesSafe();
        $activeCentersById = $this->loadActiveCentersByIdSafe();
        if ($activeCentersById === []) {
            return null;
        }

        foreach ($linkedCis as $ci) {
            $routing = $this->resolveEffectiveCiRouting($ci, $templates, $activeCentersById);
            if (
                $routing['second_level_id'] !== null
                && $routing['second_level_name'] !== null
                && $routing['second_level_id'] !== $currentTicketServiceCenterId
            ) {
                return [
                    'ci_name'             => $ci->name,
                    'ci_number'           => $ci->ciNumber,
                    'service_center_id'   => $routing['second_level_id'],
                    'service_center_name' => $routing['second_level_name'],
                ];
            }
        }

        return null;
    }

    private function isTypeVisibleForRequesters(string $typeKey, ?CmdbTypeTemplate $tpl): bool
    {
        if ($tpl !== null) {
            return $tpl->incidentIntakeVisible;
        }
        return in_array($typeKey, [CiType::SOFTWARE->value, CiType::CLOUD_SERVICE->value], true);
    }

    private function validateIncidentCatalogItemId(?int $catalogItemId): ?int
    {
        if ($catalogItemId === null || $catalogItemId <= 0) {
            return null;
        }
        try {
            $item = $this->ticketRepository->findCatalogItemById($catalogItemId);
            return ($item !== null && $item->isActive && $item->templateType === TicketType::INCIDENT) ? $item->id : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function validateIntakeAreaId(?int $intakeAreaId): ?int
    {
        if ($intakeAreaId === null || $intakeAreaId <= 0) {
            return null;
        }
        $area = $this->intakeAreaRepository->findById($intakeAreaId);
        return ($area !== null && $area->isActive) ? $area->id : null;
    }

    /**
     * @return array<string, CmdbTypeTemplate>
     */
    private function loadTemplatesSafe(): array
    {
        try {
            return $this->cmdbTemplateRepository->findAll();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, ServiceCenter>
     */
    private function loadActiveCentersByIdSafe(): array
    {
        try {
            $map = [];
            foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
                $map[$sc->id] = $sc;
            }
            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param array<int, ServiceCenter> $activeCentersById
     */
    private function resolveFallbackServiceCenterId(array $activeCentersById): int
    {
        foreach ($activeCentersById as $sc) {
            if ($sc->slug === 'it' && $sc->isFirstLevel()) {
                return $sc->id;
            }
        }
        foreach ($activeCentersById as $sc) {
            if ($sc->isFirstLevel()) {
                return $sc->id;
            }
        }
        foreach ($activeCentersById as $sc) {
            return $sc->id;
        }
        return 1;
    }
}
