<?php
/**
 * @var string $activeTab
 */
?>
<nav class="data-tabs-nav" aria-label="Datenaustausch-Navigation">
    <a href="/data/templates/import" class="data-tab-link <?= $activeTab === 'import_templates' ? 'active' : '' ?>">
        <?= svg_icon('layers') ?>
        <span>Import-Vorlagen</span>
    </a>
    <a href="/data/import" class="data-tab-link <?= $activeTab === 'import_wizard' ? 'active' : '' ?>">
        <?= svg_icon('upload') ?>
        <span>Import-Assistent</span>
    </a>
    <a href="/data/templates/export" class="data-tab-link <?= $activeTab === 'export_templates' ? 'active' : '' ?>">
        <?= svg_icon('grid') ?>
        <span>Export-Vorlagen</span>
    </a>
    <a href="/data/export" class="data-tab-link <?= $activeTab === 'export' ? 'active' : '' ?>">
        <?= svg_icon('download') ?>
        <span>Export</span>
    </a>
    <a href="/data/history" class="data-tab-link <?= $activeTab === 'history' ? 'active' : '' ?>">
        <?= svg_icon('clock') ?>
        <span>Verlauf</span>
    </a>
</nav>
