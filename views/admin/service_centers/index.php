<?php
declare(strict_types=1);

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
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<?php if (isset($isGlobalCsatEnabled) && !$isGlobalCsatEnabled): ?>
    <div class="adm-sc-csat-banner mb-lg">
        <?= svg_icon('warning', ['class' => 'adm-sc-banner-icon']) ?>
        <span><strong>Hinweis:</strong> Zufriedenheitsumfragen (CSAT) sind in den <a href="/admin/settings" class="adm-sc-banner-link">Systemeinstellungen</a> global deaktiviert.</span>
    </div>
<?php endif; ?>

<div data-admin-service-routing="service-centers">
    <section class="card">
        <div class="card-header flex-between">
            <span class="badge badge-neutral"><?= count($centers) ?> Service-Center</span>
            <div class="action-group">
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-sm btn-secondary" data-sc-dialog-open="dialog-manage-groups">
                        <?= svg_icon('users') ?> Gruppen verwalten
                    </button>
                <?php endif; ?>
                <a href="/tickets" class="btn btn-sm btn-outline"><?= svg_icon('ticket') ?> Tickets</a>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-service-center">
                        <?= svg_icon('plus') ?> Neues Service-Center
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Center</th>
                        <th>Kürzel</th>
                        <th>Typ &amp; Status</th>
                        <th>Kontakt</th>
                        <th>Bearbeiter &amp; Gruppen</th>
                        <th>Tickets</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($centers === []): ?>
                        <tr>
                            <td colspan="7" class="empty-cell">Keine Service-Center konfiguriert.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($centers as $c): ?>
                            <?php
                            $assignedIds = $assignedMap[$c->id] ?? [];
                            $assignedGroups = $assignedGroupsMap[$c->id] ?? [];
                            $totalAgentCount = count($assignedIds);
                            $groupCount = count($assignedGroups);
                            $isDecom = $c->isDecommissioned();
                            ?>
                            <tr class="<?= $isDecom ? 'adm-sc-tr-decom' : '' ?>">
                                <td>
                                    <strong><?= e($c->name) ?></strong>
                                    <div class="text-mono text-muted adm-sc-meta">slug: <?= e($c->slug) ?></div>
                                    <?php if ($c->description !== null && $c->description !== ''): ?>
                                        <div class="text-muted adm-sc-desc"><?= e($c->description) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral text-mono"><?= e($c->codePrefix) ?></span>
                                </td>
                                <td>
                                    <div class="adm-sc-badges">
                                        <?php if ($c->isConfidential): ?>
                                            <span class="badge badge-danger"><?= svg_icon('lock') ?> Vertraulich</span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral">Offen</span>
                                        <?php endif; ?>

                                        <?php if (!$isDecom): ?>
                                            <span class="badge badge-success">Aktiv</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger"
                                                  title="<?= e($c->decommissionReason !== null && $c->decommissionReason !== '' ? 'Grund: ' . $c->decommissionReason : 'Außer Betrieb genommen') ?>">
                                                <?= svg_icon('slash') ?> Außer Betrieb
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($c->isCsatEnabled): ?>
                                            <span class="badge badge-warning" title="Zufriedenheitsumfrage (CSAT) aktiv">
                                                <?= svg_icon('star-filled') ?> CSAT
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isDecom && $c->decommissionedAt !== null): ?>
                                        <div class="text-muted adm-sc-meta">
                                            seit <?= e(format_local($c->decommissionedAt, 'd.m.Y')) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-sc-contact">
                                    <?= e($c->contactEmail ?? '– Keine E-Mail –') ?>
                                </td>
                                <td>
                                    <?php if ($canManage): ?>
                                        <button type="button" class="btn btn-sm btn-outline"
                                                data-sc-dialog-open="dialog-agents-<?= (int) $c->id ?>">
                                            <?= svg_icon('users') ?> <?= (int) $totalAgentCount ?> Bearbeiter
                                            <?php if ($groupCount > 0): ?>
                                                <span class="badge badge-info">
                                                    <?= (int) $groupCount ?> <?= $groupCount === 1 ? 'Gruppe' : 'Gruppen' ?>
                                                </span>
                                            <?php endif; ?>
                                        </button>
                                    <?php else: ?>
                                        <span class="adm-sc-contact">
                                            <?= svg_icon('users') ?> <?= (int) $totalAgentCount ?> Bearbeiter
                                            <?php if ($groupCount > 0): ?>
                                                <span class="badge badge-info">
                                                    <?= (int) $groupCount ?> <?= $groupCount === 1 ? 'Gruppe' : 'Gruppen' ?>
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/tickets?center_id=<?= (int) $c->id ?>" class="text-mono" title="Tickets dieses Centers filtern">
                                        <?= (int) $c->openTicketCount ?> offen
                                    </a>
                                </td>
                                <td class="text-right cell-nowrap">
                                    <?php if ($canManage): ?>
                                        <div class="action-group">
                                            <button type="button" class="btn btn-sm btn-outline"
                                                    data-sc-dialog-open="dialog-edit-<?= (int) $c->id ?>"
                                                    title="Service-Center bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </button>

                                            <?php if (!$isDecom): ?>
                                                <button type="button" class="btn btn-sm btn-outline text-danger"
                                                        data-sc-dialog-open="dialog-decom-<?= (int) $c->id ?>"
                                                        title="Service-Center außer Betrieb nehmen">
                                                    <?= svg_icon('power') ?> Außer Betrieb
                                                </button>
                                            <?php else: ?>
                                                <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>/reactivate" class="inline-form"
                                                      data-confirm="Möchtest du das Service-Center „<?= e($c->name) ?>“ wirklich wieder in Betrieb nehmen?"
                                                      data-confirm-title="Service-Center reaktivieren"
                                                      data-confirm-type="primary"
                                                      data-confirm-btn="Reaktivieren">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-success"
                                                            title="Wieder in Betrieb nehmen">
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

    <!-- Modal: Neues Service-Center anlegen -->
    <?php if ($canManage): ?>
        <div id="modal-create-service-center" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createServiceCenterModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="createServiceCenterModalTitle" class="mt-0 mb-0">Neues Service-Center anlegen</h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-service-center" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/admin/service-centers" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="slug">Kennung *</label>
                            <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                                   pattern="^[a-z0-9_-]+$" placeholder="z. B. hr, facility, finance">
                        </div>

                        <div class="form-group mb-0">
                            <label for="code_prefix">Kürzel (Ticket-Nummern) *</label>
                            <input type="text" id="code_prefix" name="code_prefix" class="form-control adm-sc-uppercase" required minlength="2" maxlength="10"
                                   placeholder="z. B. HR, FAC, ORGA, IT">
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="name">Name *</label>
                            <input type="text" id="name" name="name" class="form-control" required minlength="2" maxlength="100"
                                   placeholder="z. B. Personalwesen &amp; HR">
                        </div>

                        <div class="form-group mb-0">
                            <label for="contact_email">Kontakt-E-Mail</label>
                            <input type="email" id="contact_email" name="contact_email" class="form-control"
                                   placeholder="z. B. hr-service@unternehmen.local">
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="description">Beschreibung</label>
                        <textarea id="description" name="description" rows="2" class="form-control"></textarea>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-sc-check-item">
                            <input type="checkbox" name="is_confidential" value="1">
                            <span>
                                <strong><?= svg_icon('lock') ?> Vertraulich</strong>
                                <span class="d-block adm-sc-check-hint">
                                    Nur zugewiesene Bearbeiter und Gruppen haben Zugriff auf Tickets.
                                </span>
                            </span>
                        </label>
                    </div>

                    <div class="form-group mb-0">
                        <label class="radio-inline-label">
                            <input type="checkbox" name="is_active" value="1" checked>
                            <span>Aktivieren</span>
                        </label>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-sc-check-item">
                            <input type="checkbox" name="is_csat_enabled" value="1">
                            <span>
                                <strong><?= svg_icon('star') ?> Zufriedenheitsumfrage (CSAT) aktivieren</strong>
                                <span class="d-block adm-sc-check-hint">
                                    Sendet nach Lösung eine Zufriedenheitsumfrage an den Melder.
                                </span>
                            </span>
                        </label>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-sc-check-item">
                            <input type="checkbox" name="ai_enabled" value="1" checked>
                            <span>
                                <strong><?= svg_icon('sparkles') ?> KI-Assistenten für dieses Center erlauben</strong>
                                <span class="d-block adm-sc-check-hint">
                                    Ermöglicht Antwortvorschläge, Zusammenfassungen und Triage. Für sensible Bereiche (z. B. HR) abwählbar.
                                </span>
                            </span>
                        </label>
                    </div>

                    <?php if ($customGroups !== []): ?>
                        <div class="form-group mb-0">
                            <label for="create_custom_group_ids">Benutzerdefinierte Gruppen als Bearbeiter</label>
                            <select id="create_custom_group_ids" name="custom_group_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Gruppen auswählen –">
                                <?php foreach ($customGroups as $cg): ?>
                                    <option value="<?= (int) $cg->id ?>" data-badge="<?= e($cg->name) ?>">
                                        <?= e($cg->name) ?> (<?= (int) $cg->memberCount ?> <?= $cg->memberCount === 1 ? 'Mitglied' : 'Mitglieder' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($knownLdapGroups !== []): ?>
                        <div class="form-group mb-0">
                            <label for="create_ldap_groups">LDAP-Gruppen als Bearbeiter</label>
                            <select id="create_ldap_groups" name="ldap_groups[]" class="form-control" multiple data-searchable="true" data-placeholder="– LDAP-Gruppen auswählen –">
                                <?php foreach ($knownLdapGroups as $lgName): ?>
                                    <option value="<?= e($lgName) ?>" data-badge="<?= e($lgName) ?>">
                                        <?= e($lgName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="adm-sc-ldap-extra">
                                <input type="text" name="new_ldap_group" class="form-control form-control-sm"
                                       placeholder="Weitere LDAP-Gruppe hinzufügen (optional)">
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="form-group mb-0">
                        <label for="create_agent_user_ids">Einzelne Bearbeiter zuweisen</label>
                        <select id="create_agent_user_ids" name="agent_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Bearbeiter auswählen –">
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>">
                                    <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?>, <?= e($staff->email) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-create-service-center">Abbrechen</button>
                        <button type="submit" class="btn btn-primary">Service-Center anlegen</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
    <?php foreach ($centers as $c): ?>
        <?php
        $assignedIds = $assignedMap[$c->id] ?? [];
        $assignedCustomIds = $assignedCustomGroupMap[$c->id] ?? [];
        $assignedLdapNames = $assignedLdapGroupMap[$c->id] ?? [];
        ?>

        <!-- Dialog 1: Bearbeiter & Gruppen zuweisen -->
        <dialog id="dialog-agents-<?= (int) $c->id ?>" class="adm-sc-dialog adm-sc-dialog-md" data-sc-dialog>
            <div class="card-header flex-between">
                <h3>Bearbeiter &amp; Gruppen: <?= e($c->name) ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-agents-<?= (int) $c->id ?>" aria-label="Schließen"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>/agents" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <div class="adm-sc-label-line">
                        <label for="agents_custom_group_ids_<?= (int) $c->id ?>">Benutzerdefinierte Gruppen</label>
                        <button type="button" class="btn btn-link btn-xs" data-sc-dialog-open="dialog-manage-groups">
                            <?= svg_icon('plus') ?> Gruppen verwalten
                        </button>
                    </div>
                    <?php if ($customGroups === []): ?>
                        <div class="text-muted adm-sc-contact">Keine benutzerdefinierten Gruppen vorhanden.</div>
                    <?php else: ?>
                        <select id="agents_custom_group_ids_<?= (int) $c->id ?>" name="custom_group_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Gruppen auswählen –">
                            <?php foreach ($customGroups as $cg): ?>
                                <?php $isAssignedCg = in_array($cg->id, $assignedCustomIds, true); ?>
                                <option value="<?= (int) $cg->id ?>" data-badge="<?= e($cg->name) ?>" <?= $isAssignedCg ? 'selected' : '' ?>>
                                    <?= e($cg->name) ?> (<?= (int) $cg->memberCount ?> <?= $cg->memberCount === 1 ? 'Mitglied' : 'Mitglieder' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="agents_ldap_groups_<?= (int) $c->id ?>">LDAP-Sicherheitsgruppen</label>
                    <?php if ($knownLdapGroups === []): ?>
                        <div class="text-muted adm-sc-contact">Keine LDAP-Gruppen aus Zuordnungen bekannt.</div>
                    <?php else: ?>
                        <select id="agents_ldap_groups_<?= (int) $c->id ?>" name="ldap_groups[]" class="form-control" multiple data-searchable="true" data-placeholder="– LDAP-Gruppen auswählen –">
                            <?php foreach ($knownLdapGroups as $lgName): ?>
                                <?php $isAssignedLdap = in_array($lgName, $assignedLdapNames, true); ?>
                                <option value="<?= e($lgName) ?>" data-badge="<?= e($lgName) ?>" <?= $isAssignedLdap ? 'selected' : '' ?>>
                                    <?= e($lgName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <div class="adm-sc-ldap-extra">
                        <input type="text" name="new_ldap_group" class="form-control form-control-sm"
                               placeholder="Weitere LDAP-Gruppe hinzufügen (z. B. SG_IT_Specialists)">
                    </div>
                </div>

                <div class="form-group">
                    <label for="agents_user_ids_<?= (int) $c->id ?>">Direkt zugewiesene Bearbeiter</label>
                    <select id="agents_user_ids_<?= (int) $c->id ?>" name="agent_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Bearbeiter auswählen –">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isAssignedUser = in_array($staff->id, $assignedIds, true); ?>
                            <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>" <?= $isAssignedUser ? 'selected' : '' ?>>
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?>, <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-agents-<?= (int) $c->id ?>">Abbrechen</button>
                    <button type="submit" class="btn btn-secondary">Zuweisungen speichern</button>
                </div>
            </form>
        </dialog>

        <!-- Dialog 2: Service-Center bearbeiten -->
        <dialog id="dialog-edit-<?= (int) $c->id ?>" class="adm-sc-dialog" data-sc-dialog>
            <div class="card-header flex-between">
                <h3>Service-Center bearbeiten: <?= e($c->name) ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-edit-<?= (int) $c->id ?>" aria-label="Schließen"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <label for="edit_name_<?= (int) $c->id ?>">Name *</label>
                    <input type="text" id="edit_name_<?= (int) $c->id ?>" name="name" class="form-control" required value="<?= e($c->name) ?>">
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit_slug_<?= (int) $c->id ?>">Kennung *</label>
                        <input type="text" id="edit_slug_<?= (int) $c->id ?>" name="slug" class="form-control" required value="<?= e($c->slug) ?>">
                    </div>
                    <div class="form-group">
                        <label for="edit_code_prefix_<?= (int) $c->id ?>">Kürzel *</label>
                        <input type="text" id="edit_code_prefix_<?= (int) $c->id ?>" name="code_prefix" class="form-control adm-sc-uppercase" required value="<?= e($c->codePrefix) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_contact_email_<?= (int) $c->id ?>">Kontakt-E-Mail</label>
                    <input type="email" id="edit_contact_email_<?= (int) $c->id ?>" name="contact_email" class="form-control" value="<?= e($c->contactEmail ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="edit_desc_<?= (int) $c->id ?>">Beschreibung</label>
                    <textarea id="edit_desc_<?= (int) $c->id ?>" name="description" rows="2" class="form-control"><?= e($c->description ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label class="adm-sc-check-item">
                        <input type="checkbox" name="is_confidential" value="1" <?= $c->isConfidential ? 'checked' : '' ?>>
                        <span>
                            <strong><?= svg_icon('lock') ?> Vertraulich</strong>
                            <span class="d-block adm-sc-check-hint">
                                Nur zugewiesene Bearbeiter und Gruppen haben Zugriff auf Tickets.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-sc-check-item">
                        <input type="checkbox" name="is_csat_enabled" value="1" <?= $c->isCsatEnabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= svg_icon('star') ?> Zufriedenheitsumfrage (CSAT) aktivieren</strong>
                            <span class="d-block adm-sc-check-hint">
                                Sendet nach Lösung eine Zufriedenheitsumfrage an den Melder.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-sc-check-item">
                        <input type="checkbox" name="ai_enabled" value="1" <?= $c->aiEnabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= svg_icon('sparkles') ?> KI-Assistenten für dieses Center erlauben</strong>
                            <span class="d-block adm-sc-check-hint">
                                Ermöglicht Antwortvorschläge, Zusammenfassungen und Triage. Für sensible Bereiche (z. B. HR) abwählbar.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-edit-<?= (int) $c->id ?>">Abbrechen</button>
                    <button type="submit" class="btn btn-secondary">Änderungen speichern</button>
                </div>
            </form>
        </dialog>

        <!-- Dialog 3: Service-Center außer Betrieb nehmen -->
        <dialog id="dialog-decom-<?= (int) $c->id ?>" class="adm-sc-dialog adm-sc-dialog-danger" data-sc-dialog>
            <div class="card-header flex-between">
                <h3 class="text-danger adm-sc-heading-icon">
                    <?= svg_icon('power') ?> Außerbetriebnahme: <?= e($c->name) ?>
                </h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-decom-<?= (int) $c->id ?>" aria-label="Schließen"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>/decommission" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <p class="adm-sc-decom-intro">
                    Durch die Außerbetriebnahme wird das Service-Center deaktiviert. Es kann danach nicht mehr für neue Tickets, Vorlagen oder Ticket-Verschiebungen ausgewählt werden.
                </p>

                <?php if ($c->openTicketCount > 0): ?>
                    <div class="adm-sc-decom-alert">
                        <div class="adm-sc-decom-alert-title">
                            <?= svg_icon('warning') ?> Achtung: <?= (int) $c->openTicketCount ?> <?= $c->openTicketCount === 1 ? 'offenes Ticket' : 'offene Tickets' ?> vorhanden!
                        </div>
                        <div class="adm-sc-decom-alert-text">
                            Bitte wähle ein aktives Ziel-Service-Center aus, auf das alle noch offenen Tickets und Katalog-Vorlagen automatisch übertragen werden sollen.
                        </div>

                        <div class="form-group mb-0">
                            <label for="target_center_<?= (int) $c->id ?>" class="text-danger">Ziel-Service-Center zur Übernahme *</label>
                            <select id="target_center_<?= (int) $c->id ?>" name="target_center_id" class="form-control adm-sc-select-danger" required>
                                <option value="">– Ziel-Center auswählen –</option>
                                <?php foreach ($activeCenters as $ac): ?>
                                    <?php if ($ac->id !== $c->id): ?>
                                        <option value="<?= (int) $ac->id ?>"><?= e($ac->name) ?> (<?= e($ac->codePrefix) ?>)</option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="decom_reason_<?= (int) $c->id ?>">Begründung für die Außerbetriebnahme</label>
                    <textarea id="decom_reason_<?= (int) $c->id ?>" name="reason" rows="2" class="form-control"
                              placeholder="z. B. Standortschließung, Reorganisation oder Zusammenführung mit IT-Service"></textarea>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-decom-<?= (int) $c->id ?>">Abbrechen</button>
                    <button type="submit" class="btn btn-danger">
                        <?= svg_icon('power') ?> Jetzt außer Betrieb nehmen
                    </button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <!-- Dialog 4: Benutzerdefinierte Gruppen verwalten -->
    <dialog id="dialog-manage-groups" class="adm-sc-dialog adm-sc-dialog-lg" data-sc-dialog>
        <div class="card-header flex-between">
            <h3>Benutzerdefinierte Gruppen (<?= count($customGroups) ?>)</h3>
            <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-manage-groups" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>

        <div class="adm-sc-groups-grid">
            <div>
                <h3 class="adm-sc-subhead">Vorhandene Gruppen</h3>
                <div class="adm-sc-groups-scroll">
                    <?php if ($customGroups === []): ?>
                        <div class="empty-cell">Noch keine Gruppen erstellt.</div>
                    <?php else: ?>
                        <table class="table table-hover mb-0">
                            <tbody>
                                <?php foreach ($customGroups as $cg): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($cg->name) ?></strong>
                                            <div class="text-mono text-muted adm-sc-meta">slug: <?= e($cg->slug) ?></div>
                                            <div class="text-muted adm-sc-meta"><?= (int) $cg->memberCount ?> <?= $cg->memberCount === 1 ? 'Mitglied' : 'Mitglieder' ?></div>
                                        </td>
                                        <td class="text-right cell-nowrap">
                                            <div class="action-group">
                                                <button type="button" class="btn btn-sm btn-outline"
                                                        data-sc-dialog-open="dialog-edit-group-<?= (int) $cg->id ?>"
                                                        title="Gruppe bearbeiten">
                                                    <?= svg_icon('edit') ?>
                                                </button>
                                                <form method="post" action="/admin/service-centers/groups/<?= (int) $cg->id ?>/delete" class="inline-form"
                                                      data-confirm="Möchtest du die Gruppe „<?= e($cg->name) ?>“ wirklich löschen?"
                                                      data-confirm-title="Gruppe löschen">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="Gruppe löschen">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <h3 class="adm-sc-subhead">Neue Gruppe erstellen</h3>
                <form method="post" action="/admin/service-centers/groups" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group">
                        <label for="cg_name">Gruppenname *</label>
                        <input type="text" id="cg_name" name="name" class="form-control" required placeholder="z. B. VIP Support">
                    </div>

                    <div class="form-group">
                        <label for="cg_slug">Kennung (Slug) *</label>
                        <input type="text" id="cg_slug" name="slug" class="form-control" required pattern="^[a-z0-9_-]+$" placeholder="z. B. vip-support">
                    </div>

                    <div class="form-group">
                        <label for="cg_desc">Beschreibung</label>
                        <textarea id="cg_desc" name="description" rows="2" class="form-control" placeholder="Optionale Beschreibung"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="cg_members">Mitglieder zuweisen</label>
                        <select id="cg_members" name="member_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Mitglieder auswählen –">
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>">
                                    <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?>, <?= e($staff->email) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-secondary btn-block">Gruppe erstellen</button>
                </form>
            </div>
        </div>

        <div class="adm-sc-dialog-footer-end">
            <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-manage-groups">Schließen</button>
        </div>
    </dialog>

    <!-- Dialoge zum Bearbeiten jeder benutzerdefinierten Gruppe -->
    <?php foreach ($customGroups as $cg): ?>
        <dialog id="dialog-edit-group-<?= (int) $cg->id ?>" class="adm-sc-dialog" data-sc-dialog>
            <div class="card-header flex-between">
                <h3>Gruppe bearbeiten: <?= e($cg->name) ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-edit-group-<?= (int) $cg->id ?>" aria-label="Schließen"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/groups/<?= (int) $cg->id ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <label for="edit_cg_name_<?= (int) $cg->id ?>">Gruppenname *</label>
                    <input type="text" id="edit_cg_name_<?= (int) $cg->id ?>" name="name" class="form-control" required value="<?= e($cg->name) ?>">
                </div>

                <div class="form-group">
                    <label for="edit_cg_slug_<?= (int) $cg->id ?>">Kennung *</label>
                    <input type="text" id="edit_cg_slug_<?= (int) $cg->id ?>" name="slug" class="form-control" required value="<?= e($cg->slug) ?>">
                </div>

                <div class="form-group">
                    <label for="edit_cg_desc_<?= (int) $cg->id ?>">Beschreibung</label>
                    <textarea id="edit_cg_desc_<?= (int) $cg->id ?>" name="description" rows="2" class="form-control"><?= e($cg->description ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_cg_members_<?= (int) $cg->id ?>">Mitglieder verwalten</label>
                    <select id="edit_cg_members_<?= (int) $cg->id ?>" name="member_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="– Mitglieder auswählen –">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isMember = in_array($staff->id, $cg->memberUserIds, true); ?>
                            <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>" <?= $isMember ? 'selected' : '' ?>>
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->value) ?>, <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-edit-group-<?= (int) $cg->id ?>">Abbrechen</button>
                    <button type="submit" class="btn btn-secondary">Gruppe speichern</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>
<?php endif; ?>
