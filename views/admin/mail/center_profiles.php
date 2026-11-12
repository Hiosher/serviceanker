<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var array<int, \App\Models\MailCenterProfile> $profilesByCenterId
 * @var list<\App\Models\MailAccount> $accounts
 */

$canManage = isset($canManage)
    ? (bool) $canManage
    : (\App\Core\Session::hasPermission('mail.manage') && \App\Core\Session::get('role_slug') !== 'revisor');
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="adm-mail-page-header">
        <div class="adm-mail-page-title-group">
            <a href="/admin/mail" class="adm-mail-back-link">
                <?= svg_icon('arrow-left') ?> Zurück
            </a>
            <h2 class="mt-0 mb-0">Postfächer je Service-Center</h2>
        </div>
        <div class="action-group">
            <a href="/admin/mail-accounts" class="btn btn-secondary">
                <?= svg_icon('mail') ?> Postfächer verwalten
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h2>Profile</h2>
            <span class="badge badge-neutral"><?= (int) count($serviceCenters) ?> Service-Center</span>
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
                                        <span class="badge badge-neutral">Standard</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($profile !== null && !empty($profile->senderDisplayName)): ?>
                                        <code><?= e($profile->senderDisplayName) ?></code>
                                    <?php else: ?>
                                        <span class="text-muted">Aus Postfach</span>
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
                                        <span class="badge badge-primary">Eingerichtet</span>
                                    <?php else: ?>
                                        <span class="text-muted">Standard</span>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-mail-actions-cell">
                                    <?php if ($canManage): ?>
                                        <a href="/admin/mail/center-profiles/<?= (int) $sc->id ?>/edit" class="btn btn-sm btn-outline">
                                            <?= svg_icon('edit') ?> Bearbeiten
                                        </a>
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
</div>
