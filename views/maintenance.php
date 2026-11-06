<?php
/**
 * @var array<string, mixed>|null $details
 */
http_response_code(503);
header('Retry-After: 300');
?>
<div class="card" style="max-width:540px;margin:3rem auto;padding:2.5rem;text-align:center;box-shadow:var(--shadow-sm);border-top:4px solid var(--warning);">
    <div style="margin-bottom:1rem;color:var(--warning);">
        <?= svg_icon('tool', ['class' => 'icon', 'style' => 'width:48px;height:48px;']) ?>
    </div>
    <h1 style="font-size:1.6rem;font-weight:700;margin-bottom:0.75rem;color:var(--text-main);">Wartungsarbeiten im Gange</h1>
    
    <p style="color:var(--text-muted);font-size:1rem;line-height:1.6;margin-bottom:1.5rem;">
        ServiceAnker befindet sich aktuell im geplanten Wartungsmodus.
        Um Datenverluste und Inkonsistenzen während der laufenden Systemarbeiten zu verhindern, werden alle Zugriffe vorübergehend auf diese Hinweisseite umgeleitet.
    </p>

    <?php if (!empty($details['reason'])): ?>
        <div style="background:var(--bg-subtle);border:1px solid var(--warning);color:var(--warning);border-radius:var(--radius);padding:0.85rem 1.25rem;font-size:0.9rem;margin-bottom:1.5rem;">
            <strong>Grund:</strong> <?= e($details['reason']) ?>
        </div>
    <?php endif; ?>

    <div style="border-top:1px solid var(--border-color);padding-top:1.25rem;display:flex;justify-content:center;gap:1rem;flex-wrap:wrap;">
        <button type="button" onclick="window.location.reload();" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:0.5rem;">
            <?= svg_icon('refresh-cw', ['class' => 'icon']) ?> Seite neu laden
        </button>
        <a href="/status" class="btn btn-outline" style="display:inline-flex;align-items:center;gap:0.5rem;">
            <?= svg_icon('activity', ['class' => 'icon']) ?> Systemstatus
        </a>
    </div>

    <div style="margin-top:1.5rem;font-size:0.8rem;color:var(--text-muted);">
        Voraussichtliche Dauer: wenige Minuten. Vielen Dank für deine Geduld!
    </div>
</div>
