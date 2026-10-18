<?php
/**
 * @var \App\DTOs\Csat\CsatConfigurationDto $config
 * @var \App\DTOs\SslSettingsDto $sslSettings
 * @var string $activeTab
 */
$cert = $sslSettings->certificateDetails;
?>
<div class="card mb-lg" style="max-width:960px;margin:0 auto;">
    <div class="card-header flex-between">
        <div>
            <h2>Systemeinstellungen &amp; Sicherheit</h2>
            <div class="text-muted" style="font-size:0.9rem;margin-top:0.25rem;">
                SSL/TLS-Zertifikate, HTTPS-Erzwingung und globale Service-Parameter
            </div>
        </div>
        <div style="display:flex;gap:0.5rem;">
            <a href="/admin/csat" class="btn btn-outline btn-sm">&larr; CSAT-Dashboard</a>
            <a href="/admin/services" class="btn btn-outline btn-sm">Services &amp; Status</a>
        </div>
    </div>

    <!-- Tab-Navigation -->
    <div class="tab-nav mb-lg" style="display:flex;border-bottom:1px solid var(--border-color,#e2e8f0);gap:0.5rem;padding:0 1rem;">
        <button type="button" class="tab-btn <?= $activeTab === 'ssl' ? 'active' : '' ?>" data-tab="tab-ssl">
            <?= svg_icon('shield', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> SSL/TLS &amp; HTTPS
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'csat' ? 'active' : '' ?>" data-tab="tab-csat">
            <?= svg_icon('check-circle', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> CSAT &amp; Kundenbefragung
        </button>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 1: SSL/TLS & HTTPS                                                  -->
    <!-- ======================================================================= -->
    <div id="tab-ssl" class="tab-content <?= $activeTab === 'ssl' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        
        <!-- Status-Karte: Aktives Zertifikat -->
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
            <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('lock', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                    <h3 style="margin:0;font-size:1.1rem;">Aktives SSL/TLS-Zertifikat</h3>
                </div>
                <div>
                    <?php if ($cert !== null && $cert->installed): ?>
                        <?php if ($cert->isExpired): ?>
                            <span class="badge badge-danger">Abgelaufen</span>
                        <?php elseif ($cert->daysRemaining <= 30): ?>
                            <span class="badge badge-warning">Gültig (noch <?= $cert->daysRemaining ?> Tage)</span>
                        <?php else: ?>
                            <span class="badge badge-success">Gültig (noch <?= $cert->daysRemaining ?> Tage)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge" style="background:#e2e8f0;color:#475569;">Kein Zertifikat installiert</span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="padding:1.25rem;">
                <?php if ($cert !== null && $cert->installed): ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:1rem;margin-bottom:1.25rem;">
                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Haupt-Domain (Common Name)</div>
                            <div style="font-size:1.05rem;font-weight:600;margin-top:0.25rem;font-family:monospace;"><?= e($cert->commonName ?? '–') ?></div>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Aussteller (Issuer)</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;">
                                <?= e($cert->issuerCommonName ?? $cert->issuerOrganization ?? '–') ?>
                                <?php if (!empty($cert->issuerOrganization) && $cert->issuerOrganization !== $cert->issuerCommonName): ?>
                                    <span class="text-muted">(<?= e($cert->issuerOrganization) ?>)</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Gültigkeitszeitraum</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;">
                                <?= $cert->validFrom ? e(\App\Core\View::formatLocal($cert->validFrom, 'd.m.Y H:i')) : '–' ?> bis<br>
                                <strong><?= $cert->validUntil ? e(\App\Core\View::formatLocal($cert->validUntil, 'd.m.Y H:i')) : '–' ?></strong>
                            </div>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Kryptografie &amp; Schlüssel</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;">
                                <?= e($cert->keyType ?? 'RSA') ?> <?= $cert->keyBits ? '(' . $cert->keyBits . ' Bit)' : '' ?><br>
                                <span class="text-muted" style="font-size:0.85rem;"><?= e($cert->signatureAlgorithm ?? 'SHA256withRSA') ?></span>
                            </div>
                        </div>

                        <?php if (!empty($cert->sans)): ?>
                            <div style="grid-column:1 / -1;">
                                <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Alternative Namen (SANs)</div>
                                <div style="display:flex;flex-wrap:wrap;gap:0.35rem;margin-top:0.35rem;">
                                    <?php foreach ($cert->sans as $san): ?>
                                        <span class="badge" style="background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;font-family:monospace;font-size:0.8rem;">
                                            <?= e($san) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($cert->fingerprintSha256)): ?>
                            <div style="grid-column:1 / -1;">
                                <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">SHA-256 Fingerprint</div>
                                <div style="font-family:monospace;font-size:0.8rem;color:#475569;margin-top:0.25rem;word-break:break-all;">
                                    <?= e($cert->fingerprintSha256) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="flex-between" style="border-top:1px solid var(--border-color,#e2e8f0);padding-top:1rem;">
                        <span class="text-muted" style="font-size:0.85rem;">
                            <?= $cert->hasChain ? '✔ Zertifikatskette (Intermediate) hinterlegt' : 'ℹ️ Keine separate Zertifikatskette hinterlegt' ?>
                        </span>
                        <form method="post" action="/admin/settings/ssl/delete" onsubmit="return confirm('Möchten Sie dieses SSL/TLS-Zertifikat wirklich entfernen?\n\nHinweis: Die HTTPS-Erzwingung wird dabei automatisch deaktiviert.');">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="btn btn-outline btn-sm" style="color:#b91c1c;border-color:#fca5a5;">
                                <?= svg_icon('trash', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Zertifikat entfernen
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div style="display:flex;align-items:flex-start;gap:0.75rem;">
                        <div style="color:#64748b;margin-top:0.15rem;">
                            <?= svg_icon('info', ['style' => 'width:24px;height:24px;']) ?>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:0.95rem;margin-bottom:0.25rem;">Kein SSL/TLS-Zertifikat installiert</div>
                            <div class="text-muted" style="font-size:0.88rem;line-height:1.4;">
                                Binden Sie nachfolgend Ihr X.509-Zertifikat und den privaten Schlüssel ein, um die Datenübertragung zu verschlüsseln und HTTPS systemweit erzwingen zu können.
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- HTTPS-Erzwingung & HSTS Konfiguration -->
        <form method="post" action="/admin/settings/https" class="form-stack mb-lg">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('shield') ?> HTTPS-Erzwingung &amp; HSTS-Sicherheit</legend>

                <div class="form-group mb-md">
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:<?= ($cert !== null && $cert->installed) ? 'pointer' : 'not-allowed' ?>;">
                        <input type="checkbox" name="force_https" value="1"
                               <?= $sslSettings->forceHttps ? 'checked' : '' ?>
                               <?= ($cert === null || !$cert->installed) ? 'disabled' : '' ?>
                               style="margin-top:0.25rem;">
                        <div>
                            <strong style="font-size:1.05rem;">HTTPS systemweit erzwingen (HTTP zu HTTPS 301 Weiterleitung)</strong>
                            <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                                Wenn aktiv, werden alle unverschlüsselten HTTP-Anfragen automatisch permanent (HTTP Status 301) auf HTTPS umgeleitet.
                                <?php if ($cert === null || !$cert->installed): ?>
                                    <br><strong style="color:#b91c1c;">Hinweis:</strong> Erfordert ein zuvor eingebundenes SSL/TLS-Zertifikat.
                                <?php endif; ?>
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group mb-md">
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                        <input type="checkbox" name="hsts_enabled" value="1" <?= $sslSettings->hstsEnabled ? 'checked' : '' ?> style="margin-top:0.25rem;">
                        <div>
                            <strong style="font-size:1.05rem;">HTTP Strict Transport Security (HSTS) aktivieren</strong>
                            <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                                Sendet den Sicherheits-Header <code>Strict-Transport-Security</code> mit. Dieser weist Browser an, die Verbindung ausschließlich verschlüsselt aufzubauen.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="grid-two-col mb-md">
                    <div class="form-group">
                        <label for="hsts_max_age">HSTS Gültigkeitsdauer (Sekunden) *</label>
                        <input type="number" id="hsts_max_age" name="hsts_max_age" class="form-control"
                               min="0" max="63072000" required value="<?= e($sslSettings->hstsMaxAge) ?>">
                        <small class="text-muted">
                            Empfohlen: 31536000 (1 Jahr) oder 15768000 (6 Monate).
                        </small>
                    </div>

                    <div class="form-group" style="padding-top:1.5rem;">
                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;margin-bottom:0.5rem;">
                            <input type="checkbox" name="hsts_include_subdomains" value="1" <?= $sslSettings->hstsIncludeSubdomains ? 'checked' : '' ?>>
                            <span><strong>includeSubDomains</strong> (auch für Subdomains erzwingen)</span>
                        </label>

                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                            <input type="checkbox" name="hsts_preload" value="1" <?= $sslSettings->hstsPreload ? 'checked' : '' ?>>
                            <span><strong>preload</strong> (Berechtigung für Browser-Preload-Listen)</span>
                        </label>
                    </div>
                </div>

                <div style="background:#fffbeb;padding:0.75rem 1rem;border-radius:6px;border:1px solid #fef3c7;margin-top:0.5rem;display:flex;gap:0.6rem;align-items:flex-start;">
                    <?= svg_icon('warning', ['style' => 'width:18px;height:18px;color:#d97706;flex-shrink:0;margin-top:0.1rem;']) ?>
                    <div style="font-size:0.82rem;color:#92400e;line-height:1.4;">
                        <strong>Sicherheitshinweis:</strong> Stellen Sie sicher, dass Ihr Webserver (Apache/Nginx) oder Reverse-Proxy auf Port 443 erreichbar ist, bevor Sie die HTTPS-Erzwingung aktivieren, um versehentliche Aussperrungen zu vermeiden.
                    </div>
                </div>

                <div style="margin-top:1rem;">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <?= svg_icon('check') ?> HTTPS-Einstellungen speichern
                    </button>
                </div>
            </fieldset>
        </form>

        <!-- Formular: Zertifikat einbinden / aktualisieren -->
        <form method="post" action="/admin/settings/ssl" enctype="multipart/form-data" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('key') ?> SSL/TLS-Zertifikat einbinden oder aktualisieren</legend>

                <p class="text-muted" style="font-size:0.9rem;margin-top:0;margin-bottom:1.25rem;">
                    Laden Sie Ihr X.509-Zertifikat und den zugehörigen privaten Schlüssel entweder als Datei hoch oder fügen Sie den PEM-Text direkt ein.
                    Der private Schlüssel wird verschlüsselt gespeichert und vor dem Speichern kryptografisch mit dem Zertifikat abgeglichen.
                </p>

                <!-- 1. X.509 Zertifikat -->
                <div class="form-group mb-md">
                    <label for="cert_file"><strong>1. SSL/TLS-Zertifikat (.crt, .pem, .cer)</strong></label>
                    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:0.5rem;">
                        <input type="file" id="cert_file" name="cert_file" accept=".pem,.crt,.cer,.txt" class="form-control" style="max-width:400px;">
                        <span class="text-muted" style="font-size:0.85rem;">oder Textfeld unten nutzen:</span>
                    </div>
                    <textarea name="cert_text" rows="5" class="form-control" style="font-family:monospace;font-size:0.82rem;"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII...&#10;-----END CERTIFICATE-----"></textarea>
                    <small class="text-muted">Das Hauptzertifikat Ihrer Domain im X.509 PEM-Format.</small>
                </div>

                <!-- 2. Privater Schlüssel -->
                <div class="form-group mb-md">
                    <label for="key_file"><strong>2. Privater Schlüssel (.key, .pem) *</strong></label>
                    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:0.5rem;">
                        <input type="file" id="key_file" name="key_file" accept=".key,.pem,.txt" class="form-control" style="max-width:400px;">
                        <span class="text-muted" style="font-size:0.85rem;">oder Textfeld unten nutzen:</span>
                    </div>
                    <textarea name="key_text" rows="5" class="form-control" style="font-family:monospace;font-size:0.82rem;"
                              placeholder="-----BEGIN PRIVATE KEY-----&#10;MII...&#10;-----END PRIVATE KEY-----"></textarea>
                    <small class="text-muted">Der private Schlüssel (RSA oder ECDSA). Dateirechte werden auf 0600 gehärtet.</small>
                </div>

                <!-- Passphrase für Key -->
                <div class="form-group mb-md" style="max-width:400px;">
                    <label for="passphrase">Passphrase für den privaten Schlüssel (optional)</label>
                    <input type="password" id="passphrase" name="passphrase" class="form-control" autocomplete="off" placeholder="Nur falls Key verschlüsselt ist">
                </div>

                <!-- 3. Optionale Zwischenzertifikate (Chain) -->
                <div class="form-group mb-lg">
                    <label for="chain_file"><strong>3. Zertifikatskette / Intermediate CA (optional)</strong></label>
                    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:0.5rem;">
                        <input type="file" id="chain_file" name="chain_file" accept=".pem,.crt,.cer,.txt" class="form-control" style="max-width:400px;">
                        <span class="text-muted" style="font-size:0.85rem;">oder Textfeld unten nutzen:</span>
                    </div>
                    <textarea name="chain_text" rows="4" class="form-control" style="font-family:monospace;font-size:0.82rem;"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII... (Intermediate / CA Bundle)&#10;-----END CERTIFICATE-----"></textarea>
                    <small class="text-muted">Optionale Zwischenzertifikate zur Vervollständigung der Vertrauenskette.</small>
                </div>

                <div class="flex-between">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('shield') ?> Zertifikat validieren &amp; speichern
                    </button>
                    <a href="/admin/settings?tab=ssl" class="btn btn-outline">Zurücksetzen</a>
                </div>
            </fieldset>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 2: CSAT & KUNDENBEFRAGUNG                                           -->
    <!-- ======================================================================= -->
    <div id="tab-csat" class="tab-content <?= $activeTab === 'csat' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        <form method="post" action="/admin/settings/csat" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend>CSAT &amp; Kundenbefragung (F-008)</legend>

                <div class="form-group mb-md">
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                        <input type="checkbox" name="csat_enabled" value="1" <?= $config->enabled ? 'checked' : '' ?> style="margin-top:0.25rem;">
                        <div>
                            <strong style="font-size:1.05rem;">CSAT-Feedback-Loop global aktivieren</strong>
                            <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                                Zentraler Hauptschalter. Wenn deaktiviert, werden systemweit keinerlei Feedback-Einladungen versendet (Standard: deaktiviert).
                            </div>
                        </div>
                    </label>
                </div>

                <div class="grid-two-col mb-md">
                    <div class="form-group">
                        <label for="token_validity_days">Link-Gültigkeit (Tage) *</label>
                        <input type="number" id="token_validity_days" name="token_validity_days" class="form-control"
                               min="1" max="90" required value="<?= e($config->tokenValidityDays) ?>">
                        <small class="text-muted">Gültigkeitsdauer des Einmal-Feedback-Links (Standard: 7 Tage).</small>
                    </div>

                    <div class="form-group">
                        <label for="cooldown_days">Cooldown je Melder (Tage) *</label>
                        <input type="number" id="cooldown_days" name="cooldown_days" class="form-control"
                               min="0" max="365" required value="<?= e($config->cooldownDays) ?>">
                        <small class="text-muted">Sperrfrist gegen Umfrage-Müdigkeit (0 = immer senden, Standard: 14 Tage).</small>
                    </div>
                </div>

                <div class="form-group mb-md">
                    <label for="default_sample_rate">Stichprobenquote (%) *</label>
                    <input type="number" id="default_sample_rate" name="default_sample_rate" class="form-control"
                           min="1" max="100" required value="<?= e($config->defaultSampleRate) ?>" style="max-width:200px;">
                    <small class="text-muted">Prozentsatz der berechtigten gelösten Tickets, für die Feedback angefordert wird (1–100 %, Standard: 100 %).</small>
                </div>

                <div style="background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);margin-top:1rem;">
                    <div style="font-weight:600;font-size:0.88rem;margin-bottom:0.25rem;display:flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('info', ['style' => 'width:16px;height:16px;']) ?> 3-stufige Kaskaden-Steuerung
                    </div>
                    <div class="text-muted" style="font-size:0.8rem;line-height:1.4;">
                        1. <strong>Global:</strong> Dieser Hauptschalter muss aktiv sein.<br>
                        2. <strong>Service-Center:</strong> In der <a href="/admin/service-centers">Service-Center-Verwaltung</a> muss CSAT für das zuständige Center freigeschaltet sein.<br>
                        3. <strong>Leistung:</strong> Bei Vorlagen-Tickets muss in der jeweiligen <a href="/admin/templates">Katalog-Leistung</a> das CSAT-Häkchen gesetzt sein.
                    </div>
                </div>
            </fieldset>

            <div class="flex-between">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> CSAT-Einstellungen speichern
                </button>
                <a href="/admin/csat" class="btn btn-outline">Abbrechen</a>
            </div>
        </form>
    </div>
</div>

<style>
.tab-btn {
    border: none;
    background: none;
    padding: 0.6rem 1.2rem;
    font-size: 0.95rem;
    font-weight: 500;
    color: #64748b;
    border-bottom: 3px solid transparent;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    transition: all 0.15s ease-in-out;
}
.tab-btn:hover {
    color: #0f172a;
}
.tab-btn.active {
    color: var(--primary, #2563eb);
    border-bottom-color: var(--primary, #2563eb);
    font-weight: 600;
}
.tab-content {
    display: none;
}
.tab-content.active {
    display: block;
}
</style>

<script>
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const targetTab = this.getAttribute('data-tab');
        
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
        
        this.classList.add('active');
        const content = document.getElementById(targetTab);
        if (content) {
            content.classList.add('active');
        }

        const tabKey = targetTab.replace('tab-', '');
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabKey);
        window.history.replaceState({}, '', url.toString());
    });
});
</script>
