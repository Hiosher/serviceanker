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
 * @var bool $canViewTemplates
 * @var array<string, array{categoryKey: string, categoryLabel: string, items: list<array<string, mixed>>}> $templateGroups
 * @var int $templateCount
 * @var ?int $templateScopeCenterId
 */
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="page-toolbar">
        <div class="page-toolbar-right action-group">
            <a href="/admin/mail?tab=<?= e($activeTab) ?>" id="adm-mail-refresh-btn" class="btn btn-outline btn-sm">
                <?= svg_icon('rotate-ccw') ?> Aktualisieren
            </a>
            <?php if ($canManageAccounts): ?>
                <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neues Postfach
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card adm-mail-card-shell mb-lg">
        <div class="adm-mail-tab-nav">
            <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'overview' ? ' active' : '' ?>" data-mail-tab="tab-overview">
                <?= svg_icon('grid') ?> Übersicht
            </button>
            <?php if ($canViewAccounts): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'accounts' ? ' active' : '' ?>" data-mail-tab="tab-accounts">
                    <?= svg_icon('mail') ?> Postfächer
                    <span class="badge badge-neutral"><?= (int) count($accounts) ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canManageMail): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'center-profiles' ? ' active' : '' ?>" data-mail-tab="tab-center-profiles">
                    <?= svg_icon('layers') ?> Service-Center
                    <span class="badge badge-neutral"><?= (int) count($serviceCenters) ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canViewTemplates): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'templates' ? ' active' : '' ?>" data-mail-tab="tab-templates">
                    <?= svg_icon('file-text') ?> Vorlagen
                    <span class="badge badge-neutral"><?= (int) $templateCount ?></span>
                </button>
            <?php endif; ?>
            <?php if ($canViewMonitor): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'queue' ? ' active' : '' ?>" data-mail-tab="tab-queue">
                    <?= svg_icon('hourglass') ?> Warteschlange &amp; Ingest
                    <?php if ($stats->failedCount > 0): ?>
                        <span class="badge badge-danger"><?= (int) $stats->failedCount ?> Fehler</span>
                    <?php endif; ?>
                </button>
            <?php endif; ?>
            <?php if ($canManageMail): ?>
                <button type="button" class="adm-mail-tab-btn<?= $activeTab === 'settings' ? ' active' : '' ?>" data-mail-tab="tab-settings">
                    <?= svg_icon('settings') ?> Einstellungen
                </button>
            <?php endif; ?>
        </div>

        <div id="tab-overview" class="adm-mail-tab-content<?= $activeTab === 'overview' ? ' active' : '' ?>">
            <?php
            $ticketingEnabled    = is_module_enabled(\App\Enums\SystemModule::TICKETING);
            $changeEnabled       = is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT);
            $procurementEnabled  = is_module_enabled(\App\Enums\SystemModule::APP_PROCUREMENT);
            $ingestEnabled       = $ticketingEnabled || $changeEnabled || $procurementEnabled;
            ?>
            <?php if (!$ingestEnabled): ?>
                <div class="alert alert-warning adm-mail-alert-banner">
                    <?= svg_icon('alert-triangle') ?>
                    <div>
                        <strong>E-Mail-Abruf pausiert:</strong> Weder Ticketing, Change Management noch Anwendungsbeschaffung sind aktiv. Der ausgehende E-Mail-Versand für alle anderen Module läuft unverändert weiter.
                    </div>
                </div>
            <?php elseif (!$ticketingEnabled): ?>
                <div class="alert alert-warning adm-mail-alert-banner">
                    <?= svg_icon('alert-triangle') ?>
                    <div>
                        <strong>Modul Ticketing ist deaktiviert:</strong> Es werden keine neuen Tickets erstellt und die Ticket-Nachverarbeitung ist pausiert. Eingehende Antworten für aktive Module (z. B. Change Management / Anwendungsbeschaffung) sowie der ausgehende E-Mail-Versand laufen unverändert weiter.
                    </div>
                </div>
            <?php endif; ?>

            <div class="adm-mail-kpi-grid">
                <div class="card adm-mail-kpi-card adm-mail-kpi-primary">
                    <div class="adm-mail-kpi-label">In Warteschlange</div>
                    <div class="adm-mail-kpi-value"><?= (int) $stats->queuedCount ?></div>
                    <small class="text-muted"><?= (int) $stats->sendingCount ?> im Versand</small>
                </div>

                <div class="card adm-mail-kpi-card adm-mail-kpi-danger">
                    <div class="adm-mail-kpi-label">Fehlgeschlagen</div>
                    <div class="adm-mail-kpi-value adm-mail-kpi-value-danger"><?= (int) $stats->failedCount ?></div>
                    <small class="text-muted"><?= $stats->failedCount > 0 ? 'Prüfung nötig' : 'Keine Übertragungsfehler' ?></small>
                </div>

                <div class="card adm-mail-kpi-card adm-mail-kpi-success">
                    <div class="adm-mail-kpi-label">Versendet (24h)</div>
                    <div class="adm-mail-kpi-value adm-mail-kpi-value-success"><?= (int) $stats->sentCount24h ?></div>
                    <small class="text-muted">Erfolgreich zugestellt</small>
                </div>

                <div class="card adm-mail-kpi-card adm-mail-kpi-revisor">
                    <div class="adm-mail-kpi-label">Empfangen (24h)</div>
                    <div class="adm-mail-kpi-value adm-mail-kpi-value-revisor"><?= (int) $stats->ingestTotal24h ?></div>
                    <small class="text-muted"><?= (int) $stats->ingestSuppressed24h ?> unterdrückt &bull; <?= (int) $stats->ingestCreated24h ?> Tickets</small>
                </div>
            </div>

            <div class="adm-mail-quick-grid">
                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('mail') ?>
                            <h3>E-Mail-Postfächer</h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            <strong><?= (int) count($accounts) ?> Postfächer</strong> eingerichtet (Microsoft Graph &amp; IMAP/SMTP).
                        </p>
                    </div>
                    <?php if ($canViewAccounts): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="accounts">
                                Postfächer verwalten <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('layers') ?>
                            <h3>Service-Center Zuordnung</h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            <strong><?= (int) count($centerProfiles) ?> von <?= (int) count($serviceCenters) ?></strong> Service-Centern mit eigenem Profil und Signatur.
                        </p>
                    </div>
                    <?php if ($canManageMail): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="center-profiles">
                                Matrix öffnen <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('hourglass') ?>
                            <h3>Warteschlange &amp; Ingest</h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            Status: <strong><?= $stats->failedCount > 0 ? (int) $stats->failedCount . ' fehlerhafte E-Mails' : 'Reibungsloser Versand' ?></strong>.
                        </p>
                    </div>
                    <?php if ($canViewMonitor): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="queue">
                                Warteschlange prüfen <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card adm-mail-quick-card">
                    <div>
                        <div class="adm-mail-quick-title">
                            <?= svg_icon('settings') ?>
                            <h3>Globale Einstellungen</h3>
                        </div>
                        <p class="adm-mail-quick-desc">
                            Limit: <?= (int) $globalSettings->rateLimitMaxEmails ?> Mails / <?= (int) $globalSettings->rateLimitWindowMinutes ?> Min.,
                            Anhänge max. <?= (int) $globalSettings->maxAttachmentSizeMb ?> MB, Schleifenschutz <?= $globalSettings->loopProtectionEnabled ? 'aktiv' : 'inaktiv' ?>.
                        </p>
                    </div>
                    <?php if ($canManageMail): ?>
                        <div class="adm-mail-quick-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-switch-mail-tab="settings">
                                Einstellungen anpassen <?= svg_icon('arrow-right') ?>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($canViewAccounts): ?>
            <div id="tab-accounts" class="adm-mail-tab-content<?= $activeTab === 'accounts' ? ' active' : '' ?>">
                <div id="mail-accounts-alert" class="adm-mail-feedback d-none"></div>

                <div class="adm-mail-section-toolbar">
                    <h3>Konfigurierte E-Mail-Postfächer</h3>
                    <?php if ($canManageAccounts): ?>
                        <a href="/admin/mail-accounts/create" class="btn btn-secondary btn-sm">
                            <?= svg_icon('plus') ?> Postfach hinzufügen
                        </a>
                    <?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Postfach</th>
                                <th>Anbindung</th>
                                <th>Service-Center</th>
                                <th>Kategorie</th>
                                <th>Status</th>
                                <th>Letzter Abruf</th>
                                <th class="text-right">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($accounts)): ?>
                                <tr>
                                    <td colspan="7" class="empty-cell">Keine E-Mail-Postfächer vorhanden.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($accounts as $acc): ?>
                                    <tr>
                                        <td>
                                            <div class="adm-mail-badge-row">
                                                <strong><?= e($acc->name) ?></strong>
                                                <?php if ($acc->isDefaultOutbound): ?>
                                                    <span class="badge badge-success" title="Standard-Absender für ausgehende E-Mails">Standard</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-mono adm-mail-meta"><?= e($acc->emailAddress) ?></div>
                                            <div class="adm-mail-meta-xs">Absender: &bdquo;<?= e($acc->fromName) ?>&ldquo;</div>
                                        </td>
                                        <td>
                                            <?php if ($acc->providerType->isMsGraph()): ?>
                                                <span class="badge badge-info">MS Graph</span>
                                                <div class="text-mono adm-mail-meta-xs">Ordner: <?= e($acc->graphFolder) ?></div>
                                            <?php else: ?>
                                                <span class="badge badge-neutral">IMAP / SMTP</span>
                                                <div class="text-mono adm-mail-meta-xs"><?= e($acc->imapHost ?? '–') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= e($acc->serviceCenterName ?? ('Center #' . (int) $acc->targetServiceCenterId)) ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge badge-neutral"><?= e($acc->defaultCategory) ?></span>
                                        </td>
                                        <td>
                                            <div class="adm-mail-badge-row">
                                                <?php if ($acc->isIngestEnabled): ?>
                                                    <span class="badge badge-success" title="Eingehende E-Mails werden abgerufen">Eingehend aktiv</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger" title="Abruf pausiert">Eingehend inaktiv</span>
                                                <?php endif; ?>

                                                <?php if ($acc->isOutboundEnabled): ?>
                                                    <span class="badge badge-success" title="Für Antworten aktiv">Ausgehend aktiv</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger" title="Versand pausiert">Ausgehend inaktiv</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($acc->importAttachments): ?>
                                                <div class="adm-mail-meta-xs">Anhänge aktiv</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($acc->lastPolledAt !== null): ?>
                                                <div class="text-mono"><?= e(\App\Core\View::formatLocal($acc->lastPolledAt, 'd.m.Y H:i:s')) ?></div>
                                                <?php if ($acc->lastPollStatus !== null): ?>
                                                    <span class="badge <?= e($acc->lastPollStatus->badgeClass()) ?>">
                                                        <?= e($acc->lastPollStatus->label()) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($acc->lastPollMessage)): ?>
                                                    <div class="adm-mail-truncate" title="<?= e($acc->lastPollMessage) ?>">
                                                        <?= e($acc->lastPollMessage) ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">Nie</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="adm-mail-actions-cell">
                                            <?php if ($canManageAccounts): ?>
                                                <div class="action-group">
                                                    <button type="button" class="btn btn-sm btn-outline btn-poll-now" data-account-id="<?= (int) $acc->id ?>" title="<?= $ingestEnabled ? 'Sofort abrufen' : 'E-Mail-Abruf pausiert (kein empfangsfähiges Modul aktiv)' ?>"<?= !$ingestEnabled ? ' disabled' : '' ?>>
                                                        Abrufen
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline btn-send-test" data-account-id="<?= (int) $acc->id ?>" data-account-name="<?= e($acc->name) ?>" title="Test-E-Mail senden">
                                                        Test
                                                    </button>
                                                    <a href="/admin/mail-accounts/<?= (int) $acc->id ?>/edit" class="btn btn-sm btn-outline" title="Bearbeiten">
                                                        <?= svg_icon('edit') ?>
                                                    </a>
                                                    <form action="/admin/mail-accounts/<?= (int) $acc->id ?>/delete" method="POST" class="inline-form"
                                                          data-confirm="Möchtest du das Postfach &bdquo;<?= e($acc->name) ?>&ldquo; wirklich löschen?"
                                                          data-confirm-title="Postfach löschen"
                                                          data-confirm-type="danger"
                                                          data-confirm-btn="Löschen">
                                                        <?= \App\Core\Csrf::tokenField() ?>
                                                        <button type="submit" class="btn btn-sm btn-outline text-danger" title="Löschen">
                                                            <?= svg_icon('trash') ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted">Nur Lesen</span>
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

        <?php if ($canManageMail): ?>
            <div id="tab-center-profiles" class="adm-mail-tab-content<?= $activeTab === 'center-profiles' ? ' active' : '' ?>">
                <div class="adm-mail-section-toolbar">
                    <h3>Service-Center Postfach-Matrix</h3>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Service-Center</th>
                                <th>Eingehend</th>
                                <th>Ausgehend</th>
                                <th>Absendername</th>
                                <th>Eingangsbestätigung</th>
                                <th>Signatur</th>
                                <th class="text-right">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($serviceCenters)): ?>
                                <tr>
                                    <td colspan="7" class="empty-cell">Keine Service-Center vorhanden.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <?php $profile = $profilesByCenterId[$sc->id] ?? null; ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($sc->name) ?></strong>
                                            <div class="adm-mail-meta">
                                                Kennung: <code><?= e($sc->slug) ?></code> &bull; Präfix: <code><?= e($sc->codePrefix) ?></code>
                                                <?php if ($sc->isConfidential): ?>
                                                    &bull; <span class="badge badge-warning">Vertraulich</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && !empty($profile->inboundAccountEmail)): ?>
                                                <div><strong><?= e($profile->inboundAccountName ?? $profile->inboundAccountEmail) ?></strong></div>
                                                <div class="adm-mail-meta text-mono"><?= e($profile->inboundAccountEmail) ?></div>
                                            <?php elseif (!empty($sc->contactEmail)): ?>
                                                <div class="text-muted">Kontaktadresse</div>
                                                <div class="adm-mail-meta text-mono"><?= e($sc->contactEmail) ?></div>
                                            <?php else: ?>
                                                <span class="badge badge-neutral">Standard</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && !empty($profile->outboundAccountEmail)): ?>
                                                <div><strong><?= e($profile->outboundAccountName ?? $profile->outboundAccountEmail) ?></strong></div>
                                                <div class="adm-mail-meta text-mono"><?= e($profile->outboundAccountEmail) ?></div>
                                            <?php else: ?>
                                                <span class="badge badge-neutral">Standard-Absender</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && !empty($profile->senderDisplayName)): ?>
                                                <?= e($profile->senderDisplayName) ?>
                                            <?php else: ?>
                                                <span class="text-muted">Standard (Global)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && $profile->autoReplyEnabled): ?>
                                                <span class="badge badge-success">Aktiviert</span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral">Standard</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($profile !== null && (!empty($profile->emailSignatureHtml) || !empty($profile->emailSignatureText))): ?>
                                                <span class="badge badge-info" title="Individuelle Signatur hinterlegt">Eingerichtet</span>
                                            <?php else: ?>
                                                <span class="text-muted">Global</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="adm-mail-actions-cell">
                                            <a href="/admin/mail/center-profiles/<?= (int) $sc->id ?>/edit" class="btn btn-sm btn-outline">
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

        <?php if ($canViewMonitor): ?>
            <div id="tab-queue" class="adm-mail-tab-content<?= $activeTab === 'queue' ? ' active' : '' ?>">
                <div id="monitor-alert" class="adm-mail-feedback d-none"></div>

                <div class="adm-mail-section-toolbar">
                    <h3>Versand-Warteschlange &amp; Eingangsprotokoll</h3>
                    <div class="action-group">
                        <?php if ($canManageQueue && $stats->failedCount > 0): ?>
                            <button type="button" class="btn btn-secondary btn-sm" id="btn-batch-retry" data-service-center-id="<?= e((string) ($serviceCenterId ?? '')) ?>">
                                <?= svg_icon('rotate-ccw') ?> Alle <?= (int) $stats->failedCount ?> Fehlerhaften wiederholen
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $hasMailFilters = !empty($search) || $serviceCenterId !== null || $rawStatus !== '' || $actionTaken !== '';
                ?>
                <div class="card filter-card mb-lg">
                    <form method="GET" action="/admin/mail" class="filter-bar">
                        <input type="hidden" name="tab" value="queue">
                        <input type="hidden" name="subtab" value="<?= e($queueSubtab) ?>">

                        <div class="form-group filter-field-search">
                            <label for="search">Suche (Empfänger, Absender, Betreff)</label>
                            <input type="text" name="search" id="search" class="form-control form-control-sm" placeholder="Suchbegriff eingeben…"
                                   value="<?= e($search ?? '') ?>">
                        </div>

                        <div class="form-group filter-field">
                            <label for="service_center_id">Service-Center</label>
                            <select name="service_center_id" id="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                                <option value="">Alle Service-Center</option>
                                <?php foreach ($allowedCenters as $center): ?>
                                    <option value="<?= (int) $center->id ?>" <?= ($serviceCenterId === $center->id) ? 'selected' : '' ?>>
                                        <?= e($center->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ($queueSubtab === 'queue'): ?>
                            <div class="form-group filter-field">
                                <label for="status">Status</label>
                                <select name="status" id="status" class="form-control form-control-sm" data-submit-on-change="true">
                                    <option value="">Alle Status</option>
                                    <?php foreach (\App\Enums\MailQueueStatus::cases() as $st): ?>
                                        <option value="<?= e($st->value) ?>" <?= ($rawStatus === $st->value) ? 'selected' : '' ?>>
                                            <?= e($st->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php else: ?>
                            <div class="form-group filter-field">
                                <label for="action">Aktion</label>
                                <select name="action" id="action" class="form-control form-control-sm" data-submit-on-change="true">
                                    <option value="">Alle Aktionen</option>
                                    <option value="ticket_created" <?= ($actionTaken === 'ticket_created') ? 'selected' : '' ?>>Ticket erstellt</option>
                                    <option value="comment_added" <?= ($actionTaken === 'comment_added') ? 'selected' : '' ?>>Kommentar ergänzt</option>
                                    <option value="commented_change" <?= ($actionTaken === 'commented_change') ? 'selected' : '' ?>>Change zugeordnet</option>
                                    <option value="commented_procurement" <?= ($actionTaken === 'commented_procurement') ? 'selected' : '' ?>>Beschaffung zugeordnet</option>
                                    <option value="suppressed_loop" <?= ($actionTaken === 'suppressed_loop') ? 'selected' : '' ?>>Schleifenschutz</option>
                                    <option value="suppressed_rate_limit" <?= ($actionTaken === 'suppressed_rate_limit') ? 'selected' : '' ?>>Limit erreicht</option>
                                    <option value="reprocessed" <?= ($actionTaken === 'reprocessed') ? 'selected' : '' ?>>Freigegeben</option>
                                    <option value="ignored_duplicate" <?= ($actionTaken === 'ignored_duplicate') ? 'selected' : '' ?>>Duplikat</option>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="filter-actions">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
                            <?php if ($hasMailFilters): ?>
                                <a href="/admin/mail?tab=queue&amp;subtab=<?= e($queueSubtab) ?>" class="btn btn-outline btn-sm">Zurücksetzen</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="adm-mail-subtab-nav">
                    <a href="/admin/mail?tab=queue&amp;subtab=queue<?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?>"
                       class="adm-mail-tab-btn<?= $queueSubtab === 'queue' ? ' active' : '' ?>">
                        Ausgehende Warteschlange
                        <?php if ($queueSubtab === 'queue'): ?>
                            <span class="badge badge-neutral"><?= (int) $totalItems ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="/admin/mail?tab=queue&amp;subtab=ingest<?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?>"
                       class="adm-mail-tab-btn<?= $queueSubtab === 'ingest' ? ' active' : '' ?>">
                        Eingehendes Protokoll
                        <?php if ($queueSubtab === 'ingest'): ?>
                            <span class="badge badge-neutral"><?= (int) $totalItems ?></span>
                        <?php endif; ?>
                    </a>
                </div>

                <?php if ($queueSubtab === 'queue'): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID &amp; Center</th>
                                    <th>Empfänger</th>
                                    <th>Betreff</th>
                                    <th>Status</th>
                                    <th>Versuche</th>
                                    <th>Zeitpunkt / Fehler</th>
                                    <th class="text-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($queueItems)): ?>
                                    <tr>
                                        <td colspan="7" class="empty-cell">Keine E-Mails in der Warteschlange.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($queueItems as $item): ?>
                                        <?php
                                        $queueBadgeClass = match ($item->status) {
                                            \App\Enums\MailQueueStatus::QUEUED    => 'badge-info',
                                            \App\Enums\MailQueueStatus::SENDING   => 'badge-warning',
                                            \App\Enums\MailQueueStatus::SENT      => 'badge-success',
                                            \App\Enums\MailQueueStatus::FAILED    => 'badge-danger',
                                            \App\Enums\MailQueueStatus::CANCELLED => 'badge-neutral',
                                        };
                                        ?>
                                        <tr id="queue-row-<?= (int) $item->id ?>">
                                            <td>
                                                <strong class="text-mono">#<?= (int) $item->id ?></strong>
                                                <div class="adm-mail-meta"><?= e($item->serviceCenterName ?? 'Standard') ?></div>
                                            </td>
                                            <td>
                                                <strong><?= e($item->recipientEmail) ?></strong>
                                                <?php if (!empty($item->recipientName)): ?>
                                                    <div class="adm-mail-meta"><?= e($item->recipientName) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?= e($item->subject) ?></strong>
                                                <?php if ($item->ticketId): ?>
                                                    <div class="adm-mail-meta">
                                                        Ticket: <a href="/tickets/<?= (int) $item->ticketId ?>">#<?= e((string) ($item->ticketNumber ?? $item->ticketId)) ?></a>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $queueBadgeClass ?>"><?= e($item->status->label()) ?></span>
                                            </td>
                                            <td>
                                                <code><?= (int) $item->attempts ?> / <?= (int) $item->maxAttempts ?></code>
                                            </td>
                                            <td>
                                                <?php if ($item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                    <div class="adm-mail-meta">
                                                        Storniert: <?= $item->cancelledAt !== null ? e(\App\Core\View::formatLocal($item->cancelledAt, 'd.m.Y H:i:s')) : '–' ?>
                                                        <?php if ($item->cancelledByUserName): ?>
                                                            (von <?= e($item->cancelledByUserName) ?>)
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($item->status === \App\Enums\MailQueueStatus::FAILED && !empty($item->lastError)): ?>
                                                    <div class="adm-mail-error-snippet" title="<?= e($item->lastError) ?>">
                                                        <?= e(function_exists('mb_substr') ? mb_substr($item->lastError, 0, 70) . '...' : substr($item->lastError, 0, 70) . '...') ?>
                                                    </div>
                                                <?php elseif ($item->status === \App\Enums\MailQueueStatus::SENT): ?>
                                                    <div class="adm-mail-meta">
                                                        Gesendet: <?= $item->sentAt !== null ? e(\App\Core\View::formatLocal($item->sentAt, 'd.m.Y H:i:s')) : '–' ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="adm-mail-meta">
                                                        Geplant: <?= e(\App\Core\View::formatLocal($item->scheduledAt, 'd.m.Y H:i:s')) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="adm-mail-actions-cell">
                                                <div class="action-group">
                                                    <?php if ($canManageQueue): ?>
                                                        <?php if ($item->status === \App\Enums\MailQueueStatus::FAILED || $item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                            <button type="button" class="btn btn-sm btn-secondary action-retry-queue" data-id="<?= (int) $item->id ?>">
                                                                Wiederholen
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($item->status !== \App\Enums\MailQueueStatus::SENT && $item->status !== \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                            <button type="button" class="btn btn-sm btn-danger action-cancel-queue" data-id="<?= (int) $item->id ?>">
                                                                Abbrechen
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-sm btn-outline action-details-queue"
                                                            data-id="<?= (int) $item->id ?>"
                                                            data-subject="<?= e($item->subject) ?>"
                                                            data-error="<?= e($item->lastError ?? '') ?>"
                                                            data-header="<?= e($item->messageIdHeader) ?>"
                                                            data-body="<?= e($item->bodyText) ?>">
                                                        Details
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID &amp; Center</th>
                                    <th>Absender</th>
                                    <th>Betreff</th>
                                    <th>Status</th>
                                    <th>Grund</th>
                                    <th>Ticket</th>
                                    <th>Zeitpunkt</th>
                                    <th class="text-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($ingestLogs)): ?>
                                    <tr>
                                        <td colspan="8" class="empty-cell">Keine Einträge vorhanden.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($ingestLogs as $log): ?>
                                        <tr id="ingest-row-<?= (int) $log->id ?>">
                                            <td>
                                                <strong class="text-mono">#<?= (int) $log->id ?></strong>
                                                <div class="adm-mail-meta"><?= e($log->serviceCenterName ?? 'Standard') ?></div>
                                            </td>
                                            <td>
                                                <strong><?= e($log->senderEmail) ?></strong>
                                            </td>
                                            <td>
                                                <strong><?= e($log->subject) ?></strong>
                                                <div class="adm-mail-meta-xs"><code><?= e($log->messageId) ?></code></div>
                                            </td>
                                            <td>
                                                <?php if ($log->actionTaken === 'ticket_created'): ?>
                                                    <span class="badge badge-success">Ticket erstellt</span>
                                                <?php elseif ($log->actionTaken === 'comment_added'): ?>
                                                    <span class="badge badge-info">Kommentar ergänzt</span>
                                                <?php elseif ($log->actionTaken === 'commented_change'): ?>
                                                    <span class="badge badge-info">Change zugeordnet</span>
                                                <?php elseif ($log->actionTaken === 'commented_procurement'): ?>
                                                    <span class="badge badge-info">Beschaffung zugeordnet</span>
                                                <?php elseif ($log->actionTaken === 'reprocessed'): ?>
                                                    <span class="badge badge-primary">Freigegeben</span>
                                                <?php elseif (str_starts_with($log->actionTaken, 'suppressed_')): ?>
                                                    <span class="badge badge-danger">Unterdrückt</span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral"><?= e($log->actionTaken) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="adm-mail-reason-cell">
                                                <?= e($log->suppressionReason ?? '–') ?>
                                            </td>
                                            <td>
                                                <?php if ($log->ticketId): ?>
                                                    <a href="/tickets/<?= (int) $log->ticketId ?>" class="text-mono">
                                                        #<?= e((string) ($log->ticketNumber ?? $log->ticketId)) ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">–</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="text-mono"><?= e(\App\Core\View::formatLocal($log->processedAt, 'd.m.Y H:i:s')) ?></div>
                                                <?php if ($log->isReprocessed()): ?>
                                                    <div class="adm-mail-meta-xs text-success">
                                                        Freigegeben <?= $log->reprocessedAt !== null ? e(\App\Core\View::formatLocal($log->reprocessedAt, 'd.m.Y H:i')) : '' ?>
                                                        <?php if ($log->reprocessedByUserName): ?>
                                                            (von <?= e($log->reprocessedByUserName) ?>)
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="adm-mail-actions-cell">
                                                <div class="action-group">
                                                    <?php if ($canManageQueue && $log->isSuppressed() && !$log->isReprocessed()): ?>
                                                        <button type="button" class="btn btn-sm btn-secondary action-reprocess-ingest"
                                                                data-id="<?= (int) $log->id ?>"
                                                                data-sender="<?= e($log->senderEmail) ?>"
                                                                data-subject="<?= e($log->subject) ?>"
                                                                data-sc="<?= e((string) ($log->serviceCenterId ?? '')) ?>"
                                                                title="<?= $ticketingEnabled ? 'Unterdrückte E-Mail manuell als Ticket freigeben' : 'Ticket-Freigabe pausiert (Modul Ticketing deaktiviert)' ?>"<?= !$ticketingEnabled ? ' disabled' : '' ?>>
                                                            Als Ticket freigeben
                                                        </button>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-sm btn-outline action-details-ingest"
                                                            data-id="<?= (int) $log->id ?>"
                                                            data-sender="<?= e($log->senderEmail) ?>"
                                                            data-subject="<?= e($log->subject) ?>"
                                                            data-headers="<?= e($log->rawHeaders ?? 'Keine Roh-Header aufgezeichnet.') ?>">
                                                        Kopfzeilen
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($totalPages > 1): ?>
                    <div class="adm-mail-pagination">
                        <div class="adm-mail-meta">
                            Seite <?= (int) $page ?> von <?= (int) $totalPages ?> (Gesamt: <?= (int) $totalItems ?>)
                        </div>
                        <div class="adm-mail-page-links">
                            <?php if ($page > 1): ?>
                                <a href="/admin/mail?tab=queue&amp;subtab=<?= e($queueSubtab) ?>&amp;page=<?= (int) ($page - 1) ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?><?= $rawStatus ? '&amp;status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&amp;action=' . e($actionTaken) : '' ?><?= $search ? '&amp;search=' . e(urlencode($search)) : '' ?>" class="btn btn-sm btn-secondary">
                                    <?= svg_icon('chevron-left') ?> Vorherige
                                </a>
                            <?php endif; ?>

                            <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                                <a href="/admin/mail?tab=queue&amp;subtab=<?= e($queueSubtab) ?>&amp;page=<?= (int) $p ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?><?= $rawStatus ? '&amp;status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&amp;action=' . e($actionTaken) : '' ?><?= $search ? '&amp;search=' . e(urlencode($search)) : '' ?>"
                                   class="btn btn-sm btn-secondary<?= ($p === $page) ? ' adm-mail-page-active' : '' ?>">
                                    <?= (int) $p ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <a href="/admin/mail?tab=queue&amp;subtab=<?= e($queueSubtab) ?>&amp;page=<?= (int) ($page + 1) ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?><?= $rawStatus ? '&amp;status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&amp;action=' . e($actionTaken) : '' ?><?= $search ? '&amp;search=' . e(urlencode($search)) : '' ?>" class="btn btn-sm btn-secondary">
                                    Nächste <?= svg_icon('chevron-right') ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($canManageMail): ?>
            <div id="tab-settings" class="adm-mail-tab-content<?= $activeTab === 'settings' ? ' active' : '' ?>">
                <div class="adm-mail-section-toolbar">
                    <h3>Allgemeine Mailing-Einstellungen</h3>
                </div>

                <form method="POST" action="/admin/mail/settings">
                    <?= \App\Core\Csrf::tokenField() ?>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2>Schleifenschutz &amp; Limits</h2>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="adm-mail-check-label">
                                    <input type="checkbox" name="loop_protection_enabled" value="1" <?= $globalSettings->loopProtectionEnabled ? 'checked' : '' ?>>
                                    <span>Schleifenschutz aktivieren (Auto-Submitted / Abwesenheitsnotizen filtern)</span>
                                </label>
                            </div>

                            <div class="adm-mail-form-grid-2">
                                <div class="form-group mb-0">
                                    <label for="rate_limit_max_emails">Max. E-Mails pro Absender *</label>
                                    <input type="number" min="1" max="1000" name="rate_limit_max_emails" id="rate_limit_max_emails" class="form-control"
                                           value="<?= (int) $globalSettings->rateLimitMaxEmails ?>" required>
                                </div>

                                <div class="form-group mb-0">
                                    <label for="rate_limit_window_minutes">Zeitfenster (Minuten) *</label>
                                    <input type="number" min="1" max="1440" name="rate_limit_window_minutes" id="rate_limit_window_minutes" class="form-control"
                                           value="<?= (int) $globalSettings->rateLimitWindowMinutes ?>" required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2>Dateianhänge</h2>
                        </div>
                        <div class="card-body">
                            <div class="form-group mb-0">
                                <label for="max_attachment_size_mb">Max. Dateigröße je Anhang (MB) *</label>
                                <input type="number" min="1" max="100" name="max_attachment_size_mb" id="max_attachment_size_mb" class="form-control adm-mail-narrow-input"
                                       value="<?= (int) $globalSettings->maxAttachmentSizeMb ?>" required>
                                <small class="text-muted">Zulässiger Bereich: 1 bis 100 MB</small>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2>Standard-Absender &amp; Eingangsbestätigung</h2>
                        </div>
                        <div class="card-body">
                            <div class="adm-mail-form-grid-2">
                                <div class="form-group">
                                    <label for="fallback_sender_name">Absendername (Standard) *</label>
                                    <input type="text" name="fallback_sender_name" id="fallback_sender_name" class="form-control"
                                           value="<?= e($globalSettings->fallbackSenderName) ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="fallback_sender_email">Absender-Adresse (Standard) *</label>
                                    <input type="email" name="fallback_sender_email" id="fallback_sender_email" class="form-control"
                                           value="<?= e($globalSettings->fallbackSenderEmail) ?>" required>
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <label class="adm-mail-check-label">
                                    <input type="checkbox" name="auto_reply_enabled" value="1" <?= $globalSettings->autoReplyEnabled ? 'checked' : '' ?>>
                                    <span>Automatische Eingangsbestätigung standardmäßig aktivieren</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-lg">
                        <div class="card-header">
                            <h2>Systemweite Fußzeile &amp; Pflichtangaben</h2>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="global_disclaimer_html">HTML-Fußzeile</label>
                                <textarea name="global_disclaimer_html" id="global_disclaimer_html" class="form-control text-mono" rows="4"><?= e($globalSettings->globalDisclaimerHtml ?? '') ?></textarea>
                            </div>

                            <div class="form-group mb-0">
                                <label for="global_disclaimer_text">Text-Fußzeile</label>
                                <textarea name="global_disclaimer_text" id="global_disclaimer_text" class="form-control text-mono" rows="3"><?= e($globalSettings->globalDisclaimerText ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-secondary">
                            <?= svg_icon('save') ?> Einstellungen speichern
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($canViewTemplates): ?>
            <div id="tab-templates" class="adm-mail-tab-content<?= $activeTab === 'templates' ? ' active' : '' ?>">
                <div class="adm-mail-template-toolbar">
                    <form method="GET" action="/admin/mail" class="adm-mail-template-scope-form">
                        <input type="hidden" name="tab" value="templates">
                        <label for="tpl-scope-select" class="adm-mail-template-scope-label">Geltungsbereich:</label>
                        <select name="tpl_sc" id="tpl-scope-select" class="form-control form-control-sm" data-template-scope-select>
                            <option value="" <?= $templateScopeCenterId === null ? 'selected' : '' ?>>Global (Systemstandard)</option>
                            <?php foreach ($allowedCenters as $center): ?>
                                <option value="<?= (int) $center->id ?>" <?= $templateScopeCenterId === $center->id ? 'selected' : '' ?>>
                                    Service-Center: <?= e($center->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-outline btn-sm">Anzeigen</button>
                    </form>
                </div>

                <?php if ($templateGroups === []): ?>
                    <div class="card">
                        <div class="card-body">
                            <p class="text-muted mb-0">Für die aktuelle Modul- und Geltungsbereichs-Auswahl sind keine E-Mail-Vorlagen verfügbar.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($templateGroups as $group): ?>
                        <div class="card mb-lg">
                            <div class="card-header">
                                <h2><?= e($group['categoryLabel']) ?></h2>
                                <span class="badge badge-neutral"><?= (int) count($group['items']) ?></span>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Vorlage &amp; Ereignis</th>
                                                <th>Betreff-Vorlage</th>
                                                <th>Herkunft</th>
                                                <th>Versand</th>
                                                <th class="text-right">Aktion</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($group['items'] as $item): ?>
                                                <?php
                                                /** @var \App\Enums\SystemEmailTemplate $tplEnum */
                                                $tplEnum = $item['template'];
                                                $tplSource = (string) $item['source'];
                                                $tplActive = (bool) $item['isActive'];
                                                $editHref = '/admin/mail/templates/' . rawurlencode($tplEnum->value) . '/edit'
                                                    . ($templateScopeCenterId !== null ? '?sc=' . (int) $templateScopeCenterId : '');
                                                $canEditRow = $canManageMail && ($userRole !== 'teamlead' || $templateScopeCenterId !== null);
                                                ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= e($tplEnum->label()) ?></strong>
                                                        <div class="adm-mail-template-meta">
                                                            <code><?= e($tplEnum->value) ?></code>
                                                            <?php if ($tplEnum->isMandatory()): ?>
                                                                <span class="badge badge-info">Pflicht</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td class="text-mono adm-mail-template-subject-cell">
                                                        <?= e((string) $item['subjectTemplate']) ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($tplSource === 'center_override'): ?>
                                                            <span class="badge badge-info">Service-Center</span>
                                                        <?php elseif ($tplSource === 'global_custom'): ?>
                                                            <span class="badge badge-success">Global angepasst</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-neutral">Systemstandard</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($tplActive): ?>
                                                            <span class="badge badge-success">Aktiv</span>
                                                        <?php else: ?>
                                                            <span class="badge badge-warning">Pausiert</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-right">
                                                        <a href="<?= e($editHref) ?>" class="btn btn-outline btn-sm">
                                                            <?= svg_icon($canEditRow ? 'edit' : 'eye') ?>
                                                            <?= $canEditRow ? 'Bearbeiten' : 'Ansehen' ?>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div id="modal-test-mail" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-test-title">
        <div class="adm-mail-modal-card">
            <div class="adm-mail-modal-header">
                <h3 id="modal-test-title">Test-E-Mail senden</h3>
                <button type="button" class="btn btn-ghost btn-sm" id="btn-close-test-modal" data-adm-mail-modal-close aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <form id="form-test-mail">
                <div class="adm-mail-modal-body">
                    <input type="hidden" id="modal-test-account-id" value="">
                    <div class="form-group mb-0">
                        <label for="modal-test-recipient">Empfänger *</label>
                        <input type="email" id="modal-test-recipient" class="form-control" placeholder="deine-adresse@firma.de" required>
                    </div>
                    <div id="modal-test-feedback" class="adm-mail-feedback d-none"></div>
                </div>
                <div class="adm-mail-modal-footer">
                    <button type="button" id="btn-cancel-test" class="btn btn-outline btn-sm" data-adm-mail-modal-close>Abbrechen</button>
                    <button type="submit" id="btn-submit-test-mail" class="btn btn-secondary btn-sm">
                        <?= svg_icon('send') ?> Senden
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="modal-details" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-details-title">
        <div class="adm-mail-modal-card adm-mail-modal-card-lg">
            <div class="adm-mail-modal-header">
                <h3 id="modal-details-title">Details</h3>
                <button type="button" class="btn btn-ghost btn-sm" id="modal-details-close" data-adm-mail-modal-close aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="adm-mail-modal-body">
                <pre id="modal-details-content" class="adm-mail-pre"></pre>
            </div>
            <div class="adm-mail-modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" id="modal-details-close-btn" data-adm-mail-modal-close>Schließen</button>
            </div>
        </div>
    </div>

    <div id="modal-reprocess" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-reprocess-title">
        <div class="adm-mail-modal-card">
            <div class="adm-mail-modal-header">
                <h3 id="modal-reprocess-title">E-Mail als Ticket freigeben</h3>
                <button type="button" class="btn btn-ghost btn-sm" id="modal-reprocess-close" data-adm-mail-modal-close aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <form id="form-reprocess">
                <div class="adm-mail-modal-body">
                    <input type="hidden" id="reprocess-log-id" value="">
                    <div class="form-group">
                        <label>Absender &amp; Betreff</label>
                        <div id="reprocess-info" class="adm-mail-info-pill"></div>
                    </div>
                    <div class="form-group">
                        <label for="reprocess-center-id">Service-Center</label>
                        <select id="reprocess-center-id" class="form-control">
                            <?php foreach ($allowedCenters as $c): ?>
                                <option value="<?= (int) $c->id ?>"><?= e($c->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label for="reprocess-comment">Notiz (optional)</label>
                        <textarea id="reprocess-comment" class="form-control" rows="3" placeholder="Optionale interne Notiz..."></textarea>
                    </div>
                </div>
                <div class="adm-mail-modal-footer">
                    <button type="button" class="btn btn-outline btn-sm" id="modal-reprocess-cancel" data-adm-mail-modal-close>Abbrechen</button>
                    <button type="submit" class="btn btn-secondary btn-sm" id="btn-reprocess-submit">Freigeben</button>
                </div>
            </form>
        </div>
    </div>
</div>
