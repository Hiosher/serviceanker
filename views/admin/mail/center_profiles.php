<?php
/**
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var array<int, \App\Models\MailCenterProfile> $profilesByCenterId
 * @var list<\App\Models\MailAccount> $accounts
 */

$canManage = \App\Core\Session::hasPermission('mail.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<div class="container-fluid" style="padding: 1.5rem 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <a href="/admin/mail" class="text-muted" style="text-decoration: none;">&larr; Zurück zur Übersicht</a>
            </div>
            <h2 style="margin: 4px 0 0 0;">🏢 Service-Center Postfach-Matrix (ESM)</h2>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                Zuweisung dedizierter Inbound- und Outbound-Postfächer sowie Signaturen und Eingangsbestätigungen je Service-Center (F-006).
            </p>
        </div>
        <div>
            <a href="/admin/mail-accounts" class="btn btn-secondary">
                ✉️ Postfächer verwalten
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.1rem;">Service-Center E-Mail-Profile</h3>
            <span class="text-muted" style="font-size: 0.85rem;"><?= count($serviceCenters) ?> Service-Center registriert</span>
        </div>

        <div class="table-responsive">
            <table class="table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th>Service-Center</th>
                        <th>Inbound-Postfach</th>
                        <th>Outbound-Postfach</th>
                        <th>Absender-Anzeigename</th>
                        <th>Eingangsbestätigung</th>
                        <th>Signatur</th>
                        <th style="text-align: right;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($serviceCenters)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted" style="padding: 3rem;">
                                Keine Service-Center gefunden. Legen Sie zunächst unter <a href="/admin/service-centers">Service-Center</a> Einheiten an.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <?php $profile = $profilesByCenterId[$sc->id] ?? null; ?>
                            <tr>
                                <td>
                                    <strong><?= e($sc->name) ?></strong>
                                    <div class="text-muted" style="font-size: 0.8rem;">
                                        Slug: <code><?= e($sc->slug) ?></code> &bull; Prefix: <code><?= e($sc->codePrefix) ?></code>
                                        <?php if ($sc->isConfidential): ?>
                                            &bull; <span class="badge badge-warning" style="font-size: 0.7rem;">Vertraulich</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($profile !== null && !empty($profile->inboundAccountEmail)): ?>
                                        <div><strong><?= e($profile->inboundAccountName ?? $profile->inboundAccountEmail) ?></strong></div>
                                        <small class="text-muted"><?= e($profile->inboundAccountEmail) ?></small>
                                    <?php elseif (!empty($sc->contactEmail)): ?>
                                        <div><span class="text-muted">Kontakt-Fallback:</span></div>
                                        <small><?= e($sc->contactEmail) ?></small>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">System-Standard</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($profile !== null && !empty($profile->outboundAccountEmail)): ?>
                                        <div><strong><?= e($profile->outboundAccountName ?? $profile->outboundAccountEmail) ?></strong></div>
                                        <small class="text-muted"><?= e($profile->outboundAccountEmail) ?></small>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">System-Standard (Default Outbound)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($profile !== null && !empty($profile->senderDisplayName)): ?>
                                        <code><?= e($profile->senderDisplayName) ?></code>
                                    <?php else: ?>
                                        <span class="text-muted">Aus Postfach übernommen</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($profile !== null && !$profile->autoReplyEnabled): ?>
                                        <span class="badge badge-danger">Deaktiviert</span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($profile !== null && (!empty($profile->emailSignatureHtml) || !empty($profile->emailSignatureText))): ?>
                                        <span class="badge badge-primary">Konfiguriert</span>
                                    <?php else: ?>
                                        <span class="text-muted">Globaler Disclaimer</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right;">
                                    <?php if ($canManage): ?>
                                        <a href="/admin/mail/center-profiles/<?= e($sc->id) ?>/edit" class="btn btn-sm btn-secondary">
                                            ✏️ Profil anpassen
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 0.8rem;">Nur Lesezugriff</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
