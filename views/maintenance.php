<?php
/**
 * @var array<string, mixed>|null $details
 */
http_response_code(503);
header('Retry-After: 300');
?>
<div class="card guest-feedback-card guest-feedback-card-center maintenance-card">
    <div class="text-warning mb-sm">
        <?= svg_icon('tool', ['class' => 'icon', 'style' => 'width:48px;height:48px;']) ?>
    </div>
    <h1 class="guest-feedback-title">Wartungsarbeiten im Gange</h1>

    <p class="text-muted mb-md">
        ServiceAnker befindet sich aktuell im geplanten Wartungsmodus.
        Um Datenverluste und Inkonsistenzen während der laufenden Systemarbeiten zu verhindern, werden alle Zugriffe vorübergehend auf diese Hinweisseite umgeleitet.
    </p>

    <?php if (!empty($details['reason'])): ?>
        <div class="maintenance-reason-box">
            <strong>Grund:</strong> <?= e($details['reason']) ?>
        </div>
    <?php endif; ?>

    <div class="maintenance-actions">
        <button type="button" data-reload-page class="btn btn-primary">
            <?= svg_icon('refresh-cw', ['class' => 'icon']) ?> Seite neu laden
        </button>
        <a href="/status" class="btn btn-outline">
            <?= svg_icon('activity', ['class' => 'icon']) ?> Systemstatus
        </a>
    </div>

    <div class="small text-muted mt-md">
        Voraussichtliche Dauer: wenige Minuten. Vielen Dank für deine Geduld!
    </div>
</div>
