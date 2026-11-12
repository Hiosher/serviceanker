<?php
/**
 * @var \App\Models\User $user
 * @var list<\App\Models\Role> $roles
 */
?>
<div style="margin-bottom: 1rem;">
    <a href="/admin/users" class="btn btn-sm btn-outline">&larr; Zurück</a>
</div>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>Benutzer bearbeiten: <?= e($user->fullName()) ?></h2>
            <p class="text-muted"><span class="text-mono">@<?= e($user->username) ?></span> (ID #<?= e($user->id) ?>)</p>
        </div>
        <div class="badge-list">
            <?php if ($user->isManagedExternally()): ?>
                <span class="badge" style="background: #e0e7ff; color: #3730a3;" title="Über LDAP verwaltet">LDAP-Konto</span>
            <?php else: ?>
                <span class="badge" style="background: #f1f5f9; color: #475569;">Lokales Konto</span>
            <?php endif; ?>

            <span class="badge badge-permission"><?= e($user->roleName) ?></span>

            <?php if (!$user->isActive): ?>
                <span class="badge badge-danger">Deaktiviert</span>
            <?php else: ?>
                <span class="badge badge-success">Aktiv</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($user->isManagedExternally()): ?>
        <div class="alert alert-info" style="margin-bottom: 1.25rem;">
            Dieses Konto wird extern über LDAP verwaltet. Kennwörter können hier nicht geändert werden.
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/users/<?= e($user->id) ?>/edit" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Stammdaten</legend>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="first_name">Vorname *</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required value="<?= e($user->firstName) ?>">
                </div>
                <div class="form-group">
                    <label for="last_name">Nachname *</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required value="<?= e($user->lastName) ?>">
                </div>
            </div>

            <div class="grid-two-col" style="margin-top: 0.75rem;">
                <div class="form-group">
                    <label for="username">Benutzername *</label>
                    <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" value="<?= e($user->username) ?>">
                </div>
                <div class="form-group">
                    <label for="email">E-Mail-Adresse *</label>
                    <input type="email" id="email" name="email" class="form-control" required value="<?= e($user->email) ?>">
                </div>
            </div>

            <div class="grid-two-col" style="margin-top: 0.75rem;">
                <div class="form-group">
                    <label for="department">Abteilung / Kostenstelle</label>
                    <input type="text" id="department" name="department" class="form-control" value="<?= e($user->department ?? '') ?>" placeholder="z.B. IT Service Desk">
                </div>
                <div class="form-group">
                    <label for="phone">Telefon</label>
                    <input type="text" id="phone" name="phone" class="form-control" value="<?= e($user->phone ?? '') ?>" placeholder="+49 ...">
                </div>
            </div>
        </fieldset>

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Rolle</legend>

            <div class="form-group">
                <label for="role_id">Zugewiesene Rolle *</label>
                <select id="role_id" name="role_id" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <?php $isPriv = $r->isPrivileged($dualControlSlugs ?? []); ?>
                        <option value="<?= e($r->id) ?>" <?= $user->roleId === $r->id ? 'selected' : '' ?>>
                            <?= e($r->name) ?><?= $isPriv ? ' (4-Augen-Freigabe erforderlich)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="text-muted small mt-1">
                    <?= svg_icon('shield') ?> Hinweis: Gekennzeichnete Rollen enthalten geschützte Berechtigungen. Ein Rollenwechsel wird erst nach Zweitprüfung im 4-Augen-Cockpit aktiv.
                </div>
            </div>
        </fieldset>

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Kennwort</legend>

            <?php if ($user->isManagedExternally()): ?>
                <div class="form-group">
                    <label for="password_ldap">Neues Passwort</label>
                    <input type="text" id="password_ldap" class="form-control" disabled value="Wird über LDAP verwaltet" style="background: #f1f5f9; cursor: not-allowed;">
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label for="password">Neues Kennwort vergeben</label>
                    <input type="password" id="password" name="password" class="form-control" minlength="8" placeholder="Leer lassen für keine Änderung">
                </div>

                <div class="form-group" style="margin-top: 0.75rem;">
                    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: normal;">
                        <input type="checkbox" name="must_change_password" value="1" <?= $user->mustChangePassword ? 'checked' : '' ?>>
                        <span>Passwortänderung beim nächsten Anmelden erzwingen</span>
                    </label>
                </div>

                <?php if ($user->isActive): ?>
                    <div style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px dashed var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
                        <div>
                            <strong style="display: block; font-size: 0.9rem;">Kennwortreset per E-Mail</strong>
                            <span class="text-muted" style="font-size: 0.82rem;">Sendet dem Benutzer einen sicheren Einmal-Link an <strong><?= e($user->email) ?></strong> zur Kennwortvergabe (Gültigkeit: 24 Std.).</span>
                        </div>
                        <button type="submit" form="form-reset-password-mail" class="btn btn-outline btn-sm" data-confirm="Möchtest du wirklich eine Kennwort-Reset-E-Mail an <?= e(addslashes($user->email)) ?> senden?" data-confirm-title="Kennwortreset anfordern" data-confirm-type="primary" data-confirm-btn="E-Mail senden">
                            <?= svg_icon('key') ?> Kennwortreset per Mail anstoßen
                        </button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </fieldset>

        <div style="display: flex; gap: 1rem; justify-content: flex-end; align-items: center; margin-top: 1rem;">
            <a href="/admin/users" class="btn btn-outline">Abbrechen</a>
            <button type="submit" class="btn btn-primary">Änderungen speichern</button>
        </div>
    </form>

    <?php if (!$user->isManagedExternally() && $user->isActive): ?>
        <form id="form-reset-password-mail" method="post" action="/admin/users/<?= e($user->id) ?>/send-password-reset" style="display: none;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        </form>
    <?php endif; ?>
</div>
