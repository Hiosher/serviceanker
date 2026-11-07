<?php
/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 */
?>
<div class="mb-4 flex-between">
    <div>
        <h1 class="h2 mb-1">Prozess-Blueprints (Anwendungsbeschaffung)</h1>
        <p class="text-muted mb-0">
            Konfigurieren Sie mehrstufige Onboarding- und Prüfprozesse (Stages, parallele/sequenzielle Fach-Gates, dynamische Checklisten, KI-Dokumentenzuordnungen und PDF-Dossier-Einstellungen) flexibel über die Oberfläche.
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('layers') ?> Zu den Beschaffungsverfahren
        </a>
        <a href="/admin/app-procurement/blueprints/create" class="btn btn-primary btn-sm">
            <?= svg_icon('plus') ?> Neuer Prozess-Blueprint
        </a>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Blueprint &amp; Beschreibung</th>
                    <th>Slug</th>
                    <th>Intake-Felder</th>
                    <th>Phasen (Stages)</th>
                    <th>Prüf-Gates</th>
                    <th>Status</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($blueprints === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            Noch keine Prozess-Blueprints vorhanden. Erstellen Sie einen neuen Blueprint für Ihre Anwendungsbeschaffung.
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
                                <div class="font-weight-bold">
                                    <?= svg_icon($bp->icon ?: 'layers') ?>
                                    <a href="/admin/app-procurement/blueprints/<?= e((string) $bp->id) ?>/edit">
                                        <?= e($bp->name) ?>
                                    </a>
                                </div>
                                <?php if ($bp->description): ?>
                                    <div class="text-muted small mt-1"><?= e($bp->description) ?></div>
                                <?php endif; ?>
                                <?php if ($gateNames !== []): ?>
                                    <div class="mt-1" style="display:flex;gap:0.25rem;flex-wrap:wrap;">
                                        <?php foreach ($gateNames as $gName): ?>
                                            <span class="badge badge-secondary" style="font-size:0.72rem;"><?= e($gName) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e($bp->slug) ?></code></td>
                            <td><?= e((string) count($bp->intakeFormSchema)) ?> Felder</td>
                            <td><?= e((string) $stageCount) ?> Phasen</td>
                            <td><?= e((string) $gateCount) ?> Prüf-Gates</td>
                            <td>
                                <?php if ($bp->isActive): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Inaktiv</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <div class="d-flex gap-1" style="justify-content:flex-end;">
                                    <form method="post" action="/admin/app-procurement/blueprints/<?= e((string) $bp->id) ?>/clone" style="display:inline;margin:0;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" title="Diesen Blueprint inklusive aller Phasen, Gates und Checklisten in einen neuen Blueprint klonen">
                                            <?= svg_icon('copy') ?> Klonen
                                        </button>
                                    </form>
                                    <a href="/admin/app-procurement/blueprints/<?= e((string) $bp->id) ?>/edit" class="btn btn-outline btn-sm">
                                        <?= svg_icon('edit') ?> Prozess-Designer öffnen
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

