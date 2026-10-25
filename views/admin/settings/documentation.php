<?php
/**
 * @var string $pageTitle
 * @var string $htmlContent
 * @var string $rawMarkdown
 * @var int $docSize
 */
?>
<div class="mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <a href="/admin/settings?tab=documentation" class="btn btn-outline btn-sm">&larr; Zurück zu Systemeinstellungen</a>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="/kb/manual/admin" class="btn btn-outline-danger btn-sm">🛠️ Administrator-Handbuch</a>
        <a href="/kb/manual/user" class="btn btn-outline-primary btn-sm">📘 Benutzer-Handbuch</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <?= svg_icon('file-text') ?> Drucken / PDF
        </button>
    </div>
</div>

<div class="card shadow-sm p-4" style="max-width: 1100px; margin: 0 auto; background: #ffffff;">
    <div class="card-header border-bottom pb-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <span class="badge badge-info mb-2">System-Architektur &amp; Spezifikationen</span>
            <h1 class="h2 mb-1">Technische Gesamtdokumentation</h1>
            <p class="text-muted small mb-0">ServiceAnker Enterprise Edition &bull; Documentation-as-Code</p>
        </div>
        <div class="text-end text-muted small">
            <div><strong>Umfang:</strong> <?= number_format($docSize, 0, ',', '.') ?> Bytes</div>
            <div><strong>Status:</strong> Produktiv / Synchronisiert</div>
        </div>
    </div>

    <div class="card-body markdown-body" style="font-size: 1.02rem; color: #2d3748; line-height: 1.7;">
        <?= $htmlContent ?>
    </div>

    <div class="card-footer border-top pt-4 mt-5 text-center text-muted small">
        <p class="mb-2">ServiceAnker Technische Dokumentation &bull; Alle Rechte vorbehalten</p>
        <a href="#top" class="btn btn-outline btn-sm">&uarr; Nach oben</a>
    </div>
</div>

<style>
.markdown-body h2 { border-bottom: 2px solid #e2e8f0; padding-bottom: 0.5rem; margin-top: 2rem; color: #1a202c; }
.markdown-body h3 { margin-top: 1.5rem; color: #2b6cb0; }
.markdown-body pre { background: #1a202c !important; color: #f7fafc !important; border-radius: 6px; }
.markdown-body table { width: 100%; margin: 1rem 0; border-collapse: collapse; }
.markdown-body table th, .markdown-body table td { padding: 0.6rem 0.75rem; border: 1px solid #cbd5e0; }
.markdown-body table th { background: #edf2f7; font-weight: 600; }
@media print {
    body { background: #fff !important; }
    .sidebar, .navbar, .btn, .mb-4 { display: none !important; }
    .card { border: none !important; box-shadow: none !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
}
</style>
