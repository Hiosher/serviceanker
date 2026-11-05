<?php
/**
 * @var list<\App\Models\Role> $roles
 * @var array<int, int> $userCounts
 * @var list<\App\Enums\UserRole> $baseRoles
 * @var list<\App\Models\PermissionGrantRequest> $pendingGrants
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<?php if (!empty($pendingGrants)): ?>
    <section class="card mb-lg" style="border-left: 4px solid var(--warning, #f59e0b);">
        <div class="card-header flex-between" style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h3 style="margin: 0; display: flex; align-items: center; gap: 0.5rem; font-size: 1.1rem;">
                    <?= svg_icon('shield') ?> Ausstehende Vier-Augen-Freigaben (<?= count($pendingGrants) ?>)
                </h3>
                <div class="text-muted small" style="margin-top: 4px;">
                    Sensible Rechte (z. B. IP-Sichtbarkeit) erfordern die Genehmigung durch eine zweite autorisierte Person.
                </div>
            </div>
            <span class="badge" style="background: #fef3c7; color: #92400e;">Dual-Control aktiv</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Rolle</th>
                        <th>Berechtigung</th>
                        <th>Antragsteller</th>
                        <th>Zeitpunkt</th>
                        <th style="text-align: right;">Aktion (Zweitprüfung)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingGrants as $grant): ?>
                        <tr>
                            <td>
                                <strong><?= e($grant->roleName ?? ('Rolle #' . $grant->roleId)) ?></strong>
                                <code style="font-size: 0.78rem; display: block; color: #475569;"><?= e($grant->roleSlug ?? '') ?></code>
                            </td>
                            <td>
                                <?php if ($grant->grantType === \App\Enums\PermissionGrantType::ROLE_ASSIGNMENT): ?>
                                    <span class="badge badge-revisor" style="font-size: 0.72rem;">Privilegierte Rollenzuweisung</span>
                                    <div class="text-muted small" style="margin-top: 3px;">
                                        Ziel-Benutzer: <strong><?= e($grant->targetUserName ?? ('Benutzer #' . $grant->targetUserId)) ?></strong>
                                    </div>
                                <?php else: ?>
                                    <code><?= e($grant->permissionSlug) ?></code>
                                    <div class="text-muted small"><?= e($grant->permissionDescription ?? 'Sensible Berechtigung') ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($grant->requesterName ?? ('Benutzer #' . $grant->requestedByUserId)) ?>
                                <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                    <span class="badge" style="background: #e2e8f0; color: #475569; font-size: 0.72rem;">Eigener Antrag</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono small"><?= e(\App\Core\View::formatLocal($grant->createdAt, 'd.m.Y H:i')) ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                    <span class="text-muted small" title="Vier-Augen-Prinzip: Antragsteller kann seinen eigenen Antrag nicht freigeben">
                                        <?= svg_icon('lock') ?> Wartet auf Zweitprüfer
                                    </span>
                                <?php elseif ($canManageRoles): ?>
                                    <form method="post" action="/admin/roles/permission-grants/<?= e($grant->id) ?>/approve" style="display: inline-block;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="return_url" value="/admin/roles">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <?= svg_icon('check') ?> Genehmigen
                                        </button>
                                    </form>
                                    <form method="post" action="/admin/roles/permission-grants/<?= e($grant->id) ?>/reject" style="display: inline-block; margin-left: 0.25rem;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="return_url" value="/admin/roles">
                                        <button type="submit" class="btn btn-sm btn-outline text-danger">
                                            <?= svg_icon('x') ?> Ablehnen
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">Nur Lesezugriff</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<div class="grid-admin-users">
    <section class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
            <div>
                <h2>Rollen &amp; Berechtigungen (<?= count($roles) ?>)</h2>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <a href="/admin/roles/dual-control" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> 4-Augen-Prinzip verwalten</a>
                <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> Benutzerverwaltung</a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>ID / Kennung</th>
                        <th>Rolle</th>
                        <th>Typ</th>
                        <th>Basistyp</th>
                        <th>Benutzer</th>
                        <th>Berechtigungen</th>
                        <th style="text-align: right;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $r): ?>
                        <?php $assigned = $userCounts[$r->id] ?? 0; ?>
                        <tr>
                            <td>
                                <div class="text-mono" style="font-weight: 600;">#<?= e($r->id) ?></div>
                                <code style="font-size: 0.78rem; color: #475569;"><?= e($r->slug) ?></code>
                            </td>
                            <td>
                                <strong><?= e($r->name) ?></strong>
                                <?php if ($r->description): ?>
                                    <div class="text-muted" style="font-size: 0.8rem; margin-top: 2px;">
                                        <?= e($r->description) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($r->isSystem): ?>
                                    <span class="badge" style="background: #e2e8f0; color: #1e293b;">
                                        Systemrolle
                                    </span>
                                <?php else: ?>
                                    <span class="badge" style="background: #fef3c7; color: #92400e;">
                                        Eigene Rolle
                                    </span>
                                <?php endif; ?>
                                <?php if ($r->isPrivileged($dualControlSlugs ?? [])): ?>
                                    <div style="margin-top: 4px;">
                                        <span class="badge badge-revisor" style="font-size: 0.68rem;" title="Enthält 4-Augen-pflichtige Berechtigungen">
                                            <?= svg_icon('shield', ['style' => 'width:12px;height:12px;vertical-align:-1px;']) ?> 4AP-Rolle
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-permission">
                                    <?= e($r->baseRole->label()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/admin/users?role_id=<?= e($r->id) ?>" class="text-mono">
                                    <?= e($assigned) ?> Benutzer
                                </a>
                            </td>
                            <td>
                                <span class="badge" style="background: #ecfdf5; color: #065f46;">
                                    <?= count($r->permissionSlugs) ?> aktiv
                                </span>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a href="/admin/roles/<?= e($r->id) ?>/permissions" class="btn btn-sm btn-outline">
                                    Berechtigungen
                                </a>

                                <?php if ($canManageRoles): ?>
                                    <?php if (!$r->isSystem): ?>
                                        <?php if ($assigned === 0): ?>
                                            <form method="post" action="/admin/roles/<?= e($r->id) ?>/delete" style="display: inline-block;" data-confirm="Möchten Sie die Rolle '<?= e(addslashes($r->name)) ?>' wirklich löschen?" data-confirm-title="Rolle löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                    <?= svg_icon('trash') ?> Löschen
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline" disabled style="opacity: 0.5; cursor: not-allowed;" title="Nicht löschbar: Es sind noch <?= e($assigned) ?> Benutzer zugewiesen">
                                                <?= svg_icon('trash') ?> Sperre
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($canManageRoles): ?>
    <section class="card">
        <div class="card-header">
            <h2>Neue Rolle anlegen</h2>
        </div>

        <form method="post" action="/admin/roles" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="slug">Kennung *</label>
                <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50" pattern="^[a-z0-9_-]+$" placeholder="z.B. facility_manager">
                <small class="text-muted">Nur Kleinbuchstaben, Ziffern, Unterstrich und Bindestrich.</small>
            </div>

            <div class="form-group">
                <label for="name">Name *</label>
                <input type="text" id="name" name="name" class="form-control" required maxlength="100" placeholder="z.B. Facility Manager">
            </div>

            <div class="form-group">
                <label for="description">Beschreibung</label>
                <textarea id="description" name="description" class="form-control" rows="2"></textarea>
            </div>

            <div class="form-group">
                <label for="base_role">Basistyp *</label>
                <select id="base_role" name="base_role" class="form-control" required>
                    <?php foreach ($baseRoles as $bRole): ?>
                        <option value="<?= e($bRole->value) ?>">
                            <?= e($bRole->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Rolle anlegen</button>
        </form>
    </section>
    <?php endif; ?>
</div>
