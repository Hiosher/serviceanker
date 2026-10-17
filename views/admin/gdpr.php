<?php
/**
 * @var list<\App\Models\GdprCleanupLog> $logs
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>🛡️ DSGVO-Compliance &amp; Automatisierte Pseudonymisierung</h2>
            <p class="text-muted">
                Löschung und datenschutzkonforme Pseudonymisierung von Altdaten nach gesetzlichen Aufbewahrungsfristen.
                <strong>Wichtig:</strong> Historische KPI- und SLA-Statistiken (Kategorien, Dauer, SLA-Erfüllung) bleiben für das Berichtswesen vollständig erhalten.
            </p>
        </div>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Manueller Start / Dry-Run -->
    <div class="card">
        <div class="card-header">
            <h3>Bereinigungslauf starten</h3>
            <p class="text-muted small">Wird regulär nächtlich über den CLI-Worker (<code>cli/cron_gdpr_cleanup.php</code>) ausgeführt.</p>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/gdpr/run" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="retention_days">Aufbewahrungsfrist in Tagen (Retention Period)</label>
                    <input type="number" id="retention_days" name="retention_days" class="form-control" value="365" min="30" max="3650" required>
                    <small class="text-muted">Daten von geschlossenen Tickets &amp; inaktiven Konten, die älter als dieser Wert sind, werden pseudonymisiert.</small>
                </div>

                <div class="form-group">
                    <label class="form-check-label d-flex align-items-center gap-2">
                        <input type="checkbox" name="dry_run" value="1" checked>
                        <span><strong>Testlauf (Dry-Run):</strong> Nur simulieren, keine Änderungen an der Datenbank vornehmen.</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary">DSGVO-Bereinigung ausführen</button>
            </form>
        </div>
    </div>

    <!-- Schutzprinzipien Infobox -->
    <div class="card">
        <div class="card-header">
            <h3>DSGVO-Schutzmechanismen</h3>
        </div>
        <div class="card-body">
            <ul class="list-unstyled">
                <li class="mb-2">
                    <strong>👤 Benutzerkonten:</strong>
                    Namen, E-Mails und Telefonnummern inaktiver Mitarbeiter werden unwiderruflich durch Pseudonyme (<code>anonymized-user-X</code>) ersetzt.
                </li>
                <li class="mb-2">
                    <strong>🎫 Ticket-Texte &amp; Notizen:</strong>
                    Beschreibungstexte und Kommentare alter geschlossener Tickets werden mit <code>[DSGVO-Bereinigt]</code> überschrieben.
                </li>
                <li class="mb-2">
                    <strong>📎 Dateianhänge:</strong>
                    Physische Dateien im geschützten Storage außerhalb von <code>public/</code> werden nach Ablauf der Frist datenschutzkonform gelöscht.
                </li>
                <li class="mb-2">
                    <strong>📈 Statistik-Integrität:</strong>
                    SLA-Laufzeiten, Kategorien, Prioritäten und Lösungsdauern bleiben unverändert erhalten, sodass keine historischen Reports verfälscht werden.
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- Protokoll vergangener Bereinigungsläufe -->
<div class="card">
    <div class="card-header">
        <h3>Historie der DSGVO-Bereinigungsläufe (Audit-Trail)</h3>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Ausführungszeitpunkt (UTC)</th>
                    <th>Frist (Tage)</th>
                    <th>Benutzer pseudonymisiert</th>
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
                            Bislang wurden keine automatisierten DSGVO-Bereinigungsläufe protokolliert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="font-monospace small"><?= e($log->executedAt->format('d.m.Y H:i:s')) ?></td>
                            <td><?= e($log->retentionDays) ?> Tage</td>
                            <td class="fw-bold"><?= e($log->usersAnonymized) ?></td>
                            <td class="fw-bold"><?= e($log->ticketsScrubbed) ?></td>
                            <td class="fw-bold"><?= e($log->attachmentsDeleted) ?></td>
                            <td>
                                <span class="badge <?= $log->status === 'completed' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= e($log->status) ?>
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
