<?php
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
?>

<div class="grid-admin-users">
    <!-- Linke Spalte: Services & Broadcasts Übersicht -->
    <div class="form-stack">
        <!-- 1. Broadcast-Meldungen & Wartungsfenster -->
        <section class="card">
            <div class="card-header flex-between">
                <div>
                    <h2>📢 Broadcast-Meldungen &amp; Wartungsfenster (<?= count($broadcasts) ?>)</h2>
                    <p class="text-muted">Aktive und vergangene Störungsmeldungen, Wartungen (mit SLA-Pausierung) und Portal-Banner.</p>
                </div>
                <a href="/status" target="_blank" class="btn btn-sm btn-outline">🌐 Zur Status-Page</a>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Meldung</th>
                            <th>Schweregrad</th>
                            <th>Status</th>
                            <th>Zeitraum (UTC)</th>
                            <th>Optionen</th>
                            <th>Abonnenten</th>
                            <th style="text-align:right;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($broadcasts === []): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted" style="padding:2rem;">
                                    Keine Broadcast-Meldungen oder Wartungsfenster vorhanden.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($broadcasts as $bc): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($bc->title) ?></strong>
                                        <?php if ($bc->serviceName !== null): ?>
                                            <div class="text-muted" style="font-size:0.78rem;">Service: <?= e($bc->serviceName) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted" style="font-size:0.75rem;margin-top:2px;">
                                            <?= e(strlen($bc->message) > 70 ? substr($bc->message, 0, 67) . '...' : $bc->message) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($bc->severity->badgeClass()) ?>">
                                            <?= $bc->severity->icon() ?> <?= e($bc->severity->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($bc->status->badgeClass()) ?>">
                                            <?= e($bc->status->label()) ?>
                                        </span>
                                    </td>
                                    <td style="font-size:0.78rem;">
                                        <div><strong>Start:</strong> <?= e($bc->startTime->format('d.m.Y H:i')) ?></div>
                                        <?php if ($bc->endTime !== null): ?>
                                            <div><strong>Ende:</strong> <?= e($bc->endTime->format('d.m.Y H:i')) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">Offen</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($bc->pauseSla): ?>
                                            <span class="badge badge-info" title="SLA-Fristen für Tickets werden pausiert">⏸ SLA-Pause</span>
                                        <?php endif; ?>
                                        <?php if ($bc->showBannerInPortal): ?>
                                            <span class="badge badge-warning" title="Wird als Warnbanner im Portal angezeigt">📢 Banner</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:0.8rem;">
                                        🔔 <?= e($bc->subscriberCount) ?>
                                        <?php if ($bc->linkedTicketCount > 0): ?>
                                            &bull; 🎫 <?= e($bc->linkedTicketCount) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <?php if ($canManage): ?>
                                            <?php if ($bc->isActive()): ?>
                                                <form method="post" action="/admin/services/broadcast/<?= e($bc->id) ?>/resolve" style="display:inline;" onsubmit="return confirm('Meldung als behoben markieren und Abonnenten benachrichtigen?');">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline" style="color:#059669;border-color:#10b981;" title="Als behoben markieren">
                                                        ✅ Beheben
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <button type="button" class="btn btn-sm btn-outline"
                                                    onclick="editBroadcast(<?= htmlspecialchars(json_encode([
                                                        'id' => $bc->id,
                                                        'serviceId' => $bc->serviceId,
                                                        'title' => $bc->title,
                                                        'message' => $bc->message,
                                                        'severity' => $bc->severity->value,
                                                        'status' => $bc->status->value,
                                                        'startTime' => $bc->startTime->format('Y-m-d\TH:i'),
                                                        'endTime' => $bc->endTime?->format('Y-m-d\TH:i') ?? '',
                                                        'pauseSla' => $bc->pauseSla,
                                                        'showBannerInPortal' => $bc->showBannerInPortal,
                                                    ]), ENT_QUOTES, 'UTF-8') ?>)">
                                                ✏️
                                            </button>

                                            <form method="post" action="/admin/services/broadcast/<?= e($bc->id) ?>/delete" style="display:inline;" onsubmit="return confirm('Meldung unwiderruflich löschen?');">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline" style="color:#dc2626;border-color:#f87171;">🗑️</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 2. Überwachte Services -->
        <section class="card">
            <div class="card-header flex-between">
                <div>
                    <h2>🖥️ Überwachte Services &amp; Geschäftsanwendungen (<?= count($services) ?>)</h2>
                    <p class="text-muted">Konfiguration der auf der Status-Page angezeigten Dienste und deren Verknüpfung zur CMDB.</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Service</th>
                            <th>Center</th>
                            <th>CMDB-Asset (CI)</th>
                            <th>Status</th>
                            <th>Sichtbarkeit</th>
                            <th style="text-align:right;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($services === []): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted" style="padding:2rem;">
                                    Keine überwachten Services vorhanden.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($services as $srv): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($srv->name) ?></strong>
                                        <?php if ($srv->description !== null): ?>
                                            <div class="text-muted" style="font-size:0.78rem;"><?= e($srv->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral"><?= e($srv->serviceCenterName ?? '–') ?></span>
                                    </td>
                                    <td style="font-size:0.8rem;">
                                        <?php if ($srv->ciName !== null): ?>
                                            <a href="/cmdb/<?= e($srv->ciId) ?>">
                                                <?= e($srv->ciNumber ?? '') ?> <?= e($srv->ciName) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">– Kein CI –</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($srv->currentStatus->badgeClass()) ?>">
                                            <?= $srv->currentStatus->icon() ?> <?= e($srv->currentStatus->label()) ?>
                                        </span>
                                    </td>
                                    <td style="font-size:0.8rem;">
                                        <?= $srv->isVisiblePublic ? '✅ Öffentlich' : '🔒 Intern' ?>
                                        <div class="text-muted" style="font-size:0.72rem;">Pos: <?= e($srv->displayOrder) ?></div>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <?php if ($canManage): ?>
                                            <button type="button" class="btn btn-sm btn-outline"
                                                    onclick="editService(<?= htmlspecialchars(json_encode([
                                                        'id' => $srv->id,
                                                        'serviceCenterId' => $srv->serviceCenterId,
                                                        'name' => $srv->name,
                                                        'description' => $srv->description ?? '',
                                                        'currentStatus' => $srv->currentStatus->value,
                                                        'ciId' => $srv->ciId,
                                                        'displayOrder' => $srv->displayOrder,
                                                        'isVisiblePublic' => $srv->isVisiblePublic,
                                                    ]), ENT_QUOTES, 'UTF-8') ?>)">
                                                ✏️
                                            </button>

                                            <form method="post" action="/admin/services/<?= e($srv->id) ?>/delete" style="display:inline;" onsubmit="return confirm('Service wirklich löschen?');">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline" style="color:#dc2626;border-color:#f87171;">🗑️</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <!-- Rechte Spalte: Formulare zum Anlegen / Bearbeiten -->
    <?php if ($canManage): ?>
        <div class="form-stack">
            <!-- Formular 1: Broadcast schalten / Wartungsfenster -->
            <section class="card" id="card-broadcast-form">
                <div class="card-header">
                    <h2 id="broadcast-form-title">📢 Neue Meldung / Wartungsfenster</h2>
                    <p class="text-muted">Störungsmeldung oder Wartung mit Banner schalten.</p>
                </div>

                <form id="broadcast-form" method="post" action="/admin/services/broadcast" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="bc_title">Titel der Meldung *</label>
                        <input type="text" id="bc_title" name="title" class="form-control" required minlength="5" maxlength="200"
                               placeholder="z.B. Wartungsfenster Exchange E-Mail oder Großstörung ERP">
                    </div>

                    <div class="form-group">
                        <label for="bc_service_id">Betroffener Service</label>
                        <select id="bc_service_id" name="service_id" class="form-control">
                            <option value="">– Allgemein / Kein spezifischer Service –</option>
                            <?php foreach ($services as $srv): ?>
                                <option value="<?= e($srv->id) ?>"><?= e($srv->name) ?> (<?= e($srv->serviceCenterName ?? 'Center') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid-two-col" style="gap:0.75rem;">
                        <div class="form-group">
                            <label for="bc_severity">Schweregrad *</label>
                            <select id="bc_severity" name="severity" class="form-control" required>
                                <?php foreach (BroadcastSeverity::cases() as $sev): ?>
                                    <option value="<?= e($sev->value) ?>" <?= $sev === BroadcastSeverity::WARNING ? 'selected' : '' ?>>
                                        <?= $sev->icon() ?> <?= e($sev->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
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

                    <div class="grid-two-col" style="gap:0.75rem;">
                        <div class="form-group">
                            <label for="bc_start_time">Beginn (UTC) *</label>
                            <input type="datetime-local" id="bc_start_time" name="start_time" class="form-control"
                                   value="<?= date('Y-m-d\TH:i') ?>">
                        </div>

                        <div class="form-group">
                            <label for="bc_end_time">Geplantes Ende (UTC)</label>
                            <input type="datetime-local" id="bc_end_time" name="end_time" class="form-control">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="bc_message">Beschreibung / Text *</label>
                        <textarea id="bc_message" name="message" rows="3" class="form-control" required minlength="5"
                                  placeholder="Informationen für Anwender über Ursache, Auswirkungen und voraussichtliche Behebung..."></textarea>
                    </div>

                    <div style="background:var(--bg-subtle, #f8fafc);padding:0.75rem;border-radius:6px;border:1px solid var(--border-color, #e2e8f0);" class="form-stack">
                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                            <input type="checkbox" id="bc_pause_sla" name="pause_sla" value="1">
                            <span><strong>⏸ Netto-SLA pausieren</strong> (Wartungsfenster friert Fristen für betroffene Tickets ein)</span>
                        </label>

                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                            <input type="checkbox" id="bc_show_banner" name="show_banner_in_portal" value="1" checked>
                            <span><strong>📢 Banner im Portal anzeigen</strong> (Deflection-Warnung für alle Mitarbeiter)</span>
                        </label>
                    </div>

                    <div class="filter-actions mt-md">
                        <button type="submit" id="bc_submit_btn" class="btn btn-primary btn-block">Meldung veröffentlichen</button>
                        <button type="button" id="bc_cancel_btn" class="btn btn-outline btn-block" style="display:none;" onclick="resetBroadcastForm()">Abbrechen</button>
                    </div>
                </form>
            </section>

            <!-- Formular 2: Service anlegen / bearbeiten -->
            <section class="card" id="card-service-form">
                <div class="card-header">
                    <h2 id="service-form-title">🖥️ Überwachten Service anlegen</h2>
                    <p class="text-muted">Neuen Dienst zur Status-Page hinzufügen.</p>
                </div>

                <form id="service-form" method="post" action="/admin/services" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="srv_name">Name des Services *</label>
                        <input type="text" id="srv_name" name="name" class="form-control" required minlength="2" maxlength="120"
                               placeholder="z.B. ERP-System SAP, E-Mail Exchange, VPN Gateway">
                    </div>

                    <div class="form-group">
                        <label for="srv_service_center_id">Zugehöriges Service-Center *</label>
                        <select id="srv_service_center_id" name="service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>"><?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="srv_description">Kurzbeschreibung</label>
                        <input type="text" id="srv_description" name="description" class="form-control" maxlength="255"
                               placeholder="z.B. Zentrales Warenwirtschafts- und Finanzportal">
                    </div>

                    <div class="grid-two-col" style="gap:0.75rem;">
                        <div class="form-group">
                            <label for="srv_current_status">Aktueller Status *</label>
                            <select id="srv_current_status" name="current_status" class="form-control" required>
                                <?php foreach (ServiceHealthStatus::cases() as $st): ?>
                                    <option value="<?= e($st->value) ?>"><?= $st->icon() ?> <?= e($st->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="srv_ci_id">CMDB-Asset (CI)</label>
                            <select id="srv_ci_id" name="ci_id" class="form-control">
                                <option value="">– Kein CI verknüpft –</option>
                                <?php foreach ($cis as $ci): ?>
                                    <option value="<?= e($ci->id) ?>"><?= e($ci->ciNumber) ?> – <?= e($ci->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col" style="gap:0.75rem;">
                        <div class="form-group">
                            <label for="srv_display_order">Sortierreihenfolge</label>
                            <input type="number" id="srv_display_order" name="display_order" class="form-control" value="10" min="0">
                        </div>

                        <div class="form-group" style="display:flex;align-items:flex-end;">
                            <label style="display:flex;align-items:center;gap:0.5rem;padding-bottom:0.5rem;cursor:pointer;">
                                <input type="checkbox" id="srv_is_visible_public" name="is_visible_public" value="1" checked>
                                <span>Öffentlich sichtbar</span>
                            </label>
                        </div>
                    </div>

                    <div class="filter-actions mt-md">
                        <button type="submit" id="srv_submit_btn" class="btn btn-primary btn-block">Service speichern</button>
                        <button type="button" id="srv_cancel_btn" class="btn btn-outline btn-block" style="display:none;" onclick="resetServiceForm()">Abbrechen</button>
                    </div>
                </form>
            </section>
        </div>
    <?php endif; ?>
</div>

<script>
function editBroadcast(data) {
    const form = document.getElementById('broadcast-form');
    form.action = '/admin/services/broadcast/' + data.id;
    document.getElementById('broadcast-form-title').innerText = '✏️ Meldung #' + data.id + ' bearbeiten';
    document.getElementById('bc_title').value = data.title;
    document.getElementById('bc_service_id').value = data.serviceId || '';
    document.getElementById('bc_severity').value = data.severity;
    document.getElementById('bc_status').value = data.status;
    document.getElementById('bc_start_time').value = data.startTime;
    document.getElementById('bc_end_time').value = data.endTime;
    document.getElementById('bc_message').value = data.message;
    document.getElementById('bc_pause_sla').checked = !!data.pauseSla;
    document.getElementById('bc_show_banner').checked = !!data.showBannerInPortal;
    document.getElementById('bc_submit_btn').innerText = 'Änderungen speichern';
    document.getElementById('bc_cancel_btn').style.display = 'block';
    document.getElementById('card-broadcast-form').scrollIntoView({ behavior: 'smooth' });
}

function resetBroadcastForm() {
    const form = document.getElementById('broadcast-form');
    form.action = '/admin/services/broadcast';
    form.reset();
    document.getElementById('broadcast-form-title').innerText = '📢 Neue Meldung / Wartungsfenster';
    document.getElementById('bc_submit_btn').innerText = 'Meldung veröffentlichen';
    document.getElementById('bc_cancel_btn').style.display = 'none';
}

function editService(data) {
    const form = document.getElementById('service-form');
    form.action = '/admin/services/' + data.id;
    document.getElementById('service-form-title').innerText = '✏️ Service #' + data.id + ' bearbeiten';
    document.getElementById('srv_name').value = data.name;
    document.getElementById('srv_service_center_id').value = data.serviceCenterId;
    document.getElementById('srv_description').value = data.description;
    document.getElementById('srv_current_status').value = data.currentStatus;
    document.getElementById('srv_ci_id').value = data.ciId || '';
    document.getElementById('srv_display_order').value = data.displayOrder;
    document.getElementById('srv_is_visible_public').checked = !!data.isVisiblePublic;
    document.getElementById('srv_submit_btn').innerText = 'Änderungen speichern';
    document.getElementById('srv_cancel_btn').style.display = 'block';
    document.getElementById('card-service-form').scrollIntoView({ behavior: 'smooth' });
}

function resetServiceForm() {
    const form = document.getElementById('service-form');
    form.action = '/admin/services';
    form.reset();
    document.getElementById('service-form-title').innerText = '🖥️ Überwachten Service anlegen';
    document.getElementById('srv_submit_btn').innerText = 'Service speichern';
    document.getElementById('srv_cancel_btn').style.display = 'none';
}
</script>
