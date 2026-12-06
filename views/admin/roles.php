<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\Role> $roles
 * @var array<int, int> $userCounts
 * @var list<\App\Enums\UserRole> $baseRoles
 * @var list<\App\Models\PermissionGrantRequest> $pendingGrants
 * @var list<string>|null $dualControlSlugs
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<?php if (!empty($pendingGrants)): ?>
    <section class="card mb-lg adm-rbac-pending-card">
        <div class="card-header flex-between">
            <h2 class="adm-rbac-heading-icon">
                <?= svg_icon('shield') ?> Ausstehende Vier-Augen-Freigaben (<?= count($pendingGrants) ?>)
            </h2>
            <span class="badge badge-warning">Dual-Control aktiv</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Rolle</th>
                        <th>Berechtigung</th>
                        <th>Antragsteller</th>
                        <th>Zeitpunkt</th>
                        <th class="text-right">Aktion (Zweitprüfung)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingGrants as $grant): ?>
                        <tr>
                            <td>
                                <?php if ($grant->grantType === \App\Enums\PermissionGrantType::DUAL_CONTROL_REMOVAL): ?>
                                    <span class="badge badge-neutral">Global (4AP-Konfiguration)</span>
                                <?php else: ?>
                                    <strong><?= e((string) ($grant->roleName ?? ('Rolle #' . $grant->roleId))) ?></strong>
                                    <code class="adm-rbac-code-sub"><?= e((string) ($grant->roleSlug ?? '')) ?></code>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($grant->grantType === \App\Enums\PermissionGrantType::DUAL_CONTROL_REMOVAL): ?>
                                    <span class="badge badge-warning">4AP aufheben</span>
                                    <code><?= e((string) $grant->permissionSlug) ?></code>
                                    <div class="adm-rbac-subtext"><?= e((string) ($grant->permissionDescription ?? 'Aufhebung der 4-Augen-Pflicht')) ?></div>
                                <?php elseif ($grant->grantType === \App\Enums\PermissionGrantType::ROLE_ASSIGNMENT): ?>
                                    <span class="badge badge-revisor">Privilegierte Rollenzuweisung</span>
                                    <div class="adm-rbac-subtext">
                                        Ziel-Benutzer: <strong><?= e((string) ($grant->targetUserName ?? ('Benutzer #' . $grant->targetUserId))) ?></strong>
                                    </div>
                                <?php else: ?>
                                    <code><?= e((string) $grant->permissionSlug) ?></code>
                                    <div class="adm-rbac-subtext"><?= e((string) ($grant->permissionDescription ?? 'Sensible Berechtigung')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e((string) ($grant->requesterName ?? ('Benutzer #' . $grant->requestedByUserId))) ?>
                                <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                    <span class="badge badge-neutral">Eigener Antrag</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono"><?= e(\App\Core\View::formatLocal($grant->createdAt, 'd.m.Y H:i')) ?></td>
                            <td class="adm-rbac-actions-cell">
                                <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                    <span class="text-muted" title="Vier-Augen-Prinzip: Antragsteller kann eigenen Antrag nicht freigeben">
                                        <?= svg_icon('lock') ?> Wartet auf Zweitprüfer
                                    </span>
                                <?php elseif ($canManageRoles): ?>
                                    <div class="action-group">
                                        <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/approve" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="return_url" value="/admin/roles">
                                            <button type="submit" class="btn btn-sm btn-secondary">
                                                <?= svg_icon('check') ?> Genehmigen
                                            </button>
                                        </form>
                                        <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/reject" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="return_url" value="/admin/roles">
                                            <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                <?= svg_icon('x') ?> Ablehnen
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">Nur Lesezugriff</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= count($roles) ?> Rollen</span>
        <div class="action-group">
            <a href="/admin/roles/dual-control" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> 4-Augen-Prinzip verwalten</a>
            <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> Benutzerverwaltung</a>
            <?php if ($canManageRoles): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-role">
                    <?= svg_icon('plus') ?> Neue Rolle
                </button>
            <?php endif; ?>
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
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $r): ?>
                        <?php $assigned = $userCounts[$r->id] ?? 0; ?>
                        <tr>
                            <td>
                                <div class="text-mono fw-bold">#<?= (int) $r->id ?></div>
                                <code class="adm-rbac-code-sub"><?= e((string) $r->slug) ?></code>
                            </td>
                            <td>
                                <strong><?= e((string) $r->name) ?></strong>
                                <?php if ($r->description): ?>
                                    <div class="adm-rbac-subtext">
                                        <?= e((string) $r->description) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($r->isSystem): ?>
                                    <span class="badge badge-neutral">Systemrolle</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Eigene Rolle</span>
                                <?php endif; ?>
                                <?php if ($r->isPrivileged($dualControlSlugs ?? [])): ?>
                                    <div class="adm-rbac-badge-wrap">
                                        <span class="badge badge-revisor" title="Enthält 4-Augen-pflichtige Berechtigungen">
                                            <?= svg_icon('shield') ?> 4AP-Rolle
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-primary">
                                    <?= e((string) $r->baseRole->label()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/admin/users?role_id=<?= (int) $r->id ?>" class="text-mono">
                                    <?= (int) $assigned ?> Benutzer
                                </a>
                            </td>
                            <td>
                                <span class="badge badge-success">
                                    <?= count($r->permissionSlugs) ?> aktiv
                                </span>
                            </td>
                            <td class="adm-rbac-actions-cell">
                                <?php $isDemoLockedRole = \App\Core\DemoMode::isEnabled() && \App\Core\DemoMode::isProtectedRole($r->isSystem, (string) $r->slug); ?>
                                <div class="action-group">
                                    <?php if ($isDemoLockedRole): ?>
                                        <span class="badge badge-neutral" title="Standard-Rollen sind im öffentlichen Demo-Modus schreibgeschützt">
                                            <?= svg_icon('lock') ?> Demo-geschützt
                                        </span>
                                    <?php endif; ?>
                                    <a href="/admin/roles/<?= (int) $r->id ?>/permissions" class="btn btn-sm btn-outline">
                                        <?= $isDemoLockedRole ? 'Berechtigungen ansehen' : 'Berechtigungen' ?>
                                    </a>

                                    <?php if ($canManageRoles && !$r->isSystem): ?>
                                        <?php if ($assigned === 0): ?>
                                            <form method="post" action="/admin/roles/<?= (int) $r->id ?>/delete" class="inline-form" data-confirm="Möchtest du die Rolle „<?= e((string) $r->name) ?>“ wirklich löschen?" data-confirm-title="Rolle löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                    <?= svg_icon('trash') ?> Löschen
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline adm-rbac-btn-locked" disabled title="Nicht löschbar: Es sind noch <?= (int) $assigned ?> Benutzer zugewiesen">
                                                <?= svg_icon('trash') ?> Sperre
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
    </div>
</section>

<?php if ($canManageRoles): ?>
<div id="modal-create-role" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createRoleModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createRoleModalTitle" class="mt-0 mb-0">Neue Rolle anlegen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-role" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>

        <form method="post" action="/admin/roles" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="slug">Kennung *</label>
                <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50" pattern="^[a-z0-9_-]+$" placeholder="z. B. facility_manager">
                <small class="text-muted">Nur Kleinbuchstaben, Ziffern, Unterstrich und Bindestrich.</small>
            </div>

            <div class="form-group mb-0">
                <label for="name">Name *</label>
                <input type="text" id="name" name="name" class="form-control" required maxlength="100" placeholder="z. B. Facility Manager">
            </div>

            <div class="form-group mb-0">
                <label for="description">Beschreibung</label>
                <textarea id="description" name="description" class="form-control" rows="2"></textarea>
            </div>

            <div class="form-group mb-0">
                <label for="base_role">Basistyp *</label>
                <select id="base_role" name="base_role" class="form-control" required>
                    <?php foreach ($baseRoles as $bRole): ?>
                        <option value="<?= e((string) $bRole->value) ?>">
                            <?= e((string) $bRole->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-role">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Rolle anlegen</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
