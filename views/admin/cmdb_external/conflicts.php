<?php
use App\Models\CmdbSyncConflict;

/**
 * @var list<CmdbSyncConflict> $conflicts
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */

$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Synchronisationskonflikte (<?= count($conflicts) ?>)</h2>
            <p class="text-muted" style="margin:0;font-size:0.9rem;">
                Kollisionen bei gleichzeitigen Änderungen im Service Desk und im externen Quellsystem.
            </p>
        </div>
        <a href="/admin/cmdb/external" class="btn btn-secondary btn-sm">Zurück zu Connectors</a>
    </div>

    <?php if (empty($conflicts)): ?>
        <div class="empty-state text-center" style="padding:3rem 1rem;">
            <?= svg_icon('check-circle', ['style' => 'width:48px;height:48px;color:#16a34a;']) ?>
            <h3 style="margin-top:1rem;color:#16a34a;">Keine offenen Konflikte</h3>
            <p class="text-muted">Alle Konfigurationselemente befinden sich im synchronen Zustand.</p>
        </div>
    <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:1.5rem;padding:1.5rem;">
            <?php foreach ($conflicts as $cf): ?>
                <div class="card" style="border:1px solid #fca5a5;border-radius:8px;padding:1.25rem;background:#fff5f5;">
                    <div class="flex-between mb-sm" style="display:flex;justify-content:space-between;align-items:center;">
                        <div>
                            <span class="badge badge-danger" style="background:#fee2e2;color:#991b1b;padding:0.2rem 0.5rem;border-radius:4px;font-size:0.75rem;font-weight:700;">
                                Kollision #<?= e($cf->id) ?>
                            </span>
                            <strong style="margin-left:0.5rem;font-size:1.05rem;"><?= e($cf->ciName ?? 'CI #' . $cf->ciId) ?></strong>
                            <code style="font-size:0.85rem;margin-left:0.35rem;"><?= e($cf->ciNumber ?? '') ?></code>
                        </div>
                        <div style="font-size:0.85rem;color:var(--text-muted,#64748b);">
                            Erkannt: <?= e($cf->createdAt->format('d.m.Y H:i:s')) ?>
                        </div>
                    </div>

                    <div class="grid grid-2 mb-md" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem;">
                        <!-- Lokale Werte -->
                        <div style="background:#ffffff;padding:1rem;border-radius:6px;border:1px solid #e2e8f0;">
                            <div style="font-weight:700;color:#2563eb;margin-bottom:0.5rem;display:flex;align-items:center;gap:0.35rem;">
                                <?= svg_icon('shield') ?> ServiceAnker (Lokal)
                            </div>
                            <pre style="margin:0;font-size:0.8rem;background:#f8fafc;padding:0.75rem;border-radius:4px;overflow-x:auto;"><?= e(json_encode($cf->localPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                        </div>

                        <!-- Remote Werte -->
                        <div style="background:#ffffff;padding:1rem;border-radius:6px;border:1px solid #e2e8f0;">
                            <div style="font-weight:700;color:#7c3aed;margin-bottom:0.5rem;display:flex;align-items:center;gap:0.35rem;">
                                <?= svg_icon('server') ?> Externes System (Remote)
                            </div>
                            <pre style="margin:0;font-size:0.8rem;background:#f8fafc;padding:0.75rem;border-radius:4px;overflow-x:auto;"><?= e(json_encode($cf->remotePayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                        </div>
                    </div>

                    <!-- Auflösungsformular -->
                    <form method="post" action="/admin/cmdb/external/conflicts/<?= e($cf->id) ?>/resolve" style="margin-top:1rem;display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <span style="font-size:0.85rem;font-weight:600;">Strategie wählen:</span>

                        <label style="display:flex;align-items:center;gap:0.35rem;font-size:0.85rem;cursor:pointer;">
                            <input type="radio" name="strategy" value="local_wins" checked>
                            <strong>Lokal gewinnt</strong> (ServiceAnker überschreibt Quellsystem)
                        </label>

                        <label style="display:flex;align-items:center;gap:0.35rem;font-size:0.85rem;cursor:pointer;">
                            <input type="radio" name="strategy" value="remote_wins">
                            <strong>Remote gewinnt</strong> (Quellsystem-Werte übernehmen)
                        </label>

                        <label style="display:flex;align-items:center;gap:0.35rem;font-size:0.85rem;cursor:pointer;">
                            <input type="radio" name="strategy" value="ignore">
                            Ignorieren
                        </label>

                        <div style="margin-left:auto;display:flex;gap:0.5rem;">
                            <input type="text" name="notes" placeholder="Optionale Begründung..." class="form-control form-control-sm" style="min-width:200px;">
                            <button type="submit" class="btn btn-primary btn-sm">Konflikt auflösen</button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

