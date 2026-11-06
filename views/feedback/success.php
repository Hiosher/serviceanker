<?php
/**
 * @var int $rating
 */
?>
<div class="card" style="max-width:520px;margin:3rem auto;padding:2.5rem;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.08);border-radius:12px;">
    <div style="display:inline-flex;align-items:center;justify-content:center;width:64px;height:64px;border-radius:50%;background:#ecfdf5;color:#059669;margin-bottom:1.25rem;">
        <?= svg_icon('check-circle', ['style' => 'width:36px;height:36px;']) ?>
    </div>

    <h2 style="margin:0 0 0.5rem 0;font-size:1.5rem;">Vielen Dank für deine Bewertung!</h2>

    <div style="display:flex;justify-content:center;gap:0.35rem;margin:1rem 0;color:#f59e0b;">
        <?php for ($i = 1; $i <= 5; $i++): ?>
            <?= svg_icon($i <= $rating ? 'star-filled' : 'star', ['style' => 'width:28px;height:28px;color:' . ($i <= $rating ? '#f59e0b' : '#cbd5e1') . ';']) ?>
        <?php endfor; ?>
    </div>

    <p class="text-muted" style="margin:0 0 1.5rem 0;font-size:0.95rem;line-height:1.5;">
        Deine Rückmeldung wurde erfolgreich übermittelt. Sie hilft uns dabei, unseren IT-Service und unsere Supportprozesse kontinuierlich zu verbessern.
    </p>

    <a href="/" class="btn btn-outline btn-sm">
        Zurück zum Service-Portal
    </a>
</div>
