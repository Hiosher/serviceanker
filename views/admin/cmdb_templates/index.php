<?php
/**
 * @var string|null $pageTitle
 * @var array<string, \App\Models\CmdbTypeTemplate> $templates
 * @var list<\App\Enums\CiType> $ciTypes
 */
?>
<div class="mb-4 flex-between">
    <div>
        <h2>CMDB Attribut-Vorlagen</h2>
        <p class="text-muted mb-0">Definieren Sie typ-spezifische Zusatzfelder für Configuration Items. Diese erscheinen beim Anlegen, Bearbeiten und in der Detailansicht als strukturierte Formularfelder.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="/cmdb" class="btn btn-outline btn-sm">&larr; Zurück zum Inventar</a>
        <a href="/admin/cmdb/templates/create" class="btn btn-primary btn-sm">+ Neue Vorlage erstellen</a>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Gerätetyp</th>
                    <th>Enum-Schlüssel</th>
                    <th>Definierte Felder</th>
                    <th>Feld-Vorschau</th>
                    <th>Letzte Änderung</th>
                    <th class="text-end">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ciTypes as $type): ?>
                    <?php
                    $template = $templates[$type->value] ?? null;
                    $fields = $template?->fields ?? [];
                    ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span><?= $type->icon() ?></span>
                                <strong><?= e($type->label()) ?></strong>
                            </div>
                        </td>
                        <td>
                            <code class="font-monospace"><?= e($type->value) ?></code>
                        </td>
                        <td>
                            <?php if (count($fields) > 0): ?>
                                <span class="badge badge-primary"><?= count($fields) ?> Feld(er)</span>
                            <?php else: ?>
                                <span class="badge badge-neutral">Keine Vorlage</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($fields)): ?>
                                <div style="display:flex; flex-wrap:wrap; gap:0.25rem;">
                                    <?php foreach (array_slice($fields, 0, 4) as $f): ?>
                                        <span class="badge" style="background:#f1f5f9; color:#334155; border:1px solid #cbd5e1; font-size:0.75rem;">
                                            <?= e($f->label) ?><?= $f->required ? ' *' : '' ?>
                                        </span>
                                    <?php endforeach; ?>
                                    <?php if (count($fields) > 4): ?>
                                        <span class="badge" style="background:#e2e8f0; color:#475569; font-size:0.75rem;">+<?= count($fields) - 4 ?> weitere</span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted small">Standard (nur Freitext-JSON)</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $template?->updatedAt ? e(\App\Core\View::formatLocal($template->updatedAt, 'd.m.Y H:i')) : '—' ?>
                        </td>
                        <td class="text-end">
                            <?php if (count($fields) > 0): ?>
                                <a href="/admin/cmdb/templates/<?= e($type->value) ?>" class="btn btn-outline btn-sm">
                                    <?= svg_icon('edit') ?> Vorlage bearbeiten
                                </a>
                            <?php else: ?>
                                <a href="/admin/cmdb/templates/create?type=<?= e($type->value) ?>" class="btn btn-primary btn-sm">
                                    + Vorlage erstellen
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
