<?php
/**
 * @var \App\Models\User $user
 */
?>
<div class="card mb-lg">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>Mein Profil</h2>
            <p class="text-muted"><span class="text-mono">@<?= e($user->username) ?></span> (ID #<?= e($user->id) ?>)</p>
        </div>
        <div class="badge-list">
            <?php if ($user->isManagedExternally()): ?>
                <span class="badge" style="background: #e0e7ff; color: #3730a3;" title="Über zentralen Verzeichnisdienst verwaltet">LDAP / AD</span>
            <?php else: ?>
                <span class="badge" style="background: #f1f5f9; color: #475569;">Lokales Konto</span>
            <?php endif; ?>

            <span class="badge badge-permission"><?= e($user->roleName) ?></span>

            <?php if ($user->mustChangePassword): ?>
                <span class="badge badge-danger">Kennwortänderung erforderlich</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Benutzerinformationen</legend>

            <div class="grid-two-col">
                <div class="form-group">
                    <label>Vollständiger Name</label>
                    <input type="text" class="form-control" value="<?= e($user->fullName()) ?>" disabled>
                </div>
                <div class="form-group">
                    <label>E-Mail-Adresse</label>
                    <input type="email" class="form-control" value="<?= e($user->email) ?>" disabled>
                </div>
            </div>

            <div class="grid-two-col" style="margin-top: 0.75rem;">
                <div class="form-group">
                    <label>Abteilung / Kostenstelle</label>
                    <input type="text" class="form-control" value="<?= e($user->department ?? '–') ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Telefon</label>
                    <input type="text" class="form-control" value="<?= e($user->phone ?? '–') ?>" disabled>
                </div>
            </div>

            <div class="grid-two-col" style="margin-top: 0.75rem;">
                <div class="form-group">
                    <label>Rolle</label>
                    <input type="text" class="form-control" value="<?= e($user->roleName) ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Konto erstellt am</label>
                    <input type="text" class="form-control" value="<?= e(\App\Core\View::formatLocal($user->createdAt)) ?>" disabled>
                </div>
            </div>
            <p class="text-muted" style="font-size: 0.8rem; margin-top: 0.75rem; margin-bottom: 0;">
                Stammdaten können von Ihrem Systemadministrator unter <em>Administration &rarr; Benutzer</em> angepasst werden.
            </p>
        </fieldset>

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Zwei-Faktor-Authentifizierung (MFA / TOTP)</legend>

            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">
                        <strong>Status:</strong>
                        <?php if ($user->totpEnabled): ?>
                            <span class="badge badge-success" style="background: #10b981; color: #ffffff;">Aktiviert</span>
                        <?php else: ?>
                            <span class="badge" style="background: #f1f5f9; color: #64748b;">Deaktiviert</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted" style="font-size: 0.85rem; margin: 0;">
                        <?= $user->totpEnabled ? 'Ihr Benutzerkonto ist durch zeitbasierte Einmalkennwörter (RFC 6238) geschützt.' : 'Aktivieren Sie TOTP-Einmalkennwörter für erhöhte Kontosicherheit.' ?>
                    </p>
                </div>
                <div>
                    <a href="/profile/mfa" class="btn btn-secondary">
                        <?= svg_icon('shield') ?> <?= $user->totpEnabled ? 'MFA & Notfall-Codes verwalten' : 'MFA jetzt einrichten' ?>
                    </a>
                </div>
            </div>
        </fieldset>

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">E-Mail-Benachrichtigungen</legend>

            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">
                        <strong>Steuerung:</strong>
                        <span class="badge" style="background: #e0e7ff; color: #3730a3;">Modular nach Modul &amp; Event</span>
                    </div>
                    <p class="text-muted" style="font-size: 0.85rem; margin: 0;">
                        Passen Sie Ihre Benachrichtigungen an (z. B. nur Notfälle, Zuweisungen an mich oder vollständiger Feed) oder schalten Sie Routine-Mails stumm.
                    </p>
                </div>
                <div>
                    <a href="/profile/notifications" class="btn btn-secondary">
                        <?= svg_icon('bell') ?> Benachrichtigungen anpassen
                    </a>
                </div>
            </div>
        </fieldset>

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Genehmigungs-Stellvertretung (Deputies)</legend>

            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
                <div>
                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">
                        <strong>Vertretung:</strong>
                        <span class="badge" style="background: #e0e7ff; color: #3730a3;">Revisionssicher &amp; Audit-protokolliert</span>
                    </div>
                    <p class="text-muted" style="font-size: 0.85rem; margin: 0;">
                        Hinterlegen Sie Kollegen als Stellvertreter für Urlaubs- oder Abwesenheitszeiten, um Genehmigungen und Freigaben unterbrechungsfrei entscheiden zu lassen.
                    </p>
                </div>
                <div>
                    <a href="/profile/deputies" class="btn btn-secondary">
                        <?= svg_icon('shield') ?> Stellvertreter verwalten
                    </a>
                </div>
            </div>
        </fieldset>

        <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem;">
            <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">Kennwort ändern</legend>

            <?php if ($user->isManagedExternally()): ?>
                <div class="alert alert-info" style="margin-bottom: 0;">
                    <?= svg_icon('lock') ?>
                    <span>Dieses Benutzerkonto wird über einen externen Verzeichnisdienst (LDAP / Active Directory) authentifiziert. Bitte ändern Sie Ihr Kennwort über Ihre zentrale IT-Infrastruktur.</span>
                </div>
            <?php else: ?>
                <?php if ($user->mustChangePassword): ?>
                    <div class="alert alert-warning" style="margin-bottom: 1rem;">
                        <strong>Sicherheitshinweis:</strong> Für Ihr Konto wurde eine Kennwortänderung angefordert. Bitte vergeben Sie ein neues, sicheres Kennwort.
                    </div>
                <?php endif; ?>

                <form method="post" action="/profile/password" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="current_password">Aktuelles Kennwort *</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password" placeholder="Ihr bisheriges Kennwort">
                    </div>

                    <div class="grid-two-col" style="margin-bottom: 1rem;">
                        <div class="form-group">
                            <label for="new_password">Neues Kennwort *</label>
                            <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password" placeholder="Mindestens 8 Zeichen">
                        </div>
                        <div class="form-group">
                            <label for="new_password_confirmation">Neues Kennwort wiederholen *</label>
                            <input type="password" id="new_password_confirmation" name="new_password_confirmation" class="form-control" required minlength="8" autocomplete="new-password" placeholder="Kennwort wiederholen">
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end;">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> Kennwort aktualisieren
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </fieldset>
    </div>
</div>
