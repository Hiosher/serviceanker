<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 */

$csrfToken = \App\Core\Session::getCsrfToken();
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zu den Beschaffungsverfahren
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/admin/app-procurement/blueprints/create" class="btn btn-primary btn-sm">
            <?= svg_icon('plus') ?> Neue Prozessvorlage
        </a>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Prozessvorlage</th>
                    <th>Kennung</th>
                    <th class="text-right">Fachfragen</th>
                    <th class="text-right">Phasen</th>
                    <th class="text-right">Prüfschritte</th>
                    <th>Status</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($blueprints === []): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">
                            Noch keine Prozessvorlagen vorhanden. Erstelle eine neue Vorlage über „Neue Prozessvorlage“.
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
                                    <a href="/admin/app-procurement/blueprints/<?= (int) $bp->id ?>/edit" class="ticket-title-link">
                                        <strong><?= e((string) $bp->name) ?></strong>
                                    </a>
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
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right adm-bp-actions-cell">
                                <div class="action-group">
                                    <form method="post" action="/admin/app-procurement/blueprints/<?= (int) $bp->id ?>/clone" class="inline-form">
                                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" title="Diese Prozessvorlage inklusive aller Phasen und Prüfschritte klonen">
                                            <?= svg_icon('copy') ?> Klonen
                                        </button>
                                    </form>
                                    <a href="/admin/app-procurement/blueprints/<?= (int) $bp->id ?>/edit" class="btn btn-outline btn-sm">
                                        <?= svg_icon('edit') ?> Bearbeiten
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
