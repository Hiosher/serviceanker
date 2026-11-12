<?php
use App\Enums\Impact;
use App\Enums\Urgency;

/**
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<string> $categories
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var \App\Models\ConfigurationItem|null $selectedCi
 * @var string|null $initialTitle
 * @var string|null $initialDescription
 */

$templates = $templates ?? [];
$serviceCenters = $serviceCenters ?? [];
$selectedCi = $selectedCi ?? null;
$incidentTemplatesJson = json_encode(array_map(fn($t) => [
    'id'                           => $t->id,
    'name'                         => $t->name,
    'category'                     => $t->category,
    'default_title_prefix'         => $t->defaultTitlePrefix,
    'default_description_template' => $t->defaultDescriptionTemplate,
    'default_impact'               => $t->defaultImpact->value,
    'default_urgency'              => $t->defaultUrgency->value,
    'default_service_center_id'    => $t->defaultServiceCenterId,
], $templates), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Störung melden</h2>
        </div>
        <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück</a>
    </div>

    <?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

    <form method="post" action="/tickets/incident" enctype="multipart/form-data" class="form-stack"
          data-incident-templates="<?= e($incidentTemplatesJson ?: '[]') ?>">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <?php if ($selectedCi !== null): ?>
            <input type="hidden" name="ci_id" value="<?= e($selectedCi->id) ?>">
            <div class="alert alert-info flex-between mb-md linked-ci-banner">
                <div>
                    <strong>Verknüpftes Gerät / System (CI):</strong>
                    <span><?= e($selectedCi->name) ?> (<code><?= e($selectedCi->ciNumber) ?></code>)</span>
                    <?php if ($selectedCi->assetTag): ?>
                        <span class="badge badge-neutral text-mono" style="margin-left:0.4rem;"><?= e($selectedCi->assetTag) ?></span>
                    <?php endif; ?>
                </div>
                <span class="badge <?= e($selectedCi->status->badgeClass()) ?>"><?= e($selectedCi->status->label()) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($templates !== []): ?>
            <div class="form-group template-picker-box">
                <label for="template_selector" style="font-weight:600;">Vorlage wählen</label>
                <select id="template_selector" class="form-control" data-searchable="true">
                    <option value="">– Keine Vorlage –</option>
                    <?php foreach ($templates as $tmpl): ?>
                        <option value="<?= e($tmpl->id) ?>">[<?= e($tmpl->category) ?>] <?= e($tmpl->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="title">Betreff *</label>
            <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                   value="<?= e($initialTitle ?? '') ?>"
                   placeholder="z.B. VPN-Verbindung bricht ab" autocomplete="off">
            <div id="deflection-suggestions" class="mt-sm" style="display:none;"></div>
        </div>

        <?php if (!empty($serviceCenters)): ?>
            <div class="form-group">
                <label for="service_center_id">Service-Center</label>
                <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true">
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= e($sc->id) ?>" <?= $sc->slug === 'it' ? 'selected' : '' ?>>
                            <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? ' (Vertraulich)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="category">Kategorie *</label>
                <select id="category" name="category" class="form-control" data-searchable="true" required>
                    <?php if (!empty($structuredCategories)): ?>
                        <?php foreach ($structuredCategories as $scat): ?>
                            <option value="<?= e($scat->name) ?>"
                                    data-global="<?= $scat->isGlobal ? '1' : '0' ?>"
                                    data-centers="<?= e(implode(',', $scat->serviceCenterIds)) ?>">
                                <?= e($scat->name) ?><?= $scat->isGlobal ? ' (Global)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="attachment">Anhang (max. 10 MB)</label>
                <input type="file" id="attachment" name="attachment" class="form-control"
                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
            </div>
        </div>

        <?php $roleSlug = (string) \App\Core\Session::get('role_slug', 'requester'); ?>
        <?php if ($roleSlug === 'requester'): ?>
            <div class="form-group">
                <label for="user_priority">Dringlichkeit / Priorität aus deiner Sicht</label>
                <select id="user_priority" name="user_priority" class="form-control">
                    <option value="low" selected>P4 – Niedrig (Standard: Regulärer Ablauf, keine akute Arbeitsblockade)</option>
                    <option value="medium">P3 – Mittel / Normal (Arbeit ist beeinträchtigt, aber Übergangslösung möglich)</option>
                    <option value="high">P2 – Hoch (Wichtige Arbeitsaufgabe komplett blockiert)</option>
                    <option value="critical">P1 – Kritisch (Ausfall betrifft gesamte Abteilung oder dringende Frist)</option>
                </select>
                <small class="text-muted d-block" style="font-size:0.85rem;margin-top:0.25rem;">
                    Wähle deine persönliche Einschätzung. Die verbindliche ITIL-Einwertung nach Auswirkung &amp; Dringlichkeit erfolgt durch den IT-Support bei Ticket-Übernahme.
                </small>
                <input type="hidden" id="impact" name="impact" value="low">
                <input type="hidden" id="urgency" name="urgency" value="low">
            </div>
        <?php else: ?>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="impact">Auswirkung *</label>
                    <select id="impact" name="impact" class="form-control" required>
                        <?php foreach ($impacts as $impact): ?>
                            <option value="<?= e($impact->value) ?>" <?= $impact === Impact::MEDIUM ? 'selected' : '' ?>>
                                <?= e($impact->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="urgency">Dringlichkeit *</label>
                    <select id="urgency" name="urgency" class="form-control" required>
                        <?php foreach ($urgencies as $urgency): ?>
                            <option value="<?= e($urgency->value) ?>" <?= $urgency === Urgency::MEDIUM ? 'selected' : '' ?>>
                                <?= e($urgency->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="description">Beschreibung *</label>
            <textarea id="description" name="description" rows="6" class="form-control" required minlength="10"
                      placeholder="Beschreibung der Störung"><?= e(!empty($initialDescription) ? $initialDescription : (!empty($initialTitle) ? $initialTitle : '')) ?></textarea>
            <div id="description-screenshot-preview" class="screenshot-preview-box"></div>
            <small class="text-muted d-block" style="font-size:0.8rem;margin-top:0.25rem;">
                <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> Tipp: Screenshots aus der Zwischenablage können per <kbd>Strg</kbd>+<kbd>V</kbd> direkt hier eingefügt werden.
            </small>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Störung melden</button>
            <a href="/tickets" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>

