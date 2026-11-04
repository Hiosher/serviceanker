<?php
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
?>

<div class="page-header flex-between" style="flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem;">
    <div>
        <div class="badge-list" style="margin-bottom:0.35rem;">
            <span class="badge badge-primary"><?= svg_icon('file-text') ?> Service Desk Automation</span>
            <span class="badge badge-info">F-032</span>
        </div>
        <h1 style="margin:0;font-size:1.5rem;">Textbausteine (Canned Responses)</h1>
        <p class="text-muted" style="margin:0.25rem 0 0;font-size:0.9rem;">
            Wiederverwendbare Antwort- und Kommentarvorlagen mit dynamischer Platzhalter-Interpolation und Slash-Schnellbefehlen (<code>/shortcut</code>).
        </p>
    </div>
    <div style="display:flex;gap:0.5rem;">
        <a href="/admin/macros" class="btn btn-outline btn-sm">
            <?= svg_icon('zap') ?> Zu den 1-Klick-Makros &rarr;
        </a>
    </div>
</div>

<!-- Filterleiste -->
<section class="card mb-lg">
    <form method="get" action="/admin/canned-responses" style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:flex-end;">
        <div class="form-group" style="flex:1;min-width:200px;margin:0;">
            <label for="filter-q" style="font-size:0.82rem;">Suche (Titel, Shortcut, Inhalt)</label>
            <input type="text" id="filter-q" name="q" class="form-control form-control-sm"
                   value="<?= e($searchQuery ?? '') ?>" placeholder="z. B. /pwdreset oder VPN...">
        </div>

        <div class="form-group" style="min-width:180px;margin:0;">
            <label for="filter-sc" style="font-size:0.82rem;">Service-Center</label>
            <select id="filter-sc" name="service_center_id" class="form-control form-control-sm">
                <option value="">Alle (inkl. Global)</option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e($sc->id) ?>" <?= $selectedCenterId === $sc->id ? 'selected' : '' ?>>
                        <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="min-width:160px;margin:0;">
            <label for="filter-cat" style="font-size:0.82rem;">Kategorie</label>
            <select id="filter-cat" name="category" class="form-control form-control-sm">
                <option value="">Alle Kategorien</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display:flex;gap:0.4rem;">
            <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <a href="/admin/canned-responses" class="btn btn-outline btn-sm">Zurücksetzen</a>
        </div>
    </form>
</section>

<div class="grid-ticket-detail" style="align-items:start;">
    <!-- Linke Hauptspalte: Vorhandene Textbausteine -->
    <div class="form-stack">
        <section class="card">
            <div class="card-header flex-between">
                <h2 style="margin:0;font-size:1.1rem;">Verfügbare Textbausteine (<?= e(count($cannedResponses)) ?>)</h2>
            </div>

            <?php if ($cannedResponses === []): ?>
                <p class="text-muted" style="padding:1rem 0;margin:0;">
                    Noch keine Textbausteine für die gewählten Filterkriterien vorhanden.
                </p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Titel &amp; Vorschau</th>
                                <th>Shortcut</th>
                                <th>Kategorie / Bereich</th>
                                <th>Status</th>
                                <?php if ($canManage): ?>
                                    <th style="text-align:right;">Aktionen</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cannedResponses as $cr): ?>
                                <tr>
                                    <td style="max-width:360px;">
                                        <div style="font-weight:600;"><?= e($cr->title) ?></div>
                                        <div class="text-muted" style="font-size:0.8rem;white-space:pre-line;max-height:3.6em;overflow:hidden;margin-top:0.2rem;">
                                            <?= e(substr($cr->content, 0, 160)) ?><?= strlen($cr->content) > 160 ? '…' : '' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($cr->shortcut !== null): ?>
                                            <code class="badge badge-info" style="font-family:monospace;font-size:0.82rem;"><?= e($cr->shortcut) ?></code>
                                        <?php else: ?>
                                            <span class="text-muted">–</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><span class="badge badge-neutral"><?= e($cr->category) ?></span></div>
                                        <div style="font-size:0.78rem;margin-top:0.25rem;" class="text-muted">
                                            <?php if ($cr->isGlobal()): ?>
                                                <?= svg_icon('globe', ['class' => 'icon', 'style' => 'width:12px;height:12px;vertical-align:-1px;margin-right:2px;']) ?> Global (Alle Center)
                                            <?php else: ?>
                                                <?= svg_icon('building', ['class' => 'icon', 'style' => 'width:12px;height:12px;vertical-align:-1px;margin-right:2px;']) ?> <?= e($cr->serviceCenterName ?? 'Center #' . $cr->serviceCenterId) ?>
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
                                        <td style="text-align:right;white-space:nowrap;">
                                            <a href="/admin/canned-responses?edit=<?= e($cr->id) ?>" class="btn btn-outline btn-xs" title="Bearbeiten">
                                                <?= svg_icon('edit') ?> Bearbeiten
                                            </a>
                                            <form method="post" action="/admin/canned-responses/<?= e($cr->id) ?>/toggle" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="is_active" value="<?= $cr->isActive ? '0' : '1' ?>">
                                                <button type="submit" class="btn btn-outline btn-xs" title="<?= $cr->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                    <?= $cr->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/canned-responses/<?= e($cr->id) ?>/delete" style="display:inline;"
                                                  data-confirm="Textbaustein wirklich unwiderruflich löschen?" data-confirm-title="Textbaustein löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-xs text-danger" title="Löschen">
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

    <!-- Rechte Spalte: Editor & Platzhalter-Referenz -->
    <aside class="form-stack">
        <?php if ($canManage): ?>
            <section class="card">
                <div class="card-header flex-between">
                    <h3 style="margin:0;font-size:1.05rem;">
                        <?= $editItem !== null ? 'Textbaustein bearbeiten' : 'Neuen Textbaustein anlegen' ?>
                    </h3>
                    <?php if ($editItem !== null): ?>
                        <a href="/admin/canned-responses" class="btn btn-outline btn-xs">Abbrechen</a>
                    <?php endif; ?>
                </div>

                <form method="post"
                      action="<?= $editItem !== null ? '/admin/canned-responses/' . e($editItem->id) : '/admin/canned-responses' ?>"
                      class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="cr-title">Titel der Vorlage *</label>
                        <input type="text" id="cr-title" name="title" class="form-control" required maxlength="150"
                               value="<?= e($editItem?->title ?? '') ?>"
                               placeholder="z. B. Passwort-Reset Anleitung">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group">
                            <label for="cr-category">Kategorie *</label>
                            <input type="text" id="cr-category" name="category" class="form-control" required maxlength="64"
                                   value="<?= e($editItem?->category ?? 'Allgemein') ?>"
                                   placeholder="z. B. Account & Zugriff">
                        </div>

                        <div class="form-group">
                            <label for="cr-shortcut">Schnellbefehl (optional)</label>
                            <input type="text" id="cr-shortcut" name="shortcut" class="form-control text-mono" maxlength="32"
                                   value="<?= e($editItem?->shortcut ?? '') ?>"
                                   placeholder="/pwdreset">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="cr-sc">Gültigkeitsbereich (Service-Center)</label>
                        <select id="cr-sc" name="service_center_id" class="form-control" data-searchable="true">
                            <?php if ($roleSlug === 'admin'): ?>
                                <option value="">Global (Alle Service-Center)</option>
                            <?php endif; ?>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>" <?= ($editItem?->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="cr-content">Vorlagentext (inkl. Platzhalter) *</label>
                        <textarea id="cr-content" name="content" rows="7" class="form-control" required
                                  placeholder="Guten Tag {{requester.name}},&#10;&#10;bezugnehmend auf Ihr Ticket {{ticket.number}} ({{ticket.title}})...&#10;&#10;Mit freundlichen Grüßen&#10;{{agent.name}}"><?= e($editItem?->content ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label style="display:flex;align-items:center;gap:0.4rem;font-weight:normal;">
                            <input type="checkbox" name="is_active" value="1" <?= ($editItem === null || $editItem->isActive) ? 'checked' : '' ?>>
                            Vorlage ist aktiv und im Ticket-Editor auswählbar
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= $editItem !== null ? 'Änderungen speichern' : 'Textbaustein speichern' ?>
                    </button>
                </form>
            </section>
        <?php endif; ?>

        <!-- Platzhalter-Legende -->
        <section class="card">
            <div class="card-header">
                <strong style="font-size:0.95rem;">Verfügbare Platzhalter (Klick zum Einfügen)</strong>
            </div>
            <p class="text-muted" style="font-size:0.8rem;margin:0 0 0.75rem;">
                Klicken Sie auf einen Platzhalter, um ihn direkt an der Cursor-Position in das Textfeld einzufügen:
            </p>
            <div style="display:flex;flex-direction:column;gap:0.4rem;">
                <?php foreach ($placeholders as $phKey => $phDesc): ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;font-size:0.8rem;padding:0.3rem 0.5rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);border-radius:4px;">
                        <button type="button" class="btn btn-outline btn-xs text-mono"
                                onclick="insertPlaceholderIntoCrEditor('<?= e($phKey) ?>')"
                                style="font-family:monospace;padding:1px 6px;">
                            <?= e($phKey) ?>
                        </button>
                        <span class="text-muted" style="text-align:right;font-size:0.76rem;"><?= e($phDesc) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </aside>
</div>

<script>
function insertPlaceholderIntoCrEditor(placeholder) {
    const textarea = document.getElementById('cr-content');
    if (!textarea) return;
    const start = textarea.selectionStart || 0;
    const end = textarea.selectionEnd || 0;
    const val = textarea.value;
    textarea.value = val.substring(0, start) + placeholder + val.substring(end);
    textarea.focus();
    const newPos = start + placeholder.length;
    textarea.setSelectionRange(newPos, newPos);
}
</script>
