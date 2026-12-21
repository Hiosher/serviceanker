<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 */

$csrfToken = \App\Core\Session::getCsrfToken();
$canManageBlueprints = !is_revisor() && (\App\Core\Session::hasPermission('procurement.blueprint.manage') || \App\Core\Session::hasPermission('system.settings'));
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.blueprints_index.btn_back_procurements') ?>
        </a>
    </div>
    <?php if ($canManageBlueprints): ?>
    <div class="page-toolbar-right action-group">
        <a href="/admin/app-procurement/blueprints/create" class="btn btn-primary btn-sm">
            <?= svg_icon('plus') ?> <?= _e('procurement.blueprints_index.btn_new') ?>
        </a>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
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
                                    <div class="proc-toolbar-actions adm-bp-gates">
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
</div>
