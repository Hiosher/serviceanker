<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 * @var string|null $activeTab
 * @var bool|null $canManagePdf
 * @var array<string, mixed>|null $procurementPdfSettings
 */

$csrfToken = \App\Core\Session::getCsrfToken();
$canManageBlueprints = !is_revisor() && (\App\Core\Session::hasPermission('procurement.blueprint.manage') || \App\Core\Session::hasPermission('system.settings'));
$canManagePdfSettings = !is_revisor() && \App\Core\Session::hasPermission('system.settings') && ($canManagePdf ?? true);
$activeTab = (($activeTab ?? 'blueprints') === 'pdf' && $canManagePdfSettings) ? 'pdf' : 'blueprints';
$pdfSettings = is_array($procurementPdfSettings ?? null) ? $procurementPdfSettings : [
    'document_title'    => __('admin_settings.procurement.default_title'),
    'document_subtitle' => __('admin_settings.procurement.default_subtitle'),
    'footer_text'       => __('admin_settings.procurement.default_footer'),
];
$totalBlueprints = isset($totalBlueprints) ? (int) $totalBlueprints : count($blueprints);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.blueprints_index.btn_back_procurements') ?>
        </a>
        <span class="badge badge-neutral"><?= _e('procurement.blueprints_index.count_badge', ['count' => $totalBlueprints]) ?></span>
    </div>
    <?php if ($canManageBlueprints && $activeTab === 'blueprints'): ?>
    <div class="page-toolbar-right action-group">
        <a href="/admin/app-procurement/blueprints/create" class="btn btn-primary btn-sm">
            <?= svg_icon('plus') ?> <?= _e('procurement.blueprints_index.btn_new') ?>
        </a>
    </div>
    <?php endif; ?>
</div>

<?php if ($canManagePdfSettings): ?>
<div class="orders-tabs-nav mb-lg">
    <a href="/admin/app-procurement/blueprints?tab=blueprints" class="orders-tab-link <?= $activeTab === 'blueprints' ? 'active' : '' ?>">
        <?= svg_icon('layers') ?> <?= _e('procurement.blueprints_index.tab_blueprints', ['count' => $totalBlueprints]) ?>
    </a>
    <a href="/admin/app-procurement/blueprints?tab=pdf" class="orders-tab-link <?= $activeTab === 'pdf' ? 'active' : '' ?>">
        <?= svg_icon('file-text') ?> <?= _e('procurement.blueprints_index.tab_pdf') ?>
    </a>
</div>
<?php endif; ?>

<?php if ($activeTab === 'pdf' && $canManagePdfSettings): ?>
<div class="card">
    <div class="card-body">
        <form method="post" action="/admin/settings/procurement-pdf" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend><?= _e('admin_settings.procurement.legend') ?></legend>

                <div class="form-group">
                    <label for="pdf_document_title"><?= _e('admin_settings.procurement.title_label') ?></label>
                    <input type="text" id="pdf_document_title" name="document_title" class="form-control"
                           value="<?= e((string) ($pdfSettings['document_title'] ?? '')) ?>" required
                           placeholder="<?= _e('admin_settings.procurement.title_placeholder') ?>">
                </div>

                <div class="form-group">
                    <label for="pdf_document_subtitle"><?= _e('admin_settings.procurement.subtitle_label') ?></label>
                    <input type="text" id="pdf_document_subtitle" name="document_subtitle" class="form-control"
                           value="<?= e((string) ($pdfSettings['document_subtitle'] ?? '')) ?>" required
                           placeholder="<?= _e('admin_settings.procurement.subtitle_placeholder') ?>">
                </div>

                <div class="form-group mb-none">
                    <label for="pdf_footer_text"><?= _e('admin_settings.procurement.footer_label') ?></label>
                    <input type="text" id="pdf_footer_text" name="footer_text" class="form-control"
                           value="<?= e((string) ($pdfSettings['footer_text'] ?? '')) ?>" required
                           placeholder="<?= _e('admin_settings.procurement.footer_placeholder') ?>">
                    <small class="form-hint">
                        <?= _e('admin_settings.procurement.footer_hint_before') ?> <code>{request_number}</code> <?= _e('admin_settings.procurement.footer_hint_after') ?>
                    </small>
                </div>
            </fieldset>

            <div class="flex-between">
                <a href="/admin/app-procurement/blueprints?tab=pdf" class="btn btn-outline"><?= _e('admin_settings.common.reset') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= _e('admin_settings.procurement.save_btn') ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php else: ?>
<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('procurement.blueprints_index.col_blueprint') ?></th>
                    <th><?= _e('procurement.blueprints_index.col_slug') ?></th>
                    <th class="text-right"><?= _e('procurement.blueprints_index.col_questions') ?></th>
                    <th class="text-right"><?= _e('procurement.blueprints_index.col_stages') ?></th>
                    <th class="text-right"><?= _e('procurement.blueprints_index.col_gates') ?></th>
                    <th><?= _e('procurement.blueprints_index.col_status') ?></th>
                    <th class="text-right"><?= _e('procurement.blueprints_index.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($blueprints === []): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">
                            <?= _e('procurement.blueprints_index.empty') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($blueprints as $bp): ?>
                        <?php
                        $stageCount = count($bp->stagesDefinition);
                        $gateCount = 0;
                        $gateNames = [];
                        foreach ($bp->stagesDefinition as $st) {
                            $stGates = is_array($st['gates'] ?? null) ? $st['gates'] : [];
                            $gateCount += count($stGates);
                            foreach ($stGates as $g) {
                                $gateNames[] = (string) ($g['title'] ?? $g['gate_key'] ?? '');
                            }
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="adm-bp-title-row">
                                    <?= svg_icon((string) ($bp->icon ?: 'layers')) ?>
                                    <?php if ($canManageBlueprints): ?>
                                        <a href="/admin/app-procurement/blueprints/<?= (int) $bp->id ?>/edit" class="ticket-title-link">
                                            <strong><?= e((string) $bp->name) ?></strong>
                                        </a>
                                    <?php else: ?>
                                        <strong><?= e((string) $bp->name) ?></strong>
                                    <?php endif; ?>
                                </div>
                                <?php if ($bp->description): ?>
                                    <div class="text-muted adm-bp-desc"><?= e((string) $bp->description) ?></div>
                                <?php endif; ?>
                                <?php if ($gateNames !== []): ?>
                                    <div class="action-group adm-bp-gates">
                                        <?php foreach ($gateNames as $gName): ?>
                                            <span class="badge badge-neutral"><?= e((string) $gName) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e((string) $bp->slug) ?></code></td>
                            <td class="text-right"><?= (int) count($bp->intakeFormSchema) ?></td>
                            <td class="text-right"><?= (int) $stageCount ?></td>
                            <td class="text-right"><?= (int) $gateCount ?></td>
                            <td>
                                <?php if ($bp->isActive): ?>
                                    <span class="badge badge-success"><?= _e('procurement.common.status_active') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('procurement.common.status_inactive') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right adm-bp-actions-cell">
                                <?php if ($canManageBlueprints): ?>
                                    <div class="action-group">
                                        <form method="post" action="/admin/app-procurement/blueprints/<?= (int) $bp->id ?>/clone" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" title="<?= _e('procurement.blueprints_index.btn_clone_title') ?>">
                                                <?= svg_icon('copy') ?> <?= _e('procurement.blueprints_index.btn_clone') ?>
                                            </button>
                                        </form>
                                        <a href="/admin/app-procurement/blueprints/<?= (int) $bp->id ?>/edit" class="btn btn-outline btn-sm">
                                            <?= svg_icon('edit') ?> <?= _e('procurement.common.edit') ?>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted"><?= _e('admin.common.read_only') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($blueprints);
    require __DIR__ . '/../../partials/pagination.php';
    ?>
</div>
<?php endif; ?>
