<?php
declare(strict_types=1);

/**
 * Gemeinsames Dokumentations-Explorer-Seitenpanel für `/documentation/*` und `/admin/settings?tab=documentation`.
 *
 * Erwartete Variablen:
 * @var array<string, array<int, array{path: string, filename: string, title: string, display_title?: string, badge?: ?string, size: int}>>|null $docCatalog
 * @var string $sidebarSelectedDoc
 * @var string $sidebarLinkPrefix
 * @var string|null $sidebarSearchPlaceholderKey
 * @var string|null $sidebarScope
 */
$catalogData = is_array($docCatalog ?? null) ? $docCatalog : [];
$activeDocPath = (string) ($sidebarSelectedDoc ?? '');
$linkPrefix = (string) ($sidebarLinkPrefix ?? '/documentation/admin?doc=');
$searchPlaceholderKey = (string) ($sidebarSearchPlaceholderKey ?? 'admin_settings.docs.search_placeholder');
$storageScope = (string) ($sidebarScope ?? 'center');

$categoryDefinitions = [
    'master' => [
        'icon'      => 'book-open',
        'label_key' => 'admin_settings.docs.cat_master',
    ],
    'user_manuals' => [
        'icon'      => 'users',
        'label_key' => 'admin_settings.docs.cat_user_manuals',
    ],
    'module_user_manuals' => [
        'icon'      => 'layers',
        'label_key' => 'admin_settings.docs.cat_module_user',
    ],
    'module_admin_manuals' => [
        'icon'      => 'settings',
        'label_key' => 'admin_settings.docs.cat_module_admin',
    ],
    'architecture' => [
        'icon'      => 'shield',
        'label_key' => 'admin_settings.docs.cat_architecture',
    ],
    'features' => [
        'icon'      => 'sparkles',
        'label_key' => 'admin_settings.docs.cat_features',
    ],
];

$sidebarTotalCount = 0;
foreach ($categoryDefinitions as $catKey => $_meta) {
    $sidebarTotalCount += count($catalogData[$catKey] ?? []);
}
$isCompactCatalog = $sidebarTotalCount <= 15;
?>
<aside class="doc-explorer-sidebar is-mobile-collapsed"
       id="doc-explorer-sidebar"
       data-doc-sidebar
       data-storage-scope="<?= e($storageScope) ?>"
       data-catalog-mode="<?= $isCompactCatalog ? 'compact' : 'full' ?>"
       data-total-docs="<?= $sidebarTotalCount ?>"
       aria-label="<?= _e('admin_settings.docs.sidebar_nav_aria') ?>">
    <div class="doc-explorer-sidebar-header" data-doc-sidebar-header>
        <strong class="doc-explorer-sidebar-title">
            <?= svg_icon('book-open') ?>
            <span><?= _e('admin_settings.docs.sidebar_title') ?></span>
        </strong>
        <div class="doc-explorer-sidebar-controls">
            <span class="badge badge-neutral doc-explorer-total-badge"
                  id="doc-total-count-badge"
                  data-total-count="<?= $sidebarTotalCount ?>">
                <?= _e('admin_settings.docs.file_count_badge', ['count' => $sidebarTotalCount]) ?>
            </span>
            <button type="button"
                    class="doc-sidebar-toggle-btn"
                    id="doc-sidebar-toggle"
                    data-doc-sidebar-toggle
                    aria-expanded="true"
                    aria-controls="doc-sidebar-body"
                    title="<?= _e('admin_settings.docs.sidebar_collapse_title') ?>"
                    aria-label="<?= _e('admin_settings.docs.sidebar_collapse_title') ?>">
                <span class="doc-toggle-icon-desktop"><?= svg_icon('panel-left') ?></span>
                <span class="doc-toggle-icon-mobile"><?= svg_icon('chevron-down') ?></span>
            </button>
        </div>
    </div>

    <div class="doc-explorer-sidebar-body" id="doc-sidebar-body">
        <div class="doc-explorer-search-wrap">
            <span class="doc-explorer-search-icon" aria-hidden="true"><?= svg_icon('search') ?></span>
            <input type="search"
                   id="doc-filter-input"
                   class="form-control form-control-sm doc-explorer-search"
                   placeholder="<?= _e($searchPlaceholderKey) ?>"
                   aria-label="<?= _e($searchPlaceholderKey) ?>">
            <button type="button"
                    class="doc-explorer-search-clear"
                    id="doc-filter-clear"
                    hidden
                    aria-label="<?= _e('admin_settings.docs.search_clear_aria') ?>"
                    title="<?= _e('admin_settings.docs.search_clear_aria') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>

        <div class="doc-explorer-list" id="doc-catalog-list">
            <?php foreach ($categoryDefinitions as $catKey => $catMeta): ?>
                <?php
                $items = $catalogData[$catKey] ?? [];
                if ($items === []) {
                    continue;
                }
                $catLabel = __($catMeta['label_key']);
                $hasActiveItem = false;
                foreach ($items as $candidateDoc) {
                    if ((string) ($candidateDoc['path'] ?? '') === $activeDocPath) {
                        $hasActiveItem = true;
                        break;
                    }
                }
                $defaultExpanded = $isCompactCatalog || $catKey === 'master' || $hasActiveItem;
                $panelId = 'doc-cat-panel-' . $catKey;
                ?>
                <section class="doc-category-group <?= $defaultExpanded ? '' : 'is-collapsed' ?>"
                         data-doc-category="<?= e($catKey) ?>"
                         data-default-expanded="<?= $defaultExpanded ? '1' : '0' ?>"
                         data-has-active="<?= $hasActiveItem ? '1' : '0' ?>">
                    <button type="button"
                            class="doc-category-toggle"
                            data-doc-category-toggle
                            aria-expanded="<?= $defaultExpanded ? 'true' : 'false' ?>"
                            aria-controls="<?= e($panelId) ?>">
                        <span class="doc-category-heading">
                            <?= svg_icon($catMeta['icon']) ?>
                            <span class="doc-category-label"><?= e($catLabel) ?></span>
                        </span>
                        <span class="doc-category-end">
                            <span class="doc-category-count" data-doc-cat-count="<?= count($items) ?>"><?= count($items) ?></span>
                            <span class="doc-category-chevron" aria-hidden="true"><?= svg_icon('chevron-down') ?></span>
                        </span>
                    </button>
                    <div class="doc-category-items" id="<?= e($panelId) ?>"<?= $defaultExpanded ? '' : ' hidden' ?>>
                        <?php foreach ($items as $doc): ?>
                            <?php
                            $docPath = (string) ($doc['path'] ?? '');
                            $fullTitle = (string) ($doc['title'] ?? '');
                            $displayTitle = (string) ($doc['display_title'] ?? $fullTitle);
                            $filename = (string) ($doc['filename'] ?? '');
                            $badge = isset($doc['badge']) && is_string($doc['badge']) && $doc['badge'] !== '' ? $doc['badge'] : null;
                            $isActive = $activeDocPath === $docPath;
                            $tooltip = $filename !== '' ? ($fullTitle . ' (' . $filename . ')') : $fullTitle;
                            $searchHaystack = mb_strtolower(trim($displayTitle . ' ' . $fullTitle . ' ' . $filename . ' ' . $catLabel . ' ' . ($badge ?? '')));
                            ?>
                            <a href="<?= safe_href($linkPrefix . urlencode($docPath)) ?>"
                               class="doc-item-link <?= $isActive ? 'active' : '' ?>"
                               <?= $isActive ? 'aria-current="page"' : '' ?>
                               title="<?= e($tooltip) ?>"
                               data-name="<?= e($searchHaystack) ?>">
                                <?php if ($badge !== null): ?>
                                    <span class="doc-item-id"><?= e($badge) ?></span>
                                <?php endif; ?>
                                <span class="doc-item-title"><?= e($displayTitle) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <div class="doc-explorer-empty" id="doc-filter-empty" hidden role="status">
                <?= svg_icon('search') ?>
                <span><?= _e('admin_settings.docs.search_no_results') ?></span>
            </div>
        </div>
    </div>
</aside>
