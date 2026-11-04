<div class="card mb-lg">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>Multi-Faktor-Authentifizierung (MFA / TOTP)</h2>
            <p class="text-muted">Schützen Sie Ihr Benutzerkonto mit zeitbasierten Einmalkennwörtern (RFC 6238).</p>
        </div>
        <div>
            <a href="/profile" class="btn btn-secondary">
                &larr; Zurück zum Profil
            </a>
        </div>
    </div>

    <div class="card-body">
        <?php if (!empty($newRecoveryCodes)): ?>
            <div class="alert alert-warning" style="margin-bottom: 1.5rem; border-left: 4px solid #f59e0b;">
                <h4 style="margin-top: 0; margin-bottom: 0.5rem; color: #b45309; display: flex; align-items: center; gap: 0.5rem;">
                    <?= svg_icon('shield') ?> Notfall-Wiederherstellungscodes sichern!
                </h4>
                <p style="margin-bottom: 0.75rem; font-size: 0.9rem;">
                    Diese Notfall-Codes werden <strong>nur dieses eine Mal angezeigt</strong>. Wenn Sie Ihr Smartphone verlieren oder keinen Zugriff mehr auf Ihre Authenticator-App haben, können Sie sich nur mit diesen Codes anmelden. Jeder Code kann genau einmal verwendet werden.
                </p>

                <div style="background: #ffffff; padding: 1rem; border-radius: var(--radius); border: 1px solid var(--border-color); display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 0.5rem; font-family: monospace; font-size: 1.05rem; font-weight: 700; color: #1e293b;">
                    <?php foreach ($newRecoveryCodes as $rCode): ?>
                        <div style="background: #f8fafc; padding: 0.4rem 0.6rem; border-radius: 4px; text-align: center; border: 1px dashed #cbd5e1; user-select: all;">
                            <?= e($rCode) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isTotpEnabled): ?>
            <div style="display: flex; align-items: center; justify-content: space-between; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <div style="background: #10b981; color: #ffffff; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                        <?= svg_icon('check') ?>
                    </div>
                    <div>
                        <h4 style="margin: 0; color: #065f46;">Zwei-Faktor-Authentifizierung ist aktiv</h4>
                        <p style="margin: 0.2rem 0 0; color: #047857; font-size: 0.85rem;">
                            Ihr Konto ist mit einer TOTP-Authenticator-App geschützt.
                            <?php if ($remainingCodesCount > 0): ?>
                                &bull; <strong><?= e($remainingCodesCount) ?></strong> Notfall-Codes verfügbar.
                            <?php else: ?>
                                &bull; <span style="color: #dc2626; font-weight: 600;">Keine Notfall-Codes mehr vorhanden!</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div style="display: flex; gap: 0.5rem;">
                    <form method="post" action="/profile/mfa/recovery-codes">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <button type="submit" class="btn btn-secondary" data-confirm="Möchten Sie wirklich neue Notfall-Codes generieren? Alte Codes werden dadurch ungültig." data-confirm-title="Notfall-Codes erzeugen" data-confirm-type="warning" data-confirm-btn="Neue Codes erzeugen">
                            <?= svg_icon('refresh') ?> Neue Notfall-Codes erzeugen
                        </button>
                    </form>
                </div>
            </div>

            <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem;">
                <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem; color: #dc2626;">MFA deaktivieren</legend>
                <p class="text-muted" style="font-size: 0.85rem; margin-top: 0;">
                    Wenn Sie die Zwei-Faktor-Authentifizierung deaktivieren, ist Ihr Konto nur noch durch Ihr reguläres Kennwort geschützt.
                </p>

                <form method="post" action="/profile/mfa/disable" class="form-stack" style="max-width: 400px;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <?php if ($user->authSource === 'local'): ?>
                        <div class="form-group">
                            <label for="password">Aktuelles Kennwort bestätigen *</label>
                            <input type="password" id="password" name="password" class="form-control" placeholder="Ihr Kennwort" required autocomplete="current-password">
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-danger" data-confirm="Möchten Sie MFA wirklich deaktivieren?" data-confirm-title="MFA deaktivieren" data-confirm-btn="MFA deaktivieren">
                        <?= svg_icon('trash') ?> Zwei-Faktor-Authentifizierung deaktivieren
                    </button>
                </form>
            </fieldset>

        <?php else: ?>
            <div class="alert alert-info" style="margin-bottom: 1.5rem;">
                <?= svg_icon('shield') ?>
                <span>Scannen Sie den unten stehenden QR-Code mit Ihrer Authenticator-App (z.&nbsp;B. Microsoft Authenticator, Google Authenticator, 1Password, Bitwarden oder FreeOTP) und bestätigen Sie die Einrichtung mit dem angezeigten 6-stelligen Code.</span>
            </div>

            <div style="display: grid; grid-template-columns: 240px 1fr; gap: 2rem; align-items: start; flex-wrap: wrap;">
                <div style="background: #ffffff; padding: 1.25rem; border: 1px solid var(--border-color); border-radius: var(--radius); text-align: center;">
                    <div style="width: 190px; height: 190px; margin: 0 auto;">
                        <?= $qrSvg ?>
                    </div>
                    <div style="margin-top: 1rem;">
                        <span class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Geheimschlüssel:</span>
                        <div style="font-family: monospace; font-size: 0.9rem; font-weight: 700; color: var(--color-primary, #0284c7); word-break: break-all; margin-top: 0.2rem; user-select: all;">
                            <?= chunk_split(e($secret ?? ''), 4, ' ') ?>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 style="margin-top: 0;">Einrichtung abschließen</h3>
                    <p class="text-muted" style="font-size: 0.9rem;">
                        Geben Sie nach dem Scannen den aktuellen 6-stelligen Code aus Ihrer App ein, um die Aktivierung zu bestätigen:
                    </p>

                    <form method="post" action="/profile/mfa/enable" class="form-stack" style="max-width: 320px;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group">
                            <label for="code">6-stelliger Bestätigungscode *</label>
                            <input
                                type="text"
                                id="code"
                                name="code"
                                class="form-control"
                                style="font-size: 1.3rem; letter-spacing: 0.2em; font-family: monospace; text-align: center;"
                                placeholder="123456"
                                maxlength="8"
                                required
                                autofocus
                                autocomplete="one-time-code"
                            >
                        </div>

                        <button type="submit" class="btn btn-primary btn-block">
                            <?= svg_icon('check') ?> TOTP aktivieren & Notfall-Codes erstellen
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

