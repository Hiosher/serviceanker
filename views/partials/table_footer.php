<?php
declare(strict_types=1);

use App\DTOs\PaginationDto;

/**
 * Zentrale, schlanke Tabellen-Fußleiste für nicht-paginierte Datentabellen (Stufe 2, F-129, docs/gui_guidelines.md § 5.4).
 *
 * Nutzt identische `.table-pagination-bar`-Optik wie `views/partials/pagination.php` (kompakte Eintragsanzahl links,
 * einheitlicher Vollbild-Button rechts) ohne Seitengrößen-Buttons oder Seitennavigation.
 *
 * Erwartet:
 * @var int $tableFooterTotal Gesamtanzahl der Einträge (ab 1 sichtbar, sofern `$tableFooterAlwaysShow` nicht true ist)
 * @var string $tableFooterKey Eindeutiger Vollbild-Schlüssel pro Ansicht (wird auf `^[a-z0-9_-]{1,64}$` sanitiziert)
 * @var bool|null $tableFooterFullscreen Optional: Vollbild-Button aktivieren (Standard: true)
 * @var bool|null $tableFooterLiveCount Optional: Live-Synchronisation bei clientseitiger JS-Filterung (Standard: false)
 * @var bool|null $tableFooterAlwaysShow Optional: Fußleiste auch bei 0 Einträgen rendern (Standard: false)
 */
$tfTotal = isset($tableFooterTotal) && is_numeric($tableFooterTotal) ? max(0, (int) $tableFooterTotal) : 0;
$tfKey = PaginationDto::sanitizeFullscreenKey((string) ($tableFooterKey ?? ''));
$tfFullscreen = !isset($tableFooterFullscreen) || (bool) $tableFooterFullscreen;
$tfLiveCount = isset($tableFooterLiveCount) && (bool) $tableFooterLiveCount;
$tfAlwaysShow = isset($tableFooterAlwaysShow) && (bool) $tableFooterAlwaysShow;

// Optionale Steuerungsvariablen zurücksetzen, damit Folgetabellen im selben View keine fremden Flags erben
$tableFooterFullscreen = null;
$tableFooterLiveCount = null;
$tableFooterAlwaysShow = null;

if ($tfTotal < 1 && !$tfAlwaysShow) {
    return;
}
?>
<div class="table-pagination-bar table-footer-bar"
     data-table-footer-bar="true"
     data-fs-total="<?= $tfTotal ?>"<?= $tfKey !== '' ? ' data-fs-key="' . e($tfKey) . '"' : '' ?><?= $tfLiveCount ? ' data-table-live-count="true"' : '' ?>>
    <div class="table-pagination-info text-muted" data-table-footer-count="true">
        <?= $tfTotal === 1
            ? _e('common.table_footer.count_one')
            : _e('common.table_footer.count', ['count' => format_number($tfTotal, 0)]) ?>
    </div>
    <?php if ($tfFullscreen && $tfKey !== ''): ?>
        <div class="table-pagination-controls">
            <button type="button"
                    class="btn btn-xs btn-outline table-fullscreen-toggle-btn"
                    data-table-fullscreen-toggle="true"
                    data-fs-key="<?= e($tfKey) ?>"
                    aria-pressed="false"
                    title="<?= _e('common.pagination.fullscreen_enter_title') ?>"
                    aria-label="<?= _e('common.pagination.fullscreen_enter_aria') ?>">
                <?= svg_icon('maximize-2', ['class' => 'table-fs-icon-enter']) ?>
                <?= svg_icon('minimize-2', ['class' => 'table-fs-icon-exit']) ?>
                <span class="table-fullscreen-toggle-label"><?= _e('common.pagination.fullscreen_enter') ?></span>
            </button>
        </div>
    <?php endif; ?>
</div>
