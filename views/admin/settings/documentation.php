<?php
/**
 * @var string $pageTitle
 * @var string $htmlContent
 * @var string $rawMarkdown
 * @var int $docSize
 * @var array<string, array<int, array{path: string, filename: string, title: string, size: int}>>|null $docCatalog
 * @var string|null $selectedDoc
 * @var string|null $selectedDocTitle
 * @var string|null $docBasePath
 * @var bool|null $isAdminArea
 * @var string|null $roleSlug
 */
$selectedDocKey = $selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md';
$currentBasePath = $docBasePath ?? '/documentation/admin';
?>

<div class="doc-explorer-container doc-explorer-viewport">
    <!-- Linke Spalte: Dokumenten-Katalog -->
    <div class="doc-explorer-sidebar shadow-sm">
        <div class="doc-explorer-sidebar-header">
            <strong class="doc-explorer-sidebar-title">Dokumente (/docs)</strong>
            <span class="badge badge-secondary" style="font-size:0.7rem;">
                <?= (count($docCatalog['master'] ?? []) + count($docCatalog['user_manuals'] ?? []) + count($docCatalog['architecture'] ?? []) + count($docCatalog['features'] ?? [])) ?> Dateien
            </span>
        </div>
        <input type="search" id="doc-filter-input" class="form-control form-control-sm doc-explorer-search" placeholder="Dokument suchen..." oninput="filterDocCatalog(this.value)">

        <div class="doc-explorer-list" id="doc-catalog-list">
            <?php if (!empty($docCatalog['master'])): ?>
                <div class="doc-category-title"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Master-Dokumentation</div>
                <?php foreach ($docCatalog['master'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e($doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e($doc['filename']) ?></span>
                            <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['user_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('users', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Rollen-Handbücher</div>
                <?php foreach ($docCatalog['user_manuals'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e($doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e($doc['filename']) ?></span>
                            <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['architecture'])): ?>
                <div class="doc-category-title"><?= svg_icon('shield', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Architektur &amp; Richtlinien</div>
                <?php foreach ($docCatalog['architecture'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e($doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e($doc['filename']) ?></span>
                            <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['features'])): ?>
                <div class="doc-category-title"><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Feature-Spezifikationen</div>
                <?php foreach ($docCatalog['features'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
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
@media screen and (min-width: 993px) {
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
    @page {
        size: auto;
        margin: 15mm;
    }

    html,
    body,
    body.layout-app {
        background: #ffffff !important;
        color: #0f172a !important;
        height: auto !important;
        min-height: 100% !important;
        max-height: none !important;
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
        display: block !important;
    }

    .app-sidebar,
    .sidebar,
    .sidebar-backdrop,
    .navbar,
    .app-topbar,
    #global-maintenance-banner,
    .btn,
    .mb-4,
    .doc-explorer-sidebar,
    .no-print,
    .doc-viewer-footer button,
    .heading-anchor {
        display: none !important;
    }

    .app-main {
        display: block !important;
        position: static !important;
        width: 100% !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
        padding: 0 !important;
        margin: 0 !important;
        border: none !important;
    }

    .app-scroll-area {
        display: block !important;
        position: static !important;
        width: 100% !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
    }

    .app-content {
        display: block !important;
        position: static !important;
        width: 100% !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .doc-explorer-container,
    .doc-explorer-container.doc-explorer-viewport {
        display: block !important;
        width: 100% !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        overflow: visible !important;
    }

    .doc-viewer-wrapper,
    .doc-explorer-viewport .doc-viewer-wrapper {
        display: block !important;
        width: 100% !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        overflow: visible !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .doc-viewer-card {
        border: none !important;
        box-shadow: none !important;
        max-width: 100% !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        overflow: visible !important;
        display: block !important;
        background: transparent !important;
    }

    .doc-viewer-header {
        border-bottom: 2px solid #cbd5e1 !important;
        padding: 0 0 1rem 0 !important;
        margin-bottom: 1.5rem !important;
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        page-break-after: avoid;
        break-after: avoid;
    }

    .doc-viewer-scroll {
        display: block !important;
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
        height: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .doc-viewer-content {
        display: block !important;
        overflow: visible !important;
        height: auto !important;
        padding: 0 !important;
    }

    .markdown-body {
        font-size: 10pt !important;
        line-height: 1.5 !important;
        color: #0f172a !important;
    }

    .markdown-body h1,
    .markdown-body h2,
    .markdown-body h3,
    .markdown-body h4 {
        page-break-after: avoid;
        break-after: avoid;
        color: #0f172a !important;
    }

    .markdown-body table,
    .markdown-body pre,
    .markdown-body .code-block-wrapper,
    .markdown-body .alert,
    .markdown-body blockquote {
        page-break-inside: avoid;
        break-inside: avoid;
    }

    .markdown-body .table-responsive {
        overflow: visible !important;
    }

    .markdown-body table {
        width: 100% !important;
        border-collapse: collapse !important;
    }

    .markdown-body table th,
    .markdown-body table td {
        border: 1px solid #cbd5e1 !important;
        padding: 0.35rem 0.5rem !important;
        font-size: 8.5pt !important;
    }

    .markdown-body pre {
        background: #f8fafc !important;
        color: #0f172a !important;
        border: 1px solid #e2e8f0 !important;
        overflow: visible !important;
        white-space: pre-wrap !important;
        word-break: break-word !important;
        font-size: 8.5pt !important;
    }

    .doc-viewer-footer {
        border-top: 1px solid #cbd5e1 !important;
        padding-top: 1rem !important;
        margin-top: 2rem !important;
        page-break-inside: avoid;
        break-inside: avoid;
    }
}
</style>
