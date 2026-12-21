<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 */
?>
<?php
$canManageDataTemplates = !is_revisor() && \App\Core\Session::hasPermission('data.templates.manage');
$canImportData = !is_revisor() && (\App\Core\Session::hasPermission('data.cmdb.import') || \App\Core\Session::hasPermission('data.irm.import'));
$canExportData = \App\Core\Session::hasPermission('data.cmdb.export') || \App\Core\Session::hasPermission('data.irm.export');
$canViewDataHistory = \App\Core\Session::hasPermission('data.history.view');
?>
<nav class="data-tabs-nav" aria-label="<?= _e('admin_templates.data.tabs.nav_aria') ?>">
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
    <?php if ($canViewDataHistory): ?>
    <a href="/data/history" class="data-tab-link <?= $activeTab === 'history' ? 'active' : '' ?>">
        <?= svg_icon('clock') ?>
        <span><?= _e('admin_templates.data.tabs.history') ?></span>
    </a>
    <?php endif; ?>
</nav>
