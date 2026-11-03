<?php
/**
 * @var string $title
 * @var string $manualType ('user' | 'admin')
 * @var string $htmlContent
 * @var string $rawMarkdown
 */
$canViewAdminManual = \App\Core\Session::hasPermission('system.settings') || \App\Core\Session::get('role_slug') === 'admin';
?>
<div class="mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <a href="/kb" class="btn btn-outline btn-sm">&larr; Zurück zur Wissensdatenbank</a>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($manualType === 'user' && $canViewAdminManual): ?>
            <a href="/kb/manual/admin" class="btn btn-secondary btn-sm"><?= svg_icon('tool', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;']) ?> Zum Administrator-Handbuch</a>
        <?php elseif ($manualType === 'admin'): ?>
            <a href="/kb/manual/user" class="btn btn-secondary btn-sm"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;']) ?> Zum Benutzer-Handbuch</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">
            <?= svg_icon('file-text') ?> Drucken / PDF
        </button>
    </div>
</div>

<div id="top" class="card shadow-sm p-4" style="background: #ffffff;">
    <div class="card-header border-bottom pb-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <span class="badge <?= $manualType === 'admin' ? 'badge-danger' : 'badge-primary' ?> mb-2">
                <?= $manualType === 'admin' ? 'Systemadministration' : 'Endanwender & Support' ?>
            </span>
            <h1 class="h2 mb-1"><?= e($title) ?></h1>
            <p class="text-muted small mb-0">Offizielle Systemdokumentation &bull; ServiceAnker Enterprise Edition</p>
        </div>
        <div class="text-end text-muted small">
            <div><strong>Status:</strong> Gültig / Produktiv</div>
            <div><strong>Bereich:</strong> Knowledge-Management (/kb)</div>
        </div>
    </div>

    <div class="card-body markdown-body" style="font-size: 1.02rem; color: #2d3748;">
        <?= $htmlContent ?>
    </div>

    <div class="card-footer border-top pt-4 mt-5 text-center text-muted small">
        <p class="mb-2">ServiceAnker Dokumentationssystem &bull; Documentation-as-Code</p>
        <a href="#top" class="btn btn-outline btn-sm">&uarr; Nach oben</a>
    </div>
</div>

<style>
.markdown-body h2 { border-bottom: 2px solid #e2e8f0; padding-bottom: 0.5rem; margin-top: 2rem; }
.markdown-body h3 { margin-top: 1.5rem; color: #2b6cb0; }
.markdown-body pre { background: #1a202c !important; color: #f7fafc !important; border-radius: 6px; }
.markdown-body table { width: 100%; margin: 1rem 0; border-collapse: collapse; }
.markdown-body table th, .markdown-body table td { padding: 0.6rem 0.75rem; border: 1px solid #cbd5e0; }
.markdown-body table th { background: #edf2f7; font-weight: 600; }
@media print {
    body { background: #fff !important; }
    .app-sidebar, .sidebar, .sidebar-backdrop, .navbar, .app-topbar, #global-maintenance-banner, .btn, .mb-4, .no-print { display: none !important; }
    .card { border: none !important; box-shadow: none !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
}
</style>
