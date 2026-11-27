<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var array<string, \App\Models\CmdbTypeTemplate> $templates
 * @var list<\App\Enums\CiType> $ciTypes
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/cmdb" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zum Inventar
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/admin/cmdb/templates/create" class="btn btn-primary btn-sm">
            <?= svg_icon('plus') ?> Neue Vorlage
        </a>
    </div>
</div>

<div class="card p-0">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Gerätetyp</th>
                    <th>Technischer Schlüssel</th>
                    <th>Definierte Felder</th>
                    <th>Feld-Vorschau</th>
                    <th>Letzte Änderung</th>
                    <th class="text-right">Aktion</th>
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
                            <div class="adm-cmdb-type-cell">
                                <?= $type->icon() ?>
                                <strong><?= e($type->label()) ?></strong>
                            </div>
                        </td>
                        <td>
                            <code class="adm-int-code-chip text-mono"><?= e($type->value) ?></code>
                        </td>
                        <td>
                            <?php if (count($fields) > 0): ?>
                                <span class="badge badge-primary"><?= (int) count($fields) ?> Feld(er)</span>
                            <?php else: ?>
                                <span class="badge badge-neutral">Keine Vorlage</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($fields)): ?>
                                <div class="adm-int-badge-wrap">
                                    <?php foreach (array_slice($fields, 0, 4) as $f): ?>
                                        <span class="badge badge-neutral">
                                            <?= e($f->label) ?><?= $f->required ? ' *' : '' ?>
                                        </span>
                                    <?php endforeach; ?>
                                    <?php if (count($fields) > 4): ?>
                                        <span class="badge badge-info">+<?= (int) (count($fields) - 4) ?> weitere</span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted">Standard (nur Freitext-JSON)</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-mono">
                            <?= $template?->updatedAt ? e(\App\Core\View::formatLocal($template->updatedAt, 'd.m.Y H:i')) : '–' ?>
                        </td>
                        <td class="text-right">
                            <?php if (count($fields) > 0): ?>
                                <a href="/admin/cmdb/templates/<?= e($type->value) ?>" class="btn btn-outline btn-sm">
                                    <?= svg_icon('edit') ?> Vorlage bearbeiten
                                </a>
                            <?php else: ?>
                                <a href="/admin/cmdb/templates/create?type=<?= e($type->value) ?>" class="btn btn-secondary btn-sm">
                                    <?= svg_icon('plus') ?> Vorlage erstellen
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
