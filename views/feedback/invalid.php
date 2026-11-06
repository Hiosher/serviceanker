<?php
/**
 * @var string $title
 * @var string $message
 * @var \App\Models\TicketFeedback|null $feedback
 */
?>
<div class="card" style="max-width:520px;margin:3rem auto;padding:2.5rem;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.08);border-radius:12px;">
    <div style="display:inline-flex;align-items:center;justify-content:center;width:64px;height:64px;border-radius:50%;background:#fef2f2;color:var(--danger);margin-bottom:1.25rem;">
        <?= svg_icon('info', ['style' => 'width:36px;height:36px;']) ?>
    </div>

    <h2 style="margin:0 0 0.5rem 0;font-size:1.35rem;"><?= e($title) ?></h2>

    <p class="text-muted" style="margin:0 0 1.5rem 0;font-size:0.95rem;line-height:1.5;">
        <?= e($message) ?>
    </p>

    <?php if (isset($feedback) && $feedback->isSubmitted() && $feedback->rating !== null): ?>
        <div style="background:#f8fafc;padding:1rem;border-radius:8px;border:1px solid #e2e8f0;margin-bottom:1.5rem;display:inline-block;">
            <div style="font-size:0.85rem;color:#64748b;margin-bottom:0.25rem;">Deine abgegebene Bewertung:</div>
            <div style="display:flex;justify-content:center;gap:0.25rem;color:#f59e0b;">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <?= svg_icon($i <= $feedback->rating ? 'star-filled' : 'star', ['style' => 'width:22px;height:22px;color:' . ($i <= $feedback->rating ? '#f59e0b' : '#cbd5e1') . ';']) ?>
                <?php endfor; ?>
            </div>
            <?php if ($feedback->comment !== null && $feedback->comment !== ''): ?>
                <div style="margin-top:0.5rem;font-size:0.85rem;font-style:italic;color:#334155;">
                    &bdquo;<?= e($feedback->comment) ?>&ldquo;
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div>
        <a href="/" class="btn btn-outline btn-sm">
            Zurück zur Startseite
        </a>
    </div>
</div>
