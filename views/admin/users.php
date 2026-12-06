<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\User> $assignableStaff
 * @var \DateTimeImmutable|null $nowUtc
 * @var array{is_active: string, role_id: string, auth_source: string, q: string} $filters
 */
$canManageUsers = \App\Core\Session::hasPermission('user.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
$currentUtc = $nowUtc ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
?>
<?php
$hasActiveFilters = $filters['q'] !== '' || $filters['is_active'] !== '' || $filters['role_id'] !== '' || $filters['auth_source'] !== '';
?>
<div data-admin-users-rbac="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= count($users) ?> Benutzer</span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if (\App\Core\Session::hasPermission('user.view')): ?>
                <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> Rollen &amp; Berechtigungen</a>
            <?php endif; ?>
            <?php if ($canManageUsers): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-user">
                    <?= svg_icon('plus') ?> Neuer Benutzer
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card filter-card mb-lg">
        <form method="get" action="/admin/users" class="filter-bar">
            <div class="form-group filter-field-search">
                <label for="filter-q">Suchbegriff</label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="Name, E-Mail, Abteilung…" value="<?= e((string) $filters['q']) ?>">
            </div>

            <div class="form-group filter-field">
                <label for="filter-status">Status</label>
                <select id="filter-status" name="is_active" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Status</option>
                    <option value="1" <?= $filters['is_active'] === '1' ? 'selected' : '' ?>>Nur Aktive</option>
                    <option value="0" <?= $filters['is_active'] === '0' ? 'selected' : '' ?>>Nur Deaktivierte</option>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="filter-role">Rolle</label>
                <select id="filter-role" name="role_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Rollen</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r->id ?>" <?= $filters['role_id'] === (string) $r->id ? 'selected' : '' ?>>
                            <?= e((string) $r->name) ?> <?= $r->isSystem ? '(System)' : '(Eigene)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="filter-auth">Authentifizierung</label>
                <select id="filter-auth" name="auth_source" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Quellen</option>
                    <option value="local" <?= $filters['auth_source'] === 'local' ? 'selected' : '' ?>>Lokal</option>
                    <option value="ldap" <?= $filters['auth_source'] === 'ldap' ? 'selected' : '' ?>>LDAP</option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
                <?php if ($hasActiveFilters): ?>
                    <a href="/admin/users" class="btn btn-outline btn-sm">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <section class="card">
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
                                <th class="text-right">Aktionen</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($users === []): ?>
                            <tr>
                                <td colspan="<?= $canManageUsers ? '8' : '7' ?>" class="empty-cell">
                                    Keine Benutzer gefunden.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($users as $u): ?>
                            <tr class="<?= !$u->isActive ? 'adm-usr-row-muted' : '' ?>">
                                <td class="text-mono">#<?= (int) $u->id ?></td>
                                <td>
                                    <strong><?= e((string) $u->fullName()) ?></strong>
                                    <div class="text-muted">@<?= e((string) $u->username) ?></div>
                                </td>
                                <td>
                                    <div><?= e((string) $u->email) ?></div>
                                    <div class="adm-usr-subtext"><?= e((string) ($u->department ?? '–')) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $u->role === \App\Enums\UserRole::REVISOR ? 'badge-revisor' : 'badge-primary' ?>">
                                        <?= e((string) $u->roleName) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($u->isManagedExternally()): ?>
                                        <span class="badge badge-info">LDAP</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Lokal</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$u->isActive): ?>
                                        <span class="badge badge-danger">Deaktiviert</span>
                                        <?php if ($u->deactivatedAt): ?>
                                            <div class="adm-usr-subtext">
                                                <?= e(\App\Core\View::formatLocal($u->deactivatedAt, 'd.m.Y')) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php elseif ($u->isLocked($currentUtc)): ?>
                                        <span class="badge badge-danger">Gesperrt (<?= (int) $u->failedLoginAttempts ?> Fehlversuche)</span>
                                        <?php if ($u->lockedUntil !== null): ?>
                                            <div class="adm-usr-subtext">
                                                bis <?= e(\App\Core\View::formatLocal($u->lockedUntil, 'd.m.Y H:i')) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php elseif ($u->failedLoginAttempts > 0): ?>
                                        <span class="badge badge-warning">Aktiv (<?= (int) $u->failedLoginAttempts ?> Fehlversuche)</span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php endif; ?>
                                    <?php if ($u->totpEnabled): ?>
                                        <div class="adm-usr-mfa-wrap">
                                            <span class="badge badge-success" title="TOTP Multi-Faktor-Authentifizierung aktiv">MFA aktiv</span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono">
                                    <?= $u->lastLoginAt !== null
                                        ? e(\App\Core\View::formatLocal($u->lastLoginAt, 'd.m.Y H:i'))
                                        : '<span class="text-muted">Nie</span>' ?>
                                </td>
                                <?php if ($canManageUsers): ?>
                                    <?php $isDemoLockedUser = \App\Core\DemoMode::isEnabled() && \App\Core\DemoMode::isProtectedUsername((string) $u->username); ?>
                                    <td class="adm-usr-actions-cell">
                                        <div class="action-group">
                                            <?php if ($isDemoLockedUser): ?>
                                                <span class="badge badge-neutral" title="Standard-Benutzer sind im öffentlichen Demo-Modus schreibgeschützt">
                                                    <?= svg_icon('lock') ?> Demo-Standardkonto
                                                </span>
                                            <?php else: ?>
                                            <a href="/admin/users/<?= (int) $u->id ?>/edit" class="btn btn-sm btn-outline">
                                                <?= svg_icon('edit') ?> Bearbeiten
                                            </a>
                                            <?php if ($u->isActive && !$u->isManagedExternally()): ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/send-password-reset" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline" title="Kennwortreset per Mail anstoßen" data-confirm="Möchtest du wirklich eine Kennwort-Reset-E-Mail an <?= e((string) $u->email) ?> senden?" data-confirm-title="Kennwortreset anfordern" data-confirm-type="primary" data-confirm-btn="E-Mail senden">
                                                        <?= svg_icon('key') ?> Reset-Mail
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($u->failedLoginAttempts > 0 || $u->lockedUntil !== null): ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/reset-failed-logins" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-warning" title="Fehlbedienungszähler zurücksetzen und Kontosperre aufheben" data-confirm="Möchtest du den Fehlbedienungszähler für <?= e((string) $u->username) ?> wirklich auf 0 zurücksetzen und eine eventuelle Kontosperre aufheben?" data-confirm-title="Fehlversuche zurücksetzen" data-confirm-type="warning" data-confirm-btn="Zurücksetzen">
                                                        <?= svg_icon('unlock') ?> Fehlversuche zurücksetzen
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($u->totpEnabled && \App\Core\Session::hasPermission('auth_security.manage')): ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/reset-mfa" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-warning" title="MFA zurücksetzen" data-confirm="Möchtest du die Zwei-Faktor-Authentifizierung für <?= e((string) $u->username) ?> wirklich zurücksetzen?" data-confirm-title="MFA zurücksetzen" data-confirm-type="warning" data-confirm-btn="MFA zurücksetzen">
                                                        <?= svg_icon('shield') ?> MFA-Reset
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($u->isActive): ?>
                                                <button type="button" class="btn btn-sm btn-outline text-danger" data-deactivate-user-id="<?= (int) $u->id ?>" data-deactivate-user-name="<?= e((string) $u->fullName()) ?>">
                                                    <?= svg_icon('ban') ?> Deaktivieren
                                                </button>
                                            <?php else: ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/toggle-active" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="deactivate" value="0">
                                                    <button type="submit" class="btn btn-sm btn-outline text-success" data-confirm="Möchtest du dieses Benutzerkonto wirklich reaktivieren?" data-confirm-title="Benutzerkonto reaktivieren" data-confirm-type="primary" data-confirm-btn="Reaktivieren">
                                                        <?= svg_icon('check') ?> Reaktivieren
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
        </div>
    </section>
</div>

<?php if ($canManageUsers): ?>
<!-- Neuanlage-Dialog (Modal) -->
<div id="modal-create-user" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createUserModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createUserModalTitle" class="mt-0 mb-0">Neuen Benutzer anlegen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-user" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>

        <form method="post" action="/admin/users" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="username">Benutzername *</label>
                <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" placeholder="z. B. max.mustermann">
            </div>

            <div class="form-group mb-0">
                <label for="email">E-Mail-Adresse *</label>
                <input type="email" id="email" name="email" class="form-control" required placeholder="max.mustermann@firma.de">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="first_name">Vorname *</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required>
                </div>
                <div class="form-group mb-0">
                    <label for="last_name">Nachname *</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="role_id">Rolle *</label>
                <select id="role_id" name="role_id" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r->id ?>">
                            <?= e((string) $r->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="department">Abteilung / Kostenstelle</label>
                    <input type="text" id="department" name="department" class="form-control" placeholder="z. B. IT Service Desk">
                </div>

                <div class="form-group mb-0">
                    <label for="phone">Telefon</label>
                    <input type="text" id="phone" name="phone" class="form-control" placeholder="Optional">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="password">Passwort (mind. 8 Zeichen) *</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8">
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-user">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Benutzer anlegen</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Deaktivierungs-Dialog (Modal) -->
<div id="deactivateDialog" class="adm-usr-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="deactivateModalTitle">
    <div class="adm-usr-modal-card">
        <form method="post" id="deactivateForm" action="" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="deactivate" value="1">

            <div class="card-header">
                <h2 id="deactivateModalTitle" class="text-danger">Benutzerkonto deaktivieren</h2>
            </div>

            <p class="adm-usr-modal-text fw-bold" id="deactivateUserName"></p>
            <p class="adm-usr-modal-text text-muted">
                Der Benutzer kann sich nach der Deaktivierung nicht mehr anmelden.
            </p>

            <div class="form-group adm-usr-modal-box">
                <label for="reassign_tickets_to">Offene Tickets übertragen:</label>
                <select id="reassign_tickets_to" name="reassign_tickets_to" class="form-control" data-searchable="true">
                    <option value="">– Zuweisung aufheben –</option>
                    <?php foreach ($assignableStaff as $staff): ?>
                        <option value="<?= (int) $staff->id ?>">
                            <?= e((string) $staff->fullName()) ?> (<?= e((string) $staff->roleName) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-secondary" data-deactivate-close="true">Abbrechen</button>
                <button type="submit" class="btn btn-danger">Konto deaktivieren</button>
            </div>
        </form>
    </div>
</div>
