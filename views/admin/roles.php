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
                <h2>Rollen- &amp; Berechtigungsverwaltung (<?= count($roles) ?>)</h2>
                <p class="text-muted">Verwaltung von ITIL-Systemrollen und benutzerdefinierten Custom-Rollen.</p>
            </div>
            <a href="/admin/users" class="btn btn-sm btn-outline">👥 Zur Benutzerverwaltung</a>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID &amp; Slug</th>
                        <th>Rolle &amp; Beschreibung</th>
                        <th>Typ</th>
                        <th>ITIL-Basistyp</th>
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
                                    <span class="badge" style="background: #e2e8f0; color: #1e293b;" title="Feste ITIL-Systemrolle (nicht löschbar)">
                                        Systemrolle
                                    </span>
                                <?php else: ?>
                                    <span class="badge" style="background: #fef3c7; color: #92400e;" title="Benutzerdefinierte Rolle">
                                        Custom-Rolle
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-permission" title="Erbt Verhaltensweisen dieses Basistyps">
                                    <?= e($r->baseRole->label()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/admin/users?role_id=<?= e($r->id) ?>" class="text-mono" title="Zugeordnete Benutzer filtern">
                                    <?= e($assigned) ?> <?= $assigned === 1 ? 'Benutzer' : 'Benutzer' ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge" style="background: #ecfdf5; color: #065f46;">
                                    <?= count($r->permissionSlugs) ?> aktiv
                                </span>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <a href="/admin/roles/<?= e($r->id) ?>/permissions" class="btn btn-sm btn-outline" title="Berechtigungs-Matrix bearbeiten">
                                    🛡️ Matrix
                                </a>

                                <?php if ($canManageRoles): ?>
                                    <?php if (!$r->isSystem): ?>
                                        <?php if ($assigned === 0): ?>
                                            <form method="post" action="/admin/roles/<?= e($r->id) ?>/delete" style="display: inline-block;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" onclick="return confirm('Möchten Sie die Custom-Rolle \'<?= e(addslashes($r->name)) ?>\' wirklich unwiderruflich löschen?');" title="Rolle löschen">
                                                    🗑️ Löschen
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline" disabled style="opacity: 0.5; cursor: not-allowed;" title="Nicht löschbar: Es sind noch <?= e($assigned) ?> Benutzer zugewiesen">
                                                🗑️ Sperre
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
            <h2>Neue Custom-Rolle anlegen</h2>
            <p class="text-muted">Erstellt eine flexible Fachrolle mit eigenem Berechtigungssatz.</p>
        </div>

        <form method="post" action="/admin/roles" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="slug">Technischer Slug (ID) *</label>
                <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50" pattern="^[a-z0-9_-]+$" placeholder="z.B. facility_manager">
                <small class="text-muted">Nur Kleinbuchstaben, Ziffern, Unterstrich und Bindestrich.</small>
            </div>

            <div class="form-group">
                <label for="name">Anzeigename der Rolle *</label>
                <input type="text" id="name" name="name" class="form-control" required maxlength="100" placeholder="z.B. Facility Manager">
            </div>

            <div class="form-group">
                <label for="description">Kurzbeschreibung</label>
                <textarea id="description" name="description" class="form-control" rows="2" placeholder="Zuständigkeiten und Berechtigungen dieser Rolle..."></textarea>
            </div>

            <div class="form-group">
                <label for="base_role">ITIL-Basistyp *</label>
                <select id="base_role" name="base_role" class="form-control" required>
                    <?php foreach ($baseRoles as $bRole): ?>
                        <option value="<?= e($bRole->value) ?>">
                            <?= e($bRole->label()) ?> (<?= e($bRole->value) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">
                    Steuert grundlegende Systemverhalten wie Zuweisbarkeit für Tickets (Agent/Teamlead) oder Read-Only-Status.
                </small>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Custom-Rolle erstellen</button>
        </form>
    </section>
    <?php endif; ?>
</div>
