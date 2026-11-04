<?php
/**
 * @var list<\App\Models\ServiceCenter> $centers
 * @var list<\App\Models\ServiceCenter> $activeCenters
 * @var list<\App\Models\User> $staffUsers
 * @var list<\App\Models\CustomGroup> $customGroups
 * @var list<string> $knownLdapGroups
 * @var array<int, list<int>> $assignedMap
 * @var array<int, list<\App\Models\ServiceCenterGroup>> $assignedGroupsMap
 * @var array<int, list<int>> $assignedCustomGroupMap
 * @var array<int, list<string>> $assignedLdapGroupMap
 * @var bool $isGlobalCsatEnabled
 */
$canManage = \App\Core\Session::hasPermission('service_center.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<?php if (isset($isGlobalCsatEnabled) && !$isGlobalCsatEnabled): ?>
    <div class="card mb-md" style="background:#fffbeb;border:1px solid #fde68a;padding:0.75rem 1rem;">
        <div style="display:flex;align-items:center;gap:0.5rem;font-size:0.88rem;color:#92400e;">
            <?= svg_icon('warning', ['style' => 'width:18px;height:18px;color:#d97706;']) ?>
            <span><strong>Hinweis:</strong> CSAT ist in den <a href="/admin/settings" style="color:#92400e;text-decoration:underline;">Systemeinstellungen</a> global deaktiviert.</span>
        </div>
    </div>
<?php endif; ?>

<div class="grid-admin-users">
    <!-- Linke Spalte: Bestehende Service-Center -->
    <section class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
            <div>
                <h2>Service-Center (<?= count($centers) ?>)</h2>
                <div class="text-muted" style="font-size:0.85rem;">Organisationseinheiten, Bearbeitergruppen &amp; Lifecycle-Status</div>
            </div>
            <div style="display:flex;gap:0.5rem;">
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="openDialog('dialog-manage-groups')">
                        <?= svg_icon('users') ?> Gruppen verwalten
                    </button>
                <?php endif; ?>
                <a href="/tickets" class="btn btn-sm btn-outline"><?= svg_icon('ticket') ?> Tickets</a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Center</th>
                        <th>Kürzel</th>
                        <th>Typ &amp; Status</th>
                        <th>Kontakt</th>
                        <th>Bearbeiter &amp; Gruppen</th>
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
                            $assignedGroups = $assignedGroupsMap[$c->id] ?? [];
                            $assignedCustomIds = $assignedCustomGroupMap[$c->id] ?? [];
                            $assignedLdapNames = $assignedLdapGroupMap[$c->id] ?? [];
                            $totalAgentCount = count($assignedIds);
                            $groupCount = count($assignedGroups);
                            $isDecom = $c->isDecommissioned();
                            ?>
                            <tr style="<?= $isDecom ? 'opacity:0.75;background:#fafafa;' : '' ?>">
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
                                        <span class="badge badge-danger">
                                            <?= svg_icon('lock') ?> Vertraulich
                                        </span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#f1f5f9;color:#475569;">
                                            Offen
                                        </span>
                                    <?php endif; ?>

                                    <?php if (!$isDecom): ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger"
                                              title="<?= e($c->decommissionReason ? 'Grund: ' . $c->decommissionReason : 'Außer Betrieb genommen') ?>">
                                            <?= svg_icon('slash', ['style' => 'width:12px;height:12px;']) ?> Außer Betrieb
                                        </span>
                                        <?php if ($c->decommissionedAt !== null): ?>
                                            <div class="text-muted" style="font-size:0.72rem;margin-top:2px;">
                                                seit <?= e(\App\Core\View::formatLocal($c->decommissionedAt, 'd.m.Y')) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if ($c->isCsatEnabled): ?>
                                        <span class="badge" style="background:#fef3c7;color:#92400e;" title="CSAT-Feedback-Loop aktiv">
                                            <?= svg_icon('star-filled', ['style' => 'width:12px;height:12px;']) ?> CSAT
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.8rem;">
                                    <?= e($c->contactEmail ?? '– Keine E-Mail –') ?>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline"
                                            onclick="openDialog('dialog-agents-<?= e($c->id) ?>')">
                                        <?= svg_icon('users') ?> <?= e($totalAgentCount) ?> Bearbeiter
                                        <?php if ($groupCount > 0): ?>
                                            <span class="badge" style="background:#e0e7ff;color:#3730a3;font-size:0.75rem;margin-left:4px;">
                                                <?= e($groupCount) ?> Gruppe(n)
                                            </span>
                                        <?php endif; ?>
                                    </button>
                                </td>
                                <td>
                                    <a href="/tickets?center_id=<?= e($c->id) ?>" class="text-mono" title="Tickets dieses Centers filtern">
                                        <?= e($c->openTicketCount) ?> offen
                                    </a>
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <?php if ($canManage): ?>
                                        <div style="display:inline-flex;gap:0.35rem;align-items:center;">
                                            <button type="button" class="btn btn-sm btn-outline"
                                                    onclick="openDialog('dialog-edit-<?= e($c->id) ?>')">
                                                <?= svg_icon('edit') ?>
                                            </button>

                                            <?php if (!$isDecom): ?>
                                                <button type="button" class="btn btn-sm btn-outline text-danger"
                                                        onclick="openDialog('dialog-decom-<?= e($c->id) ?>')"
                                                        title="Service-Center außer Betrieb nehmen">
                                                    <?= svg_icon('power') ?> Außer Betrieb
                                                </button>
                                            <?php else: ?>
                                                <form method="post" action="/admin/service-centers/<?= e($c->id) ?>/reactivate" style="display:inline;"
                                                      data-confirm="Möchten Sie das Service-Center '<?= e(addslashes($c->name)) ?>' wirklich wieder in Betrieb nehmen?" data-confirm-title="Service-Center reaktivieren" data-confirm-type="primary" data-confirm-btn="Reaktivieren">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-success"
                                                            title="Wieder in Betrieb nehmen (Reaktivieren)">
                                                        <?= svg_icon('check-circle') ?> Reaktivieren
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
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
                <h2>Neues Service-Center</h2>
            </div>

            <form method="post" action="/admin/service-centers" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="slug">Kennung *</label>
                    <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                           pattern="^[a-z0-9_-]+$" placeholder="z.B. hr, facility, finance">
                </div>

                <div class="form-group">
                    <label for="code_prefix">Kürzel (Ticket-Nummern) *</label>
                    <input type="text" id="code_prefix" name="code_prefix" class="form-control" required minlength="2" maxlength="10"
                           placeholder="z.B. HR, FAC, ORGA, IT" style="text-transform:uppercase;">
                </div>

                <div class="form-group">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required minlength="2" maxlength="100"
                           placeholder="z.B. Personalwesen &amp; HR">
                </div>

                <div class="form-group">
                    <label for="description">Beschreibung</label>
                    <textarea id="description" name="description" rows="2" class="form-control"></textarea>
                </div>

                <div class="form-group">
                    <label for="contact_email">Kontakt-E-Mail</label>
                    <input type="email" id="contact_email" name="contact_email" class="form-control"
                           placeholder="z.B. hr-service@unternehmen.local">
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_confidential" value="1" style="margin-top:0.25rem;">
                        <div>
                            <strong><?= svg_icon('lock') ?> Vertraulich</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Nur zugewiesene Bearbeiter &amp; Gruppen haben Zugriff auf Tickets.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_active" value="1" checked>
                        <span>Aktivieren</span>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_csat_enabled" value="1">
                        <div>
                            <strong><?= svg_icon('star') ?> CSAT-Feedback für dieses Center aktivieren</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Sendet nach Lösung eine Zufriedenheitsumfrage an den Melder.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="ai_enabled" value="1" checked>
                        <div>
                            <strong><?= svg_icon('sparkles') ?> KI-Assistenten für dieses Center erlauben</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Ermöglicht E-Mail-Antwortvorschläge, Ticketzusammenfassungen und Triage. Für sensible Bereiche (z. B. HR) abwählbar.
                            </div>
                        </div>
                    </label>
                </div>

                <!-- Benutzerdefinierte Gruppen zuweisen -->
                <?php if (!empty($customGroups)): ?>
                    <div class="form-group">
                        <label for="create_custom_group_ids"><strong>Benutzerdefinierte Gruppen</strong> als Bearbeiter</label>
                        <select id="create_custom_group_ids" name="custom_group_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Gruppen auswählen –">
                            <?php foreach ($customGroups as $cg): ?>
                                <option value="<?= e($cg->id) ?>" data-badge="<?= e($cg->name) ?>">
                                    <?= e($cg->name) ?> (<?= e($cg->memberCount) ?> <?= $cg->memberCount === 1 ? 'Mitglied' : 'Mitglieder' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" style="display:block;margin-top:0.25rem;">Mehrfachauswahl &bull; Durchsuchbar</small>
                    </div>
                <?php endif; ?>

                <!-- LDAP-Gruppen zuweisen -->
                <?php if (!empty($knownLdapGroups)): ?>
                    <div class="form-group">
                        <label for="create_ldap_groups"><strong>LDAP-Gruppen</strong> als Bearbeiter</label>
                        <select id="create_ldap_groups" name="ldap_groups[]" class="form-control" multiple data-searchable="true" data-placeholder="– LDAP-Gruppen auswählen –">
                            <?php foreach ($knownLdapGroups as $lgName): ?>
                                <option value="<?= e($lgName) ?>" data-badge="<?= e($lgName) ?>">
                                    <?= e($lgName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div style="margin-top:0.35rem;">
                            <input type="text" name="new_ldap_group" class="form-control" style="font-size:0.82rem;padding:0.35rem 0.5rem;"
                                   placeholder="+ Weitere LDAP-Gruppe (optional)">
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Einzelne Bearbeiter zuweisen -->
                <div class="form-group">
                    <label for="create_agent_user_ids"><strong>Einzelne Bearbeiter</strong> zuweisen</label>
                    <select id="create_agent_user_ids" name="agent_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Bearbeiter auswählen –">
                        <?php foreach ($staffUsers as $staff): ?>
                            <option value="<?= e($staff->id) ?>" data-badge="<?= e($staff->fullName()) ?>">
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?> &bull; <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" style="display:block;margin-top:0.25rem;">Mehrfachauswahl &bull; Durchsuchbar</small>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Service-Center anlegen</button>
            </form>
        </section>
    <?php endif; ?>
</div>

<!-- ========================================================================= -->
<!-- DIALOGE: Bearbeiter/Gruppen, Bearbeiten, Außerbetriebnahme, Gruppenverwaltung -->
<!-- ========================================================================= -->
<?php if ($canManage): ?>
    <?php foreach ($centers as $c): ?>
        <?php
        $assignedIds = $assignedMap[$c->id] ?? [];
        $assignedCustomIds = $assignedCustomGroupMap[$c->id] ?? [];
        $assignedLdapNames = $assignedLdapGroupMap[$c->id] ?? [];
        $isDecom = $c->isDecommissioned();
        ?>

        <!-- Dialog 1: Bearbeiter & Gruppen zuweisen -->
        <dialog id="dialog-agents-<?= e($c->id) ?>" class="card" style="max-width:620px;width:100%;padding:1.5rem;border:1px solid var(--border-color);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.2);overflow:visible;">
            <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
                <div>
                    <h3 style="margin:0;font-size:1.15rem;">Bearbeiter &amp; Gruppen: <?= e($c->name) ?></h3>
                    <div class="text-muted" style="font-size:0.82rem;">Zuweisung von Benutzerkonten, benutzerdefinierten Gruppen und LDAP-Gruppen</div>
                </div>
                <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-agents-<?= e($c->id) ?>')"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= e($c->id) ?>/agents" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <!-- Sektion A: Benutzerdefinierte Gruppen -->
                <div class="form-group">
                    <label for="agents_custom_group_ids_<?= e($c->id) ?>" style="font-weight:600;display:flex;justify-content:space-between;align-items:center;">
                        <span>Benutzerdefinierte Gruppen</span>
                        <a href="javascript:void(0)" onclick="openDialog('dialog-manage-groups')" style="font-size:0.78rem;font-weight:normal;color:var(--primary-color);">+ Gruppen verwalten</a>
                    </label>
                    <?php if (empty($customGroups)): ?>
                        <div class="text-muted" style="font-size:0.82rem;">Keine benutzerdefinierten Gruppen vorhanden.</div>
                    <?php else: ?>
                        <select id="agents_custom_group_ids_<?= e($c->id) ?>" name="custom_group_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Gruppen auswählen –">
                            <?php foreach ($customGroups as $cg): ?>
                                <?php $isAssignedCg = in_array($cg->id, $assignedCustomIds, true); ?>
                                <option value="<?= e($cg->id) ?>" data-badge="<?= e($cg->name) ?>" <?= $isAssignedCg ? 'selected' : '' ?>>
                                    <?= e($cg->name) ?> (<?= e($cg->memberCount) ?> <?= $cg->memberCount === 1 ? 'Mitglied' : 'Mitglieder' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <!-- Sektion B: LDAP-Gruppen -->
                <div class="form-group">
                    <label for="agents_ldap_groups_<?= e($c->id) ?>" style="font-weight:600;">LDAP-Sicherheitsgruppen</label>
                    <?php if (empty($knownLdapGroups)): ?>
                        <div class="text-muted" style="font-size:0.82rem;margin-bottom:0.5rem;">Keine LDAP-Gruppen aus Mappings bekannt.</div>
                    <?php else: ?>
                        <select id="agents_ldap_groups_<?= e($c->id) ?>" name="ldap_groups[]" class="form-control" multiple data-searchable="true" data-placeholder="– LDAP-Gruppen auswählen –">
                            <?php foreach ($knownLdapGroups as $lgName): ?>
                                <?php $isAssignedLdap = in_array($lgName, $assignedLdapNames, true); ?>
                                <option value="<?= e($lgName) ?>" data-badge="<?= e($lgName) ?>" <?= $isAssignedLdap ? 'selected' : '' ?>>
                                    <?= e($lgName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <!-- Freitextfeld für weitere LDAP-Gruppe -->
                    <div style="margin-top:0.4rem;">
                        <input type="text" name="new_ldap_group" class="form-control" style="font-size:0.82rem;padding:0.35rem 0.5rem;"
                               placeholder="+ Weitere LDAP-Gruppe hinzufügen (z.B. SG_IT_Specialists)">
                    </div>
                </div>

                <!-- Sektion C: Einzelne Bearbeiter (Direktzuweisung) -->
                <div class="form-group">
                    <label for="agents_user_ids_<?= e($c->id) ?>" style="font-weight:600;">Direkt zugewiesene Bearbeiter</label>
                    <select id="agents_user_ids_<?= e($c->id) ?>" name="agent_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Bearbeiter auswählen –">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isAssignedUser = in_array($staff->id, $assignedIds, true); ?>
                            <option value="<?= e($staff->id) ?>" data-badge="<?= e($staff->fullName()) ?>" <?= $isAssignedUser ? 'selected' : '' ?>>
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?> &bull; <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" style="display:block;margin-top:0.25rem;">Mehrfachauswahl &bull; Durchsuchbar</small>
                </div>

                <div class="flex-between" style="margin-top:1rem;">
                    <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-agents-<?= e($c->id) ?>')">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Zuweisungen speichern</button>
                </div>
            </form>
        </dialog>

        <!-- Dialog 2: Service-Center bearbeiten -->
        <dialog id="dialog-edit-<?= e($c->id) ?>" class="card" style="max-width:560px;width:100%;padding:1.5rem;border:1px solid var(--border-color);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.2);">
            <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
                <div>
                    <h3 style="margin:0;font-size:1.15rem;">Service-Center bearbeiten: <?= e($c->name) ?></h3>
                </div>
                <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-edit-<?= e($c->id) ?>')"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= e($c->id) ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="edit_name_<?= e($c->id) ?>">Name *</label>
                    <input type="text" id="edit_name_<?= e($c->id) ?>" name="name" class="form-control" required value="<?= e($c->name) ?>">
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit_slug_<?= e($c->id) ?>">Kennung *</label>
                        <input type="text" id="edit_slug_<?= e($c->id) ?>" name="slug" class="form-control" required value="<?= e($c->slug) ?>">
                    </div>
                    <div class="form-group">
                        <label for="edit_code_prefix_<?= e($c->id) ?>">Kürzel *</label>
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
                            <strong><?= svg_icon('lock') ?> Vertraulich</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Nur zugewiesene Bearbeiter &amp; Gruppen haben Zugriff auf Tickets.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="is_csat_enabled" value="1" <?= $c->isCsatEnabled ? 'checked' : '' ?>>
                        <div>
                            <strong><?= svg_icon('star') ?> CSAT-Feedback für dieses Center aktivieren</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Sendet nach Lösung eine Zufriedenheitsumfrage an den Melder.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="ai_enabled" value="1" <?= $c->aiEnabled ? 'checked' : '' ?>>
                        <div>
                            <strong><?= svg_icon('sparkles') ?> KI-Assistenten für dieses Center erlauben</strong>
                            <div class="text-muted" style="font-size:0.8rem;">
                                Ermöglicht E-Mail-Antwortvorschläge, Ticketzusammenfassungen und Triage. Für sensible Bereiche (z. B. HR) abwählbar.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="flex-between" style="margin-top:1rem;">
                    <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-edit-<?= e($c->id) ?>')">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Änderungen speichern</button>
                </div>
            </form>
        </dialog>

        <!-- Dialog 3: Service-Center außer Betrieb nehmen -->
        <dialog id="dialog-decom-<?= e($c->id) ?>" class="card" style="max-width:540px;width:100%;padding:1.5rem;border:1px solid var(--danger);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.25);">
            <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <span class="text-danger"><?= svg_icon('power', ['style' => 'width:22px;height:22px;']) ?></span>
                    <h3 class="text-danger" style="margin:0;font-size:1.15rem;">Außerbetriebnahme: <?= e($c->name) ?></h3>
                </div>
                <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-decom-<?= e($c->id) ?>')"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= e($c->id) ?>/decommission" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <p style="font-size:0.9rem;color:#475569;margin-bottom:1rem;">
                    Durch die Außerbetriebnahme wird das Service-Center deaktiviert. Es kann danach nicht mehr für neue Tickets, Vorlagen oder Ticket-Verschiebungen ausgewählt werden.
                </p>

                <?php if ($c->openTicketCount > 0): ?>
                    <div class="card mb-md" style="background:#fef2f2;border:1px solid var(--danger);padding:0.75rem 1rem;">
                        <div class="text-danger" style="font-weight:600;font-size:0.9rem;margin-bottom:0.35rem;">
                            <?= svg_icon('warning') ?> Achtung: <?= e($c->openTicketCount) ?> offene(s) Ticket(s) vorhanden!
                        </div>
                        <div class="text-danger" style="font-size:0.85rem;margin-bottom:0.75rem;">
                            Bitte wählen Sie ein aktives Ziel-Service-Center aus, auf das alle noch offenen Tickets und Service-Katalog-Vorlagen automatisch übertragen werden sollen.
                        </div>

                        <div class="form-group" style="margin:0;">
                            <label for="target_center_<?= e($c->id) ?>" class="text-danger" style="font-weight:600;">Ziel-Service-Center zur Übernahme *</label>
                            <select id="target_center_<?= e($c->id) ?>" name="target_center_id" class="form-control" required style="border-color:var(--danger);">
                                <option value="">-- Ziel-Center auswählen --</option>
                                <?php foreach ($activeCenters as $ac): ?>
                                    <?php if ($ac->id !== $c->id): ?>
                                        <option value="<?= e($ac->id) ?>"><?= e($ac->name) ?> (<?= e($ac->codePrefix) ?>)</option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="decom_reason_<?= e($c->id) ?>">Begründung für die Außerbetriebnahme</label>
                    <textarea id="decom_reason_<?= e($c->id) ?>" name="reason" rows="2" class="form-control"
                              placeholder="z.B. Standortschließung, Reorganisation oder Zusammenführung mit IT-Service"></textarea>
                </div>

                <div class="flex-between" style="margin-top:1.25rem;">
                    <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-decom-<?= e($c->id) ?>')">Abbrechen</button>
                    <button type="submit" class="btn btn-danger">
                        <?= svg_icon('power') ?> Jetzt außer Betrieb nehmen
                    </button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <!-- Dialog 4: Benutzerdefinierte Gruppen verwalten -->
    <dialog id="dialog-manage-groups" class="card" style="max-width:760px;width:100%;padding:1.5rem;border:1px solid var(--border-color);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.2);overflow:visible;">
        <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
            <div>
                <h3 style="margin:0;font-size:1.2rem;">Benutzerdefinierte Gruppen (<?= count($customGroups) ?>)</h3>
                <div class="text-muted" style="font-size:0.82rem;">Eigene Fachgruppen &amp; Support-Teams für flexible Service-Center-Zuweisung</div>
            </div>
            <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-manage-groups')"><?= svg_icon('x') ?></button>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;">
            <!-- Gruppenliste -->
            <div>
                <h4 style="margin:0 0 0.5rem 0;font-size:0.95rem;">Vorhandene Gruppen</h4>
                <div style="max-height:300px;overflow-y:auto;border:1px solid var(--border-color,#e2e8f0);border-radius:4px;">
                    <?php if (empty($customGroups)): ?>
                        <div style="padding:1rem;text-align:center;color:var(--text-muted);font-size:0.85rem;">
                            Noch keine Gruppen erstellt.
                        </div>
                    <?php else: ?>
                        <table class="table table-hover" style="margin:0;font-size:0.85rem;">
                            <tbody>
                                <?php foreach ($customGroups as $cg): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($cg->name) ?></strong>
                                            <div class="text-mono text-muted" style="font-size:0.75rem;">slug: <?= e($cg->slug) ?></div>
                                            <div class="text-muted" style="font-size:0.75rem;"><?= e($cg->memberCount) ?> Mitglied(er)</div>
                                        </td>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <button type="button" class="btn btn-sm btn-outline" onclick="openDialog('dialog-edit-group-<?= e($cg->id) ?>')">
                                                <?= svg_icon('edit') ?>
                                            </button>
                                            <form method="post" action="/admin/service-centers/groups/<?= e($cg->id) ?>/delete" style="display:inline;"
                                                  data-confirm="Gruppe wirklich löschen?" data-confirm-title="Gruppe löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Neue Gruppe erstellen -->
            <div>
                <h4 style="margin:0 0 0.5rem 0;font-size:0.95rem;">Neue Gruppe erstellen</h4>
                <form method="post" action="/admin/service-centers/groups" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="cg_name">Gruppenname *</label>
                        <input type="text" id="cg_name" name="name" class="form-control" required placeholder="z.B. VIP Support">
                    </div>

                    <div class="form-group">
                        <label for="cg_slug">Kennung (Slug) *</label>
                        <input type="text" id="cg_slug" name="slug" class="form-control" required pattern="^[a-z0-9_-]+$" placeholder="z.B. vip-support">
                    </div>

                    <div class="form-group">
                        <label for="cg_desc">Beschreibung</label>
                        <textarea id="cg_desc" name="description" rows="2" class="form-control" placeholder="Optionale Beschreibung"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="cg_members">Mitglieder zuweisen</label>
                        <select id="cg_members" name="member_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Mitglieder auswählen –">
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= e($staff->id) ?>" data-badge="<?= e($staff->fullName()) ?>">
                                    <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?> &bull; <?= e($staff->email) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" style="display:block;margin-top:0.25rem;">Mehrfachauswahl &bull; Durchsuchbar</small>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Gruppe erstellen</button>
                </form>
            </div>
        </div>

        <div style="text-align:right;margin-top:1.25rem;padding-top:0.75rem;border-top:1px solid var(--border-color);">
            <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-manage-groups')">Schließen</button>
        </div>
    </dialog>

    <!-- Dialoge zum Bearbeiten jeder benutzerdefinierten Gruppe -->
    <?php foreach ($customGroups as $cg): ?>
        <dialog id="dialog-edit-group-<?= e($cg->id) ?>" class="card" style="max-width:520px;width:100%;padding:1.5rem;border:1px solid var(--border-color);border-radius:var(--radius,8px);box-shadow:0 10px 25px rgba(0,0,0,0.2);overflow:visible;">
            <div class="card-header flex-between" style="margin-bottom:1rem;padding-bottom:0.5rem;border-bottom:1px solid var(--border-color);">
                <h3 style="margin:0;font-size:1.15rem;">Gruppe bearbeiten: <?= e($cg->name) ?></h3>
                <button type="button" class="btn btn-sm btn-link" onclick="closeDialog('dialog-edit-group-<?= e($cg->id) ?>')"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/groups/<?= e($cg->id) ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="edit_cg_name_<?= e($cg->id) ?>">Gruppenname *</label>
                    <input type="text" id="edit_cg_name_<?= e($cg->id) ?>" name="name" class="form-control" required value="<?= e($cg->name) ?>">
                </div>

                <div class="form-group">
                    <label for="edit_cg_slug_<?= e($cg->id) ?>">Kennung *</label>
                    <input type="text" id="edit_cg_slug_<?= e($cg->id) ?>" name="slug" class="form-control" required value="<?= e($cg->slug) ?>">
                </div>

                <div class="form-group">
                    <label for="edit_cg_desc_<?= e($cg->id) ?>">Beschreibung</label>
                    <textarea id="edit_cg_desc_<?= e($cg->id) ?>" name="description" rows="2" class="form-control"><?= e($cg->description ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_cg_members_<?= e($cg->id) ?>">Mitglieder verwalten</label>
                    <select id="edit_cg_members_<?= e($cg->id) ?>" name="member_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Mitglieder auswählen –">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isMember = in_array($staff->id, $cg->memberUserIds, true); ?>
                            <option value="<?= e($staff->id) ?>" data-badge="<?= e($staff->fullName()) ?>" <?= $isMember ? 'selected' : '' ?>>
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?> &bull; <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" style="display:block;margin-top:0.25rem;">Mehrfachauswahl &bull; Durchsuchbar</small>
                </div>

                <div class="flex-between" style="margin-top:1rem;">
                    <button type="button" class="btn btn-outline" onclick="closeDialog('dialog-edit-group-<?= e($cg->id) ?>')">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Gruppe speichern</button>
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
