<?php
declare(strict_types=1);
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
        <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.label.btn_back_ci', ['number' => $ci->ciNumber]) ?></a>
    </div>
    <div class="action-group">
        <a href="/cmdb/<?= (int) $ci->id ?>/label?format=svg" class="btn btn-outline btn-sm" download="asset-label-<?= e($ci->ciNumber) ?>.svg">
            <?= svg_icon('download') ?> <?= _e('cmdb.label.btn_download_svg') ?>
        </a>
        <button type="button" data-print-page="true" class="btn btn-primary btn-sm">
            <?= svg_icon('printer') ?> <?= _e('cmdb.label.btn_print') ?>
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
        <h3><?= _e('cmdb.label.card_title') ?></h3>
    </div>
    <div class="card-body">
        <div class="grid-two-col">
            <dl class="meta-list">
                <dt><?= _e('cmdb.label.meta_ci_number') ?></dt>
                <dd class="text-mono text-bold"><code><?= e($ci->ciNumber) ?></code></dd>

                <dt><?= _e('cmdb.label.meta_asset_tag') ?></dt>
                <dd class="text-mono text-bold"><?= e($ci->assetTag ?? '–') ?></dd>

                <dt><?= _e('cmdb.label.meta_barcode') ?></dt>
                <dd class="text-mono"><?= e($barcodeVal) ?></dd>

                <dt><?= _e('cmdb.label.meta_url') ?></dt>
                <dd>
                    <a href="<?= safe_href($scanUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($scanUrl) ?></a>
                </dd>
            </dl>
            <div class="label-qr-box">
                <div class="label-qr-svg">
                    <?= $qrSvg ?>
                </div>
                <small class="text-muted"><?= _e('cmdb.label.qr_hint') ?></small>
            </div>
        </div>
    </div>
</div>
