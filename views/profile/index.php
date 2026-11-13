<?php
/**
 * @var \App\Models\User $user
 */
$rawTheme = (string) ($_COOKIE['serviceanker_theme'] ?? 'system');
$currentTheme = in_array($rawTheme, ['system', 'light', 'dark'], true) ? $rawTheme : 'system';
$themeLabels = [
    'system' => 'Systemstandard (Automatisch)',
    'light'  => 'Heller Modus',
    'dark'   => 'Dunkler Modus',
];
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Mein Profil</h2>
            <p class="text-muted mb-0"><span class="text-mono">@<?= e($user->username) ?></span> (ID #<?= e($user->id) ?>)</p>
        </div>
        <div class="badge-list">
            <?php if ($user->isManagedExternally()): ?>
                <span class="badge badge-primary" title="Über zentralen Verzeichnisdienst verwaltet">LDAP / AD</span>
            <?php else: ?>
                <span class="badge badge-neutral">Lokales Konto</span>
            <?php endif; ?>

            <span class="badge badge-permission"><?= e($user->roleName) ?></span>

            <?php if ($user->mustChangePassword): ?>
                <span class="badge badge-danger">Kennwortänderung erforderlich</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Benutzerinformationen</legend>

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

            <div class="grid-two-col mt-md">
                <div class="form-group">
                    <label>Abteilung / Kostenstelle</label>
                    <input type="text" class="form-control" value="<?= e($user->department ?? '–') ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Telefon</label>
                    <input type="text" class="form-control" value="<?= e($user->phone ?? '–') ?>" disabled>
                </div>
            </div>

            <div class="grid-two-col mt-md">
                <div class="form-group">
                    <label>Rolle</label>
                    <input type="text" class="form-control" value="<?= e($user->roleName) ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Konto erstellt am</label>
                    <input type="text" class="form-control" value="<?= e(\App\Core\View::formatLocal($user->createdAt)) ?>" disabled>
                </div>
            </div>
            <p class="text-muted text-xs mt-md mb-0">
                Stammdaten können von deinem Systemadministrator unter <em>Administration &rarr; Benutzer</em> angepasst werden.
            </p>
        </fieldset>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Erscheinungsbild &amp; Darstellung (Design-Modus)</legend>

            <div class="profile-section-row">
                <div>
                    <div class="profile-status-line mb-xs">
                        <strong>Aktiver Modus:</strong>
                        <span class="badge badge-primary" id="profile-theme-active-badge"><?= e($themeLabels[$currentTheme] ?? $themeLabels['system']) ?></span>
                    </div>
                    <p class="text-muted text-sm mb-0">
                        Wähle zwischen dem automatischen Systemstandard deines Betriebssystems, dem hellen oder dem abgedunkelten Slate-Dark-Modus. Die Einstellung wird sofort ohne Neuladen übernommen.
                    </p>
                </div>
                <div>
                    <div class="theme-segmented-control theme-segmented-control-lg" role="group" aria-label="Darstellungsmodus wählen">
                        <button type="button" class="theme-segment-btn<?= $currentTheme === 'system' ? ' is-active' : '' ?>" data-theme-set="system" aria-pressed="<?= $currentTheme === 'system' ? 'true' : 'false' ?>">
                            <?= svg_icon('workstation') ?>
                            <span>System</span>
                        </button>
                        <button type="button" class="theme-segment-btn<?= $currentTheme === 'light' ? ' is-active' : '' ?>" data-theme-set="light" aria-pressed="<?= $currentTheme === 'light' ? 'true' : 'false' ?>">
                            <?= svg_icon('sun') ?>
                            <span>Hell</span>
                        </button>
                        <button type="button" class="theme-segment-btn<?= $currentTheme === 'dark' ? ' is-active' : '' ?>" data-theme-set="dark" aria-pressed="<?= $currentTheme === 'dark' ? 'true' : 'false' ?>">
                            <?= svg_icon('moon') ?>
                            <span>Dunkel</span>
                        </button>
                    </div>
                </div>
            </div>
        </fieldset>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Zwei-Faktor-Authentifizierung (MFA / TOTP)</legend>

            <div class="profile-section-row">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-xs">
                        <strong>Status:</strong>
                        <?php if ($user->totpEnabled): ?>
                            <span class="badge badge-success">Aktiviert</span>
                        <?php else: ?>
                            <span class="badge badge-neutral">Deaktiviert</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted text-sm mb-0">
                        <?= $user->totpEnabled ? 'Dein Benutzerkonto ist durch zeitbasierte Einmalkennwörter (RFC 6238) geschützt.' : 'Aktiviere TOTP-Einmalkennwörter für erhöhte Kontosicherheit.' ?>
                    </p>
                </div>
                <div>
                    <a href="/profile/mfa" class="btn btn-secondary">
                        <?= svg_icon('shield') ?> <?= $user->totpEnabled ? 'MFA & Notfall-Codes verwalten' : 'MFA jetzt einrichten' ?>
                    </a>
                </div>
            </div>
        </fieldset>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend">E-Mail-Benachrichtigungen</legend>

            <div class="profile-section-row">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-xs">
                        <strong>Steuerung:</strong>
                        <span class="badge badge-primary">Modular nach Modul &amp; Ereignis</span>
                    </div>
                    <p class="text-muted text-sm mb-0">
                        Passe deine Benachrichtigungen an (z. B. nur Notfälle, Zuweisungen an mich oder vollständiger Feed) oder schalte Routine-Mails stumm.
                    </p>
                </div>
                <div>
                    <a href="/profile/notifications" class="btn btn-secondary">
                        <?= svg_icon('bell') ?> Benachrichtigungen anpassen
                    </a>
                </div>
            </div>
        </fieldset>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Genehmigungs-Stellvertretung</legend>

            <div class="profile-section-row">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-xs">
                        <strong>Vertretung:</strong>
                        <span class="badge badge-primary">Revisionssicher protokolliert</span>
                    </div>
                    <p class="text-muted text-sm mb-0">
                        Hinterlege Kollegen als Stellvertreter für Urlaubs- oder Abwesenheitszeiten, um Genehmigungen und Freigaben unterbrechungsfrei entscheiden zu lassen.
                    </p>
                </div>
                <div>
                    <a href="/profile/deputies" class="btn btn-secondary">
                        <?= svg_icon('shield') ?> Stellvertreter verwalten
                    </a>
                </div>
            </div>
        </fieldset>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Kennwort ändern</legend>

            <?php if ($user->isManagedExternally()): ?>
                <div class="alert alert-info mb-0">
                    <?= svg_icon('lock') ?>
                    <span>Dieses Benutzerkonto wird über einen externen Verzeichnisdienst (LDAP / Active Directory) authentifiziert. Bitte ändere dein Kennwort über deine zentrale IT-Infrastruktur.</span>
                </div>
            <?php else: ?>
                <?php if ($user->mustChangePassword): ?>
                    <div class="alert alert-warning mb-md">
                        <strong>Sicherheitshinweis:</strong> Für dein Konto wurde eine Kennwortänderung angefordert. Bitte vergib ein neues, sicheres Kennwort.
                    </div>
                <?php endif; ?>

                <form method="post" action="/profile/password" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group mb-md">
                        <label for="current_password">Aktuelles Kennwort *</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password" placeholder="Dein bisheriges Kennwort">
                    </div>

                    <div class="grid-two-col mb-md">
                        <div class="form-group">
                            <label for="new_password">Neues Kennwort *</label>
                            <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password" placeholder="Mindestens 8 Zeichen">
                        </div>
                        <div class="form-group">
                            <label for="new_password_confirmation">Neues Kennwort wiederholen *</label>
                            <input type="password" id="new_password_confirmation" name="new_password_confirmation" class="form-control" required minlength="8" autocomplete="new-password" placeholder="Kennwort wiederholen">
                        </div>
                    </div>

                    <div class="flex-end">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> Kennwort aktualisieren
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </fieldset>
    </div>
</div>
