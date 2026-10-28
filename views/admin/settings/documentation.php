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

<div class="doc-explorer-container">
    <!-- Linke Spalte: Dokumenten-Katalog -->
    <div class="doc-explorer-sidebar shadow-sm">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.6rem;">
            <strong style="font-size:0.9rem;color:#0f172a;">Dokumente (/docs)</strong>
            <span class="badge badge-secondary" style="font-size:0.7rem;">
                <?= (count($docCatalog['master'] ?? []) + count($docCatalog['architecture'] ?? []) + count($docCatalog['features'] ?? [])) ?> Dateien
            </span>
        </div>
        <input type="search" id="doc-filter-input" class="form-control form-control-sm mb-2" placeholder="Dokument suchen..." oninput="filterDocCatalog(this.value)" style="font-size:0.82rem;padding:0.35rem 0.6rem;">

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
        <div id="top" class="card shadow-sm p-4" style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px;">
            <div class="card-header border-bottom pb-3 mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                        <span class="badge badge-info" style="font-size:0.75rem;">Documentation-as-Code</span>
                        <span class="badge badge-secondary" style="font-size:0.75rem;">docs/<?= e($selectedDocKey) ?></span>
                        <span class="badge badge-success" style="font-size:0.75rem;">Synchron</span>
                    </div>
                    <h2 class="h3 mb-1" style="color:#0f172a;"><?= e($selectedDocTitle ?? 'Technische Dokumentation') ?></h2>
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

            <div class="card-body markdown-body" style="font-size: 1.02rem; color: #2d3748; line-height: 1.7;">
                <?= $htmlContent ?>
            </div>

            <div class="card-footer border-top pt-4 mt-5 text-center text-muted small">
                <p class="mb-2">ServiceAnker Dokumentationssystem &bull; Documentation-as-Code</p>
                <a href="#top" class="btn btn-outline btn-sm">&uarr; Nach oben</a>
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
@media print {
    body { background: #fff !important; }
    .sidebar, .navbar, .btn, .mb-4, .doc-explorer-sidebar { display: none !important; }
    .doc-explorer-container { display: block !important; }
    .doc-viewer-wrapper { width: 100% !important; }
    .card { border: none !important; box-shadow: none !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
}
</style>
