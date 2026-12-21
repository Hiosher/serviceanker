<?php
declare(strict_types=1);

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

$monthName = match ($firstOfMonth->format('m')) {
    '01' => __('changes.calendar.months.m01'),
    '02' => __('changes.calendar.months.m02'),
    '03' => __('changes.calendar.months.m03'),
    '04' => __('changes.calendar.months.m04'),
    '05' => __('changes.calendar.months.m05'),
    '06' => __('changes.calendar.months.m06'),
    '07' => __('changes.calendar.months.m07'),
    '08' => __('changes.calendar.months.m08'),
    '09' => __('changes.calendar.months.m09'),
    '10' => __('changes.calendar.months.m10'),
    '11' => __('changes.calendar.months.m11'),
    default => __('changes.calendar.months.m12'),
};
$monthLabel = $monthName . ' ' . $firstOfMonth->format('Y');
$todayUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
$buildCalendarUrl = static function (?string $month) use ($selectedCategory, $selectedPhase): string {
    $params = [];
    if ($month !== null && $month !== '') {
        $params['month'] = $month;
    }
    if ($selectedCategory !== null) {
        $params['category'] = $selectedCategory->value;
    }
    if ($selectedPhase !== null) {
        $params['phase'] = $selectedPhase->value;
    }
    return '/changes/calendar' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="<?= e($buildCalendarUrl($prevMonth)) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('chevron-left') ?> <?= _e('changes.calendar.btn_prev_month') ?>
        </a>
        <a href="<?= e($buildCalendarUrl(null)) ?>" class="btn btn-ghost btn-sm" title="<?= _e('changes.calendar.btn_today_title') ?>"><?= e($monthLabel) ?></a>
        <a href="<?= e($buildCalendarUrl($nextMonth)) ?>" class="btn btn-outline btn-sm">
            <?= _e('changes.calendar.btn_next_month') ?> <?= svg_icon('chevron-right') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/changes" class="btn btn-outline btn-sm"><?= _e('changes.calendar.btn_list_view') ?></a>
        <?php if (\App\Core\Session::hasPermission('change.create') && !is_revisor()): ?>
            <a href="/changes/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('changes.index.btn_plan') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Einheitliche Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/changes/calendar" class="filter-bar">
        <input type="hidden" name="month" value="<?= e($currentMonth) ?>">
        <div class="form-group filter-field">
            <label for="cal_cat"><?= _e('changes.index.filter_category_label') ?></label>
            <select id="cal_cat" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('changes.index.filter_category_all') ?></option>
                <?php foreach (ChangeCategory::cases() as $cc): ?>
                    <option value="<?= e($cc->value) ?>" <?= $selectedCategory === $cc ? 'selected' : '' ?>>
                        <?= e($cc->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="cal_phase"><?= _e('changes.index.filter_phase_label') ?></label>
            <select id="cal_phase" name="phase" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('changes.index.filter_phase_all') ?></option>
                <?php foreach (ChangePhase::cases() as $cp): ?>
                    <option value="<?= e($cp->value) ?>" <?= $selectedPhase === $cp ? 'selected' : '' ?>>
                        <?= e($cp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('changes.index.btn_filter') ?></button>
            <?php if ($selectedCategory !== null || $selectedPhase !== null): ?>
                <a href="/changes/calendar?month=<?= e($currentMonth) ?>" class="btn btn-outline btn-sm"><?= _e('changes.index.btn_reset') ?></a>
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
                        <th><?= _e('changes.calendar.weekdays.mon') ?></th>
                        <th><?= _e('changes.calendar.weekdays.tue') ?></th>
                        <th><?= _e('changes.calendar.weekdays.wed') ?></th>
                        <th><?= _e('changes.calendar.weekdays.thu') ?></th>
                        <th><?= _e('changes.calendar.weekdays.fri') ?></th>
                        <th><?= _e('changes.calendar.weekdays.sat') ?></th>
                        <th><?= _e('changes.calendar.weekdays.sun') ?></th>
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
                                    $isToday = ($dateStr === $todayUtc);
                                    ?>
                                    <td class="<?= $isToday ? 'calendar-day-today' : '' ?>">
                                        <div class="flex-between">
                                            <strong><?= (int) $day ?></strong>
                                            <?php if ($isToday): ?>
                                                <span class="badge badge-info"><?= _e('changes.calendar.badge_today') ?></span>
                                            <?php endif; ?>
                                        </div>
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
