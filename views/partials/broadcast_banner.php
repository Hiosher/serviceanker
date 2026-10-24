<?php
/**
 * Wiederverwendbares Incident-Broadcast-Banner für Ticket-Deflection (F-009).
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBanners
 */
$banners = $activeBanners ?? [];
?>
<?php if ($banners !== []): ?>
    <div class="broadcast-banners-container mb-lg">
        <?php foreach ($banners as $banner): ?>
            <div class="alert <?= e($banner->severity->alertClass()) ?>" style="margin-bottom:0.75rem;display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;">
                <div style="flex:1;min-width:280px;">
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.25rem;">
                        <span style="font-size:1.25rem;"><?= $banner->severity->icon() ?></span>
                        <strong style="font-size:1.05rem;"><?= e($banner->title) ?></strong>
                        <span class="badge <?= e($banner->severity->badgeClass()) ?>"><?= e($banner->severity->label()) ?></span>
                        <span class="badge <?= e($banner->status->badgeClass()) ?>"><?= e($banner->status->label()) ?></span>
                        <?php if ($banner->serviceName !== null): ?>
                            <span class="badge badge-neutral">Dienst: <?= e($banner->serviceName) ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size:0.92rem;line-height:1.45;margin-top:0.25rem;">
                        <?= nl2br(e($banner->message)) ?>
                    </div>
                    <div class="text-muted" style="font-size:0.78rem;margin-top:0.4rem;">
                        Gemeldet seit: <?= e(\App\Core\View::formatLocal($banner->startTime, 'd.m.Y H:i')) ?> Uhr
                        <?php if ($banner->pauseSla): ?>
                            &bull; <?= svg_icon('pause') ?> <em>Fristen sind während der Wartung pausiert</em>
                        <?php endif; ?>
                        &bull; <a href="/status" style="text-decoration:underline;">Systemstatus öffnen &rarr;</a>
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <form method="post" action="/status/subscribe" style="display:inline;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="broadcast_id" value="<?= e($banner->id) ?>">
                        <button type="submit" class="btn btn-sm btn-primary" title="Als Betroffener registrieren und E-Mail-Update bei Lösung erhalten">
                            <?= svg_icon('bell') ?> Ich bin auch betroffen
                        </button>
                    </form>
                    <button type="button" class="alert-dismiss-btn" title="Ausblenden" onclick="this.closest('.alert').remove();" aria-label="Hinweis schließen">
                        <?= svg_icon('x') ?>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
