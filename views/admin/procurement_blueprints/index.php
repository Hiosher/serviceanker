<?php
/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 */
?>
<div class="proc-toolbar">
    <a href="/app-procurement" class="btn btn-outline btn-sm">
        <?= svg_icon('arrow-left') ?> Zu den Beschaffungsverfahren
    </a>
    <a href="/admin/app-procurement/blueprints/create" class="btn btn-primary btn-sm">
        <?= svg_icon('plus') ?> Neue Prozessvorlage
    </a>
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
                        <td colspan="7" class="text-center text-muted">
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
                                <div style="display: flex; align-items: center; gap: 0.45rem;">
                                    <?= svg_icon($bp->icon ?: 'layers') ?>
                                    <a href="/admin/app-procurement/blueprints/<?= e((string) $bp->id) ?>/edit" class="ticket-title-link">
                                        <strong><?= e($bp->name) ?></strong>
                                    </a>
                                </div>
                                <?php if ($bp->description): ?>
                                    <div class="text-muted small mt-1"><?= e($bp->description) ?></div>
                                <?php endif; ?>
                                <?php if ($gateNames !== []): ?>
                                    <div class="proc-toolbar-actions mt-1">
                                        <?php foreach ($gateNames as $gName): ?>
                                            <span class="badge badge-neutral"><?= e($gName) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e($bp->slug) ?></code></td>
                            <td class="text-right"><?= e((string) count($bp->intakeFormSchema)) ?></td>
                            <td class="text-right"><?= e((string) $stageCount) ?></td>
                            <td class="text-right"><?= e((string) $gateCount) ?></td>
                            <td>
                                <?php if ($bp->isActive): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <form method="post" action="/admin/app-procurement/blueprints/<?= e((string) $bp->id) ?>/clone" style="display: inline; margin: 0;">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" title="Diese Prozessvorlage inklusive aller Phasen und Prüfschritte klonen">
                                        <?= svg_icon('copy') ?> Klonen
                                    </button>
                                </form>
                                <a href="/admin/app-procurement/blueprints/<?= e((string) $bp->id) ?>/edit" class="btn btn-outline btn-sm">
                                    <?= svg_icon('edit') ?> Bearbeiten
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
