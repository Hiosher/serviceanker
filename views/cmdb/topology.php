<?php
/**
 * @var string $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var array<string, mixed> $graph
 * @var array<string, mixed> $blastRadius
 */
$nodesJson = json_encode($graph['nodes'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$edgesJson = json_encode($graph['edges'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div id="topology-root" data-nodes="<?= e((string) $nodesJson) ?>" data-edges="<?= e((string) $edgesJson) ?>">
    <div class="card mb-lg">
        <div class="card-header flex-between">
            <h2>Service-Topologie &amp; Wirkungsbereich (Blast-Radius): <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)</h2>
            <div class="action-group">
                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zum Inventarobjekt (CI)</a>
                <a href="/cmdb/drifts?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">Abweichungen (Drifts)</a>
                <button type="button" class="btn btn-primary btn-sm" data-topology-zoom="reset">Ansicht zentrieren</button>
            </div>
        </div>

        <div class="card-body">
            <div class="cmdb-kpi-grid mt-0">
                <div class="cmdb-kpi-box">
                    <small class="text-muted">Kaskadenauswirkung gesamt (Blast-Radius)</small>
                    <div class="cmdb-kpi-value <?= (int) $blastRadius['total_impacted_count'] > 0 ? 'text-danger' : 'text-success' ?>">
                        <?= (int) $blastRadius['total_impacted_count'] ?> CIs
                    </div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-danger fw-bold">Gefährdete Fachdienste (Services)</small>
                    <div class="cmdb-kpi-value text-danger"><?= (int) count($blastRadius['impacted_services']) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-warning fw-bold">Betroffene Software &amp; Datenbanken</small>
                    <div class="cmdb-kpi-value text-warning"><?= (int) count($blastRadius['impacted_applications']) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-muted fw-bold">Infrastruktur &amp; Netzwerkknoten</small>
                    <div class="cmdb-kpi-value"><?= (int) count($blastRadius['impacted_infrastructure']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="cmdb-topology-grid">
        <div class="card">
            <div class="card-header flex-between">
                <h3>Topologie-Graph (Ebene 1–3)</h3>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-xs" data-topology-zoom="in" title="Vergrößern">+</button>
                    <button type="button" class="btn btn-outline btn-xs" data-topology-zoom="out" title="Verkleinern">&minus;</button>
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
                <h3>Knoten-Inspektor</h3>
            </div>
            <div id="node-inspector" class="card-body">
                <small class="text-muted">Klicke auf einen Knoten im Topologie-Graphen, um Details und Abhängigkeiten anzuzeigen.</small>
                <div id="inspector-content" style="display: none;" class="mt-lg">
                    <h4 id="insp-name" class="mt-0"></h4>
                    <div class="action-group mb-lg">
                        <span id="insp-number" class="badge badge-neutral"></span>
                        <span id="insp-type" class="badge badge-info"></span>
                        <span id="insp-status" class="badge badge-neutral"></span>
                    </div>
                    <div><strong>IP-Adresse:</strong> <span id="insp-ip" class="text-muted text-mono"></span></div>
                    <div><strong>Standort:</strong> <span id="insp-loc" class="text-muted"></span></div>
                    <div id="insp-drift-warning" class="alert alert-warning mt-lg mb-0" style="display: none;">
                        <strong>Hinweis:</strong> Für dieses Objekt wurden offene Konfigurationsabweichungen (Drifts) erkannt.
                    </div>
                    <div class="mt-lg">
                        <a id="insp-link" href="#" class="btn btn-outline btn-sm btn-block">Inventarobjekt (CI) öffnen <?= svg_icon('arrow-right') ?></a>
                    </div>
                </div>
            </div>

            <hr class="section-divider">

            <div>
                <h4>Gefährdete Fachdienste (Services)</h4>
                <?php if (empty($blastRadius['impacted_services'])): ?>
                    <small class="text-muted">Keine übergeordneten Fachdienste im direkten Kaskadenpfad.</small>
                <?php else: ?>
                    <ul class="topology-impacted-list">
                        <?php foreach ($blastRadius['impacted_services'] as $svc): ?>
                            <li class="topology-impacted-item">
                                <div>
                                    <a href="/cmdb/<?= (int) $svc['id'] ?>" class="fw-bold text-danger">
                                        <?= e($svc['name']) ?>
                                    </a>
                                    <div><small class="text-muted text-mono"><?= e($svc['ci_number']) ?></small></div>
                                </div>
                                <span class="badge badge-danger">Ebene <?= (int) $svc['distance'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
