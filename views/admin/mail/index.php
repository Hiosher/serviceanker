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
            <h2 style="margin: 0;">E-Mail</h2>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="/admin/mail/monitor" class="btn btn-secondary">
                Überwachung
            </a>
            <?php if ($canManage): ?>
                <a href="/admin/mail/settings" class="btn btn-secondary">
                    Einstellungen
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!is_module_enabled(\App\Enums\SystemModule::TICKETING)): ?>
        <div class="alert alert-warning" style="margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.75rem; background: var(--bg-warning, #fffbeb); border: 1px solid var(--border-warning, #fde68a); border-radius: var(--radius, 6px); padding: 0.75rem 1rem; color: #92400e;">
            <span style="font-size: 1.25rem;">⚠️</span>
            <div>
                <strong>Modul Ticketing ist deaktiviert:</strong> Der automatisierte E-Mail-Abruf (Ingest) zur Ticket-Erstellung ist derzeit pausiert.
            </div>
        </div>
    <?php endif; ?>

    <!-- KPI Tiles für Mailing & Ingest -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
        <div class="card" style="padding: 1.25rem; border-left: 4px solid #3b82f6;">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">In Warteschlange</div>
            <div style="font-size: 2rem; font-weight: 700; color: #1e293b; margin: 4px 0;">
                <?= e($stats->queuedCount) ?>
            </div>
            <small class="text-muted">Noch nicht gesendet</small>
        </div>

        <div class="card" style="padding: 1.25rem; border-left: 4px solid var(--danger);">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Fehlgeschlagen</div>
            <div style="font-size: 2rem; font-weight: 700; color: var(--danger); margin: 4px 0;">
                <?= e($stats->failedCount) ?>
            </div>
            <small class="text-muted">Prüfung nötig</small>
        </div>

        <div class="card" style="padding: 1.25rem; border-left: 4px solid var(--success);">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Versendet (24h)</div>
            <div style="font-size: 2rem; font-weight: 700; color: #10b981; margin: 4px 0;">
                <?= e($stats->sentCount24h) ?>
            </div>
        </div>

        <div class="card" style="padding: 1.25rem; border-left: 4px solid #8b5cf6;">
            <div class="text-muted" style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase;">Empfangen (24h)</div>
            <div style="font-size: 2rem; font-weight: 700; color: #8b5cf6; margin: 4px 0;">
                <?= e($stats->ingestTotal24h) ?>
            </div>
            <small class="text-muted"><?= e($stats->ingestSuppressed24h) ?> ignoriert</small>
        </div>
    </div>

    <!-- Navigations-Kacheln -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Postfächer je Service-Center</h3>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    <strong><?= count($centerProfiles) ?> von <?= count($serviceCenters) ?></strong> Service-Centern eingerichtet.
                </div>
            </div>
            <a href="/admin/mail/center-profiles" class="btn btn-primary" style="align-self: flex-start;">
                Verwalten
            </a>
        </div>

        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Überwachung</h3>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    Status: <?= $stats->failedCount > 0 ? e($stats->failedCount) . ' fehlerhafte E-Mails' : 'Keine Fehler' ?>
                </div>
            </div>
            <a href="/admin/mail/monitor" class="btn btn-primary" style="align-self: flex-start;">
                Öffnen
            </a>
        </div>

        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Postfächer</h3>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    <strong><?= count($accounts) ?></strong> aktive Postfächer.
                </div>
            </div>
            <a href="/admin/mail-accounts" class="btn btn-secondary" style="align-self: flex-start;">
                Verwalten
            </a>
        </div>

        <div class="card" style="padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h3 style="margin: 0 0 0.5rem 0; font-size: 1.2rem;">Einstellungen</h3>
                <div style="font-size: 0.85rem; margin-bottom: 1.5rem;">
                    Limit: <?= e($globalSettings->rateLimitMaxEmails) ?> E-Mails / <?= e($globalSettings->rateLimitWindowMinutes) ?> Min. | Anhänge max. <?= e($globalSettings->maxAttachmentSizeMb) ?> MB
                </div>
            </div>
            <a href="/admin/mail/settings" class="btn btn-secondary" style="align-self: flex-start;">
                Bearbeiten
            </a>
        </div>
    </div>
</div>
