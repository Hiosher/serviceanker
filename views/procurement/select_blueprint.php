<?php
/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 */
?>
<div class="mb-3 flex-between">
    <a href="/app-procurement" class="btn btn-outline btn-sm">&larr; Zurück zur Übersicht</a>
</div>

<div class="card mb-4">
    <div class="card-header">
        <h1 class="h3 mb-1">Prozess-Blueprint für die Anwendungsbeschaffung wählen</h1>
        <p class="text-muted mb-0">
            Jede Art von Software hat spezifische Anforderungen an Compliance, IT-Sicherheit, Datenschutz und Betriebsverantwortung. 
            Wählen Sie den passenden Prozess-Blueprint für Ihr Vorhaben, um mit dem standardisierten 4-Schritte-Assistenten zu starten.
        </p>
    </div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(320px, 1fr));gap:1.25rem;">
            <?php foreach ($blueprints as $bp): ?>
                <?php
                    $stageCount = count($bp->stagesDefinition);
                    $gateCount = 0;
                    foreach ($bp->stagesDefinition as $st) {
                        $gateCount += count($st['gates'] ?? []);
                    }
                    // Triage Phase 0 hinzurechnen
                    $totalStages = $stageCount + 1;
                    $totalGates = $gateCount + 3;
                ?>
                <div class="card h-100" style="border:1px solid var(--border-color,#e2e8f0);border-radius:10px;display:flex;flex-direction:column;justify-content:space-between;transition:box-shadow 0.2s ease, border-color 0.2s ease;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                    <div class="card-body" style="padding:1.5rem;">
                        <div style="display:flex;align-items:flex-start;gap:0.75rem;margin-bottom:1rem;">
                            <div style="width:48px;height:48px;border-radius:10px;background:var(--primary-subtle,#eff6ff);color:var(--primary,#2563eb);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <?= svg_icon($bp->icon !== '' ? $bp->icon : 'layers', ['style' => 'width:26px;height:26px;']) ?>
                            </div>
                            <div style="flex:1;">
                                <h2 class="h5" style="margin:0 0 0.25rem 0;font-weight:600;line-height:1.3;"><?= e($bp->name) ?></h2>
                                <span class="badge badge-secondary" style="font-size:0.75rem;">
                                    <?= $totalStages ?> Phasen &bull; <?= $totalGates ?> Gates
                                </span>
                            </div>
                        </div>

                        <p class="text-muted small mb-0" style="line-height:1.5;">
                            <?= e($bp->description ?? 'Standardisierter Beschaffungs- und Onboarding-Prozess mit automatisierter Fachbereichs-Governance.') ?>
                        </p>
                    </div>

                    <div class="card-footer" style="background:#fafafa;padding:1rem 1.5rem;border-top:1px solid var(--border-color,#e2e8f0);border-bottom-left-radius:10px;border-bottom-right-radius:10px;">
                        <a href="/app-procurement/create?blueprint_id=<?= $bp->id ?>" class="btn btn-primary btn-block" style="width:100%;text-align:center;display:block;">
                            Diesen Prozess starten &rarr;
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
