<?php
declare(strict_types=1);

use App\Enums\DataPackageFormat;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

/**
 * @var list<array{order: int, key: string, domain: \App\Enums\ImportExportDomain, domain_label: string, entity_type: string, entity_label: string, allowed: bool}> $exportCatalog
 * @var list<array{order: int, key: string, domain: \App\Enums\ImportExportDomain, domain_label: string, entity_type: string, entity_label: string, allowed: bool}> $importCatalog
 * @var list<array{key: string, target_keys: list<string>, allowed_target_keys: list<string>, blocked_count: int}> $exportPresets
 * @var bool $canExportAny
 * @var bool $canImportAny
 * @var string $packageMode
 * @var \App\DTOs\DataPackagePreviewResultDto|null $packagePreview
 * @var string $activeTab
 */

$exportCatalog = $exportCatalog ?? [];
$importCatalog = $importCatalog ?? [];
$exportPresets = $exportPresets ?? [];
$canExportAny = (bool) ($canExportAny ?? false);
$canImportAny = (bool) ($canImportAny ?? false);
$packageMode = ($packageMode ?? 'export') === 'import' ? 'import' : 'export';
$packagePreview = $packagePreview ?? null;

$groupedExportCatalog = [];
foreach ($exportCatalog as $item) {
    $dKey = $item['domain']->value;
    if (!isset($groupedExportCatalog[$dKey])) {
        $groupedExportCatalog[$dKey] = [
            'domain_label' => $item['domain_label'],
            'items'        => [],
        ];
    }
    $groupedExportCatalog[$dKey]['items'][] = $item;
}

$initialPreset = null;
foreach ($exportPresets as $pr) {
    if ($pr['allowed_target_keys'] !== []) {
        $initialPreset = $pr;
        break;
    }
}
$initialSelectedSet = [];
if ($initialPreset !== null) {
    foreach ($initialPreset['allowed_target_keys'] as $k) {
        $initialSelectedSet[$k] = true;
    }
} else {
    foreach ($exportCatalog as $item) {
        if ($item['allowed']) {
            $initialSelectedSet[$item['key']] = true;
        }
    }
}
$initialSampleUrl = '/data/packages/sample?format=zip'
    . ($initialPreset !== null
        ? '&preset=' . rawurlencode($initialPreset['key'])
        : ($initialSelectedSet !== [] ? '&targets=' . rawurlencode(implode(',', array_keys($initialSelectedSet))) : ''));
?>
<div data-data-mgmt-root="true" data-packages-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <?php require __DIR__ . '/partials/tabs.php'; ?>
        </div>
        <?php if ($packagePreview !== null): ?>
            <div class="page-toolbar-right action-group">
                <a href="/data/packages?package_mode=import" class="btn btn-outline btn-sm">
                    <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.data.packages.btn_new_upload') ?>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-body">
            <?php if ($packagePreview === null): ?>
                <div class="data-mode-switch" role="tablist" aria-label="<?= _e('admin_templates.data.packages.mode_switch_aria') ?>">
                    <?php if ($canExportAny): ?>
                        <button type="button"
                                class="data-mode-btn <?= $packageMode === 'export' ? 'is-active' : '' ?>"
                                data-package-mode-btn="export"
                                aria-selected="<?= $packageMode === 'export' ? 'true' : 'false' ?>">
                            <?= svg_icon('download') ?> <?= _e('admin_templates.data.packages.mode_export') ?>
                        </button>
                    <?php endif; ?>
                    <?php if ($canImportAny): ?>
                        <button type="button"
                                class="data-mode-btn <?= $packageMode === 'import' ? 'is-active' : '' ?>"
                                data-package-mode-btn="import"
                                aria-selected="<?= $packageMode === 'import' ? 'true' : 'false' ?>">
                            <?= svg_icon('upload') ?> <?= _e('admin_templates.data.packages.mode_import') ?>
                        </button>
                    <?php endif; ?>
                </div>

                <?php if ($canExportAny): ?>
                    <div data-package-panel="export" class="<?= $packageMode === 'export' ? '' : 'is-hidden' ?>">
                        <form method="post" action="/data/packages/export" class="form-stack" id="data-package-export-form">
                            <?= \App\Core\Csrf::fields() ?>
                            <input type="hidden" name="preset_key" id="package_preset_key" value="<?= e($initialPreset['key'] ?? '') ?>">

                            <div class="form-group mb-none">
                                <label><?= _e('admin_templates.data.packages.presets_heading') ?></label>
                                <div class="data-preset-grid">
                                    <?php foreach ($exportPresets as $preset): ?>
                                        <?php
                                        $pKey = $preset['key'];
                                        $isPresetDisabled = $preset['allowed_target_keys'] === [];
                                        $isInitialActive = $initialPreset !== null && $initialPreset['key'] === $pKey;
                                        ?>
                                        <button type="button"
                                                class="data-preset-card <?= $isInitialActive ? 'is-active' : '' ?>"
                                                data-package-preset="<?= e($pKey) ?>"
                                                data-preset-targets="<?= e(implode(',', $preset['allowed_target_keys'])) ?>"
                                                <?= $isPresetDisabled ? 'disabled' : '' ?>>
                                            <span class="data-preset-title"><?= _e('admin_templates.data.packages.preset_' . $pKey . '_title') ?></span>
                                            <span class="data-preset-desc"><?= _e('admin_templates.data.packages.preset_' . $pKey . '_desc') ?></span>
                                            <span class="inline-cluster gap-xs mt-xs">
                                                <span class="badge <?= $isPresetDisabled ? 'badge-neutral' : 'badge-info' ?>">
                                                    <?= _e('admin_templates.data.packages.preset_count', [
                                                        'allowed' => format_number(count($preset['allowed_target_keys'])),
                                                        'total'   => format_number(count($preset['target_keys'])),
                                                    ]) ?>
                                                </span>
                                                <?php if ($preset['blocked_count'] > 0): ?>
                                                    <span class="badge badge-warning">
                                                        <?= _e('admin_templates.data.packages.preset_restricted', ['count' => format_number($preset['blocked_count'])]) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-none">
                                    <label for="package_format"><?= _e('admin_templates.data.packages.field_format') ?></label>
                                    <select id="package_format" name="format" class="form-control" data-package-format-select="true">
                                        <?php foreach (DataPackageFormat::cases() as $fmt): ?>
                                            <option value="<?= e($fmt->value) ?>"><?= e($fmt->label()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-hint"><?= _e('admin_templates.data.packages.field_format_hint') ?></small>
                                </div>
                                <div class="form-group mb-none">
                                    <label><?= _e('admin_templates.data.packages.selection_summary_label') ?></label>
                                    <div class="data-subpanel flex-between items-center">
                                        <span class="badge badge-info" data-package-selected-count="true">
                                            <?= _e('admin_templates.data.packages.selected_targets_count', ['count' => format_number(count($initialSelectedSet))]) ?>
                                        </span>
                                        <div class="action-group">
                                            <button type="button" class="btn btn-xs btn-outline" data-package-targets-toggle="all"><?= _e('admin_templates.data.quick.btn_select_all') ?></button>
                                            <button type="button" class="btn btn-xs btn-outline" data-package-targets-toggle="none"><?= _e('admin_templates.data.quick.btn_select_none') ?></button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="data-subpanel">
                                <div class="flex-between mb-sm">
                                    <h4 class="mt-none mb-none"><?= _e('admin_templates.data.packages.targets_heading') ?></h4>
                                    <small class="text-muted"><?= _e('admin_templates.data.packages.topology_hint') ?></small>
                                </div>
                                <div class="data-package-domains-grid">
                                    <?php foreach ($groupedExportCatalog as $dGroup): ?>
                                        <div class="data-package-domain-group">
                                            <div class="data-package-domain-title"><?= e($dGroup['domain_label']) ?></div>
                                            <div class="form-stack gap-xs">
                                                <?php foreach ($dGroup['items'] as $item): ?>
                                                    <?php
                                                    $isChecked = $item['allowed'] && isset($initialSelectedSet[$item['key']]);
                                                    ?>
                                                    <label class="irm-checkbox-label">
                                                        <input type="checkbox"
                                                               name="target_keys[]"
                                                               value="<?= e($item['key']) ?>"
                                                               data-package-target-cb="true"
                                                               <?= $isChecked ? 'checked' : '' ?>
                                                               <?= !$item['allowed'] ? 'disabled' : '' ?>>
                                                        <span class="data-package-order-pill">#<?= (int) $item['order'] ?></span>
                                                        <span class="<?= !$item['allowed'] ? 'text-muted' : '' ?>">
                                                            <?= e($item['entity_label']) ?>
                                                            <?php if (!$item['allowed']): ?>
                                                                <span class="badge badge-neutral"><?= _e('admin_templates.data.packages.badge_locked') ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="form-actions-end">
                                <a href="<?= safe_href($initialSampleUrl) ?>"
                                   id="btn-download-sample-package"
                                   class="btn btn-outline <?= $initialSelectedSet === [] ? 'is-hidden' : '' ?>">
                                    <?= svg_icon('download') ?> <?= _e('admin_templates.data.packages.btn_download_sample') ?>
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <?= svg_icon('package') ?> <?= _e('admin_templates.data.packages.btn_export_package') ?>
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canImportAny): ?>
                    <div data-package-panel="import" class="<?= $packageMode === 'import' ? '' : 'is-hidden' ?>">
                        <form method="post" action="/data/packages/preview" enctype="multipart/form-data" class="form-stack">
                            <?= \App\Core\Csrf::fields() ?>

                            <div class="form-group">
                                <label for="package_file"><?= _e('admin_templates.data.packages.field_package_file') ?></label>
                                <input type="file" id="package_file" name="package_file" class="form-control" accept=".zip,.json" required>
                                <small class="form-hint"><?= _e('admin_templates.data.packages.field_package_file_hint') ?></small>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-none">
                                    <label for="pkg_import_mode"><?= _e('admin_templates.data.import_wizard.step3_mode') ?></label>
                                    <select id="pkg_import_mode" name="mode" class="form-control">
                                        <?php foreach (ImportMode::cases() as $m): ?>
                                            <option value="<?= e($m->value) ?>" <?= ($m === ImportMode::UPSERT) ? 'selected' : '' ?>>
                                                <?= e($m->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-hint"><?= _e('admin_templates.data.import_wizard.step3_hint') ?></small>
                                </div>

                                <div class="form-group mb-none">
                                    <label for="pkg_tx_mode"><?= _e('admin_templates.data.import_wizard.step4_tx_mode') ?></label>
                                    <select id="pkg_tx_mode" name="transaction_mode" class="form-control">
                                        <?php foreach (ImportTransactionMode::cases() as $tm): ?>
                                            <option value="<?= e($tm->value) ?>" <?= ($tm === ImportTransactionMode::ROLLBACK_ON_ERROR) ? 'selected' : '' ?>>
                                                <?= e($tm->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-hint"><?= _e('admin_templates.data.packages.tx_mode_hint') ?></small>
                                </div>
                            </div>

                            <div class="form-actions-end">
                                <button type="submit" class="btn btn-primary">
                                    <?= svg_icon('search') ?> <?= _e('admin_templates.data.packages.btn_start_dry_run') ?>
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div>
                    <div class="flex-between mb-lg">
                        <div>
                            <h3 class="mt-none mb-xs"><?= _e('admin_templates.data.packages.preview_heading', ['filename' => $packagePreview->filename]) ?></h3>
                            <div class="inline-cluster gap-sm">
                                <span class="badge badge-info"><?= e(strtoupper($packagePreview->format->value)) ?></span>
                                <span class="badge badge-neutral">
                                    <?= _e('admin_templates.data.packages.preview_entities_badge', ['count' => format_number($packagePreview->totalEntities)]) ?>
                                </span>
                                <small class="text-muted">
                                    <?= _e('admin_templates.data.import_wizard.meta_strategy') ?> <strong><?= e($packagePreview->mode->label()) ?></strong> &middot;
                                    <?= _e('admin_templates.data.import_wizard.meta_transaction') ?> <strong><?= e($packagePreview->transactionMode->label()) ?></strong>
                                    <?php if (!empty($packagePreview->manifestMeta['exported_at'])): ?>
                                        &middot; <?= _e('admin_templates.data.packages.meta_exported_at') ?> <code><?= e((string) $packagePreview->manifestMeta['exported_at']) ?></code>
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </div>

                    <div class="import-stats-grid">
                        <div class="import-stat-card">
                            <div class="import-stat-value"><?= e(format_number($packagePreview->totalRows)) ?></div>
                            <div class="import-stat-label text-muted"><?= _e('admin_templates.data.import_wizard.stat_total_rows') ?></div>
                        </div>
                        <div class="import-stat-card import-stat-success">
                            <div class="import-stat-value"><?= e(format_number($packagePreview->insertCount)) ?></div>
                            <div class="import-stat-label"><?= _e('admin_templates.data.import_wizard.stat_new') ?></div>
                        </div>
                        <div class="import-stat-card import-stat-warning">
                            <div class="import-stat-value"><?= e(format_number($packagePreview->updateCount)) ?></div>
                            <div class="import-stat-label"><?= _e('admin_templates.data.import_wizard.stat_update') ?></div>
                        </div>
                        <div class="import-stat-card">
                            <div class="import-stat-value text-muted"><?= e(format_number($packagePreview->skipCount)) ?></div>
                            <div class="import-stat-label text-muted"><?= _e('admin_templates.data.import_wizard.stat_skipped') ?></div>
                        </div>
                        <div class="import-stat-card <?= ($packagePreview->errorCount > 0 || $packagePreview->unauthorizedEntityCount > 0) ? 'import-stat-danger' : '' ?>">
                            <div class="import-stat-value <?= ($packagePreview->errorCount === 0 && $packagePreview->unauthorizedEntityCount === 0) ? 'text-muted' : '' ?>">
                                <?= e(format_number($packagePreview->errorCount)) ?>
                            </div>
                            <div class="import-stat-label <?= ($packagePreview->errorCount === 0 && $packagePreview->unauthorizedEntityCount === 0) ? 'text-muted' : '' ?>">
                                <?= _e('admin_templates.data.import_wizard.stat_errors') ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($packagePreview->unauthorizedEntityCount > 0): ?>
                        <div class="alert alert-error mb-lg" role="alert">
                            <strong><?= _e('admin_templates.data.packages.unauthorized_alert_title') ?></strong>
                            <?= _e('admin_templates.data.packages.unauthorized_alert_body', ['count' => format_number($packagePreview->unauthorizedEntityCount)]) ?>
                        </div>
                    <?php elseif ($packagePreview->errorCount > 0 && $packagePreview->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR): ?>
                        <div class="alert alert-error mb-lg" role="alert">
                            <strong><?= _e('admin_templates.data.import_wizard.error_alert_title') ?></strong>
                            <?= _e('admin_templates.data.packages.error_alert_body') ?>
                        </div>
                    <?php endif; ?>

                    <h4 class="mb-sm"><?= _e('admin_templates.data.packages.table_heading') ?></h4>
                    <div data-table-fullscreen-card="true" data-fs-key="data_package_preview">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_templates.data.packages.th_order') ?></th>
                                    <th><?= _e('admin_templates.data.packages.th_entity') ?></th>
                                    <th><?= _e('admin_templates.data.packages.th_source') ?></th>
                                    <th><?= _e('admin_templates.data.templates_import.th_identifier') ?></th>
                                    <th class="text-right"><?= _e('admin_templates.data.packages.th_rows') ?></th>
                                    <th><?= _e('admin_templates.data.packages.th_counts') ?></th>
                                    <th><?= _e('admin_templates.data.import_wizard.th_status_note') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($packagePreview->entities as $ent): ?>
                                    <tr>
                                        <td><span class="data-package-order-pill">#<?= (int) $ent->orderIndex ?></span></td>
                                        <td>
                                            <div><strong><?= e($ent->entityLabel) ?></strong></div>
                                            <small class="text-muted"><?= e($ent->domain->label()) ?> (<code><?= e($ent->entityType) ?></code>)</small>
                                        </td>
                                        <td><code class="text-xs"><?= e($ent->sourceFile) ?></code></td>
                                        <td><?= $ent->matchingKey !== null ? '<code>' . e($ent->matchingKey) . '</code>' : '<span class="text-muted">–</span>' ?></td>
                                        <td class="text-right"><strong><?= e(format_number($ent->totalRows)) ?></strong></td>
                                        <td>
                                            <?php if (!$ent->authorized): ?>
                                                <span class="badge badge-danger"><?= _e('admin_templates.data.packages.badge_forbidden') ?></span>
                                            <?php else: ?>
                                                <div class="inline-cluster gap-xs">
                                                    <span class="badge badge-success">+<?= e(format_number($ent->insertCount)) ?></span>
                                                    <span class="badge badge-warning">~<?= e(format_number($ent->updateCount)) ?></span>
                                                    <span class="badge badge-neutral">=<?= e(format_number($ent->skipCount)) ?></span>
                                                    <?php if ($ent->errorCount > 0): ?>
                                                        <span class="badge badge-danger">!<?= e(format_number($ent->errorCount)) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($ent->blockingErrors !== []): ?>
                                                <span class="text-danger text-sm"><?= e(implode('; ', $ent->blockingErrors)) ?></span>
                                            <?php elseif ($ent->errorCount > 0): ?>
                                                <?php
                                                $errRows = array_values(array_filter(
                                                    $ent->sampleRows,
                                                    static fn(\App\DTOs\ImportRowPreviewDto $r): bool => $r->action === 'error'
                                                ));
                                                ?>
                                                <div class="text-danger text-sm">
                                                    <?php foreach (array_slice($errRows, 0, 5) as $er): ?>
                                                        <div><strong>#<?= (int) $er->rowNumber ?>:</strong> <?= e(implode('; ', $er->errors)) ?></div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-success text-sm"><?= _e('admin_templates.data.import_wizard.status_valid') ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                        <?php
                        $tableFooterTotal = count($packagePreview->entities);
                        $tableFooterKey = 'data_package_preview';
                        require dirname(__DIR__) . '/partials/table_footer.php';
                        ?>
                    </div>

                    <form method="post" action="/data/packages/execute" class="import-execute-bar mt-lg">
                        <?= \App\Core\Csrf::fields() ?>
                        <input type="hidden" name="staging_token" value="<?= e($packagePreview->stagingToken) ?>">
                        <input type="hidden" name="mode" value="<?= e($packagePreview->mode->value) ?>">
                        <input type="hidden" name="transaction_mode" value="<?= e($packagePreview->transactionMode->value) ?>">

                        <div>
                            <strong><?= _e('admin_templates.data.import_wizard.ready_label') ?></strong>
                            <?php if ($packagePreview->canExecute): ?>
                                <?= _e('admin_templates.data.packages.ready_summary', [
                                    'entities' => format_number($packagePreview->totalEntities),
                                    'records'  => format_number($packagePreview->insertCount + $packagePreview->updateCount),
                                ]) ?>
                            <?php else: ?>
                                <?= _e('admin_templates.data.import_wizard.blocked_message') ?>
                            <?php endif; ?>
                        </div>

                        <div class="action-group">
                            <a href="/data/packages?package_mode=import" class="btn btn-outline"><?= _e('admin_templates.common.cancel') ?></a>
                            <button type="submit" class="btn btn-primary" <?= !$packagePreview->canExecute ? 'disabled' : '' ?>>
                                <?= svg_icon('check') ?> <?= _e('admin_templates.data.packages.btn_execute_package') ?>
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
