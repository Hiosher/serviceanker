<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var list<array{domain: \App\Enums\ImportExportDomain, domain_label: string, entity_type: string, entity_label: string}> $allowedImportTargets
 * @var bool $canSaveImportTemplate
 * @var string $wizardMode
 * @var \App\DTOs\QuickInspectResultDto|null $quickInspect
 * @var \App\DTOs\ImportPreviewResultDto|null $preview
 * @var string $activeTab
 */
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

$selectedTplId = (int) ($selectedTemplateId ?? ($preview?->templateId ?? 0));
$allowedImportTargets = $allowedImportTargets ?? [];
$canSaveImportTemplate = isset($canSaveImportTemplate) ? (bool) $canSaveImportTemplate : false;
$wizardMode = ($wizardMode ?? 'template') === 'quick' ? 'quick' : 'template';
$quickInspect = $quickInspect ?? null;
$canManageImportTemplates = !is_revisor() && \App\Core\Session::hasPermission('data.templates.manage');
?>
<div data-data-mgmt-root="true" data-import-wizard-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <?php require __DIR__ . '/partials/tabs.php'; ?>
        </div>
        <?php if ($canManageImportTemplates): ?>
            <div class="page-toolbar-right action-group">
                <a href="/data/templates/import" class="btn btn-outline btn-sm"><?= _e('admin_templates.data.import_wizard.btn_manage_templates') ?></a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-body">

        <?php if ($preview === null && $quickInspect === null): ?>
            <div class="data-mode-switch" role="tablist" aria-label="<?= _e('admin_templates.data.import_wizard.mode_switch_aria') ?>">
                <button type="button"
                        class="data-mode-btn <?= $wizardMode === 'template' ? 'is-active' : '' ?>"
                        data-wizard-mode-btn="template"
                        aria-selected="<?= $wizardMode === 'template' ? 'true' : 'false' ?>">
                    <?= svg_icon('layers') ?> <?= _e('admin_templates.data.import_wizard.mode_template') ?>
                </button>
                <button type="button"
                        class="data-mode-btn <?= $wizardMode === 'quick' ? 'is-active' : '' ?>"
                        data-wizard-mode-btn="quick"
                        aria-selected="<?= $wizardMode === 'quick' ? 'true' : 'false' ?>">
                    <?= svg_icon('upload') ?> <?= _e('admin_templates.data.import_wizard.mode_quick') ?>
                </button>
            </div>

            <div data-wizard-panel="template" class="<?= $wizardMode === 'template' ? '' : 'is-hidden' ?>">
                <?php if (empty($templates)): ?>
                    <p class="text-muted mb-none">
                        <?= _e('admin_templates.data.import_wizard.no_templates_hint') ?>
                    </p>
                <?php else: ?>
                    <form method="post" action="/data/import/preview" enctype="multipart/form-data" class="form-stack">
                        <?= \App\Core\Csrf::fields() ?>

                        <div class="form-group">
                            <label for="template_id"><?= _e('admin_templates.data.import_wizard.step1_template') ?></label>
                            <div class="flex-row gap-sm items-center">
                                <select id="template_id" name="template_id" class="form-control" data-sample-template-select="true" required>
                                    <option value=""><?= _e('admin_templates.data.common.select_template_ph') ?></option>
                                    <?php foreach ($templates as $tpl): ?>
                                        <option value="<?= (int) $tpl->id ?>" <?= ($selectedTplId === $tpl->id) ? 'selected' : '' ?>>
                                            <?= _e('admin_templates.data.import_wizard.template_option', [
                                                'domain' => $tpl->domain->label(),
                                                'name'   => $tpl->name,
                                                'format' => strtoupper($tpl->format->value),
                                                'count'  => count($tpl->fieldMappings),
                                            ]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <a href="<?= safe_href($selectedTplId > 0 ? '/data/sample?template_id=' . $selectedTplId : '#') ?>"
                                   id="btn-download-template-sample"
                                   class="btn btn-outline btn-sm cell-nowrap <?= $selectedTplId > 0 ? '' : 'is-hidden' ?>">
                                    <?= svg_icon('download') ?> <?= _e('admin_templates.data.quick.btn_download_sample') ?>
                                </a>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="import_file"><?= _e('admin_templates.data.import_wizard.step2_file') ?></label>
                            <input type="file" id="import_file" name="import_file" class="form-control" accept=".csv,.json" required>
                            <small class="text-muted"><?= _e('admin_templates.data.import_wizard.step2_hint') ?></small>
                        </div>

                        <div class="grid-two-col">
                            <div class="form-group mb-none">
                                <label for="mode"><?= _e('admin_templates.data.import_wizard.step3_mode') ?></label>
                                <select id="mode" name="mode" class="form-control">
                                    <?php foreach (ImportMode::cases() as $m): ?>
                                        <option value="<?= e($m->value) ?>" <?= ($m === ImportMode::UPSERT) ? 'selected' : '' ?>>
                                            <?= e($m->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted"><?= _e('admin_templates.data.import_wizard.step3_hint') ?></small>
                            </div>

                            <div class="form-group mb-none">
                                <label for="transaction_mode"><?= _e('admin_templates.data.import_wizard.step4_tx_mode') ?></label>
                                <select id="transaction_mode" name="transaction_mode" class="form-control">
                                    <?php foreach (ImportTransactionMode::cases() as $tm): ?>
                                        <option value="<?= e($tm->value) ?>" <?= ($tm === ImportTransactionMode::ROLLBACK_ON_ERROR) ? 'selected' : '' ?>>
                                            <?= e($tm->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted"><?= _e('admin_templates.data.import_wizard.step4_hint') ?></small>
                            </div>
                        </div>

                        <div class="form-actions-end">
                            <a href="<?= $canManageImportTemplates ? '/data/templates/import' : '/data/import' ?>" class="btn btn-outline"><?= _e('admin_templates.common.cancel') ?></a>
                            <button type="submit" class="btn btn-primary">
                                <?= svg_icon('search') ?>
                                <?= _e('admin_templates.data.import_wizard.btn_start_preview') ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div data-wizard-panel="quick" class="<?= $wizardMode === 'quick' ? '' : 'is-hidden' ?>">
                <?php if (empty($allowedImportTargets)): ?>
                    <p class="text-muted mb-none"><?= _e('admin_templates.data.messages.no_allowed_domains') ?></p>
                <?php else: ?>
                    <form method="post" action="/data/import/quick-inspect" enctype="multipart/form-data" class="form-stack">
                        <?= \App\Core\Csrf::fields() ?>

                        <div class="form-group">
                            <label for="quick_target_key"><?= _e('admin_templates.data.quick.step1_target') ?></label>
                            <div class="flex-row gap-sm items-center">
                                <select id="quick_target_key" name="target_key" class="form-control" data-quick-sample-target="true" required>
                                    <option value=""><?= _e('admin_templates.data.quick.select_target_ph') ?></option>
                                    <?php foreach ($allowedImportTargets as $target): ?>
                                        <?php $val = $target['domain']->value . ':' . $target['entity_type']; ?>
                                        <option value="<?= e($val) ?>">
                                            [<?= e($target['domain_label']) ?>] <?= e($target['entity_label']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <a href="#" id="btn-quick-sample-csv" class="btn btn-outline btn-sm cell-nowrap is-hidden">
                                    <?= svg_icon('download') ?> <?= _e('admin_templates.data.quick.btn_sample_csv') ?>
                                </a>
                                <a href="#" id="btn-quick-sample-json" class="btn btn-outline btn-sm cell-nowrap is-hidden">
                                    <?= svg_icon('download') ?> <?= _e('admin_templates.data.quick.btn_sample_json') ?>
                                </a>
                            </div>
                            <small class="form-hint"><?= _e('admin_templates.data.quick.step1_hint') ?></small>
                        </div>

                        <div class="form-group">
                            <label for="quick_import_file"><?= _e('admin_templates.data.import_wizard.step2_file') ?></label>
                            <input type="file" id="quick_import_file" name="import_file" class="form-control" accept=".csv,.json" required>
                            <small class="form-hint"><?= _e('admin_templates.data.quick.step2_hint') ?></small>
                        </div>

                        <div class="form-actions-end">
                            <button type="submit" class="btn btn-primary">
                                <?= svg_icon('search') ?> <?= _e('admin_templates.data.quick.btn_analyze_columns') ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

        <?php elseif ($quickInspect !== null): ?>
            <?php
            $qiTotalCols = count($quickInspect->suggestions);
            $qiMatchedTargets = [];
            foreach ($quickInspect->suggestions as $sugItem) {
                if ($sugItem->targetField !== null && $sugItem->targetField !== '') {
                    $qiMatchedTargets[$sugItem->targetField] = true;
                }
            }
            $qiMatchedCount = count($qiMatchedTargets);
            $qiMissingRequired = [];
            foreach ($quickInspect->availableFields as $fKey => $fMeta) {
                if (!empty($fMeta['required']) && !isset($qiMatchedTargets[$fKey])) {
                    $qiMissingRequired[] = $fMeta['label'] . ' (' . $fKey . ')';
                }
            }
            $qiIsLowMatch = $qiTotalCols > 0 && (
                $qiMatchedCount === 0
                || ($qiMatchedCount / $qiTotalCols) < 0.5
            );
            $qiSampleCsvUrl = '/data/sample?domain=' . rawurlencode($quickInspect->domain->value)
                . '&entity_type=' . rawurlencode($quickInspect->entityType)
                . '&format=csv';
            ?>
            <form method="post" action="/data/import/quick-preview" class="form-stack">
                <?= \App\Core\Csrf::fields() ?>
                <input type="hidden" name="staging_token" value="<?= e($quickInspect->stagingToken) ?>">
                <input type="hidden" name="domain" value="<?= e($quickInspect->domain->value) ?>">
                <input type="hidden" name="entity_type" value="<?= e($quickInspect->entityType) ?>">

                <div class="flex-between mb-md">
                    <div>
                        <h3 class="mt-none mb-xs"><?= _e('admin_templates.data.quick.mapping_heading', ['filename' => $quickInspect->filename]) ?></h3>
                        <div class="inline-cluster gap-sm">
                            <span class="badge badge-info">
                                <?= e($quickInspect->domain->label()) ?>: <?= e($quickInspect->entityLabel) ?>
                            </span>
                            <span class="badge <?= $qiIsLowMatch ? 'badge-warning' : 'badge-success' ?>">
                                <?= _e('admin_templates.data.quick.match_summary_badge', [
                                    'matched' => format_number($qiMatchedCount),
                                    'total'   => format_number($qiTotalCols),
                                ]) ?>
                            </span>
                            <small class="text-muted">
                                <?= e(strtoupper($quickInspect->format->value)) ?> &middot;
                                <?= _e('admin_templates.data.history.rows_total', ['count' => $quickInspect->totalRows, 'formatted' => format_number($quickInspect->totalRows)]) ?>
                            </small>
                        </div>
                    </div>
                    <div class="action-group">
                        <a href="<?= safe_href($qiSampleCsvUrl) ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('download') ?> <?= _e('admin_templates.data.quick.btn_sample_csv') ?>
                        </a>
                        <a href="/data/import?wizard_mode=quick" class="btn btn-outline btn-sm">
                            <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.data.import_wizard.btn_choose_new_file') ?>
                        </a>
                    </div>
                </div>

                <?php if ($qiIsLowMatch): ?>
                    <div class="alert alert-warning mb-md" role="status">
                        <strong><?= _e('admin_templates.data.quick.mismatch_warning_title') ?></strong>
                        <?= _e('admin_templates.data.quick.mismatch_warning_body', [
                            'matched'  => format_number($qiMatchedCount),
                            'total'    => format_number($qiTotalCols),
                            'filename' => $quickInspect->filename,
                            'domain'   => $quickInspect->domain->label(),
                            'entity'   => $quickInspect->entityLabel,
                        ]) ?>
                        <?php if ($qiMissingRequired !== []): ?>
                            <div class="mt-xs text-sm">
                                <strong><?= _e('admin_templates.data.quick.missing_required_label') ?></strong>
                                <?= e(implode(', ', $qiMissingRequired)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php elseif ($qiMissingRequired !== []): ?>
                    <div class="alert alert-warning mb-md" role="status">
                        <strong><?= _e('admin_templates.data.quick.missing_required_label') ?></strong>
                        <?= e(implode(', ', $qiMissingRequired)) ?>
                    </div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-hover table-sm mapping-table mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_templates.data.quick.th_file_column') ?></th>
                                <th><?= _e('admin_templates.data.quick.th_samples') ?></th>
                                <th><?= _e('admin_templates.data.quick.th_confidence') ?></th>
                                <th><?= _e('admin_templates.data.quick.th_target_field') ?></th>
                                <th><?= _e('admin_templates.data.template_form.th_default_value') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quickInspect->suggestions as $idx => $sug): ?>
                                <?php
                                $badgeClass = match ($sug->confidence) {
                                    'exact' => 'badge-success',
                                    'alias' => 'badge-info',
                                    'fuzzy' => 'badge-warning',
                                    default => 'badge-neutral',
                                };
                                $badgeKey = match ($sug->confidence) {
                                    'exact' => 'admin_templates.data.quick.conf_exact',
                                    'alias' => 'admin_templates.data.quick.conf_alias',
                                    'fuzzy' => 'admin_templates.data.quick.conf_fuzzy',
                                    default => 'admin_templates.data.quick.conf_none',
                                };
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($sug->sourceColumn) ?></strong>
                                        <input type="hidden" name="mappings[<?= (int) $idx ?>][source_column]" value="<?= e($sug->sourceColumn) ?>">
                                    </td>
                                    <td>
                                        <?php if ($sug->sampleValues === []): ?>
                                            <span class="text-muted text-sm">–</span>
                                        <?php else: ?>
                                            <div class="data-sample-values">
                                                <?php foreach ($sug->sampleValues as $sv): ?>
                                                    <span class="data-sample-chip" title="<?= e($sv) ?>"><?= e($sv) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($badgeClass) ?>"><?= _e($badgeKey) ?></span>
                                    </td>
                                    <td>
                                        <select name="mappings[<?= (int) $idx ?>][target_field]" class="form-control form-control-sm">
                                            <option value=""><?= _e('admin_templates.data.quick.ignore_column') ?></option>
                                            <?php foreach ($quickInspect->availableFields as $fKey => $fMeta): ?>
                                                <option value="<?= e($fKey) ?>" <?= ($sug->targetField === $fKey) ? 'selected' : '' ?>>
                                                    <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)<?= !empty($fMeta['required']) ? ' *' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="mappings[<?= (int) $idx ?>][default_value]" class="form-control form-control-sm" placeholder="<?= _e('admin_templates.common.optional') ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($quickInspect->suggestions);
                $tableFooterKey = 'data_quick_mapping';
                require dirname(__DIR__) . '/partials/table_footer.php';
                ?>

                <div class="data-grid-three">
                    <div class="form-group mb-none">
                        <label for="quick_matching_key"><?= _e('admin_templates.data.template_form.field_matching_key') ?></label>
                        <select id="quick_matching_key" name="matching_key" class="form-control">
                            <option value=""><?= _e('admin_templates.data.template_form.matching_key_none') ?></option>
                            <?php foreach ($quickInspect->availableFields as $fKey => $fMeta): ?>
                                <?php if (!empty($fMeta['is_identifier'])): ?>
                                    <option value="<?= e($fKey) ?>" <?= ($quickInspect->suggestedMatchingKey === $fKey) ? 'selected' : '' ?>>
                                        <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="quick_mode"><?= _e('admin_templates.data.import_wizard.step3_mode') ?></label>
                        <select id="quick_mode" name="mode" class="form-control">
                            <?php foreach (ImportMode::cases() as $m): ?>
                                <option value="<?= e($m->value) ?>" <?= ($m === ImportMode::UPSERT) ? 'selected' : '' ?>>
                                    <?= e($m->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="quick_tx_mode"><?= _e('admin_templates.data.import_wizard.step4_tx_mode') ?></label>
                        <select id="quick_tx_mode" name="transaction_mode" class="form-control">
                            <?php foreach (ImportTransactionMode::cases() as $tm): ?>
                                <option value="<?= e($tm->value) ?>" <?= ($tm === ImportTransactionMode::ROLLBACK_ON_ERROR) ? 'selected' : '' ?>>
                                    <?= e($tm->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if ($canSaveImportTemplate): ?>
                    <div class="data-subpanel">
                        <label class="irm-checkbox-label">
                            <input type="checkbox" name="save_as_template" value="1" data-save-template-toggle="quick-import-save-fields">
                            <span><?= _e('admin_templates.data.quick.save_as_import_template') ?></span>
                        </label>
                        <div id="quick-import-save-fields" class="grid-two-col mt-md is-hidden">
                            <div class="form-group mb-none">
                                <label for="quick_tpl_name"><?= _e('admin_templates.data.template_form.field_name') ?></label>
                                <input type="text" id="quick_tpl_name" name="template_name" class="form-control form-control-sm" placeholder="<?= e($quickInspect->entityLabel . ' Import') ?>">
                            </div>
                            <div class="form-group mb-none">
                                <label for="quick_tpl_desc"><?= _e('admin_templates.common.description') ?></label>
                                <input type="text" id="quick_tpl_desc" name="template_description" class="form-control form-control-sm" placeholder="<?= _e('admin_templates.data.template_form.field_description_ph') ?>">
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-actions-end">
                    <a href="/data/import?wizard_mode=quick" class="btn btn-outline"><?= _e('admin_templates.common.cancel') ?></a>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('search') ?> <?= _e('admin_templates.data.import_wizard.btn_start_preview') ?>
                    </button>
                </div>
            </form>

        <?php else: ?>
            <div>
                <div class="flex-between mb-lg">
                    <div>
                        <h3 class="mt-none mb-none"><?= _e('admin_templates.data.import_wizard.report_heading', ['filename' => $preview->filename]) ?></h3>
                        <small class="text-muted">
                            <?= _e('admin_templates.data.import_wizard.meta_template') ?> <strong><?= e($preview->templateName) ?></strong> (<?= e($preview->domain) ?> / <?= e($preview->entityType) ?>) |
                            <?= _e('admin_templates.data.import_wizard.meta_strategy') ?> <strong><?= e($preview->mode->label()) ?></strong> |
                            <?= _e('admin_templates.data.import_wizard.meta_transaction') ?> <strong><?= e($preview->transactionMode->label()) ?></strong>
                        </small>
                    </div>
                    <a href="/data/import" class="btn btn-outline btn-sm">
                        <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.data.import_wizard.btn_choose_new_file') ?>
                    </a>
                </div>

                <div class="import-stats-grid">
                    <div class="import-stat-card">
                        <div class="import-stat-value"><?= e(format_number($preview->totalRows)) ?></div>
                        <div class="import-stat-label text-muted"><?= _e('admin_templates.data.import_wizard.stat_total_rows') ?></div>
                    </div>
                    <div class="import-stat-card import-stat-success">
                        <div class="import-stat-value"><?= e(format_number($preview->insertCount)) ?></div>
                        <div class="import-stat-label"><?= _e('admin_templates.data.import_wizard.stat_new') ?></div>
                    </div>
                    <div class="import-stat-card import-stat-warning">
                        <div class="import-stat-value"><?= e(format_number($preview->updateCount)) ?></div>
                        <div class="import-stat-label"><?= _e('admin_templates.data.import_wizard.stat_update') ?></div>
                    </div>
                    <div class="import-stat-card">
                        <div class="import-stat-value text-muted"><?= e(format_number($preview->skipCount)) ?></div>
                        <div class="import-stat-label text-muted"><?= _e('admin_templates.data.import_wizard.stat_skipped') ?></div>
                    </div>
                    <div class="import-stat-card <?= $preview->errorCount > 0 ? 'import-stat-danger' : '' ?>">
                        <div class="import-stat-value <?= $preview->errorCount === 0 ? 'text-muted' : '' ?>"><?= e(format_number($preview->errorCount)) ?></div>
                        <div class="import-stat-label <?= $preview->errorCount === 0 ? 'text-muted' : '' ?>"><?= _e('admin_templates.data.import_wizard.stat_errors') ?></div>
                    </div>
                </div>

                <?php if ($preview->errorCount > 0 && $preview->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR): ?>
                    <div class="alert alert-error mb-lg">
                        <strong><?= _e('admin_templates.data.import_wizard.error_alert_title') ?></strong> <?= _e('admin_templates.data.import_wizard.error_alert_body') ?>
                    </div>
                <?php endif; ?>

                <h4><?= _e('admin_templates.data.import_wizard.sample_heading', ['count' => count($preview->sampleRows)]) ?></h4>
                <div class="import-preview-scroll">
                    <table class="table table-hover table-sm mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_templates.data.import_wizard.th_row') ?></th>
                                <th><?= _e('admin_templates.data.import_wizard.th_action') ?></th>
                                <th><?= _e('admin_templates.data.import_wizard.th_identifier') ?></th>
                                <th><?= _e('admin_templates.data.import_wizard.th_status_note') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview->sampleRows as $row): ?>
                                <tr>
                                    <td><strong>#<?= (int) $row->rowNumber ?></strong></td>
                                    <td>
                                        <?php if ($row->action === 'insert'): ?>
                                            <span class="badge badge-success"><?= _e('admin_templates.data.import_wizard.action_insert') ?></span>
                                        <?php elseif ($row->action === 'update'): ?>
                                            <span class="badge badge-warning"><?= _e('admin_templates.data.import_wizard.action_update') ?></span>
                                        <?php elseif ($row->action === 'skip'): ?>
                                            <span class="badge badge-neutral"><?= _e('admin_templates.data.import_wizard.action_skip') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-danger"><?= _e('admin_templates.data.import_wizard.action_error') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <code><?= e($row->identifierValue ?: '–') ?></code>
                                    </td>
                                    <td>
                                        <?php if (!empty($row->errors)): ?>
                                            <span class="text-danger"><?= e(implode('; ', $row->errors)) ?></span>
                                        <?php else: ?>
                                            <span class="text-success"><?= _e('admin_templates.data.import_wizard.status_valid') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <form method="post" action="/data/import/execute" class="import-execute-bar">
                    <?= \App\Core\Csrf::fields() ?>
                    <input type="hidden" name="staging_token" value="<?= e($preview->stagingToken) ?>">
                    <input type="hidden" name="template_id" value="<?= (int) $preview->templateId ?>">
                    <input type="hidden" name="mode" value="<?= e($preview->mode->value) ?>">
                    <input type="hidden" name="transaction_mode" value="<?= e($preview->transactionMode->value) ?>">

                    <div>
                        <strong><?= _e('admin_templates.data.import_wizard.ready_label') ?></strong>
                        <?php if ($preview->canExecute): ?>
                            <?= _e('admin_templates.data.import_wizard.ready_records', ['count' => $preview->insertCount + $preview->updateCount]) ?>
                        <?php else: ?>
                            <?= _e('admin_templates.data.import_wizard.blocked_message') ?>
                        <?php endif; ?>
                    </div>

                    <div class="action-group">
                        <a href="/data/import" class="btn btn-outline"><?= _e('admin_templates.common.cancel') ?></a>
                        <button type="submit" class="btn btn-primary" <?= !$preview->canExecute ? 'disabled' : '' ?>>
                            <?= svg_icon('check') ?>
                            <?= _e('admin_templates.data.import_wizard.btn_execute') ?>
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        </div>
    </div>
</div>
