<?php
use App\Enums\Impact;
use App\Enums\Urgency;

/**
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<string> $categories
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var \App\Models\ConfigurationItem|null $selectedCi
 * @var string|null $initialTitle
 * @var string|null $initialDescription
 */

$templates = $templates ?? [];
$serviceCenters = $serviceCenters ?? [];
$selectedCi = $selectedCi ?? null;
$activeUsers = $activeUsers ?? [];
$availableCis = $availableCis ?? [];
$isStaff = !empty($isStaff);
$currentUserId = $currentUserId ?? (int) \App\Core\Session::get('user_id', 0);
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
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/tickets" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('tickets.common.back_to_overview') ?></a>
    </div>
</div>

<div class="card">
    <?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

    <form method="post" action="/tickets/incident" enctype="multipart/form-data" class="form-stack"
          data-incident-templates="<?= e($incidentTemplatesJson ?: '[]') ?>">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <?php if ($selectedCi !== null): ?>
            <input type="hidden" name="ci_id" value="<?= e($selectedCi->id) ?>">
            <div class="alert alert-info flex-between mb-md linked-ci-banner">
                <div>
                    <strong><?= _e('tickets.create_incident.linked_ci_label') ?></strong>
                    <span><?= e($selectedCi->name) ?> (<code><?= e($selectedCi->ciNumber) ?></code>)</span>
                    <?php if ($selectedCi->assetTag): ?>
                        <span class="badge badge-neutral text-mono" style="margin-left:0.4rem;"><?= e($selectedCi->assetTag) ?></span>
                    <?php endif; ?>
                </div>
                <span class="badge <?= e($selectedCi->status->badgeClass()) ?>"><?= e($selectedCi->status->label()) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($activeUsers) || ($selectedCi === null && !empty($availableCis))): ?>
            <div class="co-requester-section" data-co-requester-section="true">
                <div class="grid-two-col">
                    <?php if (!empty($activeUsers)): ?>
                        <div class="form-group">
                            <label for="on_behalf_of_user_id"><?= _e('tickets.common.on_behalf_of_label') ?></label>
                            <select id="on_behalf_of_user_id" name="on_behalf_of_user_id" class="form-control" data-searchable="true">
                                <option value=""><?= _e('tickets.common.on_behalf_of_self') ?></option>
                                <?php foreach ($activeUsers as $uOpt): ?>
                                    <?php if ($uOpt->id === $currentUserId) continue; ?>
                                    <option value="<?= (int) $uOpt->id ?>"><?= e($uOpt->fullName()) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!$isStaff): ?>
                                <small class="text-muted"><?= _e('tickets.co_requesters.on_behalf_end_user_hint') ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($activeUsers)): ?>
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
                            <div class="co-requester-chips d-none" data-co-requester-chips="true"></div>
                            <small class="text-muted"><?= _e('tickets.co_requesters.form_create_hint') ?></small>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (!$isStaff): ?>
                    <p class="text-muted d-none" data-co-requester-restricted-hint="true"><?= _e('js.co_requesters.center_restricted_hint') ?></p>
                <?php endif; ?>
                <?php if ($selectedCi === null && !empty($availableCis)): ?>
                    <div class="form-group">
                        <label for="incident_ci_id"><?= _e('tickets.create_incident.select_ci_label') ?></label>
                        <select id="incident_ci_id" name="ci_id" class="form-control" data-searchable="true">
                            <option value=""><?= _e('tickets.create_incident.select_ci_none') ?></option>
                            <?php foreach ($availableCis as $ciOpt): ?>
                                <option value="<?= (int) $ciOpt->id ?>"><?= e($ciOpt->ciNumber) ?> – <?= e($ciOpt->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($templates !== []): ?>
            <div class="form-group template-picker-box">
                <label for="template_selector" style="font-weight:600;"><?= _e('tickets.create_incident.template_label') ?></label>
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
            <div id="deflection-suggestions" class="mt-sm" style="display:none;"></div>
        </div>

        <?php if (!empty($serviceCenters)): ?>
            <div class="form-group">
                <label for="service_center_id"><?= _e('tickets.common.service_center') ?></label>
                <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true">
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= e($sc->id) ?>"
                                data-allow-co-requesters="<?= $sc->allowRequesterCoRequesters ? '1' : '0' ?>"
                                <?= $sc->slug === 'it' ? 'selected' : '' ?>>
                            <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="grid-two-col">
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

            <div class="form-group">
                <label for="attachment"><?= _e('tickets.common.attachment_label') ?></label>
                <input type="file" id="attachment" name="attachment" class="form-control"
                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
            </div>
        </div>

        <?php
        $roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
        $baseRole = (string) \App\Core\Session::get('base_role', $roleSlug);
        $isStaffForPriority = !is_revisor() && (
            \App\Core\Session::hasPermission('ticket.work')
            || in_array($roleSlug, ['admin', 'teamlead', 'agent', 'asset_manager'], true)
            || in_array($baseRole, ['admin', 'teamlead', 'agent', 'asset_manager'], true)
        );
        ?>
        <?php if (!$isStaffForPriority): ?>
            <div class="form-group">
                <label for="user_priority"><?= _e('tickets.create_incident.user_priority_label') ?></label>
                <select id="user_priority" name="user_priority" class="form-control">
                    <option value="low" selected><?= _e('tickets.create_incident.user_priority_low') ?></option>
                    <option value="medium"><?= _e('tickets.create_incident.user_priority_medium') ?></option>
                    <option value="high"><?= _e('tickets.create_incident.user_priority_high') ?></option>
                    <option value="critical"><?= _e('tickets.create_incident.user_priority_critical') ?></option>
                </select>
                <small class="text-muted d-block" style="font-size:0.85rem;margin-top:0.25rem;">
                    <?= _e('tickets.create_incident.user_priority_help') ?>
                </small>
                <input type="hidden" id="impact" name="impact" value="">
                <input type="hidden" id="urgency" name="urgency" value="">
            </div>
        <?php else: ?>
            <div class="grid-two-col">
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
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="description"><?= _e('tickets.common.description_required') ?></label>
            <textarea id="description" name="description" rows="6" class="form-control" required minlength="10"
                      placeholder="<?= _e('tickets.create_incident.description_placeholder') ?>"><?= e(!empty($initialDescription) ? $initialDescription : (!empty($initialTitle) ? $initialTitle : '')) ?></textarea>
            <div id="description-screenshot-preview" class="screenshot-preview-box"></div>
            <small class="text-muted d-block" style="font-size:0.8rem;margin-top:0.25rem;">
                <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> <?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_suffix') ?>
            </small>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary"><?= _e('tickets.create_incident.btn_submit') ?></button>
            <a href="/tickets" class="btn btn-outline"><?= _e('tickets.common.cancel') ?></a>
        </div>
    </form>
</div>

