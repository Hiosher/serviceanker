<?php
/**
 * @var list<\App\Models\ServiceCenter> $centers
 * @var list<\App\Models\User> $staffUsers
 * @var array<int, list<int>> $assignedMap
 */
$canManage = \App\Core\Session::hasPermission('service_center.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<div class="grid-admin-users">
    <!-- Linke Spalte: Bestehende Service-Center -->
    <section class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
            <div>
                <h2>🏢 Multi-Service-Center (ESM) (<?= count($centers) ?>)</h2>
                <p class="text-muted">Enterprise Service Management: IT, Organisation, Personalwesen (HR) &amp; Fachabteilungen.</p>
            </div>
            <a href="/tickets" class="btn btn-sm btn-outline">🎫 Zur Ticket-Queue</a>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Center</th>
                        <th>Prefix</th>
                        <th>Typ &amp; Status</th>
                        <th>Kontakt</th>
                        <th>Agents</th>
                        <th>Tickets</th>
                        <th style="text-align:right;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($centers === []): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted" style="padding:2rem;">
                                Keine Service-Center konfiguriert.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($centers as $c): ?>
                            <?php
                            $assignedIds = $assignedMap[$c->id] ?? [];
                            $agentCount = count($assignedIds);
                            ?>
                            <tr>
                                <td>
                                    <strong><?= e($c->name) ?></strong>
                                    <div class="text-mono text-muted" style="font-size:0.75rem;">slug: <?= e($c->slug) ?></div>
                                    <?php if ($c->description !== null && $c->description !== ''): ?>
                                        <div class="text-muted" style="font-size:0.78rem;margin-top:2px;">
                                            <?= e($c->description) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge text-mono" style="font-weight:700;"><?= e($c->codePrefix) ?></span>
                                </td>
                                <td>
                                    <?php if ($c->isConfidential): ?>
                                        <span class="badge" style="background:#fee2e2;color:#991b1b;" title="HR/Disziplinarisch: Nur zugewiesene Agents und Revisoren haben Lesezugriff">
                                            🔒 Vertraulich
                                        </span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#f1f5f9;color:#475569;">
                                            Offen
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($c->isActive): ?>
                                        <span class="badge" style="background:#ecfdf5;color:#065f46;">Aktiv</span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#f3f4f6;color:#6b7280;">Inaktiv</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.8rem;">
                                    <?= e($c->contactEmail ?? '– Keine E-Mail –') ?>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline"
                                            onclick="openDialog('dialog-agents-<?= e($c->id) ?>')"
                                            title="Zugewiesene Agents anzeigen und bearbeiten">
                                        👥 <?= e($agentCount) ?> Agents
                                    </button>
                                </td>
                                <td>
                                    <a href="/tickets?center_id=<?= e($c->id) ?>" class="text-mono" title="Tickets dieses Centers filtern">
                                        <?= e($c->openTicketCount) ?> offen
                                    </a>
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <?php if ($canManage): ?>
                                        <button type="button" class="btn btn-sm btn-outline"
                                                onclick="openDialog('dialog-edit-<?= e($c->id) ?>')">
                                            ✏️ Bearbeiten
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Rechte Spalte: Neues Service-Center anlegen -->
    <?php if ($canManage): ?>
        <section class="card">
            <div class="card-header">
                <h2>Neues Service-Center anlegen</h2>
                <p class="text-muted">Neuen Fachbereich im Enterprise Service Management registrieren.</p>
            </div>

            <form method="post" action="/admin/service-centers" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="slug">Technischer Slug (eindeutig) *</label>
                    <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                           pattern="^[a-z0-9_-]+$" placeholder="z.B. hr, facility, finance">
                    <small class="text-muted">Nur Kleinbuchstaben, Ziffern und Bindestriche.</small>
                </div>

                <div class="form-group">
                    <label for="code_prefix">Code-Präfix (Ticket-Nummern) *</label>
                    <input type="text" id="code_prefix" name="code_prefix" class="form-control" required minlength="2" maxlength="10"
                           placeholder="z.B. HR, FAC, ORGA, IT" style="text-transform:uppercase;">
                    <small class="text-muted">Präfix für Ticket-IDs (z.B. HR-2026-0001).</small>
                </div>

                <div class="form-group">
                    <label for="name">Anzeigename des Service-Centers *</label>
                    <input type="text" id="name" name="name" class="form-control" required minlength="2" maxlength="100"
                           placeholder="z.B. Personalwesen &amp; HR">
                </div>

                <div class="form-group">
                    <label for="description">Beschreibung &amp; Zuständigkeiten</label>
                    <textarea id="description" name="description" rows="2" class="form-control"
                              placeholder="Welche Aufgaben und Dienstleistungen erbringt dieser Fachbereich?"></textarea>
                </div>

                <div class="form-group">
                    <label for="contact_email">Fachbereichs-Kontakt-E-Mail</label>
                    <input type="email" id="contact_email" name="contact_email" class="form-control"
                           placeholder="z.B. hr-service@unternehmen.local">
                    <small class="text-muted">Wird bei Ticket-Übertragungen via Mail-Queue benachrichtigt.</small>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_confidential" value="1" style="margin-top:0.25rem;">
                        <div>
                            <strong>🔒 Vertrauliches Service-Center</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Tickets dieses Centers können nur von zugewiesenen Agents eingesehen werden (z.B. für HR, Gehalt oder Disziplinarisches).
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_active" value="1" checked>
                        <span>Service-Center sofort aktivieren</span>
                    </label>
                </div>

                <div class="form-group">
                    <label>Initial zugewiesene Agents (IT/Fachbereich)</label>
                    <div style="max-height:160px;overflow-y:auto;border:1px solid var(--border-color,#e2e8f0);padding:0.5rem;border-radius:4px;">
                        <?php foreach ($staffUsers as $staff): ?>
                            <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;margin-bottom:0.3rem;cursor:pointer;">
                                <input type="checkbox" name="agent_user_ids[]" value="<?= e($staff->id) ?>">
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?>)
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Service-Center anlegen</button>
            </form>
        </section>
    <?php endif; ?>
</div>

<!-- Dialoge für Bearbeitung & Agent-Zuweisung -->
<?php if ($canManage): ?>
    <?php foreach ($centers as $c): ?>
        <?php $assignedIds = $assignedMap[$c->id] ?? []; ?>
        <!-- Dialog: Agents zuweisen -->
        <dialog id="dialog-agents-<?= e($c->id) ?>" class="card" style="max-width:560px;padding:1.5rem;border:1px solid var(--border-color);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.2);">
            <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
                <div>
                    <h3 style="margin:0;font-size:1.15rem;">👥 Agent-Zuweisungen: <?= e($c->name) ?></h3>
                    <p class="text-muted" style="margin:0;font-size:0.82rem;">Wählen Sie die Mitarbeiter aus, die Tickets in diesem Center bearbeiten dürfen.</p>
                </div>
                <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-agents-<?= e($c->id) ?>')">✕</button>
            </div>

            <form method="post" action="/admin/service-centers/<?= e($c->id) ?>/agents" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label style="font-weight:600;">Zugeordnete Agents &amp; Teamleiter</label>
                    <div style="max-height:220px;overflow-y:auto;border:1px solid var(--border-color,#e2e8f0);padding:0.5rem;border-radius:4px;">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isAssigned = in_array($staff->id, $assignedIds, true); ?>
                            <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;margin-bottom:0.35rem;cursor:pointer;">
                                <input type="checkbox" name="agent_user_ids[]" value="<?= e($staff->id) ?>" <?= $isAssigned ? 'checked' : '' ?>>
                                <span><?= e($staff->fullName()) ?></span>
                                <span class="text-muted">(<?= e($staff->role->value) ?> &bull; <?= e($staff->email) ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="flex-between" style="margin-top:1rem;">
                    <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-agents-<?= e($c->id) ?>')">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Zuweisungen speichern</button>
                </div>
            </form>
        </dialog>

        <!-- Dialog: Service-Center bearbeiten -->
        <dialog id="dialog-edit-<?= e($c->id) ?>" class="card" style="max-width:560px;padding:1.5rem;border:1px solid var(--border-color);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.2);">
            <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
                <div>
                    <h3 style="margin:0;font-size:1.15rem;">✏️ Service-Center bearbeiten: <?= e($c->name) ?></h3>
                </div>
                <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-edit-<?= e($c->id) ?>')">✕</button>
            </div>

            <form method="post" action="/admin/service-centers/<?= e($c->id) ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="edit_name_<?= e($c->id) ?>">Anzeigename *</label>
                    <input type="text" id="edit_name_<?= e($c->id) ?>" name="name" class="form-control" required value="<?= e($c->name) ?>">
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit_slug_<?= e($c->id) ?>">Slug *</label>
                        <input type="text" id="edit_slug_<?= e($c->id) ?>" name="slug" class="form-control" required value="<?= e($c->slug) ?>">
                    </div>
                    <div class="form-group">
                        <label for="edit_code_prefix_<?= e($c->id) ?>">Code-Präfix *</label>
                        <input type="text" id="edit_code_prefix_<?= e($c->id) ?>" name="code_prefix" class="form-control" required value="<?= e($c->codePrefix) ?>" style="text-transform:uppercase;">
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_contact_email_<?= e($c->id) ?>">Kontakt-E-Mail</label>
                    <input type="email" id="edit_contact_email_<?= e($c->id) ?>" name="contact_email" class="form-control" value="<?= e($c->contactEmail ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="edit_desc_<?= e($c->id) ?>">Beschreibung</label>
                    <textarea id="edit_desc_<?= e($c->id) ?>" name="description" rows="2" class="form-control"><?= e($c->description ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_confidential" value="1" <?= $c->isConfidential ? 'checked' : '' ?>>
                        <div>
                            <strong>🔒 Vertrauliches Service-Center</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Nicht-Mitglieder können keine Tickets einsehen (z.B. für HR).
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_active" value="1" <?= $c->isActive ? 'checked' : '' ?>>
                        <span>Service-Center aktiv</span>
                    </label>
                </div>

                <div class="flex-between" style="margin-top:1rem;">
                    <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-edit-<?= e($c->id) ?>')">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Änderungen speichern</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>
<?php endif; ?>

<script>
function openDialog(id) {
    const dialog = document.getElementById(id);
    if (!dialog) return;
    if (typeof dialog.showModal === 'function') {
        dialog.showModal();
    } else {
        dialog.setAttribute('open', '');
    }
}

function closeDialog(id) {
    const dialog = document.getElementById(id);
    if (!dialog) return;
    if (typeof dialog.close === 'function') {
        dialog.close();
    } else {
        dialog.removeAttribute('open');
    }
}
</script>
