<?php
/**
 * @var \App\DTOs\MailMonitorStatsDto $stats
 * @var list<\App\Models\MailAccount> $accounts
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\MailCenterProfile> $centerProfiles
 * @var \App\DTOs\SaveGlobalMailSettingsDto $globalSettings
 */

$canManage = \App\Core\Session::hasPermission('mail.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<div class="container-fluid" style="padding: 1.5rem 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h2 style="margin: 0;">✉️ Zentrale E-Mail-Administration &amp; System-Mailing</h2>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                Verwaltung der Enterprise-Mailing-Infrastruktur, Postfach-Zuweisung je Service-Center und Überwachung (F-006).
            </p>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="/admin/mail/monitor" class="btn btn-secondary">
                📊 Live-Monitor öffnen
            </a>
            <?php if ($canManage): ?>
                <a href="/admin/mail/settings" class="btn btn-secondary">
                    ⚙️ Globale Einstellungen
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- KPI Tiles für Mailing & Ingest -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
        <div class="card" style="padding: 1.25rem; border-left: 4px solid #3b82f6;">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">In Warteschlange</div>
            <div style="font-size: 2rem; font-weight: 700; color: #1e293b; margin: 4px 0;">
                <?= e($stats->queuedCount) ?>
            </div>
            <small class="text-muted">Ausstehende Sendungen</small>
        </div>

        <div class="card" style="padding: 1.25rem; border-left: 4px solid #ef4444;">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Fehlgeschlagen</div>
            <div style="font-size: 2rem; font-weight: 700; color: #ef4444; margin: 4px 0;">
                <?= e($stats->failedCount) ?>
            </div>
            <small class="text-muted">Erfordern Retry / Diagnose</small>
        </div>

        <div class="card" style="padding: 1.25rem; border-left: 4px solid #10b981;">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Versendet (24h)</div>
            <div style="font-size: 2rem; font-weight: 700; color: #10b981; margin: 4px 0;">
                <?= e($stats->sentCount24h) ?>
            </div>
            <small class="text-muted">Erfolgreich zugestellt</small>
        </div>

        <div class="card" style="padding: 1.25rem; border-left: 4px solid #8b5cf6;">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Ingest Importe (24h)</div>
            <div style="font-size: 2rem; font-weight: 700; color: #8b5cf6; margin: 4px 0;">
                <?= e($stats->ingestTotal24h) ?>
            </div>
            <small class="text-muted"><?= e($stats->ingestSuppressed24h) ?> unterdrückt / Loops</small>
        </div>
    </div>

    <!-- Navigations-Kacheln -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <div style="font-size: 1.5rem; margin-bottom: 0.5rem;">🏢</div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Service-Center Postfach-Matrix</h3>
                <p class="text-muted" style="font-size: 0.9rem; margin-bottom: 1rem;">
                    Zuweisung dedizierter Inbound- und Outbound-Postfächer je Service-Center (IT, HR, Orga, Facility), individuelle E-Mail-Signaturen und Eingangsbestätigungen.
                </p>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    <strong><?= count($centerProfiles) ?> von <?= count($serviceCenters) ?></strong> Service-Centern konfiguriert.
                </div>
            </div>
            <a href="/admin/mail/center-profiles" class="btn btn-primary" style="align-self: flex-start;">
                Postfach-Matrix verwalten &rarr;
            </a>
        </div>

        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <div style="font-size: 1.5rem; margin-bottom: 0.5rem;">📊</div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Mail-Monitor &amp; Queue-Manager</h3>
                <p class="text-muted" style="font-size: 0.9rem; margin-bottom: 1rem;">
                    Echtzeit-Einblick in die ausgehende Warteschlange (`mail_queue`) und eingehende Ingest-Logs (`mail_ingest_logs`). Fehlerdiagnose, Retries und manuelles Reprozessieren.
                </p>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    Status: <?= $stats->failedCount > 0 ? '⚠️ ' . e($stats->failedCount) . ' fehlerhafte Mails' : '✅ Alle Queues betriebsbereit' ?>
                </div>
            </div>
            <a href="/admin/mail/monitor" class="btn btn-primary" style="align-self: flex-start;">
                Mail-Monitor öffnen &rarr;
            </a>
        </div>

        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <div style="font-size: 1.5rem; margin-bottom: 0.5rem;">📬</div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Postfächer (M365 / IMAP / SMTP)</h3>
                <p class="text-muted" style="font-size: 0.9rem; margin-bottom: 1rem;">
                    Technische Anbindung von Shared Mailboxes über Microsoft Graph API (OAuth 2.0 Client Credentials) oder klassische IMAP/SMTP-Server (F-005).
                </p>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    <strong><?= count($accounts) ?></strong> aktive Postfächer eingerichtet.
                </div>
            </div>
            <a href="/admin/mail-accounts" class="btn btn-secondary" style="align-self: flex-start;">
                Postfächer verwalten &rarr;
            </a>
        </div>

        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <div style="font-size: 1.5rem; margin-bottom: 0.5rem;">⚙️</div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Globale Mailing-Parameter</h3>
                <p class="text-muted" style="font-size: 0.9rem; margin-bottom: 1rem;">
                    Konfiguration von globalen Loop-Protection-Schwellenwerten, Rate-Limits pro Absender, Dateianhangs-Limits und systemweiten Footern/Disclaimern.
                </p>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    Limit: <?= e($globalSettings->rateLimitMaxEmails) ?> Mails / <?= e($globalSettings->rateLimitWindowMinutes) ?> Min. | Max: <?= e($globalSettings->maxAttachmentSizeMb) ?> MB
                </div>
            </div>
            <a href="/admin/mail/settings" class="btn btn-secondary" style="align-self: flex-start;">
                Einstellungen bearbeiten &rarr;
            </a>
        </div>
    </div>
</div>
