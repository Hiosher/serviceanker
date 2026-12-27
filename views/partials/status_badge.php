<?php
declare(strict_types=1);
/**
 * Wiederverwendbares Partial für Ticket-Status-Badges.
 *
 * @var \App\Enums\TicketStatus $status
 */
?>
<span class="badge <?= e($status->badgeClass()) ?>">
    <?= e($status->label()) ?>
    <?php if ($status->pausesSla()): ?>
        <span title="<?= _e('tickets.show.broadcasts_sla_paused') ?>"><?= svg_icon('pause') ?></span>
    <?php endif; ?>
</span>
