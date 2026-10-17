<?php
/**
 * @var list<\App\Models\User> $users
 * @var list<\App\Enums\UserRole> $roles
 */
$canManageUsers = \App\Core\Session::hasPermission('user.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="grid-admin-users">
    <section class="card">
        <div class="card-header">
            <h2>Benutzerverzeichnis &amp; ITIL-Rollenzuweisung</h2>
            <p class="text-muted">Übersicht aller registrierten Konten, Sicherheitsstatus und letzten Anmeldungen.</p>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Benutzer</th>
                        <th>E-Mail &amp; Abteilung</th>
                        <th>ITIL-Rolle</th>
                        <th>Status</th>
                        <th>Letzter Login</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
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
                                    <?= e($u->role->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!$u->isActive): ?>
                                    <span class="badge badge-danger">Deaktiviert</span>
                                <?php elseif ($u->failedLoginAttempts > 0): ?>
                                    <span class="badge badge-warning">Aktiv (<?= e($u->failedLoginAttempts) ?> Fehlversuche)</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono">
                                <?= $u->lastLoginAt !== null
                                    ? e(\App\Core\View::formatLocal($u->lastLoginAt, 'd.m.Y H:i'))
                                    : '<span class="text-muted">Noch nie</span>' ?>
                            </td>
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
            <p class="text-muted">Wird atomar inkl. Audit-Log-Eintrag gespeichert.</p>
        </div>

        <form method="post" action="/admin/users" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="username">Benutzername *</label>
                <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50">
            </div>

            <div class="form-group">
                <label for="email">E-Mail-Adresse *</label>
                <input type="email" id="email" name="email" class="form-control" required>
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
                <label for="role">ITIL-Rolle (RBAC) *</label>
                <select id="role" name="role" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= e($r->value) ?>"><?= e($r->label()) ?></option>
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
                <label for="password">Initiales Passwort (mind. 8 Zeichen) *</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8">
            </div>

            <button type="submit" class="btn btn-primary btn-block">Benutzer revisionssicher anlegen</button>
        </form>
    </section>
    <?php endif; ?>
</div>
