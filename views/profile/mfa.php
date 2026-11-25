<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Multi-Faktor-Authentifizierung (MFA / TOTP)</h2>
        <a href="/profile" class="btn btn-secondary">
            &larr; Zurück zum Profil
        </a>
    </div>

    <div class="card-body">
        <?php if (!empty($newRecoveryCodes)): ?>
            <div class="alert alert-warning mfa-recovery-alert">
                <h3 class="text-base mfa-recovery-title">
                    <?= svg_icon('shield') ?> Notfall-Wiederherstellungscodes sichern!
                </h3>
                <p class="text-sm mb-md">
                    Diese Notfall-Codes werden <strong>nur dieses eine Mal angezeigt</strong>. Wenn du dein Smartphone verlierst oder keinen Zugriff mehr auf deine Authenticator-App hast, kannst du dich nur mit diesen Codes anmelden. Jeder Code kann genau einmal verwendet werden.
                </p>

                <div class="mfa-recovery-grid">
                    <?php foreach ($newRecoveryCodes as $rCode): ?>
                        <div class="mfa-recovery-code">
                            <?= e($rCode) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isTotpEnabled): ?>
            <div class="mfa-active-banner">
                <div class="d-flex align-items-center gap-3">
                    <div class="mfa-active-icon">
                        <?= svg_icon('check') ?>
                    </div>
                    <div>
                        <h3 class="text-base mt-0 mb-xs text-success">Zwei-Faktor-Authentifizierung ist aktiv</h3>
                        <p class="text-sm mb-0">
                            Dein Konto ist mit einer TOTP-Authenticator-App geschützt.
                            <?php if ($remainingCodesCount > 0): ?>
                                &bull; <strong><?= e($remainingCodesCount) ?></strong> Notfall-Codes verfügbar.
                            <?php else: ?>
                                &bull; <strong class="text-danger">Keine Notfall-Codes mehr vorhanden!</strong>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div>
                    <form method="post" action="/profile/mfa/recovery-codes" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <div class="form-group">
                            <label for="regen_code">Aktueller 6-stelliger Authenticator-Code *</label>
                            <input type="text" id="regen_code" name="code" class="form-control mfa-totp-input" placeholder="123456" maxlength="10" required autocomplete="one-time-code">
                        </div>
                        <?php if ($user->authSource === 'local'): ?>
                            <div class="form-group">
                                <label for="regen_password">Aktuelles Kennwort bestätigen *</label>
                                <input type="password" id="regen_password" name="password" class="form-control" placeholder="Dein Kennwort" required autocomplete="current-password">
                            </div>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-secondary" data-confirm="Möchtest du wirklich neue Notfall-Codes generieren? Alte Codes werden dadurch ungültig." data-confirm-title="Notfall-Codes erzeugen" data-confirm-type="warning" data-confirm-btn="Neue Codes erzeugen">
                            <?= svg_icon('refresh') ?> Neue Notfall-Codes erzeugen
                        </button>
                    </form>
                </div>
            </div>

            <fieldset class="profile-fieldset">
                <legend class="profile-legend profile-legend-danger">MFA deaktivieren</legend>
                <p class="text-muted text-sm mt-0">
                    Wenn du die Zwei-Faktor-Authentifizierung deaktivierst, ist dein Konto nur noch durch dein reguläres Kennwort geschützt.
                </p>

                <form method="post" action="/profile/mfa/disable" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="disable_code">Aktueller 6-stelliger Authenticator- oder Notfall-Code *</label>
                        <input type="text" id="disable_code" name="code" class="form-control mfa-totp-input" placeholder="123456" maxlength="16" required autocomplete="one-time-code">
                    </div>

                    <?php if ($user->authSource === 'local'): ?>
                        <div class="form-group">
                            <label for="password">Aktuelles Kennwort bestätigen *</label>
                            <input type="password" id="password" name="password" class="form-control" placeholder="Dein Kennwort" required autocomplete="current-password">
                        </div>
                    <?php endif; ?>

                    <div>
                        <button type="submit" class="btn btn-danger" data-confirm="Möchtest du MFA wirklich deaktivieren?" data-confirm-title="MFA deaktivieren" data-confirm-btn="MFA deaktivieren">
                            <?= svg_icon('trash') ?> Zwei-Faktor-Authentifizierung deaktivieren
                        </button>
                    </div>
                </form>
            </fieldset>

        <?php else: ?>
            <div class="alert alert-info mb-lg">
                <?= svg_icon('shield') ?>
                <span>Scanne den unten stehenden QR-Code mit deiner Authenticator-App (z.&nbsp;B. Microsoft Authenticator, Google Authenticator, 1Password, Bitwarden oder FreeOTP) und bestätige die Einrichtung mit dem angezeigten 6-stelligen Code.</span>
            </div>

            <div class="mfa-setup-grid">
                <div class="mfa-qr-card">
                    <div>
                        <?= $qrSvg ?>
                    </div>
                    <div class="mt-md">
                        <span class="text-muted text-xs fw-bold">Geheimschlüssel:</span>
                        <div class="mfa-secret-code">
                            <?= chunk_split(e($secret ?? ''), 4, ' ') ?>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 class="mt-0">Einrichtung abschließen</h3>
                    <p class="text-muted text-sm">
                        Gib nach dem Scannen den aktuellen 6-stelligen Code aus deiner App ein, um die Aktivierung zu bestätigen:
                    </p>

                    <form method="post" action="/profile/mfa/enable" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group">
                            <label for="code">6-stelliger Bestätigungscode *</label>
                            <input
                                type="text"
                                id="code"
                                name="code"
                                class="form-control mfa-totp-input"
                                placeholder="123456"
                                maxlength="8"
                                required
                                autofocus
                                autocomplete="one-time-code"
                            >
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> TOTP aktivieren &amp; Notfall-Codes erstellen
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
