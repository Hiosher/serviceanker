<?php
/**
 * @var string $activeTab
 */
?>
<div class="tab-nav mb-lg" style="display:flex;border-bottom:1px solid var(--border-color,#e2e8f0);gap:0.5rem;padding:0 0.5rem;margin-bottom:1.5rem;flex-wrap:wrap;">
    <a href="/data/templates/import" class="tab-btn <?= $activeTab === 'import_templates' ? 'active' : '' ?>" style="text-decoration:none;display:inline-flex;align-items:center;gap:0.4rem;padding:0.6rem 1rem;font-weight:600;font-size:0.9rem;border-bottom:2px solid <?= $activeTab === 'import_templates' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $activeTab === 'import_templates' ? 'var(--primary,#2563eb)' : 'inherit' ?>;">
        <?= svg_icon('layers', ['style' => 'width:16px;height:16px;']) ?>
        <span>Import-Vorlagen</span>
    </a>
    <a href="/data/import" class="tab-btn <?= $activeTab === 'import_wizard' ? 'active' : '' ?>" style="text-decoration:none;display:inline-flex;align-items:center;gap:0.4rem;padding:0.6rem 1rem;font-weight:600;font-size:0.9rem;border-bottom:2px solid <?= $activeTab === 'import_wizard' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $activeTab === 'import_wizard' ? 'var(--primary,#2563eb)' : 'inherit' ?>;">
        <?= svg_icon('upload', ['style' => 'width:16px;height:16px;']) ?>
        <span>Import-Assistent</span>
    </a>
    <a href="/data/templates/export" class="tab-btn <?= $activeTab === 'export_templates' ? 'active' : '' ?>" style="text-decoration:none;display:inline-flex;align-items:center;gap:0.4rem;padding:0.6rem 1rem;font-weight:600;font-size:0.9rem;border-bottom:2px solid <?= $activeTab === 'export_templates' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $activeTab === 'export_templates' ? 'var(--primary,#2563eb)' : 'inherit' ?>;">
        <?= svg_icon('table', ['style' => 'width:16px;height:16px;']) ?>
        <span>Export-Vorlagen</span>
    </a>
    <a href="/data/export" class="tab-btn <?= $activeTab === 'export' ? 'active' : '' ?>" style="text-decoration:none;display:inline-flex;align-items:center;gap:0.4rem;padding:0.6rem 1rem;font-weight:600;font-size:0.9rem;border-bottom:2px solid <?= $activeTab === 'export' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $activeTab === 'export' ? 'var(--primary,#2563eb)' : 'inherit' ?>;">
        <?= svg_icon('download', ['style' => 'width:16px;height:16px;']) ?>
        <span>Export</span>
    </a>
    <a href="/data/history" class="tab-btn <?= $activeTab === 'history' ? 'active' : '' ?>" style="text-decoration:none;display:inline-flex;align-items:center;gap:0.4rem;padding:0.6rem 1rem;font-weight:600;font-size:0.9rem;border-bottom:2px solid <?= $activeTab === 'history' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $activeTab === 'history' ? 'var(--primary,#2563eb)' : 'inherit' ?>;">
        <?= svg_icon('hourglass', ['style' => 'width:16px;height:16px;']) ?>
        <span>Verlauf</span>
    </a>
</div>
