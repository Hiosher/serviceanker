<?php
declare(strict_types=1);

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
$csrfToken        = \App\Core\Session::getCsrfToken();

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
            'action_value' => ['body' => "Hallo {{requester.name}},\n\nwir benötigen zu deinem Vorgang {{ticket.number}} noch weitere Angaben.\n\nViele Grüße\n{{agent.name}}", 'is_internal' => false],
            'sort_order'   => 2,
        ],
    ];
}

$statusOptionsJson = json_encode(
    array_map(static fn(TicketStatus $s): array => ['value' => $s->value, 'label' => $s->label()], $statuses),
    JSON_UNESCAPED_UNICODE
);
$staffOptionsJson = json_encode(
    array_map(static fn(User $u): array => ['id' => $u->id, 'name' => $u->fullName()], $assignableStaff),
    JSON_UNESCAPED_UNICODE
);
$scOptionsJson = json_encode(
    array_map(static fn(ServiceCenter $sc): array => ['id' => $sc->id, 'name' => $sc->name], $serviceCenters),
    JSON_UNESCAPED_UNICODE
);
$crOptionsJson = json_encode(
    array_map(static fn(CannedResponse $cr): array => ['id' => $cr->id, 'title' => $cr->title, 'shortcut' => $cr->shortcut], $cannedResponses),
    JSON_UNESCAPED_UNICODE
);
$initialActionsJson = json_encode($initialActions, JSON_UNESCAPED_UNICODE);
?>
<div id="admin-macros-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= (int) count($macros) ?> Makros</span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/admin/canned-responses" class="btn btn-outline btn-sm">
                <?= svg_icon('file-text') ?> Zu den Textbausteinen <?= svg_icon('arrow-right') ?>
            </a>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-macro-form">
                    <?= svg_icon('plus') ?> Neues Makro
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card filter-card mb-lg">
        <form method="get" action="/admin/macros" class="filter-bar">
            <div class="form-group filter-field">
                <label for="filter-macro-sc">Service-Center</label>
                <select id="filter-macro-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Service-Center</option>
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= (int) $sc->id ?>" <?= $selectedCenterId === $sc->id ? 'selected' : '' ?>>
                            <?= e((string) $sc->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
                <?php if ($selectedCenterId !== null): ?>
                    <a href="/admin/macros" class="btn btn-outline btn-sm">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <section class="card">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Makro-Name &amp; Beschreibung</th>
                                <th>Bereich</th>
                                <th>Aktionskette (Schritte)</th>
                                <th>Status</th>
                                <?php if ($canManage): ?>
                                    <th class="text-right">Aktionen</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($macros === []): ?>
                                <tr>
                                    <td colspan="<?= $canManage ? 5 : 4 ?>" class="empty-cell">
                                        Noch keine 1-Klick-Aktions-Makros angelegt.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($macros as $macro): ?>
                                    <tr>
                                        <td class="adm-macro-name-cell">
                                            <div class="fw-bold"><?= e((string) $macro->name) ?></div>
                                            <?php if ($macro->description !== null): ?>
                                                <div class="text-muted adm-macro-desc"><?= e((string) $macro->description) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-neutral">
                                                <?php if ($macro->isGlobal()): ?>
                                                    <?= svg_icon('globe', ['class' => 'adm-macro-scope-icon']) ?> Global
                                                <?php else: ?>
                                                    <?= svg_icon('building', ['class' => 'adm-macro-scope-icon']) ?> <?= e((string) ($macro->serviceCenterName ?? 'Center #' . $macro->serviceCenterId)) ?>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="adm-macro-badge-list">
                                                <?php foreach ($macro->actions as $idx => $act): ?>
                                                    <span class="badge <?= e((string) $act->actionType->badgeClass()) ?>">
                                                        <?= (int) ($idx + 1) ?>. <?= e((string) $act->summary()) ?>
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
                                            <td class="text-right adm-macro-actions-cell">
                                                <div class="action-group">
                                                    <a href="/admin/macros?edit=<?= (int) $macro->id ?>" class="btn btn-outline btn-xs">
                                                        <?= svg_icon('edit') ?> Bearbeiten
                                                    </a>
                                                    <form method="post" action="/admin/macros/<?= (int) $macro->id ?>/toggle" class="inline-form">
                                                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                        <input type="hidden" name="is_active" value="<?= $macro->isActive ? '0' : '1' ?>">
                                                        <button type="submit" class="btn btn-outline btn-xs">
                                                            <?= $macro->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                        </button>
                                                    </form>
                                                    <form method="post" action="/admin/macros/<?= (int) $macro->id ?>/delete" class="inline-form"
                                                          data-confirm="Möchtest du dieses Aktions-Makro wirklich löschen?"
                                                          data-confirm-title="Makro löschen"
                                                          data-confirm-type="danger"
                                                          data-confirm-btn="Löschen">
                                                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                        <button type="submit" class="btn btn-outline btn-xs text-danger" title="Löschen">
                                                            <?= svg_icon('trash') ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
        </div>
    </section>

    <?php if ($canManage): ?>
        <div id="modal-macro-form"
             class="app-modal-overlay"
             data-modal-overlay="true"<?= $editMacro !== null ? ' data-modal-auto-open="true" data-modal-close-url="/admin/macros"' : '' ?>
             role="dialog"
             aria-modal="true"
             aria-labelledby="macroModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="macroModalTitle" class="mt-0 mb-0"><?= $editMacro !== null ? 'Aktions-Makro bearbeiten' : 'Neues 1-Klick-Makro erstellen' ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-macro-form" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form method="post"
                      id="macro-builder-form"
                      action="<?= $editMacro !== null ? '/admin/macros/' . (int) $editMacro->id : '/admin/macros' ?>"
                      class="form-stack"
                      data-initial-actions="<?= e((string) $initialActionsJson) ?>"
                      data-status-options="<?= e((string) $statusOptionsJson) ?>"
                      data-staff-options="<?= e((string) $staffOptionsJson) ?>"
                      data-sc-options="<?= e((string) $scOptionsJson) ?>"
                      data-cr-options="<?= e((string) $crOptionsJson) ?>">
                    <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">

                    <div class="form-group mb-0">
                        <label for="macro-name">Name des Makros *</label>
                        <input type="text" id="macro-name" name="name" class="form-control" required maxlength="150"
                               value="<?= e((string) ($editMacro?->name ?? '')) ?>"
                               placeholder="z. B. Rückfrage an Melder &amp; Frist pausieren">
                    </div>

                    <div class="form-group mb-0">
                        <label for="macro-desc">Kurzbeschreibung (optional)</label>
                        <input type="text" id="macro-desc" name="description" class="form-control" maxlength="255"
                               value="<?= e((string) ($editMacro?->description ?? '')) ?>"
                               placeholder="z. B. Setzt Status auf Wartend, weist dir zu und fügt Nachfrage-Text ein">
                    </div>

                    <div class="form-group mb-0">
                        <label for="macro-sc">Gültigkeitsbereich (Service-Center)</label>
                        <select id="macro-sc" name="service_center_id" class="form-control" data-searchable="true">
                            <?php if ($roleSlug === 'admin'): ?>
                                <option value="">Global (Alle Service-Center)</option>
                            <?php endif; ?>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editMacro?->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-0">
                        <div class="flex-between adm-macro-chain-head">
                            <label class="mb-0">Aktionskette (Atomare Ausführung) *</label>
                            <button type="button" class="btn btn-outline btn-xs" id="btn-add-macro-step">
                                <?= svg_icon('plus') ?> Schritt hinzufügen
                            </button>
                        </div>
                        <div id="macro-steps-container" class="adm-macro-steps"></div>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-macro-check-label">
                            <input type="checkbox" name="is_active" value="1" <?= ($editMacro === null || $editMacro->isActive) ? 'checked' : '' ?>>
                            <span>Makro ist aktiv und in der Ticketbearbeitung ausführbar</span>
                        </label>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-macro-form">Abbrechen</button>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= $editMacro !== null ? 'Makro-Änderungen speichern' : 'Aktions-Makro speichern' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
