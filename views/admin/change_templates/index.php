<?php
/**
 * @var list<\App\Models\ChangeTemplate> $templates
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/changes" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> Zu den Änderungen</a>
        <span class="badge badge-neutral"><?= (int) count($templates) ?> Change-Vorlagen</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/admin/change-deployment-types" class="btn btn-outline btn-sm"><?= svg_icon('layers') ?> Ausbringungstypen</a>
        <a href="/admin/change-templates/create" class="btn btn-primary btn-sm"><?= svg_icon('plus') ?> Neue Change-Vorlage</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <?php if (empty($templates)): ?>
            <div class="empty-state">
                <p>Noch keine Change-Vorlagen angelegt.</p>
                <a href="/admin/change-templates/create" class="btn btn-outline btn-sm">Erste Vorlage erstellen</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name &amp; Schlüssel</th>
                            <th>Kategorie</th>
                            <th>Standard-Art &amp; Risiko</th>
                            <th>Freigabe / Sichtbarkeit</th>
                            <th>Status</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $tpl): ?>
                            <tr>
                                <td>
                                    <strong><?= e($tpl->name) ?></strong>
                                    <div class="text-muted text-sm"><code><?= e($tpl->slug) ?></code></div>
                                </td>
                                <td><?= e($tpl->category) ?></td>
                                <td>
                                    <span class="badge <?= e($tpl->defaultChangeCategory->badgeClass()) ?>"><?= e($tpl->defaultChangeCategory->label()) ?></span>
                                    <span class="badge <?= e($tpl->defaultRiskLevel->badgeClass()) ?>"><?= e($tpl->defaultRiskLevel->label()) ?></span>
                                </td>
                                <td>
                                    <span class="badge <?= $tpl->requiresApproval ? 'badge-warning' : 'badge-success' ?>">
                                        <?= $tpl->requiresApproval ? 'CAB / Freigabe' : 'Vorautorisiert' ?>
                                    </span>
                                    <?php if ($tpl->isPublic): ?>
                                        <span class="badge badge-info">Endanwender</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Nur IT</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $tpl->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $tpl->isActive ? 'Aktiv' : 'Inaktiv' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-group">
                                        <a href="/admin/change-templates/<?= e($tpl->id) ?>/edit" class="btn btn-outline btn-sm">Bearbeiten</a>
                                        <form method="post" action="/admin/change-templates/<?= e($tpl->id) ?>/toggle" class="inline-form">
                                            <?= \App\Core\Csrf::tokenField() ?>
                                            <button type="submit" class="btn btn-ghost btn-sm"><?= $tpl->isActive ? 'Deaktivieren' : 'Aktivieren' ?></button>
                                        </form>
                                        <form method="post" action="/admin/change-templates/<?= e($tpl->id) ?>/delete" class="inline-form" data-confirm="Möchtest du diese Change-Vorlage wirklich löschen?">
                                            <?= \App\Core\Csrf::tokenField() ?>
                                            <button type="submit" class="btn btn-danger btn-sm">Löschen</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
