<?php
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var string $labelSvg
 * @var string $scanUrl
 * @var string $qrSvg
 * @var string $barcodeSvg
 * @var string $barcodeVal
 */
?>
<div class="no-print mb-lg flex-between">
    <div class="action-group">
        <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück (<?= e($ci->ciNumber) ?>)</a>
        <h2 class="mt-0 mb-0">Geräte-Etikett</h2>
    </div>
    <div class="action-group">
        <a href="/cmdb/<?= (int) $ci->id ?>/label?format=svg" class="btn btn-outline btn-sm" download="asset-label-<?= e($ci->ciNumber) ?>.svg">
            <?= svg_icon('download') ?> Herunterladen (SVG)
        </a>
        <button type="button" data-print-page="true" class="btn btn-primary btn-sm">
            <?= svg_icon('printer') ?> Drucken
        </button>
    </div>
</div>

<div class="label-preview-card mb-lg print-container">
    <div class="label-wrapper">
        <?= $labelSvg ?>
    </div>
</div>

<div class="card no-print">
    <div class="card-header">
        <h3>Etiketten-Details</h3>
    </div>
    <div class="card-body">
        <div class="grid-two-col">
            <dl class="meta-list">
                <dt>CI-Nummer:</dt>
                <dd class="text-mono fw-bold"><code><?= e($ci->ciNumber) ?></code></dd>

                <dt>Inventarnummer:</dt>
                <dd class="text-mono fw-bold"><?= e($ci->assetTag ?? '–') ?></dd>

                <dt>Barcode:</dt>
                <dd class="text-mono"><?= e($barcodeVal) ?></dd>

                <dt>Adresse (URL):</dt>
                <dd>
                    <a href="<?= e($scanUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($scanUrl) ?></a>
                </dd>
            </dl>
            <div class="label-qr-box">
                <div class="label-qr-svg">
                    <?= $qrSvg ?>
                </div>
                <small class="text-muted">QR-Code für Mobilgeräte</small>
            </div>
        </div>
    </div>
</div>
