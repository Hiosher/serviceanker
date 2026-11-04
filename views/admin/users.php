<?php
/**
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\User> $assignableStaff
 * @var array{is_active: string, role_id: string, auth_source: string, q: string} $filters
 */
$canManageUsers = \App\Core\Session::hasPermission('user.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
        <h2>Filter &amp; Suche</h2>
    </div>
    <form method="get" action="/admin/users" class="filter-bar">
        <div class="form-group" style="flex: 1; min-width: 180px;">
            <label for="filter-q">Suchbegriff</label>
            <input type="text" id="filter-q" name="q" class="form-control" placeholder="Name, E-Mail, Abteilung..." value="<?= e($filters['q']) ?>">
        </div>

        <div class="form-group" style="min-width: 150px;">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="is_active" class="form-control">
                <option value="">Alle Status</option>
                <option value="1" <?= $filters['is_active'] === '1' ? 'selected' : '' ?>>Nur Aktive</option>
                <option value="0" <?= $filters['is_active'] === '0' ? 'selected' : '' ?>>Nur Deaktivierte</option>
            </select>
        </div>

        <div class="form-group" style="min-width: 160px;">
            <label for="filter-role">Rolle</label>
            <select id="filter-role" name="role_id" class="form-control">
                <option value="">Alle Rollen</option>
                <?php foreach ($roles as $r): ?>
                    <option value="<?= e($r->id) ?>" <?= $filters['role_id'] === (string) $r->id ? 'selected' : '' ?>>
                        <?= e($r->name) ?> <?= $r->isSystem ? '(System)' : '(Eigene)' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="min-width: 150px;">
            <label for="filter-auth">Authentifizierung</label>
            <select id="filter-auth" name="auth_source" class="form-control">
                <option value="">Alle Quellen</option>
                <option value="local" <?= $filters['auth_source'] === 'local' ? 'selected' : '' ?>>Lokal</option>
                <option value="ldap" <?= $filters['auth_source'] === 'ldap' ? 'selected' : '' ?>>LDAP</option>
            </select>
        </div>

        <div class="filter-actions" style="margin-bottom: 2px;">
            <button type="submit" class="btn btn-primary">Filtern</button>
            <a href="/admin/users" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</div>

<div class="grid-admin-users">
    <section class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2>Benutzer (<?= count($users) ?>)</h2>
            </div>
            <?php if (\App\Core\Session::hasPermission('user.view')): ?>
                <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> Rollen &amp; Berechtigungen</a>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Benutzer</th>
                        <th>E-Mail &amp; Abteilung</th>
                        <th>Rolle</th>
                        <th>Quelle</th>
                        <th>Status</th>
                        <th>Zuletzt angemeldet</th>
                        <?php if ($canManageUsers): ?>
                            <th style="text-align: right;">Aktionen</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($users === []): ?>
                        <tr>
                            <td colspan="<?= $canManageUsers ? '8' : '7' ?>" class="text-center text-muted" style="padding: 2rem;">
                                Keine Benutzer gefunden.
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($users as $u): ?>
                        <tr class="<?= !$u->isActive ? 'table-row-muted' : '' ?>">
                            <td class="text-mono">#<?= e($u->id) ?></td>
                            <td>
                                <strong><?= e($u->fullName()) ?></strong>
                                <div class="text-muted">@<?= e($u->username) ?></div>
                            </td>
                            <td>
                                <div><?= e($u->email) ?></div>
                                <small class="text-muted"><?= e($u->department ?? '–') ?></small>
                            </td>
                            <td>
                                <span class="badge <?= $u->role === \App\Enums\UserRole::REVISOR ? 'badge-revisor' : 'badge-permission' ?>">
                                    <?= e($u->roleName) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($u->isManagedExternally()): ?>
                                    <span class="badge" style="background: #e0e7ff; color: #3730a3;">LDAP</span>
                                <?php else: ?>
                                    <span class="badge" style="background: #f1f5f9; color: #475569;">Lokal</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!$u->isActive): ?>
                                    <span class="badge badge-danger">Deaktiviert</span>
                                    <?php if ($u->deactivatedAt): ?>
                                        <div class="text-muted" style="font-size: 0.72rem; margin-top: 2px;">
                                            <?= e(\App\Core\View::formatLocal($u->deactivatedAt, 'd.m.Y')) ?>
                                        </div>
                                    <?php endif; ?>
                                <?php elseif ($u->failedLoginAttempts > 0): ?>
                                    <span class="badge badge-warning">Aktiv (<?= e($u->failedLoginAttempts) ?> Fehlversuche)</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php endif; ?>
                                <?php if ($u->totpEnabled): ?>
                                    <div style="margin-top: 2px;">
                                        <span class="badge" style="background: #ecfdf5; color: #047857; font-size: 0.72rem;" title="TOTP Multi-Faktor-Authentifizierung aktiv">MFA aktiv</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono">
                                <?= $u->lastLoginAt !== null
                                    ? e(\App\Core\View::formatLocal($u->lastLoginAt, 'd.m.Y H:i'))
                                    : '<span class="text-muted">Nie</span>' ?>
                            </td>
                            <?php if ($canManageUsers): ?>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a href="/admin/users/<?= e($u->id) ?>/edit" class="btn btn-sm btn-outline">
                                        <?= svg_icon('edit') ?> Bearbeiten
                                    </a>
                                    <?php if ($u->isActive && !$u->isManagedExternally()): ?>
                                        <form method="post" action="/admin/users/<?= e($u->id) ?>/send-password-reset" style="display: inline-block;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" title="Kennwortreset per Mail anstoßen" data-confirm="Möchten Sie wirklich eine Kennwort-Reset-E-Mail an <?= e(addslashes($u->email)) ?> senden?" data-confirm-title="Kennwortreset anfordern" data-confirm-type="primary" data-confirm-btn="E-Mail senden">
                                                <?= svg_icon('key') ?> Reset-Mail
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($u->totpEnabled && \App\Core\Session::hasPermission('auth_security.manage')): ?>
                                        <form method="post" action="/admin/users/<?= e($u->id) ?>/reset-mfa" style="display: inline-block;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline text-warning" title="MFA zurücksetzen" data-confirm="Möchten Sie die Zwei-Faktor-Authentifizierung für <?= e(addslashes($u->username)) ?> wirklich zurücksetzen?" data-confirm-title="MFA zurücksetzen" data-confirm-type="warning" data-confirm-btn="MFA zurücksetzen">
                                                <?= svg_icon('shield') ?> MFA-Reset
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($u->isActive): ?>
                                        <button type="button" class="btn btn-sm btn-outline text-danger" onclick="openDeactivateModal(<?= e($u->id) ?>, '<?= e(addslashes($u->fullName())) ?>')">
                                            <?= svg_icon('ban') ?> Deaktivieren
                                        </button>
                                    <?php else: ?>
                                        <form method="post" action="/admin/users/<?= e($u->id) ?>/toggle-active" style="display: inline-block;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="deactivate" value="0">
                                            <button type="submit" class="btn btn-sm btn-outline" style="color: var(--success);" data-confirm="Benutzerkonto wirklich reaktivieren?" data-confirm-title="Benutzerkonto reaktivieren" data-confirm-type="primary" data-confirm-btn="Reaktivieren">
                                                <?= svg_icon('check') ?> Reaktivieren
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($canManageUsers): ?>
    <section class="card">
        <div class="card-header">
            <h2>Neuen Benutzer anlegen</h2>
        </div>

        <form method="post" action="/admin/users" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="username">Benutzername *</label>
                <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" placeholder="z.B. max.mustermann">
            </div>

            <div class="form-group">
                <label for="email">E-Mail-Adresse *</label>
                <input type="email" id="email" name="email" class="form-control" required placeholder="max.mustermann@firma.de">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="first_name">Vorname *</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="last_name">Nachname *</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required>
                </div>
            </div>

            <div class="form-group">
                <label for="role_id">Rolle *</label>
                <select id="role_id" name="role_id" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= e($r->id) ?>">
                            <?= e($r->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="department">Abteilung / Kostenstelle</label>
                <input type="text" id="department" name="department" class="form-control" placeholder="z.B. IT Service Desk">
            </div>

            <div class="form-group">
                <label for="phone">Telefon</label>
                <input type="text" id="phone" name="phone" class="form-control" placeholder="Optional">
            </div>

            <div class="form-group">
                <label for="password">Passwort (mind. 8 Zeichen) *</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Benutzer anlegen</button>
        </form>
    </section>
    <?php endif; ?>
</div>

<!-- Deaktivierungs-Dialog (Modal) -->
<dialog id="deactivateDialog" class="card" style="max-width: 500px; padding: 1.5rem; border: 1px solid var(--border-color); border-radius: var(--radius); box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
    <form method="post" id="deactivateForm" action="" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <input type="hidden" name="deactivate" value="1">

        <div class="card-header" style="margin-bottom: 0.5rem; padding-bottom: 0.5rem;">
            <h2 class="text-danger">Benutzerkonto deaktivieren</h2>
            <p class="text-muted" id="deactivateUserName"></p>
        </div>

        <p style="font-size: 0.9rem;">
            Der Benutzer kann sich nach der Deaktivierung nicht mehr anmelden.
        </p>

        <div class="form-group" style="background: var(--bg-body); padding: 0.85rem; border-radius: var(--radius); border: 1px solid var(--border-color);">
            <label for="reassign_tickets_to" style="font-weight: 600;">Offene Tickets übertragen:</label>
            <select id="reassign_tickets_to" name="reassign_tickets_to" class="form-control" data-searchable="true" style="margin-top: 0.35rem;">
                <option value="">– Zuweisung aufheben –</option>
                <?php foreach ($assignableStaff as $staff): ?>
                    <option value="<?= e($staff->id) ?>">
                        <?= e($staff->fullName()) ?> (<?= e($staff->roleName) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 0.5rem;">
            <button type="button" class="btn btn-outline" onclick="closeDeactivateModal()">Abbrechen</button>
            <button type="submit" class="btn btn-danger">Konto deaktivieren</button>
        </div>
    </form>
</dialog>

<script>
function openDeactivateModal(userId, userName) {
    const dialog = document.getElementById('deactivateDialog');
    const form = document.getElementById('deactivateForm');
    const nameEl = document.getElementById('deactivateUserName');

    form.action = '/admin/users/' + encodeURIComponent(userId) + '/toggle-active';
    nameEl.textContent = 'Möchten Sie das Konto von "' + userName + '" wirklich deaktivieren?';

    if (typeof dialog.showModal === 'function') {
        dialog.showModal();
    } else {
        dialog.setAttribute('open', '');
    }
}

function closeDeactivateModal() {
    const dialog = document.getElementById('deactivateDialog');
    if (typeof dialog.close === 'function') {
        dialog.close();
    } else {
        dialog.removeAttribute('open');
    }
}
</script>
