<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\ServiceIncidentBroadcast> $broadcasts
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var bool $canManage
 */
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ServiceHealthStatus;

$serviceCenters = $serviceCenters ?? [];
$cis = $cis ?? [];
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="form-stack" data-admin-service-routing="services">
    <!-- 1. Meldungen & Wartungsfenster -->
    <section class="card">
        <div class="card-header flex-between">
            <h2><?= svg_icon('megaphone') ?> Meldungen &amp; Wartungsfenster (<?= count($broadcasts) ?>)</h2>
            <div class="action-group">
                <a href="/status" target="_blank" rel="noopener" class="btn btn-sm btn-outline"><?= svg_icon('globe') ?> Zum Systemstatus</a>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-create-broadcast="true">
                        <?= svg_icon('plus') ?> Neue Meldung
                    </button>
                <?php endif; ?>
            </div>
        </div>

            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Meldung</th>
                            <th>Schweregrad</th>
                            <th>Status</th>
                            <th>Zeitraum</th>
                            <th>Optionen</th>
                            <th>Abonnenten</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($broadcasts === []): ?>
                            <tr>
                                <td colspan="7" class="empty-cell">Keine Meldungen vorhanden.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($broadcasts as $bc): ?>
                                <?php
                                $sevIcon = match ($bc->severity) {
                                    BroadcastSeverity::INFO     => 'info',
                                    BroadcastSeverity::WARNING  => 'warning',
                                    BroadcastSeverity::CRITICAL => 'critical',
                                };
                                $sevBadgeSuffix = match ($bc->severity) {
                                    BroadcastSeverity::INFO     => 'info',
                                    BroadcastSeverity::WARNING  => 'warning',
                                    BroadcastSeverity::CRITICAL => 'danger',
                                };
                                $bcStatusSuffix = match ($bc->status) {
                                    BroadcastStatus::SCHEDULED     => 'info',
                                    BroadcastStatus::INVESTIGATING => 'danger',
                                    BroadcastStatus::IDENTIFIED    => 'warning',
                                    BroadcastStatus::MONITORING    => 'info',
                                    BroadcastStatus::RESOLVED      => 'success',
                                };
                                $excerpt = mb_strlen($bc->message) > 70
                                    ? mb_substr($bc->message, 0, 67) . '…'
                                    : $bc->message;
                                $bcJson = json_encode([
                                    'id'                 => $bc->id,
                                    'serviceId'          => $bc->serviceId,
                                    'title'              => $bc->title,
                                    'message'            => $bc->message,
                                    'severity'           => $bc->severity->value,
                                    'status'             => $bc->status->value,
                                    'startTime'          => format_local($bc->startTime, 'Y-m-d\TH:i'),
                                    'endTime'            => $bc->endTime !== null ? format_local($bc->endTime, 'Y-m-d\TH:i') : '',
                                    'pauseSla'           => $bc->pauseSla,
                                    'showBannerInPortal' => $bc->showBannerInPortal,
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($bc->title) ?></strong>
                                        <?php if ($bc->serviceName !== null): ?>
                                            <div class="text-muted adm-svc-meta">Dienst: <?= e($bc->serviceName) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted adm-svc-excerpt"><?= e($excerpt) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($sevBadgeSuffix) ?>">
                                            <?= svg_icon($sevIcon) ?> <?= e($bc->severity->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($bcStatusSuffix) ?>">
                                            <?= e($bc->status->label()) ?>
                                        </span>
                                    </td>
                                    <td class="adm-svc-meta">
                                        <div><strong>Start:</strong> <?= e(format_local($bc->startTime, 'd.m.Y H:i')) ?></div>
                                        <?php if ($bc->endTime !== null): ?>
                                            <div><strong>Ende:</strong> <?= e(format_local($bc->endTime, 'd.m.Y H:i')) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">Offen</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <?php if ($bc->pauseSla): ?>
                                                <span class="badge badge-info" title="Fristen werden pausiert"><?= svg_icon('pause') ?> Frist pausiert</span>
                                            <?php endif; ?>
                                            <?php if ($bc->showBannerInPortal): ?>
                                                <span class="badge badge-warning" title="Wird als Hinweis im Portal angezeigt"><?= svg_icon('megaphone') ?> Hinweis</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="adm-svc-subscriber-cell">
                                        <span><?= svg_icon('bell') ?> <?= (int) $bc->subscriberCount ?></span>
                                        <?php if ($bc->linkedTicketCount > 0): ?>
                                            <span class="text-muted">/</span>
                                            <span><?= svg_icon('ticket') ?> <?= (int) $bc->linkedTicketCount ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <?php if ($canManage): ?>
                                            <div class="action-group">
                                                <?php if ($bc->isActive()): ?>
                                                    <form method="post" action="/admin/services/broadcast/<?= (int) $bc->id ?>/resolve" class="inline-form"
                                                          data-confirm="Möchtest du diese Meldung als behoben markieren?"
                                                          data-confirm-title="Meldung beheben"
                                                          data-confirm-type="primary"
                                                          data-confirm-btn="Beheben">
                                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline text-success" title="Als behoben markieren">
                                                            <?= svg_icon('check') ?> Beheben
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <button type="button" class="btn btn-sm btn-outline"
                                                        data-edit-broadcast="<?= e((string) $bcJson) ?>"
                                                        title="Meldung bearbeiten">
                                                    <?= svg_icon('edit') ?>
                                                </button>

                                                <form method="post" action="/admin/services/broadcast/<?= (int) $bc->id ?>/delete" class="inline-form"
                                                      data-confirm="Möchtest du diese Meldung wirklich löschen?"
                                                      data-confirm-title="Meldung löschen">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="Löschen">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 2. Überwachte Dienste -->
        <section class="card">
            <div class="card-header flex-between">
                <h2><?= svg_icon('server') ?> Überwachte Dienste (<?= count($services) ?>)</h2>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-secondary btn-sm" data-create-service="true">
                        <?= svg_icon('plus') ?> Neuer Dienst
                    </button>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Dienst</th>
                            <th>Center</th>
                            <th>Gerät</th>
                            <th>Status</th>
                            <th>Sichtbarkeit</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($services === []): ?>
                            <tr>
                                <td colspan="6" class="empty-cell">Keine überwachten Dienste vorhanden.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($services as $srv): ?>
                                <?php
                                $srvBadgeSuffix = match ($srv->currentStatus) {
                                    ServiceHealthStatus::OPERATIONAL    => 'success',
                                    ServiceHealthStatus::DEGRADED       => 'warning',
                                    ServiceHealthStatus::PARTIAL_OUTAGE => 'warning',
                                    ServiceHealthStatus::MAJOR_OUTAGE   => 'danger',
                                    ServiceHealthStatus::MAINTENANCE    => 'info',
                                };
                                $srvJson = json_encode([
                                    'id'              => $srv->id,
                                    'serviceCenterId' => $srv->serviceCenterId,
                                    'name'            => $srv->name,
                                    'description'     => $srv->description ?? '',
                                    'currentStatus'   => $srv->currentStatus->value,
                                    'ciId'            => $srv->ciId,
                                    'displayOrder'    => $srv->displayOrder,
                                    'isVisiblePublic' => $srv->isVisiblePublic,
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($srv->name) ?></strong>
                                        <?php if ($srv->description !== null && $srv->description !== ''): ?>
                                            <div class="text-muted adm-svc-meta"><?= e($srv->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral"><?= e($srv->serviceCenterName ?? '–') ?></span>
                                    </td>
                                    <td class="adm-svc-meta">
                                        <?php if ($srv->ciName !== null && $srv->ciId !== null): ?>
                                            <a href="/cmdb/<?= (int) $srv->ciId ?>">
                                                <?= e($srv->ciNumber ?? '') ?> <?= e($srv->ciName) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">– Kein Gerät –</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($srvBadgeSuffix) ?>">
                                            <?= svg_icon('status-dot') ?> <?= e($srv->currentStatus->label()) ?>
                                        </span>
                                    </td>
                                    <td class="adm-svc-meta">
                                        <?php if ($srv->isVisiblePublic): ?>
                                            <?= svg_icon('check', ['class' => 'text-success']) ?> Öffentlich
                                        <?php else: ?>
                                            <?= svg_icon('lock', ['class' => 'text-muted']) ?> Intern
                                        <?php endif; ?>
                                        <div class="text-muted adm-svc-pos">Pos: <?= (int) $srv->displayOrder ?></div>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <?php if ($canManage): ?>
                                            <div class="action-group">
                                                <button type="button" class="btn btn-sm btn-outline"
                                                        data-edit-service="<?= e((string) $srvJson) ?>"
                                                        title="Dienst bearbeiten">
                                                    <?= svg_icon('edit') ?>
                                                </button>

                                                <form method="post" action="/admin/services/<?= (int) $srv->id ?>/delete" class="inline-form"
                                                      data-confirm="Möchtest du diesen Dienst wirklich löschen?"
                                                      data-confirm-title="Dienst löschen">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="Löschen">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    <?php if ($canManage): ?>
        <!-- Modal 1: Meldung schalten / Wartungsfenster -->
        <div id="modal-broadcast-form" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="broadcast-form-title">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="broadcast-form-title" class="mt-0 mb-0"><?= svg_icon('megaphone') ?> <span id="broadcast-form-title-text">Neue Meldung</span></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-broadcast-form" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form id="broadcast-form" method="post" action="/admin/services/broadcast" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-0">
                        <label for="bc_title">Titel *</label>
                        <input type="text" id="bc_title" name="title" class="form-control" required minlength="5" maxlength="200"
                               placeholder="z. B. Wartungsfenster E-Mail oder Störung ERP">
                    </div>

                    <div class="form-group mb-0">
                        <label for="bc_service_id">Betroffener Dienst</label>
                        <select id="bc_service_id" name="service_id" class="form-control">
                            <option value="">– Allgemein –</option>
                            <?php foreach ($services as $srv): ?>
                                <option value="<?= (int) $srv->id ?>"><?= e($srv->name) ?> (<?= e($srv->serviceCenterName ?? 'Center') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="bc_severity">Schweregrad *</label>
                            <select id="bc_severity" name="severity" class="form-control" required>
                                <?php foreach (BroadcastSeverity::cases() as $sev): ?>
                                    <option value="<?= e($sev->value) ?>" <?= $sev === BroadcastSeverity::WARNING ? 'selected' : '' ?>>
                                        <?= e($sev->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="bc_status">Status *</label>
                            <select id="bc_status" name="status" class="form-control" required>
                                <?php foreach (BroadcastStatus::cases() as $st): ?>
                                    <option value="<?= e($st->value) ?>" <?= $st === BroadcastStatus::INVESTIGATING ? 'selected' : '' ?>>
                                        <?= e($st->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="bc_start_time">Beginn *</label>
                            <input type="datetime-local" id="bc_start_time" name="start_time" class="form-control"
                                   value="<?= e(format_local(new \DateTimeImmutable('now'), 'Y-m-d\TH:i')) ?>">
                        </div>

                        <div class="form-group mb-0">
                            <label for="bc_end_time">Geplantes Ende</label>
                            <input type="datetime-local" id="bc_end_time" name="end_time" class="form-control">
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="bc_message">Beschreibung *</label>
                        <textarea id="bc_message" name="message" rows="3" class="form-control" required minlength="5"
                                  placeholder="Informationen über Ursache, Auswirkungen und Behebung…"></textarea>
                    </div>

                    <div class="adm-svc-options-box form-stack">
                        <label class="adm-svc-check-inline">
                            <input type="checkbox" id="bc_pause_sla" name="pause_sla" value="1">
                            <span><strong><?= svg_icon('pause') ?> Fristen pausieren</strong> (pausiert Fristen betroffener Tickets)</span>
                        </label>

                        <label class="adm-svc-check-inline">
                            <input type="checkbox" id="bc_show_banner" name="show_banner_in_portal" value="1" checked>
                            <span><strong><?= svg_icon('megaphone') ?> Hinweis im Portal anzeigen</strong></span>
                        </label>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-broadcast-form">Abbrechen</button>
                        <button type="submit" id="bc_submit_btn" class="btn btn-primary">Meldung veröffentlichen</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 2: Dienst anlegen / bearbeiten -->
        <div id="modal-service-form" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="service-form-title">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="service-form-title" class="mt-0 mb-0"><?= svg_icon('server') ?> <span id="service-form-title-text">Dienst anlegen</span></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-service-form" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form id="service-form" method="post" action="/admin/services" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-0">
                        <label for="srv_name">Name des Dienstes *</label>
                        <input type="text" id="srv_name" name="name" class="form-control" required minlength="2" maxlength="120"
                               placeholder="z. B. ERP-System, E-Mail, VPN Gateway">
                    </div>

                    <div class="form-group mb-0">
                        <label for="srv_service_center_id">Service-Center *</label>
                        <select id="srv_service_center_id" name="service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-0">
                        <label for="srv_description">Kurzbeschreibung</label>
                        <input type="text" id="srv_description" name="description" class="form-control" maxlength="255">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="srv_current_status">Aktueller Status *</label>
                            <select id="srv_current_status" name="current_status" class="form-control" required>
                                <?php foreach (ServiceHealthStatus::cases() as $st): ?>
                                    <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="srv_ci_id">Gerät (Inventar)</label>
                            <select id="srv_ci_id" name="ci_id" class="form-control">
                                <option value="">– Kein Gerät –</option>
                                <?php foreach ($cis as $ci): ?>
                                    <option value="<?= (int) $ci->id ?>"><?= e($ci->ciNumber) ?> – <?= e($ci->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="srv_display_order">Sortierreihenfolge</label>
                            <input type="number" id="srv_display_order" name="display_order" class="form-control" value="10" min="0">
                        </div>

                        <div class="form-group mb-0 adm-svc-visibility-group">
                            <label class="adm-svc-check-inline">
                                <input type="checkbox" id="srv_is_visible_public" name="is_visible_public" value="1" checked>
                                <span>Öffentlich sichtbar</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-service-form">Abbrechen</button>
                        <button type="submit" id="srv_submit_btn" class="btn btn-primary">Dienst speichern</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
