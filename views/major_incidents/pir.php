<?php
/**
 * @var array{
 *     majorIncident: \App\Models\MajorIncident,
 *     ticket: ?\App\Models\Ticket,
 *     timeline: list<\App\Models\MajorIncidentTimelineEntry>,
 *     pinnedEntries: list<\App\Models\MajorIncidentTimelineEntry>,
 *     responders: list<\App\Models\MajorIncidentResponder>,
 *     durationMinutes: int,
 *     mttrMinutes: ?int,
 *     mitigationMins: ?int
 * } $report
 */

$mi = $report['majorIncident'];
$ticket = $report['ticket'];
$timeline = $report['timeline'];
$pinned = $report['pinnedEntries'];
$responders = $report['responders'];

$canClose = \App\Core\Session::hasPermission('major_incident.close')
    || (string) \App\Core\Session::get('role_slug', '') === 'admin';
?>
<div class="content-header flex-between mb-lg no-print">
    <div>
        <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.3rem;">
            <a href="/major-incidents/<?= e($mi->id) ?>/war-room" class="btn btn-outline btn-xs">&larr; Zum War-Room</a>
            <span class="badge <?= e($mi->currentStatus->badgeClass()) ?>"><?= e($mi->currentStatus->label()) ?></span>
        </div>
        <h2 style="margin:0;font-size:1.35rem;">Nachbetrachtung (Post-Incident Review / PIR)</h2>
    </div>
    <div style="display:flex;gap:0.5rem;">
        <button type="button" class="btn btn-primary btn-sm" data-print-page="true">
            <?= svg_icon('file-text') ?> Bericht drucken / PDF-Export
        </button>
    </div>
</div>

<!-- PIR Document Container -->
<div class="card pir-document-card">
    <!-- Dokumentenkopf -->
    <div class="pir-header">
        <div>
            <div style="font-size:0.85rem;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted);font-weight:700;">
                ServiceAnker ITSM &bull; Störungsmanagement (Incident Management)
            </div>
            <h3 style="font-size:1.5rem;margin:0.3rem 0;color:var(--text-main);">
                Nachbetrachtung (Post-Incident Review / PIR)
            </h3>
            <div style="font-size:1.05rem;font-weight:600;color:var(--primary);">
                <?= e($mi->ticketNumber ?? 'Großstörung #' . $mi->id) ?>: <?= e($mi->ticketTitle ?? '') ?>
            </div>
        </div>
        <div style="text-align:right;">
            <span class="badge <?= e($mi->currentStatus->badgeClass()) ?>" style="font-size:0.9rem;padding:4px 10px;">
                <?= e($mi->currentStatus->label()) ?>
            </span>
            <div class="text-muted" style="font-size:0.8rem;margin-top:0.4rem;">
                Dokumentiert am <?= date('d.m.Y H:i') ?> Uhr
            </div>
        </div>
    </div>

    <!-- Kennzahlen / KPIs -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:1rem;margin-bottom:2rem;background:var(--bg-body);padding:1rem;border-radius:var(--radius);border:1px solid var(--border-color);">
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;">Ausfallbeginn</div>
            <div style="font-size:1rem;font-weight:700;margin-top:0.2rem;">
                <?= e(\App\Core\View::formatLocal($mi->startedAt, 'd.m.Y H:i:s')) ?>
            </div>
        </div>
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;">Eindämmung (Mitigation)</div>
            <div style="font-size:1rem;font-weight:700;margin-top:0.2rem;">
                <?= $mi->mitigatedAt ? e(\App\Core\View::formatLocal($mi->mitigatedAt, 'd.m.Y H:i:s')) : '–' ?>
            </div>
            <div class="text-muted" style="font-size:0.75rem;">
                <?= $report['mitigationMins'] !== null ? e($report['mitigationMins']) . ' Min.' : '' ?>
            </div>
        </div>
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;">Wiederherstellung (MTTR)</div>
            <div style="font-size:1rem;font-weight:700;color:var(--success);margin-top:0.2rem;">
                <?= $report['mttrMinutes'] !== null ? e($report['mttrMinutes']) . ' Minuten' : 'Ausstehend' ?>
            </div>
            <div class="text-muted" style="font-size:0.75rem;">
                <?= $mi->resolvedAt ? e(\App\Core\View::formatLocal($mi->resolvedAt, 'H:i:s')) : 'Aktiv' ?>
            </div>
        </div>
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;">Incident Commander</div>
            <div style="font-size:1rem;font-weight:700;margin-top:0.2rem;">
                <?= e($mi->commanderName ?? 'User #' . $mi->commanderUserId) ?>
            </div>
        </div>
    </div>

    <!-- Fachliche Auswirkung & Betroffene Systeme -->
    <div style="margin-bottom:2rem;">
        <h3 class="pir-section-title">
            1. Fachliche Auswirkung &amp; Geschäftsprozesse (Business Impact)
        </h3>
        <div class="pir-impact-box">
            <?= e($mi->businessImpact) ?>
        </div>
    </div>

    <!-- Krisenteam (Swarm Responders) -->
    <div style="margin-bottom:2rem;">
        <h3 class="pir-section-title">
            2. Beteiligtes Swarm-Team
        </h3>
        <table class="table table-hover" style="font-size:0.88rem;">
            <thead>
                <tr>
                    <th>Rolle in der Großstörung</th>
                    <th>Name / Benutzer</th>
                    <th>E-Mail</th>
                    <th>Beigetreten am</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($responders as $resp): ?>
                    <tr>
                        <td>
                            <span class="badge <?= e($resp->roleInIncident->badgeClass()) ?>">
                                <?= e($resp->roleInIncident->label()) ?>
                            </span>
                        </td>
                        <td><strong><?= e($resp->userName ?? 'User #' . $resp->userId) ?></strong></td>
                        <td><?= e($resp->userEmail ?? '–') ?></td>
                        <td><?= e(\App\Core\View::formatLocal($resp->joinedAt, 'd.m.Y H:i:s')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Zusammenfassung & Root Cause -->
    <div style="margin-bottom:2rem;">
        <h3 class="pir-section-title">
            3. Nachbetrachtung (PIR-Zusammenfassung &amp; Maßnahmen)
        </h3>
        <?php if (!empty($mi->pirSummary)): ?>
            <div class="pir-summary-box">
                <?= e($mi->pirSummary) ?>
            </div>
        <?php else: ?>
            <p class="text-muted" style="font-style:italic;">
                Noch keine PIR-Zusammenfassung freigegeben.
            </p>
        <?php endif; ?>

        <?php if ($canClose && !$mi->isClosed()): ?>
            <div class="no-print" style="margin-top:1rem;background:var(--bg-body);padding:1rem;border-radius:var(--radius);border:1px dashed var(--primary);">
                <form method="post" action="/major-incidents/<?= e($mi->id) ?>/pir">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <div class="form-group mb-sm">
                        <label style="font-weight:600;font-size:0.85rem;">PIR-Zusammenfassung &amp; Lessons Learned erfassen *</label>
                        <textarea name="pir_summary" rows="4" class="form-control" placeholder="Ursache der Störung, eingeleitete Maßnahmen, Workaround, Dauer bis Wiederherstellung und präventive Empfehlungen..." required><?= e($mi->pirSummary ?? '') ?></textarea>
                    </div>
                    <div class="form-group mb-sm">
                        <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;cursor:pointer;">
                            <input type="checkbox" name="close_basis_ticket" value="1" checked> Basis-Ticket <?= e($mi->ticketNumber) ?> ebenfalls als gelöst markieren
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm" data-confirm="PIR jetzt freigeben und Major Incident abschließen?" data-confirm-title="PIR freigeben" data-confirm-type="primary" data-confirm-btn="PIR freigeben">
                        <?= svg_icon('check-circle') ?> PIR freigeben &amp; Krise offiziell beenden
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- Chronologischer Krisen-Zeitstrahl -->
    <div style="margin-bottom:1rem;">
        <h3 class="pir-section-title">
            4. Chronologischer Ablauf &amp; Entscheidungs-Protokoll
        </h3>
        <table class="table table-hover" style="font-size:0.85rem;">
            <thead>
                <tr>
                    <th style="width:140px;">Zeitstempel</th>
                    <th style="width:140px;">Ereignis-Typ</th>
                    <th style="width:140px;">Akteur</th>
                    <th>Beschreibung / Protokollnotiz</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($timeline as $entry): ?>
                    <tr class="<?= $entry->isPinned ? 'pir-pinned-row' : '' ?>">
                        <td class="text-mono" style="font-size:0.8rem;">
                            <?= e(\App\Core\View::formatLocal($entry->createdAt, 'd.m. H:i:s')) ?>
                        </td>
                        <td>
                            <span class="badge <?= e($entry->eventType->badgeClass()) ?>" style="font-size:0.7rem;">
                                <?= e($entry->eventType->label()) ?>
                            </span>
                        </td>
                        <td><?= e($entry->userName ?? 'System') ?></td>
                        <td style="white-space:pre-wrap;line-height:1.4;"><?= e($entry->message) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Revisionsvermerk Fußzeile -->
    <div style="border-top:1px solid var(--border-color);padding-top:1rem;margin-top:2rem;font-size:0.75rem;color:var(--text-muted);display:flex;justify-content:space-between;">
        <div>ServiceAnker ITSM Enterprise &bull; Revisionssicheres Audit-Log aktiv</div>
        <div>Generiert aus der unveränderlichen Major-Incident-Datenbank</div>
    </div>
</div>
