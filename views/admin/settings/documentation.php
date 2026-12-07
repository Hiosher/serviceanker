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
 * @var \App\DTOs\Documentation\ResolvedDocumentationFileDto|null $resolvedDoc
 * @var string|null $requestedLocaleName
 * @var string|null $resolvedLocaleName
 */
$selectedDocKey = (string) ($selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md');
$docDisplayPath = $resolvedDoc !== null ? $resolvedDoc->displayRelativePath() : ('docs/' . $selectedDocKey);
$currentBasePath = (string) ($docBasePath ?? '/documentation/admin');
$totalDocCount = count($docCatalog['master'] ?? [])
    + count($docCatalog['user_manuals'] ?? [])
    + count($docCatalog['module_user_manuals'] ?? [])
    + count($docCatalog['module_admin_manuals'] ?? [])
    + count($docCatalog['architecture'] ?? [])
    + count($docCatalog['features'] ?? []);
$docIsEmptyState = !empty($isEmptyState) || $totalDocCount === 0;
$todayFormatted = format_date(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
?>

<?php if ($docIsEmptyState): ?>
    <div class="card">
        <div class="card-body text-center py-lg">
            <div class="mb-sm text-muted"><?= svg_icon('book-open') ?></div>
            <h2 class="mb-sm"><?= _e('admin_settings.docs.empty_heading') ?></h2>
            <p class="text-muted mb-md">
                <?= _e('admin_settings.docs.empty_desc') ?>
            </p>
            <a href="/" class="btn btn-outline btn-sm"><?= _e('admin_settings.docs.back_to_home') ?></a>
        </div>
    </div>
<?php else: ?>
<div class="doc-explorer-container doc-explorer-viewport" data-admin-settings>
    <div class="doc-explorer-sidebar">
        <div class="doc-explorer-sidebar-header">
            <strong class="doc-explorer-sidebar-title"><?= svg_icon('book-open') ?> <?= _e('admin_settings.docs.sidebar_title') ?></strong>
            <span class="badge badge-neutral"><?= _e('admin_settings.docs.file_count_badge', ['count' => $totalDocCount]) ?></span>
        </div>
        <input type="search" id="doc-filter-input" class="form-control form-control-sm doc-explorer-search" placeholder="<?= _e('admin_settings.docs.search_placeholder') ?>" aria-label="<?= _e('admin_settings.docs.search_placeholder') ?>">

        <div class="doc-explorer-list" id="doc-catalog-list">
            <?php if (!empty($docCatalog['master'])): ?>
                <div class="doc-category-title"><?= svg_icon('book-open') ?> <?= _e('admin_settings.docs.cat_master') ?></div>
                <?php foreach ($docCatalog['master'] as $doc): ?>
                    <a href="<?= safe_href($currentBasePath . '?doc=' . urlencode((string) $doc['path'])) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= _e('admin_settings.docs.size_kb', ['size' => format_number(((int) $doc['size']) / 1024, 1)]) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['user_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('users') ?> <?= _e('admin_settings.docs.cat_user_manuals') ?></div>
                <?php foreach ($docCatalog['user_manuals'] as $doc): ?>
                    <a href="<?= safe_href($currentBasePath . '?doc=' . urlencode((string) $doc['path'])) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= _e('admin_settings.docs.size_kb', ['size' => format_number(((int) $doc['size']) / 1024, 1)]) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['module_user_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('layers') ?> <?= _e('admin_settings.docs.cat_module_user') ?></div>
                <?php foreach ($docCatalog['module_user_manuals'] as $doc): ?>
                    <a href="<?= safe_href($currentBasePath . '?doc=' . urlencode((string) $doc['path'])) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= _e('admin_settings.docs.size_kb', ['size' => format_number(((int) $doc['size']) / 1024, 1)]) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['module_admin_manuals'])): ?>
                <div class="doc-category-title"><?= svg_icon('settings') ?> <?= _e('admin_settings.docs.cat_module_admin') ?></div>
                <?php foreach ($docCatalog['module_admin_manuals'] as $doc): ?>
                    <a href="<?= safe_href($currentBasePath . '?doc=' . urlencode((string) $doc['path'])) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= _e('admin_settings.docs.size_kb', ['size' => format_number(((int) $doc['size']) / 1024, 1)]) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['architecture'])): ?>
                <div class="doc-category-title"><?= svg_icon('shield') ?> <?= _e('admin_settings.docs.cat_architecture') ?></div>
                <?php foreach ($docCatalog['architecture'] as $doc): ?>
                    <a href="<?= safe_href($currentBasePath . '?doc=' . urlencode((string) $doc['path'])) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= _e('admin_settings.docs.size_kb', ['size' => format_number(((int) $doc['size']) / 1024, 1)]) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($docCatalog['features'])): ?>
                <div class="doc-category-title"><?= svg_icon('sparkles') ?> <?= _e('admin_settings.docs.cat_features') ?></div>
                <?php foreach ($docCatalog['features'] as $doc): ?>
                    <a href="<?= safe_href($currentBasePath . '?doc=' . urlencode((string) $doc['path'])) ?>" class="doc-item-link <?= $selectedDocKey === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                        <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                        <div class="doc-item-meta">
                            <span><?= e((string) $doc['filename']) ?></span>
                            <span><?= _e('admin_settings.docs.size_kb', ['size' => format_number(((int) $doc['size']) / 1024, 1)]) ?></span>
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
                        <span class="badge badge-info"><?= _e('admin_settings.docs.badge_doc_as_code') ?></span>
                        <span class="badge badge-neutral"><?= e($docDisplayPath) ?></span>
                        <span class="badge badge-success"><?= _e('admin_settings.docs.badge_sync') ?></span>
                    </div>
                    <h2 class="adm-doc-title"><?= e((string) ($selectedDocTitle ?? __('admin_settings.docs.default_tech_title'))) ?></h2>
                </div>
                <div class="adm-doc-header-actions">
                    <div class="adm-doc-stats text-muted">
                        <div><strong><?= _e('admin_settings.docs.stat_size_label') ?></strong> <?= _e('admin_settings.docs.stat_size_bytes', ['bytes' => format_number((int) ($docSize ?? 0), 0)]) ?></div>
                        <div><strong><?= _e('admin_settings.docs.stat_date_label') ?></strong> <?= e($todayFormatted) ?></div>
                    </div>
                    <?php if (!empty($counterpartDoc)): ?>
                        <a href="<?= safe_href(((string) $counterpartDoc['basePath']) . '?doc=' . urlencode((string) $counterpartDoc['path'])) ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('refresh') ?> <?= e((string) $counterpartDoc['label']) ?>
                        </a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary btn-sm" data-print-page>
                        <?= svg_icon('printer') ?> <?= _e('admin_settings.docs.print_pdf_btn') ?>
                    </button>
                </div>
            </div>

            <div class="doc-viewer-scroll" id="doc-viewer-scroll">
                <div id="top"></div>
                <?php if ($resolvedDoc !== null && $resolvedDoc->isFallback): ?>
                    <div class="alert alert-warning mb-md" role="status">
                        <strong><?= svg_icon('globe') ?> <?= _e('admin_settings.docs.fallback_notice_title') ?></strong>
                        <?= _e('admin_settings.docs.fallback_notice_body', [
                            'requested' => (string) ($requestedLocaleName ?? strtoupper($resolvedDoc->requestedLocale)),
                            'resolved'  => (string) ($resolvedLocaleName ?? strtoupper($resolvedDoc->resolvedLocale)),
                        ]) ?>
                    </div>
                <?php endif; ?>
                <div class="card-body markdown-body doc-viewer-content">
                    <?= $htmlContent ?>
                </div>

                <div class="doc-viewer-footer">
                    <p class="adm-doc-footer-text"><?= _e('admin_settings.docs.footer_text') ?></p>
                    <button type="button" class="btn btn-outline btn-sm" data-doc-scroll-top="doc-viewer-scroll">
                        <?= svg_icon('arrow-up') ?> <?= _e('admin_settings.common.scroll_to_top') ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
