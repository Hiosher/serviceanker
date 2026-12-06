<?php
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$currentUserId = (int) \App\Core\Session::get('user_id', 0);
$canEdit = \App\Core\Session::hasPermission('problem.edit') || $roleSlug === 'admin';
$canBroadcast = \App\Core\Session::hasPermission('problem.broadcast') || $roleSlug === 'admin';
$canClose = \App\Core\Session::hasPermission('problem.close') || $roleSlug === 'admin';
$canLinkIncident = \App\Core\Session::hasPermission('problem.link_incident') || $roleSlug === 'admin';
$canDelete = \App\Core\Session::hasPermission('problem.delete') || $roleSlug === 'admin';
?>
<!-- Kopfzeile mit Metadaten -->
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/problems" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zur Übersicht</a>
        <span class="text-mono fw-bold"><?= e($problem->problemNumber) ?></span>
        <span class="badge <?= e($problem->status->badgeClass()) ?>"><?= e($problem->status->label()) ?></span>
        <span class="badge <?= e($problem->priority->badgeClass()) ?>"><?= e($problem->priority->label()) ?></span>
        <span class="badge badge-neutral"><?= e($problem->serviceCenterName ?? 'Service-Center') ?></span>
    </div>
    <div class="page-toolbar-right action-group">
            <?php if ($canEdit && !$problem->status->isClosed()): ?>
                <div style="display:inline-flex;gap:0.3rem;">
                    <!-- Schneller Statuswechsel -->
                    <form method="post" action="/problems/<?= e($problem->id) ?>/status" style="display:inline;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <select name="status" class="form-control form-control-sm" data-submit-on-change="true" style="font-size:0.8rem;padding:0.25rem 0.5rem;">
                            <option value="">– Status ändern –</option>
                            <?php foreach ($statuses as $st): ?>
                                <?php if ($st !== $problem->status): ?>
                                    <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($canDelete): ?>
                <form method="post" action="/problems/<?= e($problem->id) ?>/delete" data-confirm="Möchtest du dieses Problem-Ticket wirklich unwiderruflich löschen? Alle Verknüpfungen werden entfernt." data-confirm-title="Problem löschen" style="display:inline;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-outline btn-sm text-danger" title="Problem löschen">
                        <?= svg_icon('trash') ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
</div>

<!-- Schnelle Infoleiste -->
<div class="card mb-md" style="background:var(--bg-surface);padding:0.75rem 1rem;">
    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:0.75rem;font-size:0.85rem;">
        <div>
            <span class="text-muted">Zugewiesen an:</span><br>
            <strong><?= e($problem->assignedUserName ?? '– Nicht zugewiesen –') ?></strong>
        </div>
        <div>
            <span class="text-muted">Erstellt von:</span><br>
            <strong><?= e($problem->createdByUserName ?? '–') ?></strong> (<?= e(\App\Core\View::formatLocal($problem->createdAt, 'd.m.Y H:i')) ?>)
        </div>
        <div>
            <span class="text-muted">Verknüpfte Störungen (Incidents):</span><br>
            <a href="/problems/<?= e($problem->id) ?>?tab=incidents" style="text-decoration:none;">
                <span class="badge badge-info"><?= count($linkedIncidents) ?> Störung(en)</span>
            </a>
        </div>
        <div>
            <span class="text-muted">Verknüpfte Geräte (CIs):</span><br>
            <a href="/problems/<?= e($problem->id) ?>?tab=assets" style="text-decoration:none;">
                <span class="badge badge-neutral"><?= count($linkedAssets) ?> CI(s)</span>
            </a>
        </div>
        <?php if ($problem->kedbNumber !== null || $problem->kedbArticleId !== null): ?>
            <div>
                <span class="text-muted">Bekannter Fehler (KEDB):</span><br>
                <span class="badge badge-info" style="font-weight:600;"><?= e($problem->kedbNumber ?? ('KEDB #' . $problem->kedbArticleId)) ?></span>
            </div>
        <?php endif; ?>
        <?php if ($problem->changeTicketNumber !== null || $problem->changeTicketId !== null): ?>
            <div>
                <span class="text-muted">Änderungsantrag (RFC):</span><br>
                <a href="/changes/<?= e($problem->changeTicketId) ?>" class="text-mono" style="font-weight:600;">
                    <?= e($problem->changeTicketNumber ?? ('CHG #' . $problem->changeTicketId)) ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container mb-md">
    <div class="tabs" style="display:flex;gap:0.5rem;border-bottom:2px solid var(--border-color);">
        <a href="/problems/<?= e($problem->id) ?>?tab=rca" class="tab-link <?= $activeTab === 'rca' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'rca' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'rca' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('alert-octagon') ?> Ursachenanalyse (RCA) &amp; Lösung
        </a>
        <a href="/problems/<?= e($problem->id) ?>?tab=incidents" class="tab-link <?= $activeTab === 'incidents' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'incidents' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'incidents' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('ticket') ?> Verknüpfte Incidents (<?= count($linkedIncidents) ?>)
        </a>
        <a href="/problems/<?= e($problem->id) ?>?tab=assets" class="tab-link <?= $activeTab === 'assets' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'assets' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'assets' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('database') ?> Betroffene CMDB-Assets (<?= count($linkedAssets) ?>)
        </a>
        <a href="/problems/<?= e($problem->id) ?>?tab=audit" class="tab-link <?= $activeTab === 'audit' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'audit' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'audit' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('clock') ?> Verlauf &amp; Audit-Trail
        </a>
    </div>
</div>

<!-- Tab Inhalt 1: RCA & Workaround -->
<?php if ($activeTab === 'rca'): ?>
    <div style="display:grid;grid-template-columns:2fr 1fr;gap:1.5rem;align-items:start;">
        <!-- Linke Spalte: Fehlerbild, Grundursache, 5-Why Kette -->
        <div class="form-stack">
            <!-- Fehlerbeschreibung -->
            <div class="card">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;">Symptome &amp; Fehlerbeschreibung</h2>
                </div>
                <div class="card-body">
                    <div style="white-space:pre-wrap;line-height:1.6;font-size:0.92rem;"><?= e($problem->description) ?></div>
                </div>
            </div>

            <!-- Formular Ursachenanalyse (RCA) -->
            <div class="card">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('search') ?> Strukturierte Ursachenanalyse (Root Cause Analysis)
                    </h2>
                </div>
                <div class="card-body">
                    <?php if ($canEdit): ?>
                        <form method="post" action="/problems/<?= e($problem->id) ?>/rca" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <div class="form-group">
                                <label for="rca-root-cause" style="font-weight:600;font-size:0.85rem;">
                                    Identifizierte Grundursache (Root Cause)
                                </label>
                                <textarea id="rca-root-cause" name="root_cause" rows="4" class="form-control"
                                          placeholder="Exakte technische Ursache der Störung (z.B. Memory Leak im Treiber XYZ nach Update 2.4.1)..."><?= e($problem->rootCause ?? '') ?></textarea>
                            </div>

                            <!-- 5-Why Methodik -->
                            <div style="margin-top:1rem;background:var(--bg-body);padding:1rem;border-radius:var(--radius);border:1px solid var(--border-color);">
                                <div style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.75rem;">
                                    <strong>5-Why Ursachenkette (5-Warum-Methodik)</strong>
                                    <span class="text-muted" style="font-size:0.8rem;">– Systematische Vertiefung bis zur Wurzel</span>
                                </div>

                                <?php
                                $whys = $problem->fiveWhys ?? [];
                                for ($i = 0; $i < 5; $i++):
                                    $stepNum = $i + 1;
                                    $val = $whys[$i] ?? '';
                                ?>
                                    <div class="form-group" style="margin-bottom:0.6rem;">
                                        <label for="why_<?= $i ?>" style="font-size:0.8rem;font-weight:600;color:var(--text-muted);">
                                            <?= $stepNum ?>. Warum?
                                        </label>
                                        <input type="text" id="why_<?= $i ?>" name="five_whys[]" class="form-control form-control-sm"
                                               placeholder="Warum ist das passiert?" value="<?= e($val) ?>">
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <div style="display:flex;justify-content:flex-end;margin-top:1rem;">
                                <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                                    <?= svg_icon('check') ?> Ursachenanalyse speichern
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <!-- Schreibgeschützte Ansicht -->
                        <div style="margin-bottom:1rem;">
                            <strong>Grundursache:</strong>
                            <p style="white-space:pre-wrap;margin-top:0.25rem;"><?= !empty($problem->rootCause) ? e($problem->rootCause) : '<span class="text-muted">Noch keine Grundursache dokumentiert.</span>' ?></p>
                        </div>
                        <?php if (!empty($problem->fiveWhys)): ?>
                            <div style="background:var(--bg-body);padding:1rem;border-radius:var(--radius);">
                                <strong>5-Why Kette:</strong>
                                <ol style="margin:0.5rem 0 0 1.25rem;padding:0;">
                                    <?php foreach ($problem->fiveWhys as $whyText): ?>
                                        <li style="margin-bottom:0.35rem;"><?= e($whyText) ?></li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Rechte Spalte: Workaround & Resolution Boxen, KEDB & Change Verknüpfung -->
        <div class="form-stack">
            <!-- Workaround-Bereich -->
            <div class="card" style="border-top:3px solid var(--warning);">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;color:var(--warning);">
                        <?= svg_icon('tool', ['class' => 'icon', 'style' => 'width:16px;height:16px;']) ?> Übergangslösung (Workaround)
                    </h2>
                    <?php if ($problem->workaroundPublishedAt !== null): ?>
                        <span class="text-muted" style="font-size:0.75rem;">
                            <?= e(\App\Core\View::formatLocal($problem->workaroundPublishedAt, 'd.m. H:i')) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!empty($problem->workaround)): ?>
                        <div style="background:var(--bg-body);padding:0.75rem;border-radius:var(--radius);font-size:0.88rem;white-space:pre-wrap;margin-bottom:1rem;border-left:3px solid var(--warning);">
                            <?= e($problem->workaround) ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0 0 1rem 0;">
                            Aktuell ist kein temporärer Workaround dokumentiert.
                        </p>
                    <?php endif; ?>

                    <?php if ($canBroadcast && !$problem->status->isClosed()): ?>
                        <details>
                            <summary class="btn btn-outline btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:0.3rem;">
                                <?= svg_icon('megaphone') ?> Workaround verteilen (Broadcast)
                            </summary>
                            <form method="post" action="/problems/<?= e($problem->id) ?>/broadcast-workaround" class="form-stack" style="margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--border-color);">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                                <div class="form-group">
                                    <label for="broadcast-workaround-text" style="font-size:0.82rem;font-weight:600;">Workaround-Text *</label>
                                    <textarea id="broadcast-workaround-text" name="workaround" rows="3" class="form-control" required
                                              placeholder="Handlungsanweisung für Melder und Bearbeiter..."><?= e($problem->workaround ?? '') ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label style="font-size:0.82rem;display:flex;align-items:center;gap:0.4rem;cursor:pointer;">
                                        <input type="checkbox" name="notify_incidents" value="1" checked>
                                        <strong>1-Klick Broadcast:</strong> Als Kommentar an alle verknüpften Incidents (<?= count($linkedIncidents) ?>) senden
                                    </label>
                                </div>

                                <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;">
                                    <?= svg_icon('send') ?> Workaround jetzt veröffentlichen
                                </button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Endgültige Lösung (Resolution) -->
            <div class="card" style="border-top:3px solid var(--success);">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;color:var(--success);">
                        <?= svg_icon('check-circle', ['class' => 'icon', 'style' => 'width:16px;height:16px;']) ?> Endgültige Behebung (Resolution)
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (!empty($problem->resolution)): ?>
                        <div style="background:var(--bg-body);padding:0.75rem;border-radius:var(--radius);font-size:0.88rem;white-space:pre-wrap;margin-bottom:1rem;border-left:3px solid var(--success);">
                            <?= e($problem->resolution) ?>
                        </div>
                        <?php if ($problem->resolvedAt !== null): ?>
                            <div class="text-muted" style="font-size:0.75rem;margin-bottom:0.75rem;">
                                Gelöst am: <?= e(\App\Core\View::formatLocal($problem->resolvedAt, 'd.m.Y H:i')) ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0 0 1rem 0;">
                            Das Problem ist noch nicht endgültig behoben.
                        </p>
                    <?php endif; ?>

                    <?php if ($canClose && !$problem->status->isClosed()): ?>
                        <details>
                            <summary class="btn btn-primary btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:0.3rem;">
                                <?= svg_icon('check-circle') ?> Problem lösen &amp; Incidents schließen
                            </summary>
                            <form method="post" action="/problems/<?= e($problem->id) ?>/resolve" class="form-stack" style="margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--border-color);">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                                <div class="form-group">
                                    <label for="resolve-text" style="font-size:0.82rem;font-weight:600;">Lösungsbeschreibung *</label>
                                    <textarea id="resolve-text" name="resolution" rows="3" class="form-control" required
                                              placeholder="Wie wurde die Störung dauerhaft beseitigt? (z.B. Patch eingespielt)..."><?= e($problem->resolution ?? '') ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label style="font-size:0.82rem;display:flex;align-items:center;gap:0.4rem;cursor:pointer;">
                                        <input type="checkbox" name="close_linked_incidents" value="1" checked>
                                        Alle offenen verknüpften Incidents (<?= count($linkedIncidents) ?>) sofort auf „Gelöst“ setzen
                                    </label>
                                </div>

                                <button type="submit" class="btn btn-primary btn-sm" style="width:100%;">
                                    <?= svg_icon('check') ?> Als gelöst markieren
                                </button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ITIL Verknüpfungen (KEDB & Change Management) -->
            <div class="card">
                <div class="card-header">
                    <h2 style="font-size:0.95rem;margin:0;">ITIL-Prozesskopplung</h2>
                </div>
                <div class="card-body form-stack">
                    <!-- KEDB Button -->
                    <div>
                        <div style="font-size:0.82rem;font-weight:600;margin-bottom:0.25rem;">Known Error Database (KEDB)</div>
                        <?php if ($problem->kedbArticleId !== null): ?>
                            <div class="alert alert-info" style="padding:0.5rem 0.75rem;font-size:0.85rem;margin:0;">
                                Artikel erfasst: <strong><?= e($problem->kedbNumber ?? ('ID #' . $problem->kedbArticleId)) ?></strong>
                            </div>
                        <?php else: ?>
                            <?php if ($canEdit): ?>
                                <form method="post" action="/problems/<?= e($problem->id) ?>/publish-kedb">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <button type="submit" class="btn btn-outline btn-sm btn-block" style="display:inline-flex;align-items:center;justify-content:center;gap:0.3rem;"
                                            data-confirm="Aus diesem Problem einen Bekannten Fehler (KEDB) erstellen?" data-confirm-title="In KEDB veröffentlichen" data-confirm-type="primary" data-confirm-btn="Veröffentlichen">
                                        <?= svg_icon('book-open') ?> In KEDB veröffentlichen
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.82rem;">Kein KEDB-Eintrag verknüpft.</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Change Management (RFC) -->
                    <div>
                        <div style="font-size:0.82rem;font-weight:600;margin-bottom:0.25rem;">Change Enablement (RFC)</div>
                        <?php if ($problem->changeTicketId !== null): ?>
                            <div class="alert alert-info" style="padding:0.5rem 0.75rem;font-size:0.85rem;margin:0;">
                                Verknüpfter Change:
                                <a href="/changes/<?= e($problem->changeTicketId) ?>" class="text-mono" style="font-weight:600;">
                                    <?= e($problem->changeTicketNumber ?? ('CHG #' . $problem->changeTicketId)) ?>
                                </a>
                            </div>
                        <?php else: ?>
                            <?php if ($canEdit && is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT)): ?>
                                <a href="/changes/create?problem_id=<?= e($problem->id) ?>" class="btn btn-outline btn-sm btn-block" style="text-align:center;display:inline-flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('calendar') ?> 1-Klick Change Request anlegen
                                </a>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.82rem;">Kein Change Request verknüpft.</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Tab Inhalt 2: Verknüpfte Incidents -->
<?php if ($activeTab === 'incidents'): ?>
    <div class="card mb-md">
        <div class="card-header flex-between">
            <h2 style="font-size:0.95rem;margin:0;">
                Zugeordnete Störungen (<?= count($linkedIncidents) ?>)
            </h2>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($linkedIncidents)): ?>
                <div style="padding:2rem;text-align:center;" class="text-muted">
                    <p style="margin:0;">Aktuell sind diesem Problem keine Störungen zugeordnet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;">
                        <thead>
                            <tr>
                                <th style="width:140px;">Ticket-Nr.</th>
                                <th>Titel</th>
                                <th style="width:120px;">Status</th>
                                <th style="width:110px;">Priorität</th>
                                <th>Melder</th>
                                <th>Verknüpft von</th>
                                <th style="width:130px;">Verknüpft am</th>
                                <th style="width:80px;text-align:right;">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($linkedIncidents as $link): ?>
                                <tr>
                                    <td>
                                        <a href="/tickets/<?= e($link->incidentId) ?>" class="text-mono" style="font-weight:600;">
                                            <?= e($link->ticketNumber ?? ('#' . $link->incidentId)) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <a href="/tickets/<?= e($link->incidentId) ?>" style="text-decoration:none;color:inherit;">
                                            <?= e($link->ticketTitle ?? '–') ?>
                                        </a>
                                    </td>
                                    <td>
                                        <?php if ($link->ticketStatus !== null): ?>
                                            <span class="badge <?= e($link->ticketStatus->badgeClass()) ?>">
                                                <?= e($link->ticketStatus->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($link->ticketPriority !== null): ?>
                                            <span class="badge <?= e($link->ticketPriority->badgeClass()) ?>">
                                                <?= e($link->ticketPriority->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:0.85rem;"><?= e($link->requesterName ?? '–') ?></td>
                                    <td style="font-size:0.85rem;"><?= e($link->linkedByName ?? '–') ?></td>
                                    <td class="text-muted" style="font-size:0.8rem;">
                                        <?= e(\App\Core\View::formatLocal($link->createdAt, 'd.m.Y H:i')) ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($canLinkIncident): ?>
                                            <form method="post" action="/problems/<?= e($problem->id) ?>/unlink-incident/<?= e($link->incidentId) ?>" data-confirm="Verknüpfung zu diesem Incident wirklich aufheben?" data-confirm-title="Verknüpfung aufheben" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-xs text-danger" title="Trennen">
                                                    <?= svg_icon('x') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Incident manuell verknüpfen -->
    <?php if ($canLinkIncident): ?>
        <div class="card" style="max-width:600px;">
            <div class="card-header">
                <h3 style="font-size:0.9rem;margin:0;">Weiteren Incident verknüpfen</h3>
            </div>
            <div class="card-body">
                <form method="post" action="/problems/<?= e($problem->id) ?>/link-incident" style="display:flex;gap:0.5rem;align-items:center;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="text" name="ticket_number" class="form-control form-control-sm" placeholder="Ticketnummer z.B. INC-2026-0001 oder ID..." required style="flex:1;">
                    <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                        <?= svg_icon('plus') ?> Verknüpfen
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Tab Inhalt 3: CMDB-Assets -->
<?php if ($activeTab === 'assets'): ?>
    <div class="card mb-md">
        <div class="card-header flex-between">
            <h2 style="font-size:0.95rem;margin:0;">
                Zugeordnete Configuration Items (<?= count($linkedAssets) ?>)
            </h2>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($linkedAssets)): ?>
                <div style="padding:2rem;text-align:center;" class="text-muted">
                    <p style="margin:0;">Diesem Problem sind aktuell keine CMDB-Assets zugeordnet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;">
                        <thead>
                            <tr>
                                <th>Asset-Name</th>
                                <th>Typ</th>
                                <th>Status</th>
                                <th>Inventarnummer (Tag)</th>
                                <th style="width:130px;">Verknüpft am</th>
                                <th style="width:80px;text-align:right;">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($linkedAssets as $al): ?>
                                <tr>
                                    <td>
                                        <a href="/cmdb/<?= e($al->ciItemId) ?>" style="font-weight:600;text-decoration:none;">
                                            <?= e($al->ciName ?? ('CI #' . $al->ciItemId)) ?>
                                        </a>
                                    </td>
                                    <td><?= e($al->ciType?->label() ?? '–') ?></td>
                                    <td><?= e($al->ciStatus?->label() ?? '–') ?></td>
                                    <td class="text-mono"><?= e($al->assetTag ?? '–') ?></td>
                                    <td class="text-muted" style="font-size:0.8rem;">
                                        <?= e(\App\Core\View::formatLocal($al->createdAt, 'd.m.Y H:i')) ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($canEdit): ?>
                                            <form method="post" action="/problems/<?= e($problem->id) ?>/unlink-asset/<?= e($al->ciItemId) ?>" data-confirm="Asset-Verknüpfung aufheben?" data-confirm-title="Asset-Verknüpfung aufheben" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-xs text-danger" title="Trennen">
                                                    <?= svg_icon('x') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canEdit && !empty($allAssets)): ?>
        <div class="card" style="max-width:600px;">
            <div class="card-header">
                <h3 style="font-size:0.9rem;margin:0;">Weiteres CMDB-Asset zuordnen</h3>
            </div>
            <div class="card-body">
                <form method="post" action="/problems/<?= e($problem->id) ?>/link-asset" style="display:flex;gap:0.5rem;align-items:center;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <select name="ci_item_id" class="form-control form-control-sm" data-searchable="true" required style="flex:1;">
                        <option value="">– Asset auswählen –</option>
                        <?php foreach ($allAssets as $ast): ?>
                            <option value="<?= e($ast->id) ?>">
                                <?= e($ast->name) ?> (<?= e($ast->type->label()) ?>)<?= $ast->assetTag ? ' – ' . e($ast->assetTag) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                        <?= svg_icon('plus') ?> Zuordnen
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Tab Inhalt 4: Audit-Trail -->
<?php if ($activeTab === 'audit'): ?>
    <div class="card">
        <div class="card-header flex-between">
            <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;">
                <?= svg_icon('clock') ?> Revisionssicheres Änderungsprotokoll
            </h2>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($auditLogs)): ?>
                <div style="padding:2rem;text-align:center;" class="text-muted">
                    <p style="margin:0;">Keine Protokolleinträge gefunden.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;">
                        <thead>
                            <tr>
                                <th style="width:140px;">Zeitpunkt</th>
                                <th>Akteur</th>
                                <th>Aktion</th>
                                <th>Details / Änderungen</th>
                                <th style="width:100px;">IP-Adresse</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td class="text-mono" style="font-size:0.8rem;">
                                        <?= e(\App\Core\View::formatLocal($log->createdAt, 'd.m.Y H:i:s')) ?>
                                    </td>
                                    <td style="font-size:0.85rem;">
                                        <?= e($log->actorFullName ?? ($log->actorUsername ?? 'System')) ?>
                                    </td>
                                    <td>
                                        <code><?= e($log->action) ?></code>
                                    </td>
                                    <td style="font-size:0.8rem;">
                                        <?php if (!empty($log->newValues)): ?>
                                            <div style="max-height:80px;overflow-y:auto;">
                                                <?php foreach ($log->newValues as $k => $v): ?>
                                                    <div><strong><?= e($k) ?>:</strong> <?= is_scalar($v) ? e((string)$v) : e((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            –
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-mono">
                                        <?php if (\App\Core\Session::hasPermission('audit.view_ip')): ?>
                                            <?= e($log->ipAddress ?? '–') ?>
                                        <?php else: ?>
                                            <span class="text-muted" title="Recht 'audit.view_ip' (Vier-Augen-Prinzip) erforderlich">[Verborgen]</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
