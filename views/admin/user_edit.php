<?php
declare(strict_types=1);

/**
 * @var \App\Models\User $user
 * @var list<\App\Models\Role> $roles
 * @var list<string>|null $dualControlSlugs
 */
?>
<div class="adm-usr-toolbar">
    <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('arrow-left') ?> Zurück</a>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h2>Benutzer bearbeiten: <?= e((string) $user->fullName()) ?></h2>
        <div class="badge-list">
            <span class="badge badge-neutral text-mono">@<?= e((string) $user->username) ?> (#<?= (int) $user->id ?>)</span>

            <?php if ($user->isManagedExternally()): ?>
                <span class="badge badge-info" title="Über LDAP verwaltet">LDAP-Konto</span>
            <?php else: ?>
                <span class="badge badge-neutral">Lokales Konto</span>
            <?php endif; ?>

            <span class="badge badge-primary"><?= e((string) $user->roleName) ?></span>

            <?php if (!$user->isActive): ?>
                <span class="badge badge-danger">Deaktiviert</span>
            <?php else: ?>
                <span class="badge badge-success">Aktiv</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($user->isManagedExternally()): ?>
        <div class="alert alert-warning mb-lg">
            Dieses Konto wird extern über LDAP verwaltet. Kennwörter können hier nicht geändert werden.
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/users/<?= (int) $user->id ?>/edit" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <fieldset class="adm-usr-fieldset">
            <legend class="adm-usr-legend">Stammdaten</legend>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="first_name">Vorname *</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required value="<?= e((string) $user->firstName) ?>">
                </div>
                <div class="form-group">
                    <label for="last_name">Nachname *</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required value="<?= e((string) $user->lastName) ?>">
                </div>
            </div>

            <div class="grid-two-col adm-usr-grid-spaced">
                <div class="form-group">
                    <label for="username">Benutzername *</label>
                    <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" value="<?= e((string) $user->username) ?>">
                </div>
                <div class="form-group">
                    <label for="email">E-Mail-Adresse *</label>
                    <input type="email" id="email" name="email" class="form-control" required value="<?= e((string) $user->email) ?>">
                </div>
            </div>

            <div class="grid-two-col adm-usr-grid-spaced">
                <div class="form-group">
                    <label for="department">Abteilung / Kostenstelle</label>
                    <input type="text" id="department" name="department" class="form-control" value="<?= e((string) ($user->department ?? '')) ?>" placeholder="z. B. IT Service Desk">
                </div>
                <div class="form-group">
                    <label for="phone">Telefon</label>
                    <input type="text" id="phone" name="phone" class="form-control" value="<?= e((string) ($user->phone ?? '')) ?>" placeholder="+49 ...">
                </div>
            </div>
        </fieldset>

        <fieldset class="adm-usr-fieldset">
            <legend class="adm-usr-legend">Rolle</legend>

            <div class="form-group">
                <label for="role_id">Zugewiesene Rolle *</label>
                <select id="role_id" name="role_id" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <?php $isPriv = $r->isPrivileged($dualControlSlugs ?? []); ?>
                        <option value="<?= (int) $r->id ?>" <?= $user->roleId === $r->id ? 'selected' : '' ?>>
                            <?= e((string) $r->name) ?><?= $isPriv ? ' (4-Augen-Freigabe erforderlich)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="adm-usr-role-hint">
                    <?= svg_icon('shield') ?>
                    <span>Gekennzeichnete Rollen enthalten geschützte Berechtigungen und werden erst nach Zweitprüfung im 4-Augen-Prinzip aktiv.</span>
                </div>
            </div>
        </fieldset>

        <fieldset class="adm-usr-fieldset">
            <legend class="adm-usr-legend">Kennwort</legend>

            <?php if ($user->isManagedExternally()): ?>
                <div class="form-group">
                    <label for="password_ldap">Neues Passwort</label>
                    <input type="text" id="password_ldap" class="form-control" disabled value="Wird über LDAP verwaltet">
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label for="password">Neues Kennwort vergeben</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="8" placeholder="Leer lassen für keine Änderung">
                </div>

                <div class="form-group adm-usr-grid-spaced">
                    <label class="adm-usr-check-label">
                        <input type="checkbox" name="must_change_password" value="1" <?= $user->mustChangePassword ? 'checked' : '' ?>>
                        <span>Passwortänderung beim nächsten Anmelden erzwingen</span>
                    </label>
                </div>

                <?php if ($user->isActive): ?>
                    <div class="adm-usr-reset-panel">
                        <div>
                            <strong class="adm-usr-reset-title">Kennwortreset per E-Mail</strong>
                            <span class="adm-usr-reset-desc">Sendet einen sicheren Einmal-Link an <strong><?= e((string) $user->email) ?></strong> zur Kennwortvergabe (Gültigkeit: 24 Std.).</span>
                        </div>
                        <button type="submit" form="form-reset-password-mail" class="btn btn-outline btn-sm" data-confirm="Möchtest du wirklich eine Kennwort-Reset-E-Mail an <?= e((string) $user->email) ?> senden?" data-confirm-title="Kennwortreset anfordern" data-confirm-type="primary" data-confirm-btn="E-Mail senden">
                            <?= svg_icon('key') ?> Kennwortreset per Mail anstoßen
                        </button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </fieldset>

        <div class="form-actions-end">
            <a href="/admin/users" class="btn btn-secondary">Abbrechen</a>
            <button type="submit" class="btn btn-primary">Änderungen speichern</button>
        </div>
    </form>

    <?php if (!$user->isManagedExternally() && $user->isActive): ?>
        <form id="form-reset-password-mail" method="post" action="/admin/users/<?= (int) $user->id ?>/send-password-reset" class="d-none">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        </form>
    <?php endif; ?>
</div>
