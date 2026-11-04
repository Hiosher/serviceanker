<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 * @var string $queueSubtab
 * @var \App\DTOs\MailMonitorStatsDto $stats
 * @var list<\App\Models\MailAccount> $accounts
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\MailCenterProfile> $centerProfiles
 * @var array<int, \App\Models\MailCenterProfile> $profilesByCenterId
 * @var \App\DTOs\SaveGlobalMailSettingsDto $globalSettings
 * @var list<\App\Models\MailQueueItem> $queueItems
 * @var list<\App\Models\MailIngestLog> $ingestLogs
 * @var list<\App\Models\ServiceCenter> $allowedCenters
 * @var ?int $serviceCenterId
 * @var string $rawStatus
 * @var string $actionTaken
 * @var ?string $search
 * @var int $page
 * @var int $totalPages
 * @var int $totalItems
 * @var string $userRole
 * @var bool $canManageMail
 * @var bool $canManageAccounts
 * @var bool $canViewAccounts
 * @var bool $canViewMonitor
 * @var bool $canManageQueue
 */

$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="card mb-lg" style="width:100%;">
    <!-- Kopfbereich analog Systemeinstellungen -->
    <div class="card-header flex-between" style="padding:1.25rem 1.5rem;border-bottom:1px solid var(--border-color,#e2e8f0);flex-wrap:wrap;gap:1rem;">
        <div>
            <h2 style="margin:0 0 0.25rem 0;">E-Mail-Administration</h2>
            <div class="text-muted" style="font-size:0.9rem;">
                Zentrale Verwaltung von Postfächern (MS Graph &amp; IMAP/SMTP), Service-Center-Profilen, Warteschlange und Mailing-Parametern
            </div>
        </div>
        <div style="display:flex;gap:0.5rem;align-items:center;">
            <?php if ($canManageAccounts): ?>
                <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Neues Postfach
                </a>
            <?php endif; ?>
            <a href="/admin/mail?tab=<?= e($activeTab) ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('rotate-ccw', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Aktualisieren
            </a>
        </div>
    </div>

    <!-- Tab-Navigation analog Systemeinstellungen -->
    <div class="tab-nav mb-lg" style="display:flex;border-bottom:1px solid var(--border-color,#e2e8f0);gap:0.5rem;padding:0 1rem;flex-wrap:wrap;">
        <button type="button" class="tab-btn <?= $activeTab === 'overview' ? 'active' : '' ?>" data-tab="tab-overview">
            <?= svg_icon('grid', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Übersicht
        </button>
        <?php if ($canViewAccounts): ?>
            <button type="button" class="tab-btn <?= $activeTab === 'accounts' ? 'active' : '' ?>" data-tab="tab-accounts">
                <?= svg_icon('mail', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Postfächer
                <span class="badge badge-secondary" style="margin-left:0.4rem;font-size:0.7rem;"><?= count($accounts) ?></span>
            </button>
        <?php endif; ?>
        <?php if ($canManageMail): ?>
            <button type="button" class="tab-btn <?= $activeTab === 'center-profiles' ? 'active' : '' ?>" data-tab="tab-center-profiles">
                <?= svg_icon('layers', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Service-Center
                <span class="badge badge-secondary" style="margin-left:0.4rem;font-size:0.7rem;"><?= count($serviceCenters) ?></span>
            </button>
        <?php endif; ?>
        <?php if ($canViewMonitor): ?>
            <button type="button" class="tab-btn <?= $activeTab === 'queue' ? 'active' : '' ?>" data-tab="tab-queue">
                <?= svg_icon('hourglass', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Warteschlange &amp; Ingest
                <?php if ($stats->failedCount > 0): ?>
                    <span class="badge badge-danger" style="margin-left:0.4rem;font-size:0.7rem;"><?= e($stats->failedCount) ?> FEHLER</span>
                <?php endif; ?>
            </button>
        <?php endif; ?>
        <?php if ($canManageMail): ?>
            <button type="button" class="tab-btn <?= $activeTab === 'settings' ? 'active' : '' ?>" data-tab="tab-settings">
                <?= svg_icon('settings', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Einstellungen
            </button>
        <?php endif; ?>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 1: ÜBERSICHT                                                        -->
    <!-- ======================================================================= -->
    <div id="tab-overview" class="tab-content <?= $activeTab === 'overview' ? 'active' : '' ?>" style="padding:0 1.5rem 1.5rem;">
        <?php if (!is_module_enabled(\App\Enums\SystemModule::TICKETING)): ?>
            <div class="alert alert-warning mb-lg" style="display:flex;align-items:center;gap:0.75rem;background:var(--bg-warning,#fffbeb);border:1px solid var(--border-warning,#fde68a);border-radius:var(--radius,6px);padding:0.75rem 1rem;color:var(--warning);">
                <span><?= svg_icon('alert-triangle', ['class' => 'icon', 'style' => 'width:20px;height:20px;']) ?></span>
                <div>
                    <strong>Modul Ticketing ist deaktiviert:</strong> Der automatisierte E-Mail-Abruf (Ingest) zur Ticket-Erstellung ist derzeit pausiert.
                </div>
            </div>
        <?php endif; ?>

        <!-- KPI Kacheln -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:1rem;margin-bottom:2rem;">
            <div class="card" style="padding:1.25rem;border-left:4px solid #3b82f6;">
                <div class="text-muted" style="font-size:0.8rem;font-weight:600;text-transform:uppercase;">In Warteschlange</div>
                <div style="font-size:2rem;font-weight:700;color:#1e293b;margin:4px 0;">
                    <?= e($stats->queuedCount) ?>
                </div>
                <small class="text-muted"><?= e($stats->sendingCount) ?> im Versand</small>
            </div>

            <div class="card" style="padding:1.25rem;border-left:4px solid var(--danger,#ef4444);">
                <div class="text-muted" style="font-size:0.8rem;font-weight:600;text-transform:uppercase;">Fehlgeschlagen</div>
                <div style="font-size:2rem;font-weight:700;color:var(--danger,#ef4444);margin:4px 0;">
                    <?= e($stats->failedCount) ?>
                </div>
                <small class="text-muted"><?= $stats->failedCount > 0 ? 'Prüfung nötig' : 'Keine Übertragungsfehler' ?></small>
            </div>

            <div class="card" style="padding:1.25rem;border-left:4px solid var(--success,#10b981);">
                <div class="text-muted" style="font-size:0.8rem;font-weight:600;text-transform:uppercase;">Versendet (24h)</div>
                <div style="font-size:2rem;font-weight:700;color:#10b981;margin:4px 0;">
                    <?= e($stats->sentCount24h) ?>
                </div>
                <small class="text-muted">Erfolgreich zugestellt</small>
            </div>

            <div class="card" style="padding:1.25rem;border-left:4px solid #8b5cf6;">
                <div class="text-muted" style="font-size:0.8rem;font-weight:600;text-transform:uppercase;">Empfangen (24h)</div>
                <div style="font-size:2rem;font-weight:700;color:#8b5cf6;margin:4px 0;">
                    <?= e($stats->ingestTotal24h) ?>
                </div>
                <small class="text-muted"><?= e($stats->ingestSuppressed24h) ?> unterdrückt &bull; <?= e($stats->ingestCreated24h) ?> Tickets</small>
            </div>
        </div>

        <!-- Schnellzugriffs-Bereiche -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:1.5rem;">
            <div class="card" style="padding:1.5rem;display:flex;flex-direction:column;justify-content:space-between;">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.75rem;">
                        <?= svg_icon('mail', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1.15rem;">E-Mail-Postfächer</h3>
                    </div>
                    <p class="text-muted" style="font-size:0.88rem;margin-bottom:1.5rem;">
                        <strong><?= count($accounts) ?> Postfächer</strong> konfiguriert (Microsoft Graph &amp; IMAP/SMTP).
                        Steuern Sie den periodischen Abruf sowie die Ausgehend-Berechtigung.
                    </p>
                </div>
                <?php if ($canViewAccounts): ?>
                    <button type="button" class="btn btn-primary" onclick="switchMailTab('accounts');" style="align-self:flex-start;">
                        Postfächer verwalten &rarr;
                    </button>
                <?php endif; ?>
            </div>

            <div class="card" style="padding:1.5rem;display:flex;flex-direction:column;justify-content:space-between;">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.75rem;">
                        <?= svg_icon('layers', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1.15rem;">Service-Center Zuordnung</h3>
                    </div>
                    <p class="text-muted" style="font-size:0.88rem;margin-bottom:1.5rem;">
                        <strong><?= count($centerProfiles) ?> von <?= count($serviceCenters) ?></strong> Service-Centern mit individuellen Profilen, Signaturen und Eingangsbestätigungen eingerichtet.
                    </p>
                </div>
                <?php if ($canManageMail): ?>
                    <button type="button" class="btn btn-primary" onclick="switchMailTab('center-profiles');" style="align-self:flex-start;">
                        Matrix öffnen &rarr;
                    </button>
                <?php endif; ?>
            </div>

            <div class="card" style="padding:1.5rem;display:flex;flex-direction:column;justify-content:space-between;">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.75rem;">
                        <?= svg_icon('hourglass', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1.15rem;">Warteschlange &amp; Ingest</h3>
                    </div>
                    <p class="text-muted" style="font-size:0.88rem;margin-bottom:1.5rem;">
                        Überwachen Sie asynchrone Versandversuche und eingehende E-Mails. Status:
                        <strong><?= $stats->failedCount > 0 ? e($stats->failedCount) . ' fehlerhafte E-Mails' : 'Reibungsloser Versand' ?></strong>.
                    </p>
                </div>
                <?php if ($canViewMonitor): ?>
                    <button type="button" class="btn btn-primary" onclick="switchMailTab('queue');" style="align-self:flex-start;">
                        Warteschlange prüfen &rarr;
                    </button>
                <?php endif; ?>
            </div>

            <div class="card" style="padding:1.5rem;display:flex;flex-direction:column;justify-content:space-between;">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.75rem;">
                        <?= svg_icon('settings', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1.15rem;">Globale Einstellungen</h3>
                    </div>
                    <p class="text-muted" style="font-size:0.88rem;margin-bottom:1.5rem;">
                        Rate-Limits (<?= e($globalSettings->rateLimitMaxEmails) ?> Mails / <?= e($globalSettings->rateLimitWindowMinutes) ?> Min.),
                        Anhänge max. <?= e($globalSettings->maxAttachmentSizeMb) ?> MB, Schleifenschutz <?= $globalSettings->loopProtectionEnabled ? 'aktiviert' : 'deaktiviert' ?>.
                    </p>
                </div>
                <?php if ($canManageMail): ?>
                    <button type="button" class="btn btn-secondary" onclick="switchMailTab('settings');" style="align-self:flex-start;">
                        Einstellungen anpassen &rarr;
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 2: POSTFÄCHER                                                       -->
    <!-- ======================================================================= -->
    <?php if ($canViewAccounts): ?>
        <div id="tab-accounts" class="tab-content <?= $activeTab === 'accounts' ? 'active' : '' ?>" style="padding:0 1.5rem 1.5rem;">
            <!-- Alert für asynchrone Postfach-Aktionen -->
            <div id="mail-accounts-alert" style="display:none;margin-bottom:1.5rem;"></div>

            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:0.75rem;">
                <div>
                    <h3 style="margin:0;font-size:1.15rem;">Konfigurierte E-Mail-Postfächer</h3>
                    <div class="text-muted" style="font-size:0.85rem;">Übersicht aller angebundenen Postfächer für Ingest und Versand</div>
                </div>
                <?php if ($canManageAccounts): ?>
                    <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                        <?= svg_icon('plus', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Postfach hinzufügen
                    </a>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover" style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr>
                            <th>Postfach</th>
                            <th>Anbindung</th>
                            <th>Service-Center</th>
                            <th>Kategorie</th>
                            <th>Status</th>
                            <th>Letzter Abruf</th>
                            <th style="text-align:right;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($accounts)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted" style="padding:3rem;">
                                    <strong>Keine E-Mail-Postfächer vorhanden.</strong>
                                    <?php if ($canManageAccounts): ?>
                                        <div style="margin-top:1rem;">
                                            <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                                                Postfach hinzufügen
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($accounts as $acc): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($acc->name) ?></strong>
                                        <?php if ($acc->isDefaultOutbound): ?>
                                            <span class="badge badge-success" title="Standard-Absender für ausgehende Mails" style="margin-left:4px;font-size:0.72rem;">Standard</span>
                                        <?php endif; ?>
                                        <div class="text-mono text-muted" style="font-size:0.8rem;margin-top:2px;">
                                            <?= e($acc->emailAddress) ?>
                                        </div>
                                        <div class="text-muted" style="font-size:0.75rem;">
                                            Absender: &bdquo;<?= e($acc->fromName) ?>&ldquo;
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($acc->providerType->isMsGraph()): ?>
                                            <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:600;">
                                                MS Graph
                                            </span>
                                            <div class="text-muted text-mono" style="font-size:0.72rem;margin-top:3px;">
                                                Ordner: <?= e($acc->graphFolder) ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge" style="background:#f1f5f9;color:#334155;">
                                                IMAP / SMTP
                                            </span>
                                            <div class="text-muted text-mono" style="font-size:0.72rem;margin-top:3px;">
                                                <?= e($acc->imapHost ?? '-') ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= e($acc->serviceCenterName ?? ('Center #' . $acc->targetServiceCenterId)) ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge" style="background:#f8fafc;border:1px solid #cbd5e1;color:#334155;">
                                            <?= e($acc->defaultCategory) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex;gap:4px;flex-wrap:wrap;">
                                            <?php if ($acc->isIngestEnabled): ?>
                                                <span class="badge badge-success" title="Eingehende Mails werden abgerufen">Eingehend aktiv</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger" title="Ingest pausiert">Eingehend inaktiv</span>
                                            <?php endif; ?>

                                            <?php if ($acc->isOutboundEnabled): ?>
                                                <span class="badge badge-success" title="Für Antworten aktiv">Ausgehend aktiv</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger" title="Versand pausiert">Ausgehend inaktiv</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($acc->importAttachments): ?>
                                            <div class="text-muted" style="font-size:0.72rem;margin-top:3px;">
                                                Anhänge aktiv
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($acc->lastPolledAt !== null): ?>
                                            <div><?= e(\App\Core\View::formatLocal($acc->lastPolledAt, 'd.m.Y H:i:s')) ?></div>
                                            <?php if ($acc->lastPollStatus !== null): ?>
                                                <span class="badge <?= e($acc->lastPollStatus->badgeClass()) ?>" style="margin-top:3px;">
                                                    <?= e($acc->lastPollStatus->label()) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (!empty($acc->lastPollMessage)): ?>
                                                <div class="text-muted" style="font-size:0.75rem;max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= e($acc->lastPollMessage) ?>">
                                                    <?= e($acc->lastPollMessage) ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">Nie</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <?php if ($canManageAccounts): ?>
                                            <button type="button" class="btn btn-sm btn-outline btn-poll-now" data-account-id="<?= $acc->id ?>" title="Sofort abrufen">
                                                Abrufen
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline btn-send-test" data-account-id="<?= $acc->id ?>" data-account-name="<?= e($acc->name) ?>" title="Test-E-Mail senden">
                                                Test
                                            </button>
                                            <a href="/admin/mail-accounts/<?= $acc->id ?>/edit" class="btn btn-sm btn-outline" title="Bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </a>
                                            <form action="/admin/mail-accounts/<?= $acc->id ?>/delete" method="POST" style="display:inline;" data-confirm="Möchten Sie das Postfach '<?= e(addslashes($acc->name)) ?>' wirklich löschen?" data-confirm-title="Postfach löschen">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" title="Löschen">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted" style="font-size:0.8rem;">Nur Lesen</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- ======================================================================= -->
    <!-- TAB 3: SERVICE-CENTER                                                   -->
    <!-- ======================================================================= -->
    <?php if ($canManageMail): ?>
        <div id="tab-center-profiles" class="tab-content <?= $activeTab === 'center-profiles' ? 'active' : '' ?>" style="padding:0 1.5rem 1.5rem;">
            <div style="margin-bottom:1rem;">
                <h3 style="margin:0;font-size:1.15rem;">Service-Center Postfach-Matrix</h3>
                <div class="text-muted" style="font-size:0.85rem;">
                    Zuordnung spezifischer Eingangs- und Ausgangspostfächer sowie individueller Absendernamen und E-Mail-Signaturen je Center
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover" style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr>
                            <th>Service-Center</th>
                            <th>Eingehend</th>
                            <th>Ausgehend</th>
                            <th>Absendername</th>
                            <th>Eingangsbestätigung</th>
                            <th>Signatur</th>
                            <th style="text-align:right;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($serviceCenters)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted" style="padding:3rem;">
                                    Keine Service-Center vorhanden.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <?php $profile = $profilesByCenterId[$sc->id] ?? null; ?>
                                <tr>
                                    <td>
                                        <strong><?= e($sc->name) ?></strong>
                                        <div class="text-muted" style="font-size:0.8rem;">
                                            Slug: <code><?= e($sc->slug) ?></code> &bull; Präfix: <code><?= e($sc->codePrefix) ?></code>
                                            <?php if ($sc->isConfidential): ?>
                                                &bull; <span class="badge badge-warning" style="font-size:0.7rem;">Vertraulich</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($profile !== null && !empty($profile->inboundAccountEmail)): ?>
                                            <div><strong><?= e($profile->inboundAccountName ?? $profile->inboundAccountEmail) ?></strong></div>
                                            <small class="text-muted"><?= e($profile->inboundAccountEmail) ?></small>
                                        <?php elseif (!empty($sc->contactEmail)): ?>
                                            <div><span class="text-muted">Kontakt:</span></div>
                                            <small><?= e($sc->contactEmail) ?></small>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">Standard</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($profile !== null && !empty($profile->outboundAccountEmail)): ?>
                                            <div><strong><?= e($profile->outboundAccountName ?? $profile->outboundAccountEmail) ?></strong></div>
                                            <small class="text-muted"><?= e($profile->outboundAccountEmail) ?></small>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">Standard-Absender</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($profile !== null && !empty($profile->senderDisplayName)): ?>
                                            <?= e($profile->senderDisplayName) ?>
                                        <?php else: ?>
                                            <span class="text-muted">Fallback (Global)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($profile !== null && $profile->autoReplyEnabled): ?>
                                            <span class="badge badge-success">Aktiviert</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">Standard</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($profile !== null && (!empty($profile->emailSignatureHtml) || !empty($profile->emailSignatureText))): ?>
                                            <span class="badge badge-permission" title="Individuelle Signatur hinterlegt">Konfiguriert</span>
                                        <?php else: ?>
                                            <span class="text-muted">Global</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <a href="/admin/mail/center-profiles/<?= e($sc->id) ?>/edit" class="btn btn-sm btn-outline">
                                            <?= svg_icon('edit') ?> Bearbeiten
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- ======================================================================= -->
    <!-- TAB 4: WARTESCHLANGE & INGEST                                           -->
    <!-- ======================================================================= -->
    <?php if ($canViewMonitor): ?>
        <div id="tab-queue" class="tab-content <?= $activeTab === 'queue' ? 'active' : '' ?>" style="padding:0 1.5rem 1.5rem;">
            <!-- Alert / Statusbereich -->
            <div id="monitor-alert" style="display:none;margin-bottom:1.5rem;"></div>

            <!-- Top Actions für Warteschlange -->
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem;flex-wrap:wrap;gap:0.75rem;">
                <div>
                    <h3 style="margin:0;font-size:1.15rem;">Versand-Warteschlange &amp; Eingangs-Logs</h3>
                    <div class="text-muted" style="font-size:0.85rem;">Status der SMTP-Versand-Queue und IMAP/Graph-Ingest-Audit</div>
                </div>
                <div style="display:flex;gap:8px;">
                    <?php if ($canManageQueue && $stats->failedCount > 0): ?>
                        <button type="button" class="btn btn-warning btn-sm" id="btn-batch-retry">
                            <?= svg_icon('rotate-ccw', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?>
                            Alle <?= e($stats->failedCount) ?> Fehlerhaften wiederholen
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Filter- & Suchleiste -->
            <div class="card mb-lg" style="padding:1.25rem;background:var(--bg-body,#f8fafc);">
                <form method="GET" action="/admin/mail" style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-end;">
                    <input type="hidden" name="tab" value="queue">
                    <input type="hidden" name="subtab" value="<?= e($queueSubtab) ?>">

                    <div style="flex:1;min-width:220px;">
                        <label for="search" style="font-weight:600;font-size:0.85rem;display:block;margin-bottom:4px;">
                            Suche (Empfänger, Absender, Betreff)
                        </label>
                        <input type="text" name="search" id="search" class="form-control" placeholder="Suchbegriff eingeben..."
                               value="<?= e($search ?? '') ?>" style="width:100%;">
                    </div>

                    <div style="min-width:180px;">
                        <label for="service_center_id" style="font-weight:600;font-size:0.85rem;display:block;margin-bottom:4px;">
                            Service-Center
                        </label>
                        <select name="service_center_id" id="service_center_id" class="form-control" style="width:100%;">
                            <option value="">Alle Service-Center</option>
                            <?php foreach ($allowedCenters as $center): ?>
                                <option value="<?= e($center->id) ?>" <?= ($serviceCenterId === $center->id) ? 'selected' : '' ?>>
                                    <?= e($center->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($queueSubtab === 'queue'): ?>
                        <div style="min-width:160px;">
                            <label for="status" style="font-weight:600;font-size:0.85rem;display:block;margin-bottom:4px;">
                                Queue-Status
                            </label>
                            <select name="status" id="status" class="form-control" style="width:100%;">
                                <option value="">Alle Status</option>
                                <?php foreach (\App\Enums\MailQueueStatus::cases() as $st): ?>
                                    <option value="<?= e($st->value) ?>" <?= ($rawStatus === $st->value) ? 'selected' : '' ?>>
                                        <?= e($st->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php else: ?>
                        <div style="min-width:160px;">
                            <label for="action" style="font-weight:600;font-size:0.85rem;display:block;margin-bottom:4px;">
                                Ingest-Aktion
                            </label>
                            <select name="action" id="action" class="form-control" style="width:100%;">
                                <option value="">Alle Aktionen</option>
                                <option value="ticket_created" <?= ($actionTaken === 'ticket_created') ? 'selected' : '' ?>>Ticket erstellt</option>
                                <option value="comment_added" <?= ($actionTaken === 'comment_added') ? 'selected' : '' ?>>Kommentar ergänzt</option>
                                <option value="suppressed_loop" <?= ($actionTaken === 'suppressed_loop') ? 'selected' : '' ?>>Loop-Schutz</option>
                                <option value="suppressed_rate_limit" <?= ($actionTaken === 'suppressed_rate_limit') ? 'selected' : '' ?>>Rate-Limit</option>
                                <option value="reprocessed" <?= ($actionTaken === 'reprocessed') ? 'selected' : '' ?>>Reprozessiert</option>
                                <option value="ignored_duplicate" <?= ($actionTaken === 'ignored_duplicate') ? 'selected' : '' ?>>Duplikat</option>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div>
                        <button type="submit" class="btn btn-primary">Filtern</button>
                        <a href="/admin/mail?tab=queue&subtab=<?= e($queueSubtab) ?>" class="btn btn-secondary">Zurücksetzen</a>
                    </div>
                </form>
            </div>

            <!-- Unter-Tabs: Ausgehend vs. Eingehend -->
            <div style="display:flex;gap:4px;border-bottom:2px solid var(--border-color,#e2e8f0);margin-bottom:1.5rem;">
                <a href="/admin/mail?tab=queue&subtab=queue<?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?>"
                   style="padding:10px 20px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $queueSubtab === 'queue' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $queueSubtab === 'queue' ? 'var(--primary,#2563eb)' : 'var(--text-color,#475569)' ?>;">
                    Ausgehende Warteschlange
                    <?php if ($queueSubtab === 'queue'): ?>
                        <span class="badge badge-secondary" style="margin-left:6px;"><?= e($totalItems) ?></span>
                    <?php endif; ?>
                </a>
                <a href="/admin/mail?tab=queue&subtab=ingest<?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?>"
                   style="padding:10px 20px;font-weight:600;text-decoration:none;border-bottom:3px solid <?= $queueSubtab === 'ingest' ? 'var(--primary,#2563eb)' : 'transparent' ?>;color:<?= $queueSubtab === 'ingest' ? 'var(--primary,#2563eb)' : 'var(--text-color,#475569)' ?>;">
                    Eingehende Ingest-Logs
                    <?php if ($queueSubtab === 'ingest'): ?>
                        <span class="badge badge-secondary" style="margin-left:6px;"><?= e($totalItems) ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <!-- Tabelle 1: Ausgehende Queue -->
            <?php if ($queueSubtab === 'queue'): ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;border-collapse:collapse;">
                        <thead>
                            <tr>
                                <th>ID &amp; Center</th>
                                <th>Empfänger</th>
                                <th>Betreff</th>
                                <th>Status</th>
                                <th>Versuche</th>
                                <th>Zeitpunkt / Fehler</th>
                                <th style="text-align:right;">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($queueItems)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted" style="padding:3rem;">
                                        Keine E-Mails in der Warteschlange.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($queueItems as $item): ?>
                                    <tr id="queue-row-<?= e($item->id) ?>">
                                        <td>
                                            <strong>#<?= e($item->id) ?></strong>
                                            <div class="text-muted" style="font-size:0.8rem;">
                                                <?= e($item->serviceCenterName ?? 'Standard') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?= e($item->recipientEmail) ?></strong>
                                            <?php if (!empty($item->recipientName)): ?>
                                                <div class="text-muted" style="font-size:0.8rem;"><?= e($item->recipientName) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= e($item->subject) ?></strong>
                                            <div class="text-muted" style="font-size:0.8rem;">
                                                <?php if ($item->ticketId): ?>
                                                    Ticket: <a href="/tickets/<?= e($item->ticketId) ?>">#<?= e($item->ticketNumber ?? $item->ticketId) ?></a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge <?= e($item->status->badgeClass()) ?>">
                                                <?= e($item->status->label()) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <code><?= e($item->attempts) ?> / <?= e($item->maxAttempts) ?></code>
                                        </td>
                                        <td style="max-width:250px;">
                                            <?php if ($item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                <div style="color:#6b7280;font-size:0.85rem;">
                                                    Storniert: <?= $item->cancelledAt !== null ? e(\App\Core\View::formatLocal($item->cancelledAt, 'd.m.Y H:i:s')) : '–' ?>
                                                    <?php if ($item->cancelledByUserName): ?>
                                                        (von <?= e($item->cancelledByUserName) ?>)
                                                    <?php endif; ?>
                                                </div>
                                            <?php elseif ($item->status === \App\Enums\MailQueueStatus::FAILED && !empty($item->lastError)): ?>
                                                <div class="text-danger" style="font-size:0.85rem;word-break:break-word;" title="<?= e($item->lastError) ?>">
                                                    <?= e(function_exists('mb_substr') ? mb_substr($item->lastError, 0, 70) . '...' : substr($item->lastError, 0, 70) . '...') ?>
                                                </div>
                                            <?php elseif ($item->status === \App\Enums\MailQueueStatus::SENT): ?>
                                                <div class="text-muted" style="font-size:0.85rem;">
                                                    Gesendet: <?= $item->sentAt !== null ? e(\App\Core\View::formatLocal($item->sentAt, 'd.m.Y H:i:s')) : '–' ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-muted" style="font-size:0.85rem;">
                                                    Geplant: <?= e(\App\Core\View::formatLocal($item->scheduledAt, 'd.m.Y H:i:s')) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <?php if ($canManageQueue): ?>
                                                <?php if ($item->status === \App\Enums\MailQueueStatus::FAILED || $item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                    <button type="button" class="btn btn-sm btn-primary action-retry-queue" data-id="<?= e($item->id) ?>">
                                                        Wiederholen
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($item->status !== \App\Enums\MailQueueStatus::SENT && $item->status !== \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                    <button type="button" class="btn btn-sm btn-danger action-cancel-queue" data-id="<?= e($item->id) ?>">
                                                        Abbrechen
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-secondary action-details-queue"
                                                    data-id="<?= e($item->id) ?>"
                                                    data-subject="<?= e($item->subject) ?>"
                                                    data-error="<?= e($item->lastError ?? '') ?>"
                                                    data-header="<?= e($item->messageIdHeader) ?>"
                                                    data-body="<?= e($item->bodyText) ?>">
                                                Details
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <!-- Tabelle 2: Ingest Logs -->
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;border-collapse:collapse;">
                        <thead>
                            <tr>
                                <th>ID &amp; Center</th>
                                <th>Absender</th>
                                <th>Betreff</th>
                                <th>Status</th>
                                <th>Grund</th>
                                <th>Ticket</th>
                                <th>Zeitpunkt</th>
                                <th style="text-align:right;">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($ingestLogs)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted" style="padding:3rem;">
                                        Keine Einträge vorhanden.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ingestLogs as $log): ?>
                                    <tr id="ingest-row-<?= e($log->id) ?>">
                                        <td>
                                            <strong>#<?= e($log->id) ?></strong>
                                            <div class="text-muted" style="font-size:0.8rem;">
                                                <?= e($log->serviceCenterName ?? 'Standard') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?= e($log->senderEmail) ?></strong>
                                        </td>
                                        <td>
                                            <strong><?= e($log->subject) ?></strong>
                                            <div class="text-muted" style="font-size:0.75rem;">
                                                <code><?= e($log->messageId) ?></code>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($log->actionTaken === 'ticket_created'): ?>
                                                <span class="badge badge-success">Ticket erstellt</span>
                                            <?php elseif ($log->actionTaken === 'comment_added'): ?>
                                                <span class="badge badge-permission">Kommentar ergänzt</span>
                                            <?php elseif ($log->actionTaken === 'reprocessed'): ?>
                                                <span class="badge badge-primary">Reprozessiert</span>
                                            <?php elseif (str_starts_with($log->actionTaken, 'suppressed_')): ?>
                                                <span class="badge badge-danger">Unterdrückt</span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary"><?= e($log->actionTaken) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-danger" style="max-width:220px;font-size:0.85rem;">
                                            <?= e($log->suppressionReason ?? '—') ?>
                                        </td>
                                        <td>
                                            <?php if ($log->ticketId): ?>
                                                <a href="/tickets/<?= e($log->ticketId) ?>">
                                                    #<?= e($log->ticketNumber ?? $log->ticketId) ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:0.85rem;">
                                            <div><?= e(\App\Core\View::formatLocal($log->processedAt, 'd.m.Y H:i:s')) ?></div>
                                            <?php if ($log->isReprocessed()): ?>
                                                <small style="color:#10b981;">
                                                    Freigegeben <?= $log->reprocessedAt !== null ? e(\App\Core\View::formatLocal($log->reprocessedAt, 'd.m.Y H:i')) : '' ?>
                                                    <?php if ($log->reprocessedByUserName): ?>
                                                        (von <?= e($log->reprocessedByUserName) ?>)
                                                    <?php endif; ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <?php if ($canManageQueue && $log->isSuppressed() && !$log->isReprocessed()): ?>
                                                <button type="button" class="btn btn-sm btn-success action-reprocess-ingest"
                                                        data-id="<?= e($log->id) ?>"
                                                        data-sender="<?= e($log->senderEmail) ?>"
                                                        data-subject="<?= e($log->subject) ?>"
                                                        data-sc="<?= e($log->serviceCenterId ?? '') ?>">
                                                    Als Ticket freigeben
                                                </button>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-secondary action-details-ingest"
                                                    data-id="<?= e($log->id) ?>"
                                                    data-sender="<?= e($log->senderEmail) ?>"
                                                    data-subject="<?= e($log->subject) ?>"
                                                    data-headers="<?= e($log->rawHeaders ?? 'Keine Roh-Header aufgezeichnet.') ?>">
                                                Kopfzeilen
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- Paginierung -->
            <?php if ($totalPages > 1): ?>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1.5rem;flex-wrap:wrap;gap:1rem;">
                    <div class="text-muted" style="font-size:0.85rem;">
                        Seite <?= e($page) ?> von <?= e($totalPages) ?> (Gesamt: <?= e($totalItems) ?>)
                    </div>
                    <div style="display:flex;gap:4px;">
                        <?php if ($page > 1): ?>
                            <a href="/admin/mail?tab=queue&subtab=<?= e($queueSubtab) ?>&page=<?= e($page - 1) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?><?= $rawStatus ? '&status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&action=' . e($actionTaken) : '' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm btn-secondary">&laquo; Vorherige</a>
                        <?php endif; ?>

                        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                            <a href="/admin/mail?tab=queue&subtab=<?= e($queueSubtab) ?>&page=<?= e($p) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?><?= $rawStatus ? '&status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&action=' . e($actionTaken) : '' ?><?= $search ? '&search=' . urlencode($search) : '' ?>"
                               class="btn btn-sm <?= ($p === $page) ? 'btn-primary' : 'btn-secondary' ?>">
                                <?= e($p) ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="/admin/mail?tab=queue&subtab=<?= e($queueSubtab) ?>&page=<?= e($page + 1) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?><?= $rawStatus ? '&status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&action=' . e($actionTaken) : '' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm btn-secondary">Nächste &raquo;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- ======================================================================= -->
    <!-- TAB 5: EINSTELLUNGEN                                                    -->
    <!-- ======================================================================= -->
    <?php if ($canManageMail): ?>
        <div id="tab-settings" class="tab-content <?= $activeTab === 'settings' ? 'active' : '' ?>" style="padding:0 1.5rem 1.5rem;">
            <div style="margin-bottom:1.5rem;">
                <h3 style="margin:0;font-size:1.15rem;">Allgemeine Mailing-Einstellungen</h3>
                <div class="text-muted" style="font-size:0.85rem;">Globale Grenzwerte, Rate-Limits, Standard-Absender und systemweite Fußzeilen</div>
            </div>

            <form method="POST" action="/admin/mail/settings">
                <?= \App\Core\Csrf::tokenField() ?>

                <div class="card mb-lg" style="padding:1.5rem;">
                    <h4 style="margin-top:0;font-size:1.05rem;border-bottom:1px solid var(--border-color,#e2e8f0);padding-bottom:0.75rem;">
                        Schleifenschutz &amp; Limits
                    </h4>

                    <div class="form-group" style="margin-top:1rem;">
                        <label style="font-weight:600;display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" name="loop_protection_enabled" value="1" <?= $globalSettings->loopProtectionEnabled ? 'checked' : '' ?>>
                            Schleifenschutz aktivieren
                        </label>
                        <small class="text-muted" style="display:block;margin-top:2px;">
                            Filtert automatische Antworten (Auto-Submitted, Auto-Reply, OOO) und verhindert E-Mail-Schleifen.
                        </small>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:1.5rem;margin-top:1.25rem;">
                        <div class="form-group">
                            <label for="rate_limit_max_emails" style="font-weight:600;display:block;margin-bottom:4px;">
                                Max. E-Mails pro Absender
                            </label>
                            <input type="number" min="1" max="1000" name="rate_limit_max_emails" id="rate_limit_max_emails" class="form-control" style="width:100%;"
                                   value="<?= e($globalSettings->rateLimitMaxEmails) ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="rate_limit_window_minutes" style="font-weight:600;display:block;margin-bottom:4px;">
                                Zeitfenster (Minuten)
                            </label>
                            <input type="number" min="1" max="1440" name="rate_limit_window_minutes" id="rate_limit_window_minutes" class="form-control" style="width:100%;"
                                   value="<?= e($globalSettings->rateLimitWindowMinutes) ?>" required>
                        </div>
                    </div>
                </div>

                <div class="card mb-lg" style="padding:1.5rem;">
                    <h4 style="margin-top:0;font-size:1.05rem;border-bottom:1px solid var(--border-color,#e2e8f0);padding-bottom:0.75rem;">
                        Dateianhänge
                    </h4>

                    <div class="form-group" style="margin-top:1rem;">
                        <label for="max_attachment_size_mb" style="font-weight:600;display:block;margin-bottom:4px;">
                            Max. Dateigröße je Anhang (MB)
                        </label>
                        <input type="number" min="1" max="100" name="max_attachment_size_mb" id="max_attachment_size_mb" class="form-control" style="width:100%;max-width:320px;"
                               value="<?= e($globalSettings->maxAttachmentSizeMb) ?>" required>
                    </div>
                </div>

                <div class="card mb-lg" style="padding:1.5rem;">
                    <h4 style="margin-top:0;font-size:1.05rem;border-bottom:1px solid var(--border-color,#e2e8f0);padding-bottom:0.75rem;">
                        Standard-Absender &amp; Auto-Reply
                    </h4>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:1.5rem;margin-top:1rem;">
                        <div class="form-group">
                            <label for="fallback_sender_name" style="font-weight:600;display:block;margin-bottom:4px;">
                                Absendername (Fallback)
                            </label>
                            <input type="text" name="fallback_sender_name" id="fallback_sender_name" class="form-control" style="width:100%;"
                                   value="<?= e($globalSettings->fallbackSenderName) ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="fallback_sender_email" style="font-weight:600;display:block;margin-bottom:4px;">
                                Absender-Adresse (Fallback)
                            </label>
                            <input type="email" name="fallback_sender_email" id="fallback_sender_email" class="form-control" style="width:100%;"
                                   value="<?= e($globalSettings->fallbackSenderEmail) ?>" required>
                        </div>
                    </div>

                    <div class="form-group" style="margin-top:1.25rem;">
                        <label style="font-weight:600;display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" name="auto_reply_enabled" value="1" <?= $globalSettings->autoReplyEnabled ? 'checked' : '' ?>>
                            Automatische Eingangsbestätigung standardmäßig aktivieren
                        </label>
                    </div>
                </div>

                <div class="card mb-lg" style="padding:1.5rem;">
                    <h4 style="margin-top:0;font-size:1.05rem;border-bottom:1px solid var(--border-color,#e2e8f0);padding-bottom:0.75rem;">
                        Globaler Disclaimer / Pflichtangaben
                    </h4>

                    <div class="form-group" style="margin-top:1rem;">
                        <label for="global_disclaimer_html" style="font-weight:600;display:block;margin-bottom:4px;">
                            HTML-Signatur / Disclaimer
                        </label>
                        <textarea name="global_disclaimer_html" id="global_disclaimer_html" class="form-control" rows="4" style="width:100%;font-family:monospace;"><?= e($globalSettings->globalDisclaimerHtml ?? '') ?></textarea>
                    </div>

                    <div class="form-group" style="margin-top:1rem;">
                        <label for="global_disclaimer_text" style="font-weight:600;display:block;margin-bottom:4px;">
                            Reiner Text Disclaimer
                        </label>
                        <textarea name="global_disclaimer_text" id="global_disclaimer_text" class="form-control" rows="3" style="width:100%;"><?= e($globalSettings->globalDisclaimerText ?? '') ?></textarea>
                    </div>
                </div>

                <div style="display:flex;justify-content:flex-end;gap:1rem;margin-top:1.5rem;">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Einstellungen speichern
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- ======================================================================= -->
<!-- MODALS & DIALOGE                                                        -->
<!-- ======================================================================= -->

<!-- Modal für Test-E-Mail -->
<div id="modal-test-mail" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:9999;align-items:center;justify-content:center;">
    <div class="card" style="width:100%;max-width:480px;margin:1rem;background:#fff;box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
            <h3 id="modal-test-title" style="margin:0;font-size:1.1rem;">Test-E-Mail</h3>
            <button type="button" id="btn-close-test-modal" style="background:none;border:none;font-size:1.2rem;cursor:pointer;">&times;</button>
        </div>
        <div class="card-body" style="padding:1.25rem;">
            <input type="hidden" id="modal-test-account-id" value="">
            <div class="form-group" style="margin-bottom:1rem;">
                <label for="modal-test-recipient"><strong>Empfänger:</strong></label>
                <input type="email" id="modal-test-recipient" class="form-control" placeholder="ihre-adresse@firma.de" style="width:100%;" required>
            </div>
            <div id="modal-test-feedback" style="display:none;margin-bottom:1rem;"></div>
        </div>
        <div class="card-footer" style="display:flex;justify-content:flex-end;gap:8px;padding:1rem 1.25rem;border-top:1px solid var(--border-color,#e2e8f0);">
            <button type="button" id="btn-cancel-test" class="btn btn-outline">Abbrechen</button>
            <button type="button" id="btn-submit-test-mail" class="btn btn-primary">Senden</button>
        </div>
    </div>
</div>

<!-- Modal für Details / Fehleranzeige in der Queue -->
<div id="modal-details" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:9999;align-items:center;justify-content:center;">
    <div class="card" style="width:90%;max-width:650px;max-height:85vh;overflow-y:auto;padding:1.5rem;background:var(--bg-card,#ffffff);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <h3 id="modal-details-title" style="margin:0;font-size:1.2rem;">Details</h3>
            <button type="button" id="modal-details-close" style="background:none;border:none;font-size:1.5rem;cursor:pointer;">&times;</button>
        </div>
        <div id="modal-details-content" style="white-space:pre-wrap;font-family:monospace;font-size:0.85rem;background:var(--bg-body,#f8fafc);padding:1rem;border-radius:4px;border:1px solid var(--border-color,#e2e8f0);max-height:50vh;overflow-y:auto;"></div>
        <div style="text-align:right;margin-top:1rem;">
            <button type="button" class="btn btn-secondary" id="modal-details-close-btn">Schließen</button>
        </div>
    </div>
</div>

<!-- Modal für Ingest Reprozessieren -->
<div id="modal-reprocess" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:9999;align-items:center;justify-content:center;">
    <div class="card" style="width:90%;max-width:550px;padding:1.5rem;background:var(--bg-card,#ffffff);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <h3 style="margin:0;font-size:1.2rem;">E-Mail als Ticket freigeben</h3>
            <button type="button" id="modal-reprocess-close" style="background:none;border:none;font-size:1.5rem;cursor:pointer;">&times;</button>
        </div>
        <form id="form-reprocess">
            <input type="hidden" id="reprocess-log-id" value="">
            <div class="form-group" style="margin-bottom:1rem;">
                <label style="font-weight:600;display:block;margin-bottom:4px;">Absender &amp; Betreff</label>
                <div id="reprocess-info" style="font-size:0.9rem;padding:8px;background:#f1f5f9;border-radius:4px;"></div>
            </div>
            <div class="form-group" style="margin-bottom:1rem;">
                <label for="reprocess-center-id" style="font-weight:600;display:block;margin-bottom:4px;">Service-Center</label>
                <select id="reprocess-center-id" class="form-control" style="width:100%;">
                    <?php foreach ($allowedCenters as $c): ?>
                        <option value="<?= e($c->id) ?>"><?= e($c->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom:1rem;">
                <label for="reprocess-comment" style="font-weight:600;display:block;margin-bottom:4px;">Notiz (optional)</label>
                <textarea id="reprocess-comment" class="form-control" rows="3" style="width:100%;" placeholder="Optionale interne Notiz..."></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:1.5rem;">
                <button type="button" class="btn btn-secondary" id="modal-reprocess-cancel">Abbrechen</button>
                <button type="submit" class="btn btn-success" id="btn-reprocess-submit">Freigeben</button>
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
function switchMailTab(tabKey) {
    const btn = document.querySelector(`.tab-btn[data-tab="tab-${tabKey}"]`);
    if (btn) {
        btn.click();
    }
}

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

// Interaktionen für Monitor & Queue
document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = '<?= e($csrfToken) ?>';

    const showAlert = (type, msg) => {
        const alertBox = document.getElementById('monitor-alert');
        if (!alertBox) return;
        alertBox.className = 'alert alert-' + type;
        alertBox.textContent = msg;
        alertBox.style.display = 'block';
        window.scrollTo({ top: alertBox.offsetTop - 20, behavior: 'smooth' });
    };

    // Modal Details Setup
    const modalDetails = document.getElementById('modal-details');
    const closeDetails = () => { if (modalDetails) modalDetails.style.display = 'none'; };
    document.getElementById('modal-details-close')?.addEventListener('click', closeDetails);
    document.getElementById('modal-details-close-btn')?.addEventListener('click', closeDetails);

    document.querySelectorAll('.action-details-queue').forEach(btn => {
        btn.addEventListener('click', function() {
            if (!modalDetails) return;
            document.getElementById('modal-details-title').textContent = 'Queue-Details #' + this.dataset.id;
            let content = 'Betreff: ' + this.dataset.subject + '\n\n';
            if (this.dataset.header) content += 'Message-ID: ' + this.dataset.header + '\n\n';
            if (this.dataset.error) content += 'FEHLER:\n' + this.dataset.error + '\n\n';
            content += 'Nachrichtentext:\n' + (this.dataset.body || '(Kein Text vorhanden)');
            document.getElementById('modal-details-content').textContent = content;
            modalDetails.style.display = 'flex';
        });
    });

    document.querySelectorAll('.action-details-ingest').forEach(btn => {
        btn.addEventListener('click', function() {
            if (!modalDetails) return;
            document.getElementById('modal-details-title').textContent = 'Ingest-Header #' + this.dataset.id;
            let content = 'Absender: ' + this.dataset.sender + '\n';
            content += 'Betreff: ' + this.dataset.subject + '\n\n';
            content += 'Roh-Header:\n' + this.dataset.headers;
            document.getElementById('modal-details-content').textContent = content;
            modalDetails.style.display = 'flex';
        });
    });

    // Queue Retry
    document.querySelectorAll('.action-retry-queue').forEach(btn => {
        btn.addEventListener('click', async function() {
            const id = this.dataset.id;
            const ok = window.ServiceAnker?.confirm
                ? await window.ServiceAnker.confirm('E-Mail #' + id + ' erneut senden?', { title: 'E-Mail erneut senden', type: 'primary', confirmText: 'Erneut senden' })
                : confirm('E-Mail #' + id + ' erneut senden?');
            if (!ok) return;
            this.disabled = true;

            try {
                const res = await fetch('/api/admin/mail/queue/' + id + '/retry', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('success', data.data.message);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showAlert('danger', data.error ? data.error.message : 'Fehler beim Wiederholen');
                    this.disabled = false;
                }
            } catch (err) {
                showAlert('danger', 'Netzwerkfehler: ' + err.message);
                this.disabled = false;
            }
        });
    });

    // Queue Cancel
    document.querySelectorAll('.action-cancel-queue').forEach(btn => {
        btn.addEventListener('click', async function() {
            const id = this.dataset.id;
            const ok = window.ServiceAnker?.confirm
                ? await window.ServiceAnker.confirm('Versand für E-Mail #' + id + ' abbrechen?', { title: 'Versand abbrechen', type: 'danger', confirmText: 'Versand abbrechen' })
                : confirm('Versand für E-Mail #' + id + ' abbrechen?');
            if (!ok) return;
            this.disabled = true;

            try {
                const res = await fetch('/api/admin/mail/queue/' + id + '/cancel', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('success', data.data.message);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showAlert('danger', data.error ? data.error.message : 'Fehler beim Abbrechen');
                    this.disabled = false;
                }
            } catch (err) {
                showAlert('danger', 'Netzwerkfehler: ' + err.message);
                this.disabled = false;
            }
        });
    });

    // Batch Retry Failed
    const btnBatchRetry = document.getElementById('btn-batch-retry');
    if (btnBatchRetry) {
        btnBatchRetry.addEventListener('click', async function() {
            const ok = window.ServiceAnker?.confirm
                ? await window.ServiceAnker.confirm('Möchten Sie alle derzeit fehlgeschlagenen E-Mails erneut einreihen?', { title: 'Fehlgeschlagene E-Mails wiederholen', type: 'primary', confirmText: 'Alle erneut einreihen' })
                : confirm('Möchten Sie alle derzeit fehlgeschlagenen E-Mails erneut einreihen?');
            if (!ok) return;
            this.disabled = true;

            try {
                const res = await fetch('/api/admin/mail/queue/retry-failed', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ service_center_id: <?= json_encode($serviceCenterId) ?> })
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('success', data.data.message);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showAlert('danger', data.error ? data.error.message : 'Fehler beim Batch-Retry');
                    this.disabled = false;
                }
            } catch (err) {
                showAlert('danger', 'Netzwerkfehler: ' + err.message);
                this.disabled = false;
            }
        });
    }

    // Modal Ingest Reprocess
    const modalReprocess = document.getElementById('modal-reprocess');
    const closeReprocess = () => { if (modalReprocess) modalReprocess.style.display = 'none'; };
    document.getElementById('modal-reprocess-close')?.addEventListener('click', closeReprocess);
    document.getElementById('modal-reprocess-cancel')?.addEventListener('click', closeReprocess);

    document.querySelectorAll('.action-reprocess-ingest').forEach(btn => {
        btn.addEventListener('click', function() {
            if (!modalReprocess) return;
            document.getElementById('reprocess-log-id').value = this.dataset.id;
            document.getElementById('reprocess-info').textContent = this.dataset.sender + ' - ' + this.dataset.subject;
            if (this.dataset.sc) {
                document.getElementById('reprocess-center-id').value = this.dataset.sc;
            }
            modalReprocess.style.display = 'flex';
        });
    });

    document.getElementById('form-reprocess')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        const id = document.getElementById('reprocess-log-id').value;
        const centerId = document.getElementById('reprocess-center-id').value;
        const comment = document.getElementById('reprocess-comment').value;
        const submitBtn = document.getElementById('btn-reprocess-submit');
        submitBtn.disabled = true;

        try {
            const res = await fetch('/api/admin/mail/ingest/' + id + '/reprocess', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({
                    target_service_center_id: centerId ? parseInt(centerId, 10) : null,
                    custom_comment: comment
                })
            });
            const data = await res.json();
            if (data.success) {
                closeReprocess();
                showAlert('success', data.data.message);
                setTimeout(() => location.reload(), 1000);
            } else {
                showAlert('danger', data.error ? data.error.message : 'Fehler beim Reprozessieren');
                submitBtn.disabled = false;
            }
        } catch (err) {
            showAlert('danger', 'Netzwerkfehler: ' + err.message);
            submitBtn.disabled = false;
        }
    });
});
</script>
<script src="/assets/js/admin-mail-accounts.js"></script>
