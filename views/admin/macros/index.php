<?php
use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Models\CannedResponse;
use App\Models\ServiceCenter;
use App\Models\TicketMacro;
use App\Models\User;

/**
 * @var list<TicketMacro> $macros
 * @var list<CannedResponse> $cannedResponses
 * @var list<ServiceCenter> $serviceCenters
 * @var list<User> $assignableStaff
 * @var list<MacroActionType> $actionTypes
 * @var list<TicketStatus> $statuses
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var array<string, string> $placeholders
 * @var ?TicketMacro $editMacro
 * @var ?int $selectedCenterId
 * @var bool $canManage
 */

$macros           = $macros ?? [];
$cannedResponses  = $cannedResponses ?? [];
$serviceCenters   = $serviceCenters ?? [];
$assignableStaff  = $assignableStaff ?? [];
$actionTypes      = $actionTypes ?? MacroActionType::cases();
$statuses         = $statuses ?? TicketStatus::cases();
$impacts          = $impacts ?? Impact::cases();
$urgencies        = $urgencies ?? Urgency::cases();
$placeholders     = $placeholders ?? [];
$editMacro        = $editMacro ?? null;
$selectedCenterId = $selectedCenterId ?? null;
$canManage        = $canManage ?? false;
$roleSlug         = (string) \App\Core\Session::get('role_slug', 'agent');

$initialActions = [];
if ($editMacro !== null && $editMacro->actions !== []) {
    foreach ($editMacro->actions as $act) {
        $initialActions[] = [
            'action_type'  => $act->actionType->value,
            'action_value' => $act->actionValue,
            'sort_order'   => $act->sortOrder,
        ];
    }
} else {
    $initialActions = [
        [
            'action_type'  => MacroActionType::SET_STATUS->value,
            'action_value' => ['status' => TicketStatus::PENDING_CUSTOMER->value],
            'sort_order'   => 0,
        ],
        [
            'action_type'  => MacroActionType::ASSIGN_USER->value,
            'action_value' => ['assign_to' => 'current_user'],
            'sort_order'   => 1,
        ],
        [
            'action_type'  => MacroActionType::ADD_COMMENT->value,
            'action_value' => ['body' => "Guten Tag {{requester.name}},\n\nwir benötigen zu Ihrem Vorgang {{ticket.number}} noch weitere Angaben.\n\nFreundliche Grüße\n{{agent.name}}", 'is_internal' => false],
            'sort_order'   => 2,
        ],
    ];
}
?>

<div class="page-header flex-between" style="flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem;">
    <div>
        <div class="badge-list" style="margin-bottom:0.35rem;">
            <span class="badge badge-primary"><?= svg_icon('zap') ?> 1-Klick-Automation</span>
            <span class="badge badge-info">F-032</span>
        </div>
        <h1 style="margin:0;font-size:1.5rem;">1-Klick-Aktions-Makros</h1>
        <p class="text-muted" style="margin:0.25rem 0 0;font-size:0.9rem;">
            Konfigurierbare Aktionsketten (Statuswechsel, Zuweisung, Priorität, Antworten &amp; E-Mail-Versand), die in einer einzigen Datenbanktransaktion ausgeführt werden.
        </p>
    </div>
    <div style="display:flex;gap:0.5rem;">
        <a href="/admin/canned-responses" class="btn btn-outline btn-sm">
            <?= svg_icon('file-text') ?> Zu den Textbausteinen &rarr;
        </a>
    </div>
</div>

<div class="grid-ticket-detail" style="align-items:start;">
    <!-- Linke Hauptspalte: Liste aller Makros -->
    <div class="form-stack">
        <section class="card">
            <div class="card-header flex-between" style="flex-wrap:wrap;gap:0.5rem;">
                <h2 style="margin:0;font-size:1.1rem;">Konfigurierte Aktions-Makros (<?= e(count($macros)) ?>)</h2>
                <form method="get" action="/admin/macros" style="display:flex;gap:0.4rem;align-items:center;">
                    <select name="service_center_id" class="form-control form-control-sm" onchange="this.form.submit()">
                        <option value="">Alle Service-Center</option>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e($sc->id) ?>" <?= $selectedCenterId === $sc->id ? 'selected' : '' ?>>
                                <?= e($sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if ($macros === []): ?>
                <p class="text-muted" style="padding:1rem 0;margin:0;">
                    Noch keine 1-Klick-Aktions-Makros angelegt.
                </p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Makro-Name &amp; Beschreibung</th>
                                <th>Bereich</th>
                                <th>Aktionskette (Schritte)</th>
                                <th>Status</th>
                                <?php if ($canManage): ?>
                                    <th style="text-align:right;">Aktionen</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($macros as $macro): ?>
                                <tr>
                                    <td style="max-width:260px;">
                                        <div style="font-weight:600;"><?= e($macro->name) ?></div>
                                        <?php if ($macro->description !== null): ?>
                                            <div class="text-muted" style="font-size:0.8rem;margin-top:0.15rem;"><?= e($macro->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral">
                                            <?php if ($macro->isGlobal()): ?>
                                                <?= svg_icon('globe', ['class' => 'icon', 'style' => 'width:12px;height:12px;vertical-align:-1px;margin-right:2px;']) ?> Global
                                            <?php else: ?>
                                                <?= svg_icon('building', ['class' => 'icon', 'style' => 'width:12px;height:12px;vertical-align:-1px;margin-right:2px;']) ?> <?= e($macro->serviceCenterName ?? 'Center #' . $macro->serviceCenterId) ?>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex;flex-wrap:wrap;gap:0.3rem;">
                                            <?php foreach ($macro->actions as $idx => $act): ?>
                                                <span class="badge <?= e($act->actionType->badgeClass()) ?>" style="font-size:0.75rem;">
                                                    <?= e($idx + 1) ?>. <?= e($act->summary()) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($macro->isActive): ?>
                                            <span class="badge badge-success">Aktiv</span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral">Inaktiv</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($canManage): ?>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <a href="/admin/macros?edit=<?= e($macro->id) ?>" class="btn btn-outline btn-xs">
                                                <?= svg_icon('edit') ?> Bearbeiten
                                            </a>
                                            <form method="post" action="/admin/macros/<?= e($macro->id) ?>/toggle" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="is_active" value="<?= $macro->isActive ? '0' : '1' ?>">
                                                <button type="submit" class="btn btn-outline btn-xs">
                                                    <?= $macro->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/macros/<?= e($macro->id) ?>/delete" style="display:inline;"
                                                  data-confirm="Aktions-Makro wirklich löschen?" data-confirm-title="Makro löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-xs text-danger">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Rechte Spalte: Makro-Editor mit Aktionsketten-Builder -->
    <?php if ($canManage): ?>
        <aside class="form-stack">
            <section class="card">
                <div class="card-header flex-between">
                    <h3 style="margin:0;font-size:1.05rem;">
                        <?= $editMacro !== null ? 'Aktions-Makro bearbeiten' : 'Neues 1-Klick-Makro erstellen' ?>
                    </h3>
                    <?php if ($editMacro !== null): ?>
                        <a href="/admin/macros" class="btn btn-outline btn-xs">Abbrechen</a>
                    <?php endif; ?>
                </div>

                <form method="post"
                      id="macro-builder-form"
                      action="<?= $editMacro !== null ? '/admin/macros/' . e($editMacro->id) : '/admin/macros' ?>"
                      class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="macro-name">Name des Makros *</label>
                        <input type="text" id="macro-name" name="name" class="form-control" required maxlength="150"
                               value="<?= e($editMacro?->name ?? '') ?>"
                               placeholder="z. B. Rückfrage an Kunden & Frist pausieren">
                    </div>

                    <div class="form-group">
                        <label for="macro-desc">Kurzbeschreibung (optional)</label>
                        <input type="text" id="macro-desc" name="description" class="form-control" maxlength="255"
                               value="<?= e($editMacro?->description ?? '') ?>"
                               placeholder="z. B. Setzt Status auf Warten, weist mir zu und fügt Nachfrage-Text ein">
                    </div>

                    <div class="form-group">
                        <label for="macro-sc">Gültigkeitsbereich (Service-Center)</label>
                        <select id="macro-sc" name="service_center_id" class="form-control" data-searchable="true">
                            <?php if ($roleSlug === 'admin'): ?>
                                <option value="">Global (Alle Service-Center)</option>
                            <?php endif; ?>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>" <?= ($editMacro?->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <div class="flex-between mb-xs" style="align-items:center;">
                            <label style="margin:0;font-weight:600;">Aktionskette (Atomare Ausführung) *</label>
                            <button type="button" class="btn btn-outline btn-xs" onclick="addMacroStep()">
                                <?= svg_icon('plus') ?> Schritt hinzufügen
                            </button>
                        </div>
                        <div id="macro-steps-container" style="display:flex;flex-direction:column;gap:0.75rem;"></div>
                    </div>

                    <div class="form-group">
                        <label style="display:flex;align-items:center;gap:0.4rem;font-weight:normal;">
                            <input type="checkbox" name="is_active" value="1" <?= ($editMacro === null || $editMacro->isActive) ? 'checked' : '' ?>>
                            Makro ist aktiv und in der Ticketbearbeitung ausführbar
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= $editMacro !== null ? 'Makro-Änderungen speichern' : 'Aktions-Makro speichern' ?>
                    </button>
                </form>
            </section>
        </aside>
    <?php endif; ?>
</div>

<script>
window.MACRO_BUILDER_INITIAL = <?= json_encode($initialActions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
window.MACRO_STATUS_OPTIONS = <?= json_encode(array_map(static fn(TicketStatus $s): array => ['value' => $s->value, 'label' => $s->label()], $statuses), JSON_UNESCAPED_UNICODE) ?>;
window.MACRO_STAFF_OPTIONS = <?= json_encode(array_map(static fn(User $u): array => ['id' => $u->id, 'name' => $u->fullName()], $assignableStaff), JSON_UNESCAPED_UNICODE) ?>;
window.MACRO_SC_OPTIONS = <?= json_encode(array_map(static fn(ServiceCenter $sc): array => ['id' => $sc->id, 'name' => $sc->name], $serviceCenters), JSON_UNESCAPED_UNICODE) ?>;
window.MACRO_CR_OPTIONS = <?= json_encode(array_map(static fn(CannedResponse $cr): array => ['id' => $cr->id, 'title' => $cr->title, 'shortcut' => $cr->shortcut], $cannedResponses), JSON_UNESCAPED_UNICODE) ?>;

let macroStepCounter = 0;

function renderMacroStepParams(idx, type, val) {
    val = val || {};
    if (type === 'set_status') {
        const opts = window.MACRO_STATUS_OPTIONS.map(s =>
            `<option value="${s.value}" ${val.status === s.value ? 'selected' : ''}>${s.label}</option>`
        ).join('');
        return `
            <div class="form-group mb-xs">
                <label style="font-size:0.78rem;">Ziel-Status *</label>
                <select name="actions[${idx}][status]" class="form-control form-control-sm">${opts}</select>
            </div>
            <div class="form-group mb-0">
                <label style="font-size:0.78rem;">Lösungszusammenfassung (optional / Pflicht bei Gelöst)</label>
                <input type="text" name="actions[${idx}][resolution_summary]" class="form-control form-control-sm"
                       value="${(val.resolution_summary || '').replace(/"/g, '&quot;')}" placeholder="z. B. Standardlösung angewendet">
            </div>
        `;
    }
    if (type === 'assign_user') {
        const staffOpts = window.MACRO_STAFF_OPTIONS.map(u =>
            `<option value="${u.id}" ${String(val.assign_to) === String(u.id) ? 'selected' : ''}>${u.name}</option>`
        ).join('');
        return `
            <div class="form-group mb-0">
                <label style="font-size:0.78rem;">Zuweisen an *</label>
                <select name="actions[${idx}][assign_to]" class="form-control form-control-sm">
                    <option value="current_user" ${(!val.assign_to || val.assign_to === 'current_user') ? 'selected' : ''}>Aktueller Bearbeiter ("Mir zuweisen")</option>
                    <option value="unassign" ${val.assign_to === 'unassign' ? 'selected' : ''}>– Zuweisung aufheben –</option>
                    ${staffOpts}
                </select>
            </div>
        `;
    }
    if (type === 'set_priority') {
        const imp = val.impact || 'medium';
        const urg = val.urgency || 'medium';
        return `
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label style="font-size:0.78rem;">Impact (Auswirkung)</label>
                    <select name="actions[${idx}][impact]" class="form-control form-control-sm">
                        <option value="low" ${imp === 'low' ? 'selected' : ''}>Niedrig (Low)</option>
                        <option value="medium" ${imp === 'medium' ? 'selected' : ''}>Mittel (Medium)</option>
                        <option value="high" ${imp === 'high' ? 'selected' : ''}>Hoch (High)</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label style="font-size:0.78rem;">Urgency (Dringlichkeit)</label>
                    <select name="actions[${idx}][urgency]" class="form-control form-control-sm">
                        <option value="low" ${urg === 'low' ? 'selected' : ''}>Niedrig (Low)</option>
                        <option value="medium" ${urg === 'medium' ? 'selected' : ''}>Mittel (Medium)</option>
                        <option value="high" ${urg === 'high' ? 'selected' : ''}>Hoch (High)</option>
                    </select>
                </div>
            </div>
        `;
    }
    if (type === 'transfer_service_center') {
        const scOpts = window.MACRO_SC_OPTIONS.map(sc =>
            `<option value="${sc.id}" ${Number(val.service_center_id) === Number(sc.id) ? 'selected' : ''}>${sc.name}</option>`
        ).join('');
        return `
            <div class="form-group mb-0">
                <label style="font-size:0.78rem;">Ziel-Service-Center *</label>
                <select name="actions[${idx}][service_center_id]" class="form-control form-control-sm">${scOpts}</select>
            </div>
        `;
    }
    if (type === 'add_comment' || type === 'send_email') {
        const crOpts = window.MACRO_CR_OPTIONS.map(cr =>
            `<option value="${cr.id}" ${Number(val.canned_response_id) === Number(cr.id) ? 'selected' : ''}>${cr.title}${cr.shortcut ? ' (' + cr.shortcut + ')' : ''}</option>`
        ).join('');
        const extraField = type === 'send_email'
            ? `<div class="form-group mb-xs">
                   <label style="font-size:0.78rem;">E-Mail-Betreff (optional, Platzhalter möglich)</label>
                   <input type="text" name="actions[${idx}][subject]" class="form-control form-control-sm"
                          value="${(val.subject || '').replace(/"/g, '&quot;')}" placeholder="[{{ticket.number}}] Rückfrage zu {{ticket.title}}">
               </div>`
            : `<div class="form-group mb-xs">
                   <label style="font-size:0.78rem;display:flex;align-items:center;gap:0.35rem;font-weight:normal;">
                       <input type="checkbox" name="actions[${idx}][is_internal]" value="1" ${val.is_internal ? 'checked' : ''}>
                       Als interne Agenten-Notiz speichern (für Melder unsichtbar)
                   </label>
               </div>`;
        return `
            <div class="form-group mb-xs">
                <label style="font-size:0.78rem;">Verknüpfter Textbaustein (optional)</label>
                <select name="actions[${idx}][canned_response_id]" class="form-control form-control-sm">
                    <option value="">– Freitext unten verwenden –</option>
                    ${crOpts}
                </select>
            </div>
            ${extraField}
            <div class="form-group mb-0">
                <label style="font-size:0.78rem;">Nachrichtentext (inkl. {{placeholder}})</label>
                <textarea name="actions[${idx}][body]" rows="3" class="form-control form-control-sm"
                          placeholder="Hallo {{requester.name}}, ...">${val.body || val.content || ''}</textarea>
            </div>
        `;
    }
    return '';
}

function addMacroStep(initialData) {
    const container = document.getElementById('macro-steps-container');
    if (!container) return;

    const idx = macroStepCounter++;
    const type = (initialData && initialData.action_type) ? initialData.action_type : 'set_status';
    const val = (initialData && initialData.action_value) ? initialData.action_value : {};

    const stepEl = document.createElement('div');
    stepEl.className = 'card';
    stepEl.style.cssText = 'padding:0.75rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);';
    stepEl.innerHTML = `
        <div class="flex-between mb-xs" style="gap:0.5rem;">
            <select name="actions[${idx}][action_type]" class="form-control form-control-sm" style="font-weight:600;"
                    onchange="this.closest('.card').querySelector('.macro-step-params').innerHTML = renderMacroStepParams(${idx}, this.value, {})">
                <option value="set_status" ${type === 'set_status' ? 'selected' : ''}>Ticket-Status ändern</option>
                <option value="assign_user" ${type === 'assign_user' ? 'selected' : ''}>Bearbeiter zuweisen</option>
                <option value="set_priority" ${type === 'set_priority' ? 'selected' : ''}>Priorität &amp; SLA ändern</option>
                <option value="add_comment" ${type === 'add_comment' ? 'selected' : ''}>Kommentar / Notiz einfügen</option>
                <option value="send_email" ${type === 'send_email' ? 'selected' : ''}>E-Mail senden</option>
                <option value="transfer_service_center" ${type === 'transfer_service_center' ? 'selected' : ''}>An Service-Center übergeben</option>
            </select>
            <button type="button" class="btn btn-outline btn-xs text-danger" onclick="this.closest('.card').remove()" title="Schritt entfernen">&times;</button>
        </div>
        <div class="macro-step-params">
            ${renderMacroStepParams(idx, type, val)}
        </div>
    `;
    container.appendChild(stepEl);
}

document.addEventListener('DOMContentLoaded', function() {
    if (Array.isArray(window.MACRO_BUILDER_INITIAL)) {
        window.MACRO_BUILDER_INITIAL.forEach(function(step) {
            addMacroStep(step);
        });
    }
});
</script>

