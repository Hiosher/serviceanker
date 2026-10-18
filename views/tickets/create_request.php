<?php
/**
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 * @var int $selectedCatalogId
 * @var list<\App\Enums\Urgency> $urgencies
 */
use App\Enums\Urgency;

$activeItem = null;
foreach ($catalogItems as $item) {
    if ($item->id === $selectedCatalogId) {
        $activeItem = $item;
        break;
    }
}
$activeItem ??= ($catalogItems[0] ?? null);
?>
<div class="grid-admin-users">
    <section class="card">
        <div class="card-header flex-between">
            <div>
                <h2>Anfrage stellen</h2>
            </div>
            <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück</a>
        </div>

        <?php if ($catalogItems === []): ?>
            <div class="alert alert-error">Es sind aktuell keine Leistungen hinterlegt.</div>
        <?php else: ?>
            <form method="get" action="/tickets/create-request" class="mb-lg" id="catalog-switch-form">
                <div class="form-group">
                    <label for="catalog_selector">Leistung wählen *</label>
                    <div class="filter-actions">
                        <select id="catalog_selector" name="catalog_item_id" class="form-control" style="flex:1;"
                                onchange="this.form.submit()">
                            <?php foreach ($catalogItems as $item): ?>
                                <option value="<?= e($item->id) ?>" <?= ($activeItem !== null && $item->id === $activeItem->id) ? 'selected' : '' ?>>
                                    [<?= e($item->category) ?>] <?= e($item->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="btn btn-outline">Laden</button></noscript>
                    </div>
                </div>
            </form>

            <?php if ($activeItem !== null): ?>
                <div class="catalog-info-box mb-lg">
                    <strong><?= e($activeItem->name) ?></strong>
                    <span class="badge"><?= e($activeItem->category) ?></span>
                    <?php if ($activeItem->requiresApproval): ?>
                        <span class="badge badge-warning">Genehmigung erforderlich</span>
                    <?php endif; ?>
                    <p style="margin:0.4rem 0 0;font-size:0.88rem;color:var(--text-muted);">
                        <?= e($activeItem->description) ?>
                    </p>
                </div>

                <form method="post" action="/tickets/request" enctype="multipart/form-data" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="hidden" name="catalog_item_id" value="<?= e($activeItem->id) ?>">

                    <div class="grid-two-col">
                        <div class="form-group">
                            <label for="title">Betreff *</label>
                            <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                                   value="<?= e($activeItem->defaultTitlePrefix ?? ($activeItem->name . ': ')) ?>"
                                   placeholder="Kurzer Titel">
                        </div>

                        <div class="form-group">
                            <label for="urgency">Dringlichkeit *</label>
                            <select id="urgency" name="urgency" class="form-control" required>
                                <?php foreach ($urgencies as $urgency): ?>
                                    <option value="<?= e($urgency->value) ?>" <?= $urgency === $activeItem->defaultUrgency ? 'selected' : '' ?>>
                                        <?= e($urgency->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <?php if ($activeItem->formSchema !== []): ?>
                        <fieldset class="schema-fieldset">
                            <legend>Zusatzangaben</legend>
                            <div class="grid-two-col">
                                <?php foreach ($activeItem->formSchema as $field):
                                    $fName        = (string) ($field['name'] ?? '');
                                    $fLabel       = (string) ($field['label'] ?? $fName);
                                    $fType        = (string) ($field['type'] ?? 'text');
                                    $fReq         = (bool) ($field['required'] ?? false);
                                    $fPlaceholder = (string) ($field['placeholder'] ?? '');
                                    $fOptions     = isset($field['options']) && is_array($field['options']) ? $field['options'] : [];
                                    $inputId      = 'cf_' . $fName;
                                ?>
                                    <div class="form-group">
                                        <label for="<?= e($inputId) ?>">
                                            <?= e($fLabel) ?> <?= $fReq ? '*' : '' ?>
                                        </label>

                                        <?php if ($fType === 'select'): ?>
                                            <select id="<?= e($inputId) ?>"
                                                    name="custom_fields[<?= e($fName) ?>]"
                                                    class="form-control"
                                                    <?= $fReq ? 'required' : '' ?>>
                                                <option value="">– Bitte wählen –</option>
                                                <?php foreach ($fOptions as $opt): ?>
                                                    <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php elseif ($fType === 'textarea'): ?>
                                            <textarea id="<?= e($inputId) ?>"
                                                      name="custom_fields[<?= e($fName) ?>]"
                                                      rows="3"
                                                      class="form-control"
                                                      placeholder="<?= e($fPlaceholder) ?>"
                                                      <?= $fReq ? 'required' : '' ?>></textarea>
                                        <?php elseif ($fType === 'date'): ?>
                                            <input type="date"
                                                   id="<?= e($inputId) ?>"
                                                   name="custom_fields[<?= e($fName) ?>]"
                                                   class="form-control"
                                                   <?= $fReq ? 'required' : '' ?>>
                                        <?php elseif ($fType === 'number' || $fType === 'integer'): ?>
                                            <input type="number"
                                                   id="<?= e($inputId) ?>"
                                                   name="custom_fields[<?= e($fName) ?>]"
                                                   class="form-control"
                                                   placeholder="<?= e($fPlaceholder) ?>"
                                                   <?= isset($field['min']) ? 'min="' . e($field['min']) . '"' : '' ?>
                                                   <?= isset($field['max']) ? 'max="' . e($field['max']) . '"' : '' ?>
                                                   <?= $fReq ? 'required' : '' ?>>
                                        <?php else: ?>
                                            <input type="text"
                                                   id="<?= e($inputId) ?>"
                                                   name="custom_fields[<?= e($fName) ?>]"
                                                   class="form-control"
                                                   placeholder="<?= e($fPlaceholder) ?>"
                                                   <?= $fReq ? 'required' : '' ?>>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="description">Begründung *</label>
                        <textarea id="description" name="description" rows="4" class="form-control" required minlength="10"
                                  placeholder="Begründung der Anfrage"><?= e($activeItem->defaultDescriptionTemplate ?? '') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="attachment">Anhang (max. 10 MB)</label>
                        <input type="file" id="attachment" name="attachment" class="form-control"
                               accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                    </div>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">Anfrage einreichen</button>
                        <a href="/tickets" class="btn btn-outline">Abbrechen</a>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <aside class="card">
        <div class="card-header">
            <h2>Leistungen</h2>
        </div>
        <div class="form-stack">
            <?php foreach ($catalogItems as $item): ?>
                <a href="/tickets/create-request?catalog_item_id=<?= e($item->id) ?>"
                   class="catalog-side-link <?= ($activeItem !== null && $item->id === $activeItem->id) ? 'active' : '' ?>">
                    <div><strong><?= e($item->name) ?></strong></div>
                    <small class="text-muted"><?= e($item->category) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    </aside>
</div>
