<?php
declare(strict_types=1);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/problems" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('problems.common.back_to_overview') ?></a>
    </div>
</div>

<?php if ($prefilledIncident !== null): ?>
    <div class="alert alert-info mb-md" style="display:flex;align-items:center;gap:0.6rem;">
        <?= svg_icon('info') ?>
        <div>
            <strong><?= _e('problems.create.prefill_title') ?></strong>
            <?= _e('problems.create.prefill_prefix') ?> <strong><?= e($prefilledIncident->ticketNumber) ?></strong> (<em><?= e($prefilledIncident->title) ?></em>) <?= _e('problems.create.prefill_suffix') ?>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="max-width:900px;">
    <div class="card-header">
        <h2 style="font-size:1rem;margin:0;"><?= _e('problems.create.card_title') ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="/problems" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <?php if ($prefilledIncident !== null): ?>
                <input type="hidden" name="incident_id" value="<?= e($prefilledIncident->id) ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="problem-title" style="font-weight:600;"><?= _e('problems.create.field_title') ?></label>
                <input type="text" id="problem-title" name="title" class="form-control" required minlength="3"
                       placeholder="<?= _e('problems.create.field_title_placeholder') ?>"
                       value="<?= e($prefilledIncident !== null ? __('problems.create.prefill_title_prefix', ['title' => $prefilledIncident->title]) : '') ?>">
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:1rem;">
                <div class="form-group">
                    <label for="service_center_id" style="font-weight:600;"><?= _e('problems.create.field_service_center') ?></label>
                    <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true" required>
                        <option value=""><?= _e('problems.common.select_placeholder') ?></option>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e($sc->id) ?>" <?= ($prefilledIncident !== null && $prefilledIncident->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="priority" style="font-weight:600;"><?= _e('problems.create.field_priority') ?></label>
                    <select id="priority" name="priority" class="form-control" required>
                        <?php foreach ($priorities as $prio): ?>
                            <option value="<?= e($prio->value) ?>" <?= ($prefilledIncident !== null && $prefilledIncident->priority === $prio) || ($prefilledIncident === null && $prio === \App\Enums\Priority::P3_MEDIUM) ? 'selected' : '' ?>>
                                <?= e($prio->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="assigned_user_id" style="font-weight:600;"><?= _e('problems.create.field_assignee') ?></label>
                    <select id="assigned_user_id" name="assigned_user_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('problems.create.field_assignee_none') ?></option>
                        <?php foreach ($assignableStaff as $staff): ?>
                            <option value="<?= e($staff->id) ?>">
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="description" style="font-weight:600;"><?= _e('problems.create.field_description') ?></label>
                <textarea id="description" name="description" rows="5" class="form-control" required minlength="5"
                          placeholder="<?= _e('problems.create.field_description_placeholder') ?>"><?= e($prefilledIncident !== null ? $prefilledIncident->description : '') ?></textarea>
            </div>

            <hr style="border:0;border-top:1px solid var(--border-color);margin:1.5rem 0;">
            <h3 style="font-size:0.95rem;margin:0 0 1rem 0;"><?= _e('problems.create.section_optional') ?></h3>

            <div class="form-group">
                <label for="root_cause" style="font-weight:600;"><?= _e('problems.create.field_root_cause') ?></label>
                <textarea id="root_cause" name="root_cause" rows="3" class="form-control"
                          placeholder="<?= _e('problems.create.field_root_cause_placeholder') ?>"></textarea>
            </div>

            <div class="form-group">
                <label for="workaround" style="font-weight:600;"><?= _e('problems.create.field_workaround') ?></label>
                <textarea id="workaround" name="workaround" rows="3" class="form-control"
                          placeholder="<?= _e('problems.create.field_workaround_placeholder') ?>"></textarea>
            </div>

            <?php if (!empty($assets)): ?>
                <div class="form-group">
                    <label for="ci_item_ids" style="font-weight:600;"><?= _e('problems.create.field_assets') ?></label>
                    <select id="ci_item_ids" name="ci_item_ids[]" class="form-control" multiple data-searchable="true">
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?= e($asset->id) ?>">
                                <?= e($asset->name) ?> (<?= e($asset->type->label()) ?>)<?= $asset->assetTag ? ' – ' . e($asset->assetTag) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted"><?= _e('problems.create.field_assets_help') ?></small>
                </div>
            <?php endif; ?>

            <div style="display:flex;justify-content:flex-end;gap:0.75rem;margin-top:1.5rem;">
                <a href="/problems" class="btn btn-outline"><?= _e('problems.common.cancel') ?></a>
                <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:0.4rem;">
                    <?= svg_icon('check') ?> <?= _e('problems.create.btn_submit') ?>
                </button>
            </div>
        </form>
    </div>
</div>
