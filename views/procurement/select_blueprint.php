<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.common.back_to_overview') ?>
        </a>
    </div>
</div>

<div class="proc-blueprint-grid">
    <?php foreach ($blueprints as $bp): ?>
        <?php
            $stageCount = count($bp->stagesDefinition);
            $gateCount = 0;
            foreach ($bp->stagesDefinition as $st) {
                $gateCount += count($st['gates'] ?? []);
            }
            $totalStages = $stageCount + 1;
            $totalGates = $gateCount + 3;
        ?>
        <div class="card proc-blueprint-card">
            <div class="card-body">
                <div style="display: flex; align-items: flex-start; gap: 0.85rem; margin-bottom: 0.85rem;">
                    <div class="proc-blueprint-icon">
                        <?= svg_icon($bp->icon !== '' ? $bp->icon : 'layers') ?>
                    </div>
                    <div>
                        <h2 class="mb-xs"><?= e($bp->name) ?></h2>
                        <span class="badge badge-neutral"><code><?= e($bp->slug) ?></code></span>
                    </div>
                </div>

                <p class="text-muted text-sm mb-none">
                    <?= e($bp->description ?? __('procurement.select_blueprint.default_description')) ?>
                </p>

                <div class="proc-blueprint-meta">
                    <span class="badge badge-info"><?= _e('procurement.select_blueprint.stages_badge', ['count' => $totalStages]) ?></span>
                    <span class="badge badge-neutral"><?= _e('procurement.select_blueprint.gates_badge', ['count' => $totalGates]) ?></span>
                </div>

                <a href="/app-procurement/create?blueprint_id=<?= e((string) $bp->id) ?>" class="btn btn-primary" style="width: 100%; justify-content: center;">
                    <?= _e('procurement.select_blueprint.btn_start') ?> <?= svg_icon('arrow-right') ?>
                </a>
            </div>
        </div>
    <?php endforeach; ?>
</div>
