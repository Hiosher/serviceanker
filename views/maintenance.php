<?php
/**
 * @var array<string, mixed>|null $details
 */
http_response_code(503);
header('Retry-After: 300');
?>
<div class="card" style="max-width:540px;margin:3rem auto;padding:2.5rem;text-align:center;box-shadow:0 10px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1);border-top:4px solid var(--warning,#f59e0b);">
    <div style="font-size:3rem;margin-bottom:1rem;">⚙️</div>
    <h1 style="font-size:1.6rem;font-weight:700;margin-bottom:0.75rem;color:#0f172a;">Wartungsarbeiten im Gange</h1>
    
    <p style="color:#475569;font-size:1rem;line-height:1.6;margin-bottom:1.5rem;">
        ServiceAnker befindet sich aktuell im geplanten Wartungsmodus.
        Um Datenverluste und Inkonsistenzen während der laufenden Systemarbeiten zu verhindern, werden alle Zugriffe vorübergehend auf diese Hinweisseite umgeleitet.
    </p>

    <?php if (!empty($details['reason'])): ?>
        <div style="background:#fef3c7;border:1px solid #fde68a;color:#92400e;border-radius:6px;padding:0.85rem 1.25rem;font-size:0.9rem;margin-bottom:1.5rem;">
            <strong>Grund:</strong> <?= e($details['reason']) ?>
        </div>
    <?php endif; ?>

    <div style="border-top:1px solid #e2e8f0;padding-top:1.25rem;display:flex;justify-content:center;gap:1rem;flex-wrap:wrap;">
        <button type="button" onclick="window.location.reload();" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:0.5rem;">
            🔄 Seite neu laden
        </button>
        <a href="/status" class="btn btn-outline" style="display:inline-flex;align-items:center;gap:0.5rem;">
            📊 Service-Status-Page
        </a>
    </div>

    <div style="margin-top:1.5rem;font-size:0.8rem;color:#94a3b8;">
        Voraussichtliche Dauer: wenige Minuten. Vielen Dank für Ihre Geduld!
    </div>
</div>
