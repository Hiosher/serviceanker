<?php
/**
 * Wiederverwendbares Partial für Ticket-Status-Badges.
 *
 * @var \App\Enums\TicketStatus $status
 */
?>
<span class="badge <?= e($status->badgeClass()) ?>">
    <?= e($status->label()) ?>
    <?php if ($status->pausesSla()): ?>
        <span title="Frist pausiert">⏸</span>
    <?php endif; ?>
</span>
