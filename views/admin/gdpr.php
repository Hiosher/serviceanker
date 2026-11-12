<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\GdprCleanupLog> $logs
 */
?>
<div class="grid-two-col mb-lg">
    <!-- Bereinigung starten -->
    <div class="card">
        <div class="card-header">
            <h2>Bereinigungslauf starten (DSGVO)</h2>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/gdpr/run" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="retention_days">Aufbewahrungsfrist in Tagen *</label>
                    <input type="number" id="retention_days" name="retention_days" class="form-control" value="365" min="30" max="3650" required>
                    <small class="text-muted">Zulässiger Bereich: 30 bis 3650 Tage.</small>
                </div>

                <div class="form-group">
                    <label class="adm-gdpr-check-label">
                        <input type="checkbox" name="dry_run" value="1" checked>
                        <span><strong>Testlauf:</strong> Nur simulieren, keine Daten ändern</span>
                    </label>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('play') ?> Bereinigung starten
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Schutzprinzipien -->
    <div class="card">
        <div class="card-header">
            <h2>Regeln für die Bereinigung</h2>
        </div>
        <div class="card-body">
            <ul class="adm-gdpr-rules-list">
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('user') ?></span>
                    <div>
                        <strong>Benutzer:</strong>
                        Personenbezogene Daten inaktiver Benutzer werden anonymisiert.
                    </div>
                </li>
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('ticket') ?></span>
                    <div>
                        <strong>Tickets:</strong>
                        Texte alter geschlossener Tickets werden bereinigt.
                    </div>
                </li>
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('paperclip') ?></span>
                    <div>
                        <strong>Anhänge:</strong>
                        Dateianhänge alter Tickets werden gelöscht.
                    </div>
                </li>
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('chart') ?></span>
                    <div>
                        <strong>Statistiken:</strong>
                        Fristen, Kategorien und Kennzahlen bleiben für Auswertungen erhalten.
                    </div>
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- Protokoll vergangener Bereinigungsläufe -->
<div class="card">
    <div class="card-header">
        <h2>Verlauf der Bereinigungen</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Frist (Tage)</th>
                    <th class="text-right">Benutzer anonymisiert</th>
                    <th class="text-right">Tickets bereinigt</th>
                    <th class="text-right">Anhänge gelöscht</th>
                    <th>Status</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">
                            Bislang wurden keine Bereinigungsläufe protokolliert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-mono"><?= e(\App\Core\View::formatLocal($log->executedAt, 'd.m.Y H:i:s')) ?></td>
                            <td class="text-mono"><?= (int) $log->retentionDays ?> Tage</td>
                            <td class="text-right fw-bold"><?= (int) $log->usersAnonymized ?></td>
                            <td class="text-right fw-bold"><?= (int) $log->ticketsScrubbed ?></td>
                            <td class="text-right fw-bold"><?= (int) $log->attachmentsDeleted ?></td>
                            <td>
                                <span class="badge <?= $log->status === 'completed' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $log->status === 'completed' ? 'Abgeschlossen' : e((string) $log->status) ?>
                                </span>
                            </td>
                            <td class="text-muted"><?= e((string) ($log->details ?? '–')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
