<?php
declare(strict_types=1);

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
 * @var array{path: string, label: string, basePath: string}|null $counterpartDoc
 */
$selectedDocKey = (string) ($selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md');
$currentBasePath = (string) ($docBasePath ?? '/documentation/admin');
$totalDocCount = count($docCatalog['master'] ?? [])
    + count($docCatalog['user_manuals'] ?? [])
    + count($docCatalog['module_user_manuals'] ?? [])
    + count($docCatalog['module_admin_manuals'] ?? [])
    + count($docCatalog['architecture'] ?? [])
    + count($docCatalog['features'] ?? []);
$docIsEmptyState = !empty($isEmptyState) || $totalDocCount === 0;
?>

<?php if ($docIsEmptyState): ?>
    <div class="card">
        <div class="card-body text-center py-lg">
            <div class="mb-sm text-muted"><?= svg_icon('book-open') ?></div>
            <h2 class="mb-sm">Keine Handbücher freigegeben</h2>
            <p class="text-muted mb-md">
                Aktuell sind für deine Benutzerrolle keine Benutzer-Handbücher im Dokumentations-Center freigegeben.
            </p>
            <a href="/" class="btn btn-outline btn-sm">Zurück zur Startseite</a>
        </div>
    </div>
<?php else: ?>
<div class="doc-explorer-container doc-explorer-viewport" data-admin-settings>
    <div class="doc-explorer-sidebar">
        <div class="doc-explorer-sidebar-header">
            <strong class="doc-explorer-sidebar-title"><?= svg_icon('book-open') ?> Dokumente (/docs)</strong>
            <span class="badge badge-neutral"><?= (int) $totalDocCount ?> Dateien</span>
        </div>
        <input type="search" id="doc-filter-input" class="form-control form-control-sm doc-explorer-search" placeholder="Dokument suchen..." aria-label="Dokument suchen">

        <div class="doc-explorer-list" id="doc-catalog-list">
            <?php if (!empty($docCatalog['master'])): ?>
                <div class="doc-category-title"><?= svg_icon('book-open') ?> Master-Dokumentation</div>
                <?php foreach ($docCatalog['master'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['user_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('users') ?> Rollen-Handbücher</div>
                <?php foreach ($docCatalog['user_manuals'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['module_user_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('layers') ?> Modul-Handbücher (Anwender)</div>
                <?php foreach ($docCatalog['module_user_manuals'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['module_admin_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('settings') ?> Modul-Handbücher (Administration)</div>
                <?php foreach ($docCatalog['module_admin_manuals'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['architecture'])): ?>
                <div class="doc-category-title"><?= svg_icon('shield') ?> Architektur &amp; Richtlinien</div>
                <?php foreach ($docCatalog['architecture'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['features'])): ?>
                <div class="doc-category-title"><?= svg_icon('sparkles') ?> Feature-Spezifikationen</div>
                <?php foreach ($docCatalog['features'] as $doc): ?>
                    <a href="<?= e($currentBasePath) ?>?doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="doc-viewer-wrapper">
        <div class="card doc-viewer-card">
            <div class="doc-viewer-header">
                <div>
                    <div class="adm-doc-badges">
                        <span class="badge badge-info">Documentation-as-Code</span>
                        <span class="badge badge-neutral">docs/<?= e($selectedDocKey) ?></span>
                        <span class="badge badge-success">Synchron</span>
                    </div>
                    <h2 class="adm-doc-title"><?= e((string) ($selectedDocTitle ?? 'Technische Dokumentation')) ?></h2>
                </div>
                <div class="adm-doc-header-actions">
                    <div class="adm-doc-stats text-muted">
                        <div><strong>Umfang:</strong> <?= e(number_format((int) ($docSize ?? 0), 0, ',', '.')) ?> Bytes</div>
                        <div><strong>Stand:</strong> <?= e(date('Y-m-d')) ?></div>
                    </div>
                    <?php if (!empty($counterpartDoc)): ?>
                        <a href="<?= e((string) $counterpartDoc['basePath']) ?>?doc=<?= urlencode((string) $counterpartDoc['path']) ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('refresh') ?> <?= e((string) $counterpartDoc['label']) ?>
                        </a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary btn-sm" data-print-page>
                        <?= svg_icon('printer') ?> Drucken / PDF
                    </button>
                </div>
            </div>

            <div class="doc-viewer-scroll" id="doc-viewer-scroll">
                <div id="top"></div>
                <div class="card-body markdown-body doc-viewer-content">
                    <?= $htmlContent ?>
                </div>

                <div class="doc-viewer-footer">
                    <p class="adm-doc-footer-text">ServiceAnker Dokumentationssystem &bull; Documentation-as-Code</p>
                    <button type="button" class="btn btn-outline btn-sm" data-doc-scroll-top="doc-viewer-scroll">
                        <?= svg_icon('arrow-up') ?> Nach oben
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
