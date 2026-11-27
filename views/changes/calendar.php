<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;

/**
 * @var list<\App\Models\ChangeRequest> $entries
 * @var string $currentMonth
 * @var \DateTimeImmutable $firstOfMonth
 * @var \DateTimeImmutable $lastOfMonth
 * @var string $prevMonth
 * @var string $nextMonth
 * @var ChangeCategory|null $selectedCategory
 * @var ChangePhase|null $selectedPhase
 */

$daysInMonth = (int) $firstOfMonth->format('t');
$firstWeekday = (int) $firstOfMonth->format('N'); // 1 (Mo) .. 7 (So)

$entriesByDay = [];
foreach ($entries as $chg) {
    $cursor = $chg->plannedStartAt->setTime(0, 0, 0);
    $endDay = $chg->plannedEndAt->setTime(23, 59, 59);
    $safety = 0;
    while ($cursor <= $endDay && $safety < 62) {
        $dayKey = $cursor->format('Y-m-d');
        $entriesByDay[$dayKey][] = $chg;
        $cursor = $cursor->modify('+1 day');
        $safety++;
    }
}

$monthNames = [
    1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April',
    5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
];
$monthLabel = ($monthNames[(int) $firstOfMonth->format('n')] ?? $firstOfMonth->format('F')) . ' ' . $firstOfMonth->format('Y');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/changes/calendar?month=<?= e($prevMonth) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('chevron-left') ?> Vorheriger Monat
        </a>
        <a href="/changes/calendar" class="btn btn-ghost btn-sm"><?= e($monthLabel) ?></a>
        <a href="/changes/calendar?month=<?= e($nextMonth) ?>" class="btn btn-outline btn-sm">
            Nächster Monat <?= svg_icon('chevron-right') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/changes" class="btn btn-outline btn-sm">Listenansicht</a>
        <?php if (\App\Core\Session::hasPermission('change.create') && \App\Core\Session::get('role_slug') !== 'revisor'): ?>
            <a href="/changes/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Änderung planen
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Einheitliche Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/changes/calendar" class="filter-bar">
        <input type="hidden" name="month" value="<?= e($currentMonth) ?>">
        <div class="form-group filter-field">
            <label for="cal_cat">Änderungsart (Change-Art)</label>
            <select id="cal_cat" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Arten –</option>
                <?php foreach (ChangeCategory::cases() as $cc): ?>
                    <option value="<?= e($cc->value) ?>" <?= $selectedCategory === $cc ? 'selected' : '' ?>>
                        <?= e($cc->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="cal_phase">Phase</label>
            <select id="cal_phase" name="phase" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Phasen –</option>
                <?php foreach (ChangePhase::cases() as $cp): ?>
                    <option value="<?= e($cp->value) ?>" <?= $selectedPhase === $cp ? 'selected' : '' ?>>
                        <?= e($cp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($selectedCategory !== null || $selectedPhase !== null): ?>
                <a href="/changes/calendar?month=<?= e($currentMonth) ?>" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Monatskalender -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Mo</th>
                        <th>Di</th>
                        <th>Mi</th>
                        <th>Do</th>
                        <th>Fr</th>
                        <th>Sa</th>
                        <th>So</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $day = 1;
                    $cell = 1;
                    while ($day <= $daysInMonth):
                    ?>
                        <tr>
                            <?php for ($wd = 1; $wd <= 7; $wd++): ?>
                                <?php if (($cell < $firstWeekday) || ($day > $daysInMonth)): ?>
                                    <td class="text-muted"></td>
                                <?php else: ?>
                                    <?php
                                    $dateStr = sprintf('%s-%02d', $currentMonth, $day);
                                    $dayEntries = $entriesByDay[$dateStr] ?? [];
                                    ?>
                                    <td>
                                        <div><strong><?= (int) $day ?></strong></div>
                                        <?php foreach ($dayEntries as $chg): ?>
                                            <div class="mt-xs">
                                                <a href="/changes/<?= e($chg->id) ?>" class="badge <?= e($chg->changePhase->badgeClass()) ?>">
                                                    <?= e($chg->changeNumber) ?> · <?= e($chg->title) ?>
                                                </a>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <?php $day++; ?>
                                <?php endif; ?>
                                <?php $cell++; ?>
                            <?php endfor; ?>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
