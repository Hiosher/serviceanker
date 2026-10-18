<?php
/**
 * @var list<\App\Models\Role> $roles
 * @var array<int, int> $userCounts
 * @var list<\App\Enums\UserRole> $baseRoles
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="grid-admin-users">
    <section class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2>Rollen &amp; Berechtigungen (<?= count($roles) ?>)</h2>
            </div>
            <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> Benutzerverwaltung</a>
        </div>

        <div class="table-responsive">
            <table class="table">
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
                                            <form method="post" action="/admin/roles/<?= e($r->id) ?>/delete" style="display: inline-block;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" onclick="return confirm('Möchten Sie die Rolle \'<?= e(addslashes($r->name)) ?>\' wirklich löschen?');">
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
