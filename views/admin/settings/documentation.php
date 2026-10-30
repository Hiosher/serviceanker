<?php
/**
 * @var string $pageTitle
 * @var string $htmlContent
 * @var string $rawMarkdown
 * @var int $docSize
 * @var array<string, array<int, array{path: string, filename: string, title: string, size: int}>>|null $docCatalog
 * @var string|null $selectedDoc
 * @var string|null $selectedDocTitle
 */
$selectedDocKey = $selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md';
?>

<div class="doc-explorer-container doc-explorer-viewport">
    <!-- Linke Spalte: Dokumenten-Katalog -->
    <div class="doc-explorer-sidebar shadow-sm">
        <div class="doc-explorer-sidebar-header">
            <strong class="doc-explorer-sidebar-title">Dokumente (/docs)</strong>
            <span class="badge badge-secondary" style="font-size:0.7rem;">
                <?= (count($docCatalog['master'] ?? []) + count($docCatalog['architecture'] ?? []) + count($docCatalog['features'] ?? [])) ?> Dateien
            </span>
        </div>
        <input type="search" id="doc-filter-input" class="form-control form-control-sm doc-explorer-search" placeholder="Dokument suchen..." oninput="filterDocCatalog(this.value)">

        <div class="doc-explorer-list" id="doc-catalog-list">
            <?php if (!empty($docCatalog['master'])): ?>
                <div class="doc-category-title">📘 Master-Dokumentation</div>
                <?php foreach ($docCatalog['master'] as $doc): ?>
                    <a href="/admin/documentation?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e($doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e($doc['filename']) ?></span>
                            <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['architecture'])): ?>
                <div class="doc-category-title">🏛️ Architektur &amp; Richtlinien</div>
                <?php foreach ($docCatalog['architecture'] as $doc): ?>
                    <a href="/admin/documentation?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e($doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e($doc['filename']) ?></span>
                            <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['features'])): ?>
                <div class="doc-category-title">✨ Feature-Spezifikationen</div>
                <?php foreach ($docCatalog['features'] as $doc): ?>
                    <a href="/admin/documentation?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e($doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e($doc['filename']) ?></span>
                            <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Rechte Spalte: Gerendertes Dokument mit voller Lesehöhe -->
    <div class="doc-viewer-wrapper">
        <div class="card doc-viewer-card shadow-sm">
            <div class="doc-viewer-header">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                        <span class="badge badge-info" style="font-size:0.75rem;">Documentation-as-Code</span>
                        <span class="badge badge-secondary" style="font-size:0.75rem;">docs/<?= e($selectedDocKey) ?></span>
                        <span class="badge badge-success" style="font-size:0.75rem;">Synchron</span>
                    </div>
                    <h2 class="h3 mb-1" style="color:var(--text-main);"><?= e($selectedDocTitle ?? 'Technische Dokumentation') ?></h2>
                    <p class="text-muted small mb-0">ServiceAnker Enterprise Edition &bull; Stand: <?= date('Y-m-d') ?></p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="text-end text-muted small d-none d-md-block">
                        <div><strong>Umfang:</strong> <?= number_format($docSize, 0, ',', '.') ?> Bytes</div>
                        <div><strong>Status:</strong> Produktiv / Valide</div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                        <?= svg_icon('file-text', ['style' => 'width:14px;height:14px;margin-right:0.3rem;']) ?> Drucken / PDF
                    </button>
                </div>
            </div>

            <div class="doc-viewer-scroll" id="doc-viewer-scroll">
                <div id="top"></div>
                <div class="card-body markdown-body doc-viewer-content">
                    <?= $htmlContent ?>
                </div>

                <div class="doc-viewer-footer">
                    <p class="mb-2">ServiceAnker Dokumentationssystem &bull; Documentation-as-Code</p>
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('doc-viewer-scroll').scrollTo({top: 0, behavior: 'smooth'})">
                        &uarr; Nach oben
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function filterDocCatalog(query) {
    const q = query.toLowerCase().trim();
    document.querySelectorAll('#doc-catalog-list .doc-item-link').forEach(item => {
        const name = item.getAttribute('data-name') || '';
        item.style.display = name.includes(q) ? 'block' : 'none';
    });
}
</script>

<style>
@media (min-width: 993px) {
    .app-scroll-area {
        overflow-y: hidden !important;
        display: flex;
        flex-direction: column;
    }
    .app-content {
        flex: 1 1 0%;
        min-height: 0;
        height: 100%;
        display: flex;
        flex-direction: column;
        padding: 1.25rem 1.75rem;
        box-sizing: border-box;
    }
}

@media print {
    body { background: #fff !important; }
    .sidebar, .navbar, .app-topbar, .btn, .mb-4, .doc-explorer-sidebar { display: none !important; }
    .app-scroll-area { overflow: visible !important; height: auto !important; display: block !important; }
    .app-content { padding: 0 !important; height: auto !important; display: block !important; }
    .doc-explorer-container { display: block !important; height: auto !important; }
    .doc-viewer-wrapper { width: 100% !important; height: auto !important; display: block !important; }
    .doc-viewer-card { border: none !important; box-shadow: none !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
    .doc-viewer-scroll { overflow: visible !important; height: auto !important; padding: 0 !important; }
}
</style>
