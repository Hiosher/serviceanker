<?php
/**
 * @var \App\Models\ConfigurationItem $ci
 * @var string $labelSvg
 * @var string $scanUrl
 * @var string $qrSvg
 * @var string $barcodeSvg
 * @var string $barcodeVal
 */
?>
<div class="no-print mb-4 flex-between">
    <div>
        <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline btn-sm">&larr; Zurück zum CI (<?= e($ci->ciNumber) ?>)</a>
        <h2 class="mt-2">Asset-Label Druckansicht</h2>
        <p class="text-muted">Standardisiertes Etikett für physische Inventarisierung und mobile Schnellerfassung.</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <a href="/cmdb/<?= e($ci->id) ?>/label?format=svg" class="btn btn-outline btn-sm" download="asset-label-<?= e($ci->ciNumber) ?>.svg">
            ⬇️ SVG herunterladen
        </a>
        <button onclick="window.print()" class="btn btn-primary">
            🖨️ Jetzt drucken
        </button>
    </div>
</div>

<style>
/* Druckoptimiertes Styling für Etikettendrucker (z.B. Brother, Dymo, Zebra) */
@media print {
    body {
        margin: 0;
        padding: 0;
        background: #ffffff !important;
    }
    header, nav, footer, .sidebar, .no-print, .alert {
        display: none !important;
    }
    .print-container {
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        display: flex;
        justify-content: center;
        align-items: center;
    }
    .label-wrapper {
        border: none !important;
        box-shadow: none !important;
        page-break-inside: avoid;
    }
}

.label-preview-card {
    background: #ffffff;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 8px;
    padding: 2rem;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    display: flex;
    flex-direction: column;
    align-items: center;
}

.label-wrapper {
    background: #ffffff;
    display: inline-block;
    padding: 0.5rem;
    border-radius: 6px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}
</style>

<div class="label-preview-card mb-4 print-container">
    <div class="label-wrapper">
        <?= $labelSvg ?>
    </div>
</div>

<div class="card no-print mt-4">
    <div class="card-header">
        <h3>Etiketten-Details & Scan-Ziel</h3>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">CI-Nummer:</dt>
                    <dd class="col-sm-8 font-monospace font-weight-bold"><code><?= e($ci->ciNumber) ?></code></dd>

                    <dt class="col-sm-4 text-muted">Asset-Tag:</dt>
                    <dd class="col-sm-8 font-monospace font-weight-bold"><?= e($ci->assetTag ?? '—') ?></dd>

                    <dt class="col-sm-4 text-muted">Barcode-Inhalt:</dt>
                    <dd class="col-sm-8 font-monospace"><?= e($barcodeVal) ?></dd>

                    <dt class="col-sm-4 text-muted">Ziel-URL:</dt>
                    <dd class="col-sm-8 text-break">
                        <a href="<?= e($scanUrl) ?>" target="_blank" class="small"><?= e($scanUrl) ?></a>
                    </dd>
                </dl>
            </div>
            <div class="col-md-6 d-flex flex-column align-items-center justify-content-center text-center p-3" style="background:#f8fafc; border-radius:6px;">
                <div style="width:120px;height:120px;" class="mb-2">
                    <?= $qrSvg ?>
                </div>
                <small class="text-muted">QR-Code leitet direkt zur mobilen Schnellerfassung</small>
            </div>
        </div>
    </div>
</div>
