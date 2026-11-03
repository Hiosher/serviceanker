<?php
/**
 * @var list<\App\Models\GdprCleanupLog> $logs
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Datenschutz &amp; Bereinigung</h2>
        </div>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Bereinigung starten -->
    <div class="card">
        <div class="card-header">
            <h3>Bereinigungslauf starten</h3>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/gdpr/run" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="retention_days">Aufbewahrungsfrist in Tagen</label>
                    <input type="number" id="retention_days" name="retention_days" class="form-control" value="365" min="30" max="3650" required>
                </div>

                <div class="form-group">
                    <label class="form-check-label d-flex align-items-center gap-2">
                        <input type="checkbox" name="dry_run" value="1" checked>
                        <span><strong>Testlauf:</strong> Nur simulieren, keine Daten ändern.</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary">Bereinigung starten</button>
            </form>
        </div>
    </div>

    <!-- Schutzprinzipien Infobox -->
    <div class="card">
        <div class="card-header">
            <h3>Regeln für die Bereinigung</h3>
        </div>
        <div class="card-body">
            <ul class="list-unstyled">
                <li class="mb-2">
                    <strong><?= svg_icon('user') ?> Benutzer:</strong>
                    Personenbezogene Daten inaktiver Benutzer werden anonymisiert.
                </li>
                <li class="mb-2">
                    <strong><?= svg_icon('ticket') ?> Tickets:</strong>
                    Texte alter geschlossener Tickets werden bereinigt.
                </li>
                <li class="mb-2">
                    <strong><?= svg_icon('paperclip') ?> Anhänge:</strong>
                    Dateianhänge alter Tickets werden gelöscht.
                </li>
                <li class="mb-2">
                    <strong><?= svg_icon('chart') ?> Statistiken:</strong>
                    Fristen, Kategorien und Kennzahlen bleiben für Auswertungen erhalten.
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- Protokoll vergangener Bereinigungsläufe -->
<div class="card">
    <div class="card-header">
        <h3>Verlauf der Bereinigungen</h3>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Frist (Tage)</th>
                    <th>Benutzer anonymisiert</th>
                    <th>Tickets bereinigt</th>
                    <th>Anhänge gelöscht</th>
                    <th>Status</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            Bislang wurden keine Bereinigungsläufe protokolliert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="font-monospace small"><?= e(\App\Core\View::formatLocal($log->executedAt, 'd.m.Y H:i:s')) ?></td>
                            <td><?= e($log->retentionDays) ?> Tage</td>
                            <td class="fw-bold"><?= e($log->usersAnonymized) ?></td>
                            <td class="fw-bold"><?= e($log->ticketsScrubbed) ?></td>
                            <td class="fw-bold"><?= e($log->attachmentsDeleted) ?></td>
                            <td>
                                <span class="badge <?= $log->status === 'completed' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $log->status === 'completed' ? 'Abgeschlossen' : e($log->status) ?>
                                </span>
                            </td>
                            <td class="small text-muted"><?= e($log->details ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
