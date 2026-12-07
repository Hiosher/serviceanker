<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 */
?>
<nav class="data-tabs-nav" aria-label="<?= _e('admin_templates.data.tabs.nav_aria') ?>">
    <a href="/data/templates/import" class="data-tab-link <?= $activeTab === 'import_templates' ? 'active' : '' ?>">
        <?= svg_icon('layers') ?>
        <span><?= _e('admin_templates.data.tabs.import_templates') ?></span>
    </a>
    <a href="/data/import" class="data-tab-link <?= $activeTab === 'import_wizard' ? 'active' : '' ?>">
        <?= svg_icon('upload') ?>
        <span><?= _e('admin_templates.data.tabs.import_wizard') ?></span>
    </a>
    <a href="/data/templates/export" class="data-tab-link <?= $activeTab === 'export_templates' ? 'active' : '' ?>">
        <?= svg_icon('grid') ?>
        <span><?= _e('admin_templates.data.tabs.export_templates') ?></span>
    </a>
    <a href="/data/export" class="data-tab-link <?= $activeTab === 'export' ? 'active' : '' ?>">
        <?= svg_icon('download') ?>
        <span><?= _e('admin_templates.data.tabs.export') ?></span>
    </a>
    <a href="/data/history" class="data-tab-link <?= $activeTab === 'history' ? 'active' : '' ?>">
        <?= svg_icon('clock') ?>
        <span><?= _e('admin_templates.data.tabs.history') ?></span>
    </a>
</nav>
