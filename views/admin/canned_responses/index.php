<?php
declare(strict_types=1);

use App\Models\CannedResponse;
use App\Models\ServiceCenter;

/**
 * @var list<CannedResponse> $cannedResponses
 * @var list<string> $categories
 * @var list<ServiceCenter> $serviceCenters
 * @var array<string, string> $placeholders
 * @var ?CannedResponse $editItem
 * @var ?int $selectedCenterId
 * @var ?string $selectedCategory
 * @var ?string $searchQuery
 * @var bool $canManage
 */

$cannedResponses  = $cannedResponses ?? [];
$categories       = $categories ?? ['Allgemein'];
$serviceCenters   = $serviceCenters ?? [];
$placeholders     = $placeholders ?? [];
$editItem         = $editItem ?? null;
$selectedCenterId = $selectedCenterId ?? null;
$selectedCategory = $selectedCategory ?? null;
$searchQuery      = $searchQuery ?? null;
$canManage        = $canManage ?? false;
$roleSlug         = (string) \App\Core\Session::get('role_slug', 'agent');
$csrfToken        = \App\Core\Session::getCsrfToken();
?>
<?php
$hasActiveFilters = !empty($searchQuery) || $selectedCenterId !== null || !empty($selectedCategory);
?>
<div id="admin-canned-responses-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= (int) count($cannedResponses) ?> Textbausteine</span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/admin/macros" class="btn btn-outline btn-sm">
                <?= svg_icon('zap') ?> Zu den 1-Klick-Makros <?= svg_icon('arrow-right') ?>
            </a>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-canned-response">
                    <?= svg_icon('plus') ?> Neuer Textbaustein
                </button>
            <?php endif; ?>
        </div>
    </div>

    <section class="card filter-card mb-lg">
        <form method="get" action="/admin/canned-responses" class="filter-bar">
            <div class="form-group filter-field-search">
                <label for="filter-q">Suche (Titel, Schnellbefehl, Inhalt)</label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm"
                       value="<?= e((string) ($searchQuery ?? '')) ?>" placeholder="z. B. /pwdreset oder VPN…">
            </div>

            <div class="form-group filter-field">
                <label for="filter-sc">Service-Center</label>
                <select id="filter-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle (inkl. Global)</option>
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= (int) $sc->id ?>" <?= $selectedCenterId === $sc->id ? 'selected' : '' ?>>
                            <?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="filter-cat">Kategorie</label>
                <select id="filter-cat" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Kategorien</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e((string) $cat) ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>>
                            <?= e((string) $cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
                <?php if ($hasActiveFilters): ?>
                    <a href="/admin/canned-responses" class="btn btn-outline btn-sm">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="card">

                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Titel &amp; Vorschau</th>
                                <th>Schnellbefehl</th>
                                <th>Kategorie / Bereich</th>
                                <th>Status</th>
                                <?php if ($canManage): ?>
                                    <th class="text-right">Aktionen</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($cannedResponses === []): ?>
                                <tr>
                                    <td colspan="<?= $canManage ? 5 : 4 ?>" class="empty-cell">
                                        Noch keine Textbausteine für die gewählten Filterkriterien vorhanden.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($cannedResponses as $cr): ?>
                                    <tr>
                                        <td class="adm-cr-preview-cell">
                                            <div class="adm-cr-title"><?= e((string) $cr->title) ?></div>
                                            <div class="text-muted adm-cr-snippet">
                                                <?= e((string) substr($cr->content, 0, 160)) ?><?= strlen($cr->content) > 160 ? '…' : '' ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($cr->shortcut !== null): ?>
                                                <code class="badge badge-info text-mono"><?= e((string) $cr->shortcut) ?></code>
                                            <?php else: ?>
                                                <span class="text-muted">–</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><span class="badge badge-neutral"><?= e((string) $cr->category) ?></span></div>
                                            <div class="text-muted adm-cr-scope">
                                                <?php if ($cr->isGlobal()): ?>
                                                    <?= svg_icon('globe', ['class' => 'adm-cr-scope-icon']) ?> Global (Alle Center)
                                                <?php else: ?>
                                                    <?= svg_icon('building', ['class' => 'adm-cr-scope-icon']) ?> <?= e((string) ($cr->serviceCenterName ?? 'Center #' . $cr->serviceCenterId)) ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($cr->isActive): ?>
                                                <span class="badge badge-success">Aktiv</span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral">Inaktiv</span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($canManage): ?>
                                            <td class="text-right adm-cr-actions-cell">
                                                <div class="action-group">
                                                    <a href="/admin/canned-responses?edit=<?= (int) $cr->id ?>" class="btn btn-outline btn-xs" title="Bearbeiten">
                                                        <?= svg_icon('edit') ?> Bearbeiten
                                                    </a>
                                                    <form method="post" action="/admin/canned-responses/<?= (int) $cr->id ?>/toggle" class="inline-form">
                                                        <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                        <input type="hidden" name="is_active" value="<?= $cr->isActive ? '0' : '1' ?>">
                                                        <button type="submit" class="btn btn-outline btn-xs" title="<?= $cr->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                            <?= $cr->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                        </button>
                                                    </form>
                                                    <form method="post" action="/admin/canned-responses/<?= (int) $cr->id ?>/delete" class="inline-form"
                                                          data-confirm="Möchtest du diesen Textbaustein wirklich unwiderruflich löschen?"
                                                          data-confirm-title="Textbaustein löschen"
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
        <div id="modal-canned-response"
             class="app-modal-overlay"
             data-modal-overlay="true"<?= $editItem !== null ? ' data-modal-auto-open="true" data-modal-close-url="/admin/canned-responses"' : '' ?>
             role="dialog"
             aria-modal="true"
             aria-labelledby="cannedResponseModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="cannedResponseModalTitle" class="mt-0 mb-0"><?= $editItem !== null ? 'Textbaustein bearbeiten' : 'Neuen Textbaustein anlegen' ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-canned-response" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form method="post"
                      action="<?= $editItem !== null ? '/admin/canned-responses/' . (int) $editItem->id : '/admin/canned-responses' ?>"
                      class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">

                    <div class="form-group mb-0">
                        <label for="cr-title">Titel der Vorlage *</label>
                        <input type="text" id="cr-title" name="title" class="form-control" required maxlength="150"
                               value="<?= e((string) ($editItem?->title ?? '')) ?>"
                               placeholder="z. B. Passwort-Reset Anleitung">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="cr-category">Kategorie *</label>
                            <input type="text" id="cr-category" name="category" class="form-control" required maxlength="64"
                                   value="<?= e((string) ($editItem?->category ?? 'Allgemein')) ?>"
                                   placeholder="z. B. Konto &amp; Zugriff">
                        </div>

                        <div class="form-group mb-0">
                            <label for="cr-shortcut">Schnellbefehl (optional)</label>
                            <input type="text" id="cr-shortcut" name="shortcut" class="form-control text-mono" maxlength="32"
                                   value="<?= e((string) ($editItem?->shortcut ?? '')) ?>"
                                   placeholder="/pwdreset">
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="cr-sc">Gültigkeitsbereich (Service-Center)</label>
                        <select id="cr-sc" name="service_center_id" class="form-control" data-searchable="true">
                            <?php if ($roleSlug === 'admin'): ?>
                                <option value="">Global (Alle Service-Center)</option>
                            <?php endif; ?>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editItem?->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-0">
                        <label for="cr-content">Vorlagentext (inkl. Platzhalter) *</label>
                        <textarea id="cr-content" name="content" rows="7" class="form-control" required
                                  placeholder="Hallo {{requester.name}},&#10;&#10;bezugnehmend auf dein Ticket {{ticket.number}} ({{ticket.title}})...&#10;&#10;Viele Grüße&#10;{{agent.name}}"><?= e((string) ($editItem?->content ?? '')) ?></textarea>
                    </div>

                    <?php if ($placeholders !== []): ?>
                        <details class="cmdb-extra-details">
                            <summary>Verfügbare Platzhalter einfügen</summary>
                            <div class="adm-cr-placeholder-list mt-sm">
                                <?php foreach ($placeholders as $phKey => $phDesc): ?>
                                    <div class="adm-cr-placeholder-item">
                                        <button type="button" class="btn btn-outline btn-xs text-mono"
                                                data-cr-insert-placeholder="<?= e((string) $phKey) ?>">
                                            <?= e((string) $phKey) ?>
                                        </button>
                                        <span class="text-muted adm-cr-placeholder-desc"><?= e((string) $phDesc) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <div class="form-group mb-0">
                        <label class="adm-cr-check-label">
                            <input type="checkbox" name="is_active" value="1" <?= ($editItem === null || $editItem->isActive) ? 'checked' : '' ?>>
                            <span>Vorlage ist aktiv und im Ticket-Editor auswählbar</span>
                        </label>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-canned-response">Abbrechen</button>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= $editItem !== null ? 'Änderungen speichern' : 'Textbaustein speichern' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
