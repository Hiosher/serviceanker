<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var array<string, mixed> $graph
 * @var array<string, mixed> $blastRadius
 */
$nodesJson = json_encode($graph['nodes'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$edgesJson = json_encode($graph['edges'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$typeLabelsMap = [];
foreach (($ciTypes ?? \App\Enums\CiType::cases()) as $ciTypeCase) {
    $typeLabelsMap[$ciTypeCase->value] = $ciTypeCase->label();
}
$statusLabelsMap = [];
foreach (\App\Enums\CiStatus::cases() as $ciStatusCase) {
    $statusLabelsMap[$ciStatusCase->value] = $ciStatusCase->label();
}
$typeLabelsJson = json_encode($typeLabelsMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$statusLabelsJson = json_encode($statusLabelsMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div id="topology-root"
     data-nodes="<?= e((string) $nodesJson) ?>"
     data-edges="<?= e((string) $edgesJson) ?>"
     data-type-labels="<?= e((string) $typeLabelsJson) ?>"
     data-status-labels="<?= e((string) $statusLabelsJson) ?>">
    <div class="card mb-lg">
        <div class="card-header flex-between">
            <span class="badge badge-neutral text-mono"><?= e($ci->ciNumber) ?></span>
            <div class="action-group">
                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.topology.btn_back_ci') ?></a>
                <?php if (\App\Core\Session::hasPermission('cmdb.drift_view') || \App\Core\Session::hasPermission('cmdb.drift_manage')): ?>
                    <a href="/cmdb/drifts?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_drifts') ?></a>
                <?php endif; ?>
                <button type="button" class="btn btn-primary btn-sm" data-topology-zoom="reset"><?= _e('cmdb.topology.btn_center_view') ?></button>
            </div>
        </div>

        <div class="card-body">
            <div class="cmdb-kpi-grid mt-none">
                <div class="cmdb-kpi-box">
                    <small class="text-muted"><?= _e('cmdb.topology.kpi_total_impact') ?></small>
                    <div class="cmdb-kpi-value <?= (int) $blastRadius['total_impacted_count'] > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= _e('cmdb.topology.kpi_cis_unit', ['count' => (int) $blastRadius['total_impacted_count']]) ?>
                    </div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-danger text-bold"><?= _e('cmdb.topology.kpi_impacted_services') ?></small>
                    <div class="cmdb-kpi-value text-danger"><?= (int) count($blastRadius['impacted_services']) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-warning text-bold"><?= _e('cmdb.topology.kpi_impacted_apps') ?></small>
                    <div class="cmdb-kpi-value text-warning"><?= (int) count($blastRadius['impacted_applications']) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-muted text-bold"><?= _e('cmdb.topology.kpi_impacted_infra') ?></small>
                    <div class="cmdb-kpi-value"><?= (int) count($blastRadius['impacted_infrastructure']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="cmdb-topology-grid">
        <div class="card">
            <div class="card-header flex-between">
                <h3><?= _e('cmdb.topology.graph_title') ?></h3>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-xs" data-topology-zoom="in" title="<?= _e('cmdb.topology.zoom_in_title') ?>">+</button>
                    <button type="button" class="btn btn-outline btn-xs" data-topology-zoom="out" title="<?= _e('cmdb.topology.zoom_out_title') ?>">&minus;</button>
                </div>
            </div>
            <div class="topology-canvas-wrap">
                <svg id="topology-svg" class="topology-svg" viewBox="0 0 900 500">
                    <defs>
                        <marker id="arrow" viewBox="0 0 10 10" refX="28" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                            <path d="M 0 0 L 10 5 L 0 10 z" class="topology-arrow-muted" />
                        </marker>
                        <marker id="arrow-active" viewBox="0 0 10 10" refX="28" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                            <path d="M 0 0 L 10 5 L 0 10 z" class="topology-arrow-active" />
                        </marker>
                    </defs>
                    <g id="viewport-g">
                        <g id="edges-layer"></g>
                        <g id="nodes-layer"></g>
                    </g>
                </svg>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><?= _e('cmdb.topology.inspector_title') ?></h3>
            </div>
            <div id="node-inspector" class="card-body">
                <small class="text-muted"><?= _e('cmdb.topology.inspector_hint') ?></small>
                <div id="inspector-content" style="display: none;" class="mt-lg">
                    <h4 id="insp-name" class="mt-none"></h4>
                    <div class="action-group mb-lg">
                        <span id="insp-number" class="badge badge-neutral"></span>
                        <span id="insp-type" class="badge badge-info"></span>
                        <span id="insp-status" class="badge badge-neutral"></span>
                    </div>
                    <div><strong><?= _e('cmdb.topology.inspector_ip') ?></strong> <span id="insp-ip" class="text-muted text-mono"></span></div>
                    <div><strong><?= _e('cmdb.topology.inspector_location') ?></strong> <span id="insp-loc" class="text-muted"></span></div>
                    <div id="insp-drift-warning" class="alert alert-warning mt-lg mb-none" style="display: none;">
                        <strong><?= _e('cmdb.topology.inspector_drift_prefix') ?></strong> <?= _e('cmdb.topology.inspector_drift_text') ?>
                    </div>
                    <div class="mt-lg">
                        <a id="insp-link" href="#" class="btn btn-outline btn-sm btn-block"><?= _e('cmdb.topology.inspector_open_ci') ?> <?= svg_icon('arrow-right') ?></a>
                    </div>
                </div>
            </div>

            <hr class="section-divider">

            <div class="card-body">
                <h4><?= _e('cmdb.topology.impacted_services_title') ?></h4>
                <?php if (empty($blastRadius['impacted_services'])): ?>
                    <small class="text-muted"><?= _e('cmdb.topology.no_impacted_services') ?></small>
                <?php else: ?>
                    <ul class="topology-impacted-list">
                        <?php foreach ($blastRadius['impacted_services'] as $svc): ?>
                            <li class="topology-impacted-item">
                                <div>
                                    <a href="/cmdb/<?= (int) $svc['id'] ?>" class="text-bold text-danger">
                                        <?= e((string) $svc['name']) ?>
                                    </a>
                                    <div><small class="text-muted text-mono"><?= e((string) $svc['ci_number']) ?></small></div>
                                </div>
                                <span class="badge badge-danger"><?= _e('cmdb.topology.level_badge', ['distance' => (int) $svc['distance']]) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <hr class="section-divider">

                <h4><?= _e('cmdb.topology.impacted_apps_title') ?></h4>
                <?php if (empty($blastRadius['impacted_applications'])): ?>
                    <small class="text-muted"><?= _e('cmdb.topology.no_impacted_apps') ?></small>
                <?php else: ?>
                    <ul class="topology-impacted-list">
                        <?php foreach ($blastRadius['impacted_applications'] as $appCi): ?>
                            <li class="topology-impacted-item">
                                <div>
                                    <a href="/cmdb/<?= (int) $appCi['id'] ?>" class="text-bold">
                                        <?= e((string) $appCi['name']) ?>
                                    </a>
                                    <div><small class="text-muted text-mono"><?= e((string) $appCi['ci_number']) ?></small></div>
                                </div>
                                <span class="badge badge-warning"><?= _e('cmdb.topology.level_badge', ['distance' => (int) $appCi['distance']]) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <hr class="section-divider">

                <h4><?= _e('cmdb.topology.impacted_infra_title') ?></h4>
                <?php if (empty($blastRadius['impacted_infrastructure'])): ?>
                    <small class="text-muted"><?= _e('cmdb.topology.no_impacted_infra') ?></small>
                <?php else: ?>
                    <ul class="topology-impacted-list">
                        <?php foreach ($blastRadius['impacted_infrastructure'] as $infraCi): ?>
                            <li class="topology-impacted-item">
                                <div>
                                    <a href="/cmdb/<?= (int) $infraCi['id'] ?>" class="text-bold">
                                        <?= e((string) $infraCi['name']) ?>
                                    </a>
                                    <div><small class="text-muted text-mono"><?= e((string) $infraCi['ci_number']) ?></small></div>
                                </div>
                                <span class="badge badge-neutral"><?= _e('cmdb.topology.level_badge', ['distance' => (int) $infraCi['distance']]) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
