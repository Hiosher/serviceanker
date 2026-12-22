<?php
declare(strict_types=1);

use App\DTOs\PaginationDto;

/**
 * Zentrale, barrierefreie Tabellen-Paginierungsleiste (F-101, docs/gui_guidelines.md § 5.4).
 *
 * Erwartet:
 * @var PaginationDto|null $pagination
 * @var int|null $paginationItemCount Optional: tatsächliche Zeilenanzahl der aktuellen Seite
 */
if (!isset($pagination) || !$pagination instanceof PaginationDto || !$pagination->shouldShowBar()) {
    return;
}

$pageCount = isset($paginationItemCount) && is_int($paginationItemCount) ? $paginationItemCount : null;
$totalPages = $pagination->totalPages();
?>
<div class="table-pagination-bar">
    <div class="table-pagination-info text-muted">
        <?= _e('common.pagination.range', [
            'from'  => format_number($pagination->rangeStart(), 0),
            'to'    => format_number($pagination->rangeEnd($pageCount), 0),
            'total' => format_number($pagination->totalItems, 0),
        ]) ?>
    </div>
    <div class="table-pagination-controls">
        <?php if (count($pagination->allowedPerPages) > 1): ?>
            <div class="table-pagination-per-page" role="group" aria-label="<?= _e('common.pagination.per_page_aria') ?>">
                <span class="text-muted"><?= _e('common.pagination.per_page') ?></span>
                <?php foreach ($pagination->allowedPerPages as $ppOpt): ?>
                    <a href="<?= safe_href($pagination->urlForPerPage($ppOpt)) ?>"
                       class="btn btn-xs <?= $pagination->perPage === $ppOpt ? 'btn-secondary' : 'btn-outline' ?>"
                       <?= $pagination->perPage === $ppOpt ? 'aria-current="true"' : '' ?>>
                        <?= (int) $ppOpt ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($totalPages > 1): ?>
            <nav class="table-pagination-nav action-group" aria-label="<?= _e('common.pagination.nav_aria') ?>">
                <?php if ($pagination->hasPrevious()): ?>
                    <a href="<?= safe_href($pagination->urlForPage($pagination->page - 1)) ?>" class="btn btn-xs btn-outline" rel="prev">
                        <?= svg_icon('chevron-left') ?> <?= _e('common.pagination.prev') ?>
                    </a>
                <?php endif; ?>
                <span class="table-pagination-pages">
                    <?php foreach ($pagination->pageNumbers() as $pageNum): ?>
                        <?php if ($pageNum === null): ?>
                            <span class="table-pagination-ellipsis text-muted" aria-hidden="true">&hellip;</span>
                        <?php elseif ($pageNum === $pagination->page): ?>
                            <span class="btn btn-xs btn-secondary table-pagination-num" aria-current="page"><?= (int) $pageNum ?></span>
                        <?php else: ?>
                            <a href="<?= safe_href($pagination->urlForPage($pageNum)) ?>"
                               class="btn btn-xs btn-outline table-pagination-num"
                               aria-label="<?= _e('common.pagination.goto_page_aria', ['page' => $pageNum]) ?>">
                                <?= (int) $pageNum ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </span>
                <span class="table-pagination-page text-muted">
                    <?= _e('common.pagination.page_of', ['page' => $pagination->page, 'pages' => $totalPages]) ?>
                </span>
                <?php if ($pagination->hasNext()): ?>
                    <a href="<?= safe_href($pagination->urlForPage($pagination->page + 1)) ?>" class="btn btn-xs btn-outline" rel="next">
                        <?= _e('common.pagination.next') ?> <?= svg_icon('chevron-right') ?>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</div>
