<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 */
$isAdmin = (string) \App\Core\Session::get('role_slug', 'requester') === 'admin';
$isRevisor = is_revisor();
$canManageDataTemplates = !$isRevisor && ($isAdmin || \App\Core\Session::hasPermission('data.templates.manage'));

$canImportData = false;
if (!$isRevisor) {
    if ($isAdmin) {
        $canImportData = true;
    } else {
        foreach (\App\Enums\ImportExportDomain::allImportPermissions() as $permSlug) {
            if (\App\Core\Session::hasPermission($permSlug)) {
                $canImportData = true;
                break;
            }
        }
    }
}

$canExportData = $isAdmin;
if (!$canExportData) {
    foreach (\App\Enums\ImportExportDomain::allExportPermissions() as $permSlug) {
        if (\App\Core\Session::hasPermission($permSlug)) {
            $canExportData = true;
            break;
        }
    }
}

$canViewDataHistory = $isAdmin || \App\Core\Session::hasPermission('data.history.view');
$canViewDataPolicies = $isAdmin || $isRevisor || \App\Core\Session::hasPermission('data.policies.manage');
?>
<nav class="data-tabs-nav mb-none" aria-label="<?= _e('admin_templates.data.tabs.nav_aria') ?>">
    <?php if ($canManageDataTemplates): ?>
    <a href="/data/templates/import" class="data-tab-link <?= $activeTab === 'import_templates' ? 'active' : '' ?>">
        <?= svg_icon('layers') ?>
        <span><?= _e('admin_templates.data.tabs.import_templates') ?></span>
    </a>
    <?php endif; ?>
    <?php if ($canImportData): ?>
    <a href="/data/import" class="data-tab-link <?= $activeTab === 'import_wizard' ? 'active' : '' ?>">
        <?= svg_icon('upload') ?>
        <span><?= _e('admin_templates.data.tabs.import_wizard') ?></span>
    </a>
    <?php endif; ?>
    <?php if ($canManageDataTemplates): ?>
    <a href="/data/templates/export" class="data-tab-link <?= $activeTab === 'export_templates' ? 'active' : '' ?>">
        <?= svg_icon('grid') ?>
        <span><?= _e('admin_templates.data.tabs.export_templates') ?></span>
    </a>
    <?php endif; ?>
    <?php if ($canExportData): ?>
    <a href="/data/export" class="data-tab-link <?= $activeTab === 'export' ? 'active' : '' ?>">
        <?= svg_icon('download') ?>
        <span><?= _e('admin_templates.data.tabs.export') ?></span>
    </a>
    <?php endif; ?>
    <?php if ($canImportData || $canExportData): ?>
    <a href="/data/packages" class="data-tab-link <?= $activeTab === 'packages' ? 'active' : '' ?>">
        <?= svg_icon('package') ?>
        <span><?= _e('admin_templates.data.tabs.packages') ?></span>
    </a>
    <?php endif; ?>
    <?php if ($canViewDataHistory): ?>
    <a href="/data/history" class="data-tab-link <?= $activeTab === 'history' ? 'active' : '' ?>">
        <?= svg_icon('clock') ?>
        <span><?= _e('admin_templates.data.tabs.history') ?></span>
    </a>
    <?php endif; ?>
    <?php if ($canViewDataPolicies): ?>
    <a href="/data/permissions" class="data-tab-link <?= $activeTab === 'permissions' ? 'active' : '' ?>">
        <?= svg_icon('shield') ?>
        <span><?= _e('admin_templates.data.tabs.permissions') ?></span>
    </a>
    <?php endif; ?>
</nav>
