<?php
/**
 * @var string $title
 * @var string $manualType ('user' | 'admin')
 * @var string $htmlContent
 * @var string $rawMarkdown
 */
$canViewAdminManual = \App\Core\Session::hasPermission('system.settings') || \App\Core\Session::get('role_slug') === 'admin';
?>
<div class="flex-between mb-md no-print">
    <div>
        <a href="/kb" class="btn btn-outline btn-sm">&larr; Zurück zur Wissensdatenbank</a>
    </div>
    <div class="d-flex align-items-center gap-xs">
        <?php if ($manualType === 'user' && $canViewAdminManual): ?>
            <a href="/kb/manual/admin" class="btn btn-secondary btn-sm"><?= svg_icon('tool') ?> Zum Administrator-Handbuch</a>
        <?php elseif ($manualType === 'admin'): ?>
            <a href="/kb/manual/user" class="btn btn-secondary btn-sm"><?= svg_icon('book-open') ?> Zum Benutzer-Handbuch</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline btn-sm" data-print-page>
            <?= svg_icon('file-text') ?> Drucken / PDF
        </button>
    </div>
</div>

<div id="top" class="card">
    <div class="card-header flex-between">
        <div>
            <span class="badge <?= $manualType === 'admin' ? 'badge-danger' : 'badge-primary' ?> mb-xs">
                <?= $manualType === 'admin' ? 'Systemadministration' : 'Endanwender & Support' ?>
            </span>
            <h2><?= e($title) ?></h2>
            <p class="text-muted small mb-0">Offizielle Systemdokumentation &bull; ServiceAnker Enterprise Edition</p>
        </div>
        <div class="text-right text-muted small">
            <div><strong>Status:</strong> Gültig / Produktiv</div>
            <div><strong>Bereich:</strong> Wissensdatenbank (/kb)</div>
        </div>
    </div>

    <div class="card-body markdown-body">
        <?= $htmlContent ?>
    </div>

    <div class="card-footer text-center text-muted small no-print">
        <p class="mb-xs">ServiceAnker Dokumentationssystem &bull; Documentation-as-Code</p>
        <a href="#top" class="btn btn-outline btn-sm">&uarr; Nach oben</a>
    </div>
</div>
