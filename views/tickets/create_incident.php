<?php
declare(strict_types=1);

use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;

/**
 * Geführte 3-Stufen-Störungserfassung (F-127) im einheitlichen 2-Spalten-Layout (F-115).
 *
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<\App\Models\IncidentIntakeArea>|null $intakeAreas
 * @var int|null $initialAreaId
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var array<int, \App\Models\ServiceCenter>|null $allServiceCentersMap
 * @var \App\Models\ConfigurationItem|null $selectedCi
 * @var list<array<string, mixed>>|null $selectableCis
 * @var list<\App\Models\ConfigurationItem>|null $availableCis
 * @var \App\Models\User|null $currentUser
 * @var bool|null $isCmdbModuleEnabled
 * @var string|null $initialTitle
 * @var string|null $initialDescription
 */

$templates            = $templates ?? [];
$intakeAreas          = $intakeAreas ?? [];
$initialAreaId        = isset($initialAreaId) && is_numeric($initialAreaId) ? (int) $initialAreaId : null;
$serviceCenters       = $serviceCenters ?? [];
$allServiceCentersMap = $allServiceCentersMap ?? [];
$selectedCi           = $selectedCi ?? null;
$activeUsers          = $activeUsers ?? [];
$availableCis         = $availableCis ?? [];
$isStaff              = !empty($isStaff);
$isCmdbModuleEnabled  = isset($isCmdbModuleEnabled) ? (bool) $isCmdbModuleEnabled : is_module_enabled(\App\Enums\SystemModule::CMDB);
$currentUserId        = $currentUserId ?? (int) \App\Core\Session::get('user_id', 0);
$currentUser          = ($currentUser ?? null) instanceof \App\Models\User ? $currentUser : null;

// Service-Center-Lookup für Vorlagen-/CI-Anzeige (inkl. 2nd-Level-Ziele)
$scMetaById = [];
foreach ($allServiceCentersMap as $scId => $scObj) {
    $scMetaById[(int) $scId] = [
        'id'                         => $scObj->id,
        'name'                       => $scObj->name,
        'code_prefix'                => $scObj->codePrefix,
        'support_level'              => $scObj->supportLevel->value,
        'support_level_short'        => $scObj->supportLevel->shortLabel(),
        'allow_requester_co_req'     => $scObj->allowRequesterCoRequesters,
        'is_confidential'            => $scObj->isConfidential,
    ];
}
foreach ($serviceCenters as $scObj) {
    if (!isset($scMetaById[$scObj->id])) {
        $scMetaById[$scObj->id] = [
            'id'                         => $scObj->id,
            'name'                       => $scObj->name,
            'code_prefix'                => $scObj->codePrefix,
            'support_level'              => $scObj->supportLevel->value,
            'support_level_short'        => $scObj->supportLevel->shortLabel(),
            'allow_requester_co_req'     => $scObj->allowRequesterCoRequesters,
            'is_confidential'            => $scObj->isConfidential,
        ];
    }
}

// Datensparsame CI-Optionen normalisieren (abwärtskompatibel für View-Tests mit $availableCis / $selectedCi)
$selectableCis = is_array($selectableCis ?? null) ? $selectableCis : null;
if ($selectableCis === null) {
    $selectableCis = [];
    foreach ($availableCis as $ciObj) {
        $effScId = $ciObj->firstLevelServiceCenterId ?? $ciObj->secondLevelServiceCenterId;
        $effSource = $ciObj->firstLevelServiceCenterId !== null
            ? 'ci_first_level'
            : ($ciObj->secondLevelServiceCenterId !== null ? 'ci_second_level' : null);
        $effScName = $effScId !== null ? ($scMetaById[$effScId]['name'] ?? $ciObj->firstLevelServiceCenterName ?? $ciObj->secondLevelServiceCenterName) : null;
        $selectableCis[] = [
            'id'                            => $ciObj->id,
            'ci_number'                     => $ciObj->ciNumber,
            'name'                          => $ciObj->name,
            'type'                          => $ciObj->type->value,
            'type_label'                    => $ciObj->type->label(),
            'icon'                          => $ciObj->type->iconKey(),
            'location_path'                 => $ciObj->displayLocation(),
            'group'                         => ($currentUserId > 0 && ($ciObj->assignedUserId === $currentUserId || $ciObj->ownerId === $currentUserId)) ? 'mine' : ($isStaff ? 'all' : 'shared'),
            'effective_service_center_id'   => $effScId,
            'effective_service_center_name' => $effScName,
            'effective_source'              => $effSource,
            'effective_support_level'       => $effScId !== null ? ($scMetaById[$effScId]['support_level'] ?? null) : null,
        ];
    }
}
if ($selectedCi !== null) {
    $hasSelectedInList = false;
    foreach ($selectableCis as $entry) {
        if ((int) ($entry['id'] ?? 0) === $selectedCi->id) {
            $hasSelectedInList = true;
            break;
        }
    }
    if (!$hasSelectedInList) {
        $effScId = $selectedCi->firstLevelServiceCenterId ?? $selectedCi->secondLevelServiceCenterId;
        $effSource = $selectedCi->firstLevelServiceCenterId !== null
            ? 'ci_first_level'
            : ($selectedCi->secondLevelServiceCenterId !== null ? 'ci_second_level' : null);
        $effScName = $effScId !== null ? ($scMetaById[$effScId]['name'] ?? $selectedCi->firstLevelServiceCenterName ?? $selectedCi->secondLevelServiceCenterName) : null;
        array_unshift($selectableCis, [
            'id'                            => $selectedCi->id,
            'ci_number'                     => $selectedCi->ciNumber,
            'name'                          => $selectedCi->name,
            'type'                          => $selectedCi->type->value,
            'type_label'                    => $selectedCi->type->label(),
            'icon'                          => $selectedCi->type->iconKey(),
            'location_path'                 => $selectedCi->displayLocation(),
            'group'                         => 'mine',
            'effective_service_center_id'   => $effScId,
            'effective_service_center_name' => $effScName,
            'effective_source'              => $effSource,
            'effective_support_level'       => $effScId !== null ? ($scMetaById[$effScId]['support_level'] ?? null) : null,
        ]);
    }
}

$cisByGroup = [
    'mine'     => [],
    'location' => [],
    'shared'   => [],
    'all'      => [],
];
$selectedCiPayload = null;
foreach ($selectableCis as $ciRow) {
    $grp = (string) ($ciRow['group'] ?? 'shared');
    if (!isset($cisByGroup[$grp])) {
        $grp = 'shared';
    }
    $cisByGroup[$grp][] = $ciRow;
    if ($selectedCi !== null && (int) ($ciRow['id'] ?? 0) === $selectedCi->id) {
        $selectedCiPayload = $ciRow;
    }
}

$primaryName = $currentUser !== null
    ? $currentUser->fullName()
    : trim((string) \App\Core\Session::get('user_name', ''));
if ($primaryName === '') {
    $primaryName = __('tickets.co_requesters.primary_self_fallback');
}
$primaryDepartment = $currentUser?->department ?? '';
$primaryEmail      = $currentUser !== null
    ? $currentUser->email
    : trim((string) \App\Core\Session::get('user_email', ''));
$primaryMetaParts = array_values(array_filter(
    [$primaryDepartment, $primaryEmail],
    static fn(string $v): bool => $v !== ''
));

$selectableCentersById = [];
foreach ($serviceCenters as $scCandidate) {
    $selectableCentersById[$scCandidate->id] = $scCandidate;
}
$hasSingleServiceCenter = count($serviceCenters) === 1;

// Vorbelegung nur bei genau einem wählbaren Service-Center oder einem vorab gewählten Bereich (?area=) mit Standard-SC;
// ab 2 wählbaren Centern muss bewusst ausgewählt werden, sofern weder CI noch Vorlage routen.
$initialSelectedSc = null;
$initialSelectedByArea = false;
if ($initialAreaId !== null && $intakeAreas !== []) {
    foreach ($intakeAreas as $areaCandidate) {
        if ($areaCandidate->id === $initialAreaId && $areaCandidate->defaultServiceCenterId !== null) {
            if (isset($selectableCentersById[$areaCandidate->defaultServiceCenterId])) {
                $initialSelectedSc = $selectableCentersById[$areaCandidate->defaultServiceCenterId];
                $initialSelectedByArea = true;
            }
            break;
        }
    }
}
if ($initialSelectedSc === null && $hasSingleServiceCenter) {
    $initialSelectedSc = $serviceCenters[0];
}

$initialEffectiveScId = (!empty($selectedCiPayload['effective_service_center_id']))
    ? (int) $selectedCiPayload['effective_service_center_id']
    : $initialSelectedSc?->id;
$initialEffectiveAllowCoReq = ($initialEffectiveScId !== null && isset($scMetaById[$initialEffectiveScId]))
    ? (bool) $scMetaById[$initialEffectiveScId]['allow_requester_co_req']
    : true;
$initialCenterAllowsCoReq = $isStaff || $initialEffectiveAllowCoReq;
$hasEditableCoReqFields   = !empty($activeUsers);
$coReqCardOpen            = $isStaff || ($hasEditableCoReqFields && $initialCenterAllowsCoReq);

$priorityBadgeMap = [
    Priority::P1_CRITICAL->value => 'badge-priority-p1',
    Priority::P2_HIGH->value     => 'badge-priority-p2',
    Priority::P3_MEDIUM->value   => 'badge-priority-p3',
    Priority::P4_LOW->value      => 'badge-priority-p4',
];
$priorityMeta = [];
foreach (Priority::cases() as $pCase) {
    $priorityMeta[$pCase->value] = [
        'label'      => $pCase->label(),
        'badgeClass' => $priorityBadgeMap[$pCase->value] ?? 'badge-neutral',
    ];
}
// Niedrigste Stufen für alle Rollen vorbelegen, damit bei Bedarf bewusst hochgestuft wird
$defaultImpact  = Impact::LOW;
$defaultUrgency = Urgency::LOW;
$initialPriority = Priority::fromImpactAndUrgency($defaultImpact, $defaultUrgency);
$initialPriorityBadgeClass = $priorityBadgeMap[$initialPriority->value] ?? 'badge-neutral';

$showCiPicker = $isCmdbModuleEnabled && $selectableCis !== [];
$showCmdbCard = $selectedCi !== null || $showCiPicker;

// Initiales Routing für Erst-Rendering berechnen (No-JS & Flash-Free)
$initialRoutingScName = $initialSelectedSc?->name;
$initialRoutingSource = $initialSelectedSc !== null
    ? ($initialSelectedByArea ? 'area' : 'manual')
    : 'required';
$initialHideManualSc  = false;
if ($selectedCiPayload !== null && !empty($selectedCiPayload['effective_service_center_id'])) {
    $initialRoutingScName = (string) ($selectedCiPayload['effective_service_center_name'] ?? '');
    $initialRoutingSource = (string) ($selectedCiPayload['effective_source'] ?? 'ci_first_level');
    $initialHideManualSc  = true;
}

$incidentTemplatesJson = json_encode(array_map(static function ($t) use ($scMetaById): array {
    $scId = $t->defaultServiceCenterId;
    return [
        'id'                           => $t->id,
        'name'                         => $t->name,
        'category'                     => $t->category,
        'intake_area_id'               => $t->intakeAreaId,
        'default_title_prefix'         => $t->defaultTitlePrefix,
        'default_description_template' => $t->defaultDescriptionTemplate,
        'default_impact'               => $t->defaultImpact->value,
        'default_urgency'              => $t->defaultUrgency->value,
        'default_service_center_id'    => $scId,
        'default_service_center_name'  => $scId !== null ? ($scMetaById[$scId]['name'] ?? null) : null,
    ];
}, $templates), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

$intakeAreasJson = json_encode(array_map(static fn($a): array => [
    'id'                        => $a->id,
    'slug'                      => $a->slug,
    'name'                      => $a->name,
    'ci_types'                  => $a->ciTypes,
    'default_service_center_id' => $a->defaultServiceCenterId,
    'default_service_center_name' => $a->defaultServiceCenterName
        ?? ($a->defaultServiceCenterId !== null ? ($scMetaById[$a->defaultServiceCenterId]['name'] ?? null) : null),
], $intakeAreas), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

$selectableCisJson = json_encode($selectableCis, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
$scMetaJson        = json_encode($scMetaById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
$priorityMetaJson  = json_encode($priorityMeta, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

$impactLabels = [];
foreach ($impacts as $impCase) {
    $impactLabels[$impCase->value] = $impCase->label();
}
$urgencyLabels = [];
foreach ($urgencies as $urgCase) {
    $urgencyLabels[$urgCase->value] = $urgCase->label();
}
$impactLabelsJson  = json_encode($impactLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
$urgencyLabelsJson = json_encode($urgencyLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

$ciGroupLabels = [
    'mine'     => __('tickets.create_incident.ci_group_mine'),
    'location' => __('tickets.create_incident.ci_group_location'),
    'shared'   => __('tickets.create_incident.ci_group_shared'),
    'all'      => __('tickets.create_incident.ci_group_all'),
];
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/tickets" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('tickets.common.back_to_overview') ?></a>
    </div>
</div>

<?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

<form method="post"
      action="/tickets/incident"
      enctype="multipart/form-data"
      class="ticket-create-form"
      data-ticket-create-form="incident"
      data-incident-templates="<?= e($incidentTemplatesJson ?: '[]') ?>"
      data-intake-areas="<?= e($intakeAreasJson ?: '[]') ?>"
      data-selectable-cis="<?= e($selectableCisJson ?: '[]') ?>"
      data-service-centers-meta="<?= e($scMetaJson ?: '{}') ?>"
      data-priority-meta="<?= e($priorityMetaJson ?: '{}') ?>"
      data-impact-labels="<?= e($impactLabelsJson ?: '{}') ?>"
      data-urgency-labels="<?= e($urgencyLabelsJson ?: '{}') ?>">
    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

    <div class="grid-ticket-detail">
        <!-- Linke Hauptspalte: Geführte 3-Stufen-Erfassung (Bereich / Vorlage & CI / Beschreibung) -->
        <div class="form-stack">
            <?php if ($intakeAreas !== []): ?>
                <section class="card intake-step-card" data-intake-step="1">
                    <div class="intake-step-header">
                        <span class="intake-step-num" aria-hidden="true">1</span>
                        <h3 class="intake-step-title"><?= _e('tickets.create_incident.step1_heading') ?></h3>
                    </div>

                    <div class="intake-area-grid" role="radiogroup" aria-label="<?= _e('tickets.create_incident.step1_heading') ?>">
                        <?php foreach ($intakeAreas as $area): ?>
                            <?php $isAreaSelected = ($initialAreaId !== null && $initialAreaId === $area->id); ?>
                            <label class="intake-area-card<?= $isAreaSelected ? ' is-selected' : '' ?>" data-intake-area-card="<?= (int) $area->id ?>">
                                <input type="radio"
                                       name="intake_area_id"
                                       value="<?= (int) $area->id ?>"
                                       data-intake-area-radio="true"
                                       <?= $isAreaSelected ? 'checked' : '' ?>>
                                <span class="intake-area-icon"><?= svg_icon($area->icon) ?></span>
                                <span class="intake-area-body">
                                    <span class="intake-area-name"><?= e($area->name) ?></span>
                                    <?php if ($area->description !== null && $area->description !== ''): ?>
                                        <span class="intake-area-desc"><?= e($area->description) ?></span>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card intake-step-card" data-intake-step="2">
                <div class="intake-step-header">
                    <span class="intake-step-num" aria-hidden="true"><?= $intakeAreas !== [] ? '2' : '1' ?></span>
                    <h3 class="intake-step-title"><?= _e('tickets.create_incident.step2_heading') ?></h3>
                </div>

                <div class="<?= ($templates !== [] && $showCiPicker) ? 'grid-two-col' : 'form-stack' ?>">
                    <?php if ($templates !== []): ?>
                        <div class="form-group mb-none">
                            <label for="template_selector" class="text-bold"><?= _e('tickets.create_incident.template_label') ?></label>
                            <select id="template_selector" name="template_id" class="form-control" data-searchable="true">
                                <option value=""><?= _e('tickets.create_incident.template_none') ?></option>
                                <?php foreach ($templates as $tmpl): ?>
                                    <option value="<?= (int) $tmpl->id ?>"
                                            data-intake-area-id="<?= $tmpl->intakeAreaId !== null ? (int) $tmpl->intakeAreaId : '' ?>"
                                            data-service-center-id="<?= $tmpl->defaultServiceCenterId !== null ? (int) $tmpl->defaultServiceCenterId : '' ?>">
                                        <?= e($tmpl->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-hint text-muted"><?= _e('tickets.create_incident.template_hint') ?></small>
                        </div>
                    <?php endif; ?>

                    <?php if ($showCiPicker): ?>
                        <div class="form-group mb-none">
                            <label for="incident_ci_id" class="text-bold"><?= _e('tickets.create_incident.select_ci_label') ?></label>
                            <select id="incident_ci_id" name="ci_id" class="form-control" data-searchable="true" data-cmdb-ci-select="true">
                                <option value=""><?= _e('tickets.create_incident.select_ci_none') ?></option>
                                <?php foreach (['mine', 'location', 'shared', 'all'] as $groupKey): ?>
                                    <?php if ($cisByGroup[$groupKey] === []) continue; ?>
                                    <optgroup label="<?= e($ciGroupLabels[$groupKey]) ?>">
                                        <?php foreach ($cisByGroup[$groupKey] as $ciOpt): ?>
                                            <?php
                                            $optId = (int) $ciOpt['id'];
                                            $optLabel = (string) $ciOpt['name'] . ' (' . (string) $ciOpt['ci_number'] . ')';
                                            if (!empty($ciOpt['location_path']) && $groupKey === 'location') {
                                                $optLabel .= ' – ' . (string) $ciOpt['location_path'];
                                            }
                                            ?>
                                            <option value="<?= $optId ?>"
                                                    data-ci-type="<?= e((string) ($ciOpt['type'] ?? '')) ?>"
                                                    data-ci-group="<?= e($groupKey) ?>"
                                                    <?= ($selectedCi !== null && $selectedCi->id === $optId) ? 'selected' : '' ?>>
                                                <?= e($optLabel) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-hint text-muted"><?= _e('tickets.create_incident.select_ci_hint') ?></small>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Live-Zuständigkeitsanzeige -->
                <?php
                $initialRoutingBadgeClass = $initialHideManualSc
                    ? 'badge-success'
                    : ($initialRoutingSource === 'required' ? 'badge-warning' : 'badge-info');
                $initialRoutingBadgeKey = $initialHideManualSc
                    ? 'tickets.create_incident.routing_badge_auto'
                    : ($initialRoutingSource === 'required'
                        ? 'tickets.create_incident.routing_badge_required'
                        : 'tickets.create_incident.routing_badge_manual');
                ?>
                <div id="incident-routing-banner" class="intake-routing-banner" role="status" aria-live="polite" data-routing-banner="true">
                    <div class="intake-routing-banner-main">
                        <?= svg_icon('git-branch', ['class' => 'icon']) ?>
                        <div class="intake-routing-banner-text">
                            <span class="text-xs text-muted" data-routing-reason="true">
                                <?php if ($initialRoutingSource === 'ci_first_level'): ?>
                                    <?= _e('tickets.create_incident.routing_reason_ci_first') ?>
                                <?php elseif ($initialRoutingSource === 'ci_second_level'): ?>
                                    <?= _e('tickets.create_incident.routing_reason_ci_second') ?>
                                <?php elseif ($initialRoutingSource === 'area'): ?>
                                    <?= _e('tickets.create_incident.routing_reason_area') ?>
                                <?php else: ?>
                                    <?= _e($isStaff ? 'tickets.create_incident.routing_reason_manual_staff' : 'tickets.create_incident.routing_reason_manual') ?>
                                <?php endif; ?>
                            </span>
                            <strong data-routing-target="true">
                                <?= $initialRoutingScName !== null && $initialRoutingScName !== ''
                                    ? e($initialRoutingScName)
                                    : _e('tickets.create_incident.routing_select_prompt') ?>
                            </strong>
                        </div>
                    </div>
                    <span class="badge <?= e($initialRoutingBadgeClass) ?>" data-routing-source-badge="true">
                        <?= _e($initialRoutingBadgeKey) ?>
                    </span>
                </div>

                <?php if (!empty($serviceCenters)): ?>
                    <?php $requireManualSc = !$initialHideManualSc && !$hasSingleServiceCenter; ?>
                    <div id="incident-manual-sc-wrap" class="form-group mb-none<?= $initialHideManualSc ? ' is-hidden' : '' ?>" data-manual-sc-wrap="true">
                        <label for="service_center_id" class="text-bold"><?= _e($isStaff ? 'tickets.create_incident.service_center_label_staff' : 'tickets.create_incident.service_center_label') ?></label>
                        <select id="service_center_id"
                                name="service_center_id"
                                class="form-control"
                                data-searchable="true"
                                data-single-service-center="<?= $hasSingleServiceCenter ? '1' : '0' ?>"
                                data-is-staff="<?= $isStaff ? '1' : '0' ?>"
                                <?= $requireManualSc ? 'required' : '' ?>>
                            <?php if (!$hasSingleServiceCenter): ?>
                                <option value="" <?= $initialSelectedSc === null ? 'selected' : '' ?>><?= _e('tickets.create_incident.service_center_placeholder') ?></option>
                            <?php endif; ?>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>"
                                        data-allow-co-requesters="<?= $sc->allowRequesterCoRequesters ? '1' : '0' ?>"
                                        data-support-level="<?= e($sc->supportLevel->value) ?>"
                                        <?= ($initialSelectedSc !== null && $sc->id === $initialSelectedSc->id) ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $isStaff ? ' · ' . e($sc->supportLevel->shortLabel()) : '' ?><?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$isStaff): ?>
                            <small class="form-hint text-muted"><?= _e('tickets.create_incident.service_center_first_level_hint') ?></small>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card intake-step-card" data-intake-step="3">
                <div class="intake-step-header">
                    <span class="intake-step-num" aria-hidden="true"><?= $intakeAreas !== [] ? '3' : '2' ?></span>
                    <h3 class="intake-step-title"><?= _e('tickets.create_incident.step3_heading') ?></h3>
                </div>

                <div class="form-group mb-none">
                    <label for="title"><?= _e('tickets.common.title_required') ?></label>
                    <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                           value="<?= e($initialTitle ?? '') ?>"
                           placeholder="<?= _e('tickets.create_incident.title_placeholder') ?>" autocomplete="off">
                    <div id="deflection-suggestions" class="mt-sm ticket-deflection-slot"></div>
                </div>

                <div class="form-group mb-none">
                    <label for="description"><?= _e('tickets.common.description_required') ?></label>
                    <textarea id="description" name="description" rows="8" class="form-control" required minlength="10"
                              placeholder="<?= _e('tickets.create_incident.description_placeholder') ?>"><?= e(!empty($initialDescription) ? $initialDescription : (!empty($initialTitle) ? $initialTitle : '')) ?></textarea>
                    <small class="text-muted ticket-create-field-hint">
                        <?= svg_icon('camera', ['class' => 'icon']) ?>
                        <span><?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_suffix') ?></span>
                    </small>
                </div>

                <div class="grid-two-col" data-objective-priority-questions="true">
                    <div class="form-group mb-none">
                        <label for="impact" class="text-bold"><?= _e('tickets.create_incident.objective_impact_label') ?></label>
                        <select id="impact" name="impact" class="form-control" required>
                            <option value="<?= e(Impact::LOW->value) ?>" <?= $defaultImpact === Impact::LOW ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_impact_low') ?></option>
                            <option value="<?= e(Impact::MEDIUM->value) ?>" <?= $defaultImpact === Impact::MEDIUM ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_impact_medium') ?></option>
                            <option value="<?= e(Impact::HIGH->value) ?>" <?= $defaultImpact === Impact::HIGH ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_impact_high') ?></option>
                            <option value="<?= e(Impact::CRITICAL->value) ?>" <?= $defaultImpact === Impact::CRITICAL ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_impact_critical') ?></option>
                        </select>
                    </div>

                    <div class="form-group mb-none">
                        <label for="urgency" class="text-bold"><?= _e('tickets.create_incident.objective_urgency_label') ?></label>
                        <select id="urgency" name="urgency" class="form-control" required>
                            <option value="<?= e(Urgency::LOW->value) ?>" <?= $defaultUrgency === Urgency::LOW ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_urgency_low') ?></option>
                            <option value="<?= e(Urgency::MEDIUM->value) ?>" <?= $defaultUrgency === Urgency::MEDIUM ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_urgency_medium') ?></option>
                            <option value="<?= e(Urgency::HIGH->value) ?>" <?= $defaultUrgency === Urgency::HIGH ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_urgency_high') ?></option>
                            <option value="<?= e(Urgency::CRITICAL->value) ?>" <?= $defaultUrgency === Urgency::CRITICAL ? 'selected' : '' ?>><?= _e('tickets.create_incident.objective_urgency_critical') ?></option>
                        </select>
                    </div>
                </div>
                <small class="form-hint text-muted"><?= _e('tickets.create_incident.objective_priority_help') ?></small>
            </section>
        </div>

        <!-- Rechte Seitenleiste: Identische Reihenfolge zur Bearbeitungssicht (F-115) -->
        <aside class="form-stack ticket-detail-sidebar">
            <!-- 1. Melder & Mitmelder -->
            <details class="card card-collapsible"
                     id="ticket-co-requesters-card"
                     data-co-requester-section="true"
                     data-is-staff="<?= $isStaff ? '1' : '0' ?>"
                     <?= $coReqCardOpen ? 'open' : '' ?>>
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong><?= _e('tickets.co_requesters.card_heading') ?></strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge badge-neutral" data-co-requester-count-badge="true">1</span>
                    </div>
                </summary>

                <div class="card-collapsible-content form-stack">
                    <div class="co-requester-list">
                        <div class="co-requester-item co-requester-item-primary"
                             data-primary-requester-card="true"
                             data-self-name="<?= e($primaryName) ?>"
                             data-self-department="<?= e($primaryDepartment) ?>"
                             data-self-email="<?= e($primaryEmail) ?>">
                            <div class="co-requester-item-info">
                                <div class="co-requester-item-name">
                                    <span data-primary-requester-name="true"><?= e($primaryName) ?></span>
                                    <span class="badge badge-info"><?= _e('tickets.co_requesters.primary_label') ?></span>
                                </div>
                                <div class="co-requester-item-meta<?= $primaryMetaParts === [] ? ' is-hidden' : '' ?>" data-primary-requester-meta="true">
                                    <?= e(implode(' · ', $primaryMetaParts)) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($hasEditableCoReqFields): ?>
                        <div class="form-stack" data-co-requester-controls="true">
                            <div class="form-group">
                                <label for="on_behalf_of_user_id"><?= _e('tickets.common.on_behalf_of_label') ?></label>
                                <select id="on_behalf_of_user_id" name="on_behalf_of_user_id" class="form-control" data-searchable="true">
                                    <option value=""><?= _e('tickets.common.on_behalf_of_self') ?></option>
                                    <?php foreach ($activeUsers as $uOpt): ?>
                                        <?php if ($uOpt->id === $currentUserId) continue; ?>
                                        <option value="<?= (int) $uOpt->id ?>"
                                                data-user-name="<?= e($uOpt->fullName()) ?>"
                                                data-user-department="<?= e($uOpt->department ?? '') ?>"
                                                data-user-email="<?= e($uOpt->email) ?>">
                                            <?= e($uOpt->fullName()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (!$isStaff): ?>
                                    <small class="text-muted"><?= _e('tickets.co_requesters.on_behalf_end_user_hint') ?></small>
                                <?php endif; ?>
                            </div>

                            <div class="form-group"
                                 data-co-requester-picker="true"
                                 data-max-co-requesters="20"
                                 data-current-user-id="<?= (int) $currentUserId ?>"
                                 data-is-staff="<?= $isStaff ? '1' : '0' ?>">
                                <label for="incident_co_requester_select"><?= _e('tickets.co_requesters.form_create_label') ?></label>
                                <div class="co-requester-picker-row">
                                    <select id="incident_co_requester_select" class="form-control" data-searchable="true" data-co-requester-select="true">
                                        <option value=""><?= _e('tickets.co_requesters.form_create_placeholder') ?></option>
                                        <?php foreach ($activeUsers as $uOpt): ?>
                                            <?php if ($uOpt->id === $currentUserId) continue; ?>
                                            <option value="<?= (int) $uOpt->id ?>"><?= e($uOpt->fullName()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-outline btn-sm" data-co-requester-add="true">
                                        <?= svg_icon('plus') ?> <?= _e('tickets.co_requesters.form_create_btn_add') ?>
                                    </button>
                                </div>
                                <div class="co-requester-chips is-hidden" data-co-requester-chips="true"></div>
                                <small class="text-muted"><?= _e('tickets.co_requesters.form_create_hint') ?></small>
                            </div>
                        </div>

                        <?php if (!$isStaff): ?>
                            <p class="text-muted ticket-create-sidebar-hint<?= $initialCenterAllowsCoReq ? ' is-hidden' : '' ?>" data-co-requester-restricted-hint="true">
                                <?= svg_icon('lock', ['class' => 'icon']) ?>
                                <span><?= _e('js.co_requesters.center_restricted_hint') ?></span>
                            </p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted ticket-create-sidebar-hint">
                            <?= svg_icon('info', ['class' => 'icon']) ?>
                            <span><?= _e('tickets.co_requesters.empty_list') ?></span>
                        </p>
                    <?php endif; ?>
                </div>
            </details>

            <!-- 2. Klassifizierung (Live-ITIL-Einwertung aus den beiden objektiven Fragen in Schritt 3) -->
            <details class="card card-collapsible" id="ticket-create-classification-card" open>
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong><?= _e('tickets.show.classification_heading') ?></strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge <?= e($initialPriorityBadgeClass) ?>" data-live-priority-badge="true"><?= e($initialPriority->label()) ?></span>
                    </div>
                </summary>

                <div class="card-collapsible-content form-stack">
                    <dl class="meta-list ticket-create-meta-list">
                        <dt><?= _e('tickets.show.meta_impact') ?></dt>
                        <dd data-live-impact-label="true"><?= e($defaultImpact->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_urgency') ?></dt>
                        <dd data-live-urgency-label="true"><?= e($defaultUrgency->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_priority') ?></dt>
                        <dd>
                            <span class="badge <?= e($initialPriorityBadgeClass) ?>" data-live-priority-badge="true"><?= e($initialPriority->label()) ?></span>
                        </dd>
                    </dl>
                    <small class="text-muted ticket-create-priority-help">
                        <?= _e('tickets.create_incident.classification_auto_hint') ?>
                    </small>
                </div>
            </details>

            <!-- 3. Verknüpfte Geräte / Systeme (CMDB-Spiegelung der Schritt-2-Auswahl) -->
            <?php if ($showCmdbCard): ?>
                <details class="card card-collapsible" id="ticket-linked-assets-card" <?= $selectedCi !== null ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.assets_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge <?= $selectedCi !== null ? 'badge-info' : 'badge-neutral' ?>" data-cmdb-count-badge="true"><?= $selectedCi !== null ? '1' : '0' ?></span>
                        </div>
                    </summary>

                    <div class="card-collapsible-content form-stack">
                        <ul class="attachment-list<?= $selectedCi === null ? ' is-hidden' : '' ?>" data-cmdb-selected-list="true">
                            <li class="attachment-item">
                                <div class="ticket-create-ci-info">
                                    <span class="attachment-link">
                                        <?= svg_icon('server') ?>
                                        <strong data-cmdb-selected-name="true"><?= e($selectedCi?->name ?? '') ?></strong>
                                    </span>
                                    <div class="text-muted text-sm text-mono" data-cmdb-selected-meta="true">
                                        <?= e($selectedCi?->ciNumber ?? '') ?>
                                        <?php if ($selectedCi?->assetTag): ?>
                                            · <?= e($selectedCi->assetTag) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($selectedCi !== null): ?>
                                    <span class="badge <?= e($selectedCi->status->badgeClass()) ?>" data-cmdb-selected-badge="true"><?= e($selectedCi->status->label()) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-info" data-cmdb-selected-badge="true"></span>
                                <?php endif; ?>
                            </li>
                        </ul>
                        <p class="text-muted text-sm mb-none<?= $selectedCi !== null ? ' is-hidden' : '' ?>" data-cmdb-empty-hint="true">
                            <?= _e('tickets.create_incident.cmdb_sidebar_empty') ?>
                        </p>
                    </div>
                </details>
            <?php endif; ?>

            <!-- 4. Dateianhänge -->
            <?php
            $attachmentInputId   = 'attachment';
            $attachmentPreviewId = 'description-screenshot-preview';
            $attachmentCardId    = 'ticket-create-attachments-card';
            require __DIR__ . '/partials/create_attachments_card.php';
            ?>
        </aside>
    </div>

    <!-- Schlanke Sticky-Aktionsleiste analog zur Bearbeitungssicht -->
    <div class="ticket-sticky-footer-wrap" id="ticket-create-action-bar-wrap">
        <div class="ticket-sticky-footer">
            <div class="ticket-sticky-bar">
                <div class="ticket-sticky-bar-primary ticket-create-sticky-context">
                    <span class="badge <?= e(TicketType::INCIDENT->badgeClass()) ?>"><?= e(TicketType::INCIDENT->shortLabel()) ?></span>
                    <span class="badge <?= e($initialPriorityBadgeClass) ?>" data-live-priority-badge="true"><?= e($initialPriority->label()) ?></span>
                    <?php if ($initialRoutingScName !== null && $initialRoutingScName !== ''): ?>
                        <span class="badge badge-neutral" data-live-routing-badge="true"><?= e($initialRoutingScName) ?></span>
                    <?php else: ?>
                        <span class="badge badge-neutral is-hidden" data-live-routing-badge="true"></span>
                    <?php endif; ?>
                </div>
                <div class="ticket-sticky-bar-secondary">
                    <a href="/tickets" class="btn btn-outline btn-sm"><?= _e('tickets.common.cancel') ?></a>
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.create_incident.btn_submit') ?></button>
                </div>
            </div>
        </div>
    </div>
</form>
