<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var \App\DTOs\ImportPreviewResultDto|null $preview
 * @var string $activeTab
 */
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

$selectedTplId = (int) ($_GET['template_id'] ?? ($preview?->templateId ?? 0));
?>
<?php $canManageImportTemplates = !is_revisor() && \App\Core\Session::hasPermission('data.templates.manage'); ?>
<div class="card">
    <?php if ($canManageImportTemplates): ?>
    <div class="card-header flex-between flex-end">
        <div class="action-group">
            <a href="/data/templates/import" class="btn btn-outline btn-sm"><?= _e('admin_templates.data.import_wizard.btn_manage_templates') ?></a>
        </div>
    </div>
    <?php endif; ?>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <?php if ($preview === null): ?>
            <form method="post" action="/data/import/preview" enctype="multipart/form-data" class="form-stack">
                <?= \App\Core\Csrf::fields() ?>

                <div class="form-group">
                    <label for="template_id"><?= _e('admin_templates.data.import_wizard.step1_template') ?></label>
                    <select id="template_id" name="template_id" class="form-control" required>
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
