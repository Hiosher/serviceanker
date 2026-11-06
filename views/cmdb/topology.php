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
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Service-Topologie & Blast-Radius: <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)</h2>
            <p class="text-muted text-sm mt-xs">Visualisierung des Abhängigkeitsgraphen und Kaskadenauswirkungen im Fehler- oder Wartungsfall.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">&larr; Zurück zum CI</a>
            <a href="/cmdb/drifts?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">Drifts dieses CI</a>
            <button type="button" class="btn btn-primary btn-sm" onclick="resetZoom()">Zoom zurücksetzen</button>
        </div>
    </div>

    <!-- Blast Radius KPI Banner -->
    <div class="grid grid-4 gap-md p-md border-top">
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-muted">Kaskadenauswirkung Gesamt (Blast Radius)</div>
            <div class="text-2xl font-bold <?= (int) $blastRadius['total_impacted_count'] > 0 ? 'text-danger' : 'text-success' ?>">
                <?= (int) $blastRadius['total_impacted_count'] ?> CIs
            </div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-danger font-bold">Gefährdete Business Services</div>
            <div class="text-2xl font-bold text-danger"><?= count($blastRadius['impacted_services']) ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-warning font-bold">Betroffene Software & Datenbanken</div>
            <div class="text-2xl font-bold text-warning"><?= count($blastRadius['impacted_applications']) ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-muted font-bold">Infrastruktur & Netzwerkknoten</div>
            <div class="text-2xl font-bold"><?= count($blastRadius['impacted_infrastructure']) ?></div>
        </div>
    </div>
</div>

<div class="grid grid-3 gap-lg">
    <!-- Interaktive SVG-Grafikkarte -->
    <div class="card col-span-2" style="min-height: 550px; position: relative;">
        <div class="card-header flex-between">
            <h3 class="text-sm font-bold text-muted uppercase">Topologie-Graph (Ebene 1-3)</h3>
            <div class="d-flex gap-1">
                <button type="button" class="btn btn-outline btn-xs" onclick="zoomIn()">+</button>
                <button type="button" class="btn btn-outline btn-xs" onclick="zoomOut()">&minus;</button>
            </div>
        </div>
        <div style="width: 100%; height: 500px; overflow: hidden; background: #fafbfc; position: relative; border-radius: 0 0 8px 8px;">
            <svg id="topology-svg" width="100%" height="100%" viewBox="0 0 900 500" style="cursor: grab;">
                <defs>
                    <marker id="arrow" viewBox="0 0 10 10" refX="28" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                        <path d="M 0 0 L 10 5 L 0 10 z" fill="#8c959f" />
                    </marker>
                    <marker id="arrow-active" viewBox="0 0 10 10" refX="28" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                        <path d="M 0 0 L 10 5 L 0 10 z" fill="#0969da" />
                    </marker>
                </defs>
                <g id="viewport-g">
                    <g id="edges-layer"></g>
                    <g id="nodes-layer"></g>
                </g>
            </svg>
        </div>
    </div>

    <!-- Seitenleiste: Knoten-Inspektor & Blast-Radius-Liste -->
    <div class="card col-span-1">
        <div class="card-header">
            <h3>Knoten-Inspektor</h3>
        </div>
        <div id="node-inspector" class="p-md">
            <div class="text-muted text-sm">Klicken Sie auf einen Knoten im Topologie-Graphen, um Details, IP-Adressen und Abhängigkeiten anzuzeigen.</div>
            <div id="inspector-content" style="display: none;" class="mt-md">
                <h4 id="insp-name" class="font-bold text-lg mb-xs"></h4>
                <div class="mb-sm">
                    <span id="insp-number" class="badge badge-neutral"></span>
                    <span id="insp-type" class="badge badge-info"></span>
                    <span id="insp-status" class="badge"></span>
                </div>
                <div class="text-sm mb-xs"><strong>IP-Adresse:</strong> <span id="insp-ip" class="text-muted"></span></div>
                <div class="text-sm mb-xs"><strong>Standort:</strong> <span id="insp-loc" class="text-muted"></span></div>
                <div id="insp-drift-warning" class="alert alert-warning mt-sm text-xs" style="display: none;">
                    <strong>Achtung:</strong> Für dieses Asset wurden ungelöste Configuration Drifts erkannt!
                </div>
                <div class="mt-md">
                    <a id="insp-link" href="#" class="btn btn-outline btn-sm btn-block">CI-Profil öffnen &rarr;</a>
                </div>
            </div>
        </div>

        <div class="card-header border-top">
            <h4 class="text-sm font-bold text-muted uppercase">Gefährdete Business Services</h4>
        </div>
        <div class="p-md" style="max-height: 250px; overflow-y: auto;">
            <?php if (empty($blastRadius['impacted_services'])): ?>
                <div class="text-muted text-xs">Keine übergeordneten Business Services im direkten Kaskadenpfad.</div>
            <?php else: ?>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($blastRadius['impacted_services'] as $svc): ?>
                        <li class="mb-xs pb-xs border-bottom text-sm d-flex justify-content-between align-items-center">
                            <div>
                                <a href="/cmdb/<?= (int) $svc['id'] ?>" class="font-bold text-danger">
                                    <?= e($svc['name']) ?>
                                </a>
                                <div class="text-xs text-muted"><?= e($svc['ci_number']) ?></div>
                            </div>
                            <span class="badge badge-danger text-xs">Distanz <?= (int) $svc['distance'] ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function() {
    const rawNodes = <?= $nodesJson ?>;
    const rawEdges = <?= $edgesJson ?>;

    const svg = document.getElementById('topology-svg');
    const viewport = document.getElementById('viewport-g');
    const nodesLayer = document.getElementById('nodes-layer');
    const edgesLayer = document.getElementById('edges-layer');

    let currentScale = 1;
    let translateX = 0;
    let translateY = 0;
    let isPanning = false;
    let startX = 0;
    let startY = 0;

    // Layout-Berechnung: Root in der Mitte, andere Nodes kreisförmig oder in 2 Schalen
    const cx = 450;
    const cy = 250;
    const nodePositions = {};

    const rootNode = rawNodes.find(n => n.is_root) || rawNodes[0];
    if (rootNode) {
        nodePositions[rootNode.id] = { x: cx, y: cy };
    }

    const otherNodes = rawNodes.filter(n => !n.is_root);
    const count = otherNodes.length;

    if (count > 0) {
        const radius = Math.min(220, 120 + count * 15);
        otherNodes.forEach((node, i) => {
            const angle = (2 * Math.PI / count) * i;
            nodePositions[node.id] = {
                x: cx + radius * Math.cos(angle),
                y: cy + radius * Math.sin(angle)
            };
        });
    }

    // Zeichne Kanten
    rawEdges.forEach(edge => {
        const p1 = nodePositions[edge.source_id];
        const p2 = nodePositions[edge.target_id];
        if (!p1 || !p2) return;

        const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
        line.setAttribute('x1', p1.x);
        line.setAttribute('y1', p1.y);
        line.setAttribute('x2', p2.x);
        line.setAttribute('y2', p2.y);
        line.setAttribute('stroke', '#d0d7de');
        line.setAttribute('stroke-width', '2');
        line.setAttribute('marker-end', 'url(#arrow)');
        edgesLayer.appendChild(line);

        // Kanten-Label
        const midX = (p1.x + p2.x) / 2;
        const midY = (p1.y + p2.y) / 2;
        const text = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        text.setAttribute('x', midX);
        text.setAttribute('y', midY - 4);
        text.setAttribute('font-size', '10');
        text.setAttribute('fill', '#656d76');
        text.setAttribute('text-anchor', 'middle');
        text.textContent = edge.relationship_type;
        edgesLayer.appendChild(text);
    });

    // Zeichne Knoten
    rawNodes.forEach(node => {
        const pos = nodePositions[node.id] || { x: cx, y: cy };
        const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('transform', `translate(${pos.x}, ${pos.y})`);
        g.style.cursor = 'pointer';

        const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle.setAttribute('r', node.is_root ? '26' : '20');

        let fill = '#0969da';
        if (node.has_drift) fill = '#d29922'; // Warning Drift
        if (node.status === 'degraded' || node.status === 'maintenance') fill = '#bf8700';
        if (node.status === 'decommissioned') fill = '#8c959f';
        if (node.is_root) fill = '#1f883d'; // Root CI

        circle.setAttribute('fill', fill);
        circle.setAttribute('stroke', '#ffffff');
        circle.setAttribute('stroke-width', '3');
        g.appendChild(circle);

        // Beschriftung
        const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        label.setAttribute('y', node.is_root ? '38' : '32');
        label.setAttribute('text-anchor', 'middle');
        label.setAttribute('font-size', '11');
        label.setAttribute('font-weight', node.is_root ? 'bold' : 'normal');
        label.setAttribute('fill', '#1f2328');
        label.textContent = node.name.length > 18 ? node.name.substring(0, 16) + '...' : node.name;
        g.appendChild(label);

        // Click Event
        g.addEventListener('click', (e) => {
            e.stopPropagation();
            selectNode(node);
        });

        nodesLayer.appendChild(g);
    });

    function selectNode(node) {
        document.getElementById('inspector-content').style.display = 'block';
        document.getElementById('insp-name').textContent = node.name;
        document.getElementById('insp-number').textContent = node.ci_number;
        document.getElementById('insp-type').textContent = node.type;

        const stBadge = document.getElementById('insp-status');
        stBadge.textContent = node.status;
        stBadge.className = 'badge ' + (node.status === 'operational' ? 'badge-success' : 'badge-warning');

        document.getElementById('insp-ip').textContent = node.ip_address || '–';
        document.getElementById('insp-loc').textContent = node.location || '–';
        document.getElementById('insp-link').href = '/cmdb/' + node.id;

        document.getElementById('insp-drift-warning').style.display = node.has_drift ? 'block' : 'none';
    }

    // Pan & Zoom
    svg.addEventListener('mousedown', (e) => {
        isPanning = true;
        startX = e.clientX - translateX;
        startY = e.clientY - translateY;
        svg.style.cursor = 'grabbing';
    });

    window.addEventListener('mousemove', (e) => {
        if (!isPanning) return;
        translateX = e.clientX - startX;
        translateY = e.clientY - startY;
        updateTransform();
    });

    window.addEventListener('mouseup', () => {
        isPanning = false;
        svg.style.cursor = 'grab';
    });

    function updateTransform() {
        viewport.setAttribute('transform', `translate(${translateX}, ${translateY}) scale(${currentScale})`);
    }

    window.zoomIn = function() {
        currentScale = Math.min(2.5, currentScale + 0.2);
        updateTransform();
    };

    window.zoomOut = function() {
        currentScale = Math.max(0.4, currentScale - 0.2);
        updateTransform();
    };

    window.resetZoom = function() {
        currentScale = 1;
        translateX = 0;
        translateY = 0;
        updateTransform();
    };

    // Auto-Select Root CI
    if (rootNode) selectNode(rootNode);
})();
</script>

