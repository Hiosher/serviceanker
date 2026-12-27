<?php
declare(strict_types=1);
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;

/**
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<string> $categories
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var \App\Models\ConfigurationItem|null $selectedCi
 * @var \App\Models\User|null $currentUser
 * @var bool|null $isCmdbModuleEnabled
 * @var string|null $initialTitle
 * @var string|null $initialDescription
 */

$templates           = $templates ?? [];
$serviceCenters      = $serviceCenters ?? [];
$selectedCi          = $selectedCi ?? null;
$activeUsers         = $activeUsers ?? [];
$availableCis        = $availableCis ?? [];
$isStaff             = !empty($isStaff);
$isCmdbModuleEnabled = isset($isCmdbModuleEnabled) ? (bool) $isCmdbModuleEnabled : is_module_enabled(\App\Enums\SystemModule::CMDB);
$currentUserId       = $currentUserId ?? (int) \App\Core\Session::get('user_id', 0);
$currentUser         = ($currentUser ?? null) instanceof \App\Models\User ? $currentUser : null;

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

$initialSelectedSc = null;
foreach ($serviceCenters as $scCandidate) {
    if ($scCandidate->slug === 'it') {
        $initialSelectedSc = $scCandidate;
        break;
    }
}
if ($initialSelectedSc === null && $serviceCenters !== []) {
    $initialSelectedSc = $serviceCenters[0];
}
$initialCenterAllowsCoReq = $isStaff || $initialSelectedSc === null || $initialSelectedSc->allowRequesterCoRequesters;
$hasEditableCoReqFields   = !empty($activeUsers);
$coReqCardOpen            = $isStaff || ($hasEditableCoReqFields && $initialCenterAllowsCoReq);

$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$baseRole = (string) \App\Core\Session::get('base_role', $roleSlug);
$isStaffForPriority = !is_revisor() && (
    \App\Core\Session::hasPermission('ticket.work')
    || in_array($roleSlug, ['admin', 'teamlead', 'agent', 'asset_manager'], true)
    || in_array($baseRole, ['admin', 'teamlead', 'agent', 'asset_manager'], true)
);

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
$initialPriority = $isStaffForPriority
    ? Priority::fromImpactAndUrgency(Impact::MEDIUM, Urgency::MEDIUM)
    : Priority::P4_LOW;
$initialPriorityBadgeClass = $priorityBadgeMap[$initialPriority->value] ?? 'badge-neutral';

$showCmdbCard = $selectedCi !== null || ($isCmdbModuleEnabled && !empty($availableCis));

$incidentTemplatesJson = json_encode(array_map(fn($t) => [
    'id'                           => $t->id,
    'name'                         => $t->name,
    'category'                     => $t->category,
    'default_title_prefix'         => $t->defaultTitlePrefix,
    'default_description_template' => $t->defaultDescriptionTemplate,
    'default_impact'               => $t->defaultImpact->value,
    'default_urgency'              => $t->defaultUrgency->value,
    'default_service_center_id'    => $t->defaultServiceCenterId,
], $templates), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

$priorityMetaJson = json_encode(
    $priorityMeta,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
);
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
      data-priority-meta="<?= e($priorityMetaJson ?: '{}') ?>">
    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

    <div class="grid-ticket-detail">
        <!-- Linke Hauptspalte: Vorlage, Betreff (+ Live-Deflection), Service-Center, Kategorie & Beschreibung -->
        <div class="form-stack">
            <section class="card form-stack">
                <?php if ($templates !== []): ?>
                    <div class="form-group template-picker-box">
                        <label for="template_selector" class="text-bold"><?= _e('tickets.create_incident.template_label') ?></label>
                        <select id="template_selector" class="form-control" data-searchable="true">
                            <option value=""><?= _e('tickets.create_incident.template_none') ?></option>
                            <?php foreach ($templates as $tmpl): ?>
                                <option value="<?= e($tmpl->id) ?>">[<?= e($tmpl->category) ?>] <?= e($tmpl->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="title"><?= _e('tickets.common.title_required') ?></label>
                    <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                           value="<?= e($initialTitle ?? '') ?>"
                           placeholder="<?= _e('tickets.create_incident.title_placeholder') ?>" autocomplete="off">
                    <div id="deflection-suggestions" class="mt-sm ticket-deflection-slot"></div>
                </div>

                <div class="<?= !empty($serviceCenters) ? 'grid-two-col' : '' ?>">
                    <?php if (!empty($serviceCenters)): ?>
                        <div class="form-group">
                            <label for="service_center_id"><?= _e('tickets.common.service_center') ?></label>
                            <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true">
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= e($sc->id) ?>"
                                            data-allow-co-requesters="<?= $sc->allowRequesterCoRequesters ? '1' : '0' ?>"
                                            <?= ($initialSelectedSc !== null && $sc->id === $initialSelectedSc->id) ? 'selected' : '' ?>>
                                        <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="category"><?= _e('tickets.common.category_required') ?></label>
                        <select id="category" name="category" class="form-control" data-searchable="true" required>
                            <?php if (!empty($structuredCategories)): ?>
                                <?php foreach ($structuredCategories as $scat): ?>
                                    <option value="<?= e($scat->name) ?>"
                                            data-global="<?= $scat->isGlobal ? '1' : '0' ?>"
                                            data-centers="<?= e(implode(',', $scat->serviceCenterIds)) ?>">
                                        <?= e($scat->name) ?><?= $scat->isGlobal ? _e('tickets.common.global_suffix') : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description"><?= _e('tickets.common.description_required') ?></label>
                    <textarea id="description" name="description" rows="8" class="form-control" required minlength="10"
                              placeholder="<?= _e('tickets.create_incident.description_placeholder') ?>"><?= e(!empty($initialDescription) ? $initialDescription : (!empty($initialTitle) ? $initialTitle : '')) ?></textarea>
                    <small class="text-muted ticket-create-field-hint">
                        <?= svg_icon('camera', ['class' => 'icon']) ?>
                        <span><?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_suffix') ?></span>
                    </small>
                </div>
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

            <!-- 2. Klassifizierung -->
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
                    <?php if (!$isStaffForPriority): ?>
                        <div class="form-group">
                            <label for="user_priority"><?= _e('tickets.create_incident.user_priority_label') ?></label>
                            <select id="user_priority" name="user_priority" class="form-control">
                                <option value="low" selected><?= _e('tickets.create_incident.user_priority_low') ?></option>
                                <option value="medium"><?= _e('tickets.create_incident.user_priority_medium') ?></option>
                                <option value="high"><?= _e('tickets.create_incident.user_priority_high') ?></option>
                                <option value="critical"><?= _e('tickets.create_incident.user_priority_critical') ?></option>
                            </select>
                            <small class="text-muted ticket-create-priority-help">
                                <?= _e('tickets.create_incident.user_priority_help') ?>
                            </small>
                            <input type="hidden" id="impact" name="impact" value="">
                            <input type="hidden" id="urgency" name="urgency" value="">
                        </div>
                    <?php else: ?>
                        <div class="form-group">
                            <label for="impact"><?= _e('tickets.common.impact_required') ?></label>
                            <select id="impact" name="impact" class="form-control" required>
                                <?php foreach ($impacts as $impact): ?>
                                    <option value="<?= e($impact->value) ?>" <?= $impact === Impact::MEDIUM ? 'selected' : '' ?>>
                                        <?= e($impact->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="urgency"><?= _e('tickets.common.urgency_required') ?></label>
                            <select id="urgency" name="urgency" class="form-control" required>
                                <?php foreach ($urgencies as $urgency): ?>
                                    <option value="<?= e($urgency->value) ?>" <?= $urgency === Urgency::MEDIUM ? 'selected' : '' ?>>
                                        <?= e($urgency->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
            </details>

            <!-- 3. Verknüpfte Geräte / Systeme (CMDB) -->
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
                        <?php if ($selectedCi !== null): ?>
                            <input type="hidden" name="ci_id" value="<?= e($selectedCi->id) ?>">
                            <ul class="attachment-list">
                                <li class="attachment-item">
                                    <div class="ticket-create-ci-info">
                                        <span class="attachment-link">
                                            <?= svg_icon('server') ?> <strong><?= e($selectedCi->name) ?></strong>
                                        </span>
                                        <div class="text-muted text-sm text-mono">
                                            <?= e($selectedCi->ciNumber) ?>
                                            <?php if ($selectedCi->assetTag): ?>
                                                · <?= e($selectedCi->assetTag) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <span class="badge <?= e($selectedCi->status->badgeClass()) ?>"><?= e($selectedCi->status->label()) ?></span>
                                </li>
                            </ul>
                        <?php elseif (!empty($availableCis)): ?>
                            <div class="form-group">
                                <label for="incident_ci_id"><?= _e('tickets.create_incident.select_ci_label') ?></label>
                                <select id="incident_ci_id" name="ci_id" class="form-control" data-searchable="true" data-cmdb-ci-select="true">
                                    <option value=""><?= _e('tickets.create_incident.select_ci_none') ?></option>
                                    <?php foreach ($availableCis as $ciOpt): ?>
                                        <option value="<?= (int) $ciOpt->id ?>"><?= e($ciOpt->ciNumber) ?> – <?= e($ciOpt->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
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
                </div>
                <div class="ticket-sticky-bar-secondary">
                    <a href="/tickets" class="btn btn-outline btn-sm"><?= _e('tickets.common.cancel') ?></a>
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.create_incident.btn_submit') ?></button>
                </div>
            </div>
        </div>
    </div>
</form>
