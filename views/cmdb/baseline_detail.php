<?php
/**
 * @var string $pageTitle
 * @var \App\Models\CiBaseline $baseline
 * @var list<\App\Models\CiBaselineItem> $items
 * @var list<\App\Models\CiBaseline> $allBaselines
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div class="action-group">
            <h2>Soll-Konfiguration (Baseline) <?= e($baseline->baselineNumber) ?>: <?= e($baseline->name) ?></h2>
            <span class="badge <?= e($baseline->status->badgeClass()) ?>"><?= e($baseline->status->label()) ?></span>
        </div>
        <div class="action-group">
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zu Baselines</a>
            <a href="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="btn btn-outline btn-sm">Soll-Ist-Vergleich</a>
            <?php if ($baseline->status === \App\Enums\CiBaselineStatus::DRAFT && (\App\Core\Session::hasPermission('cmdb.baseline_manage') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                <form method="post" action="/cmdb/baselines/<?= (int) $baseline->id ?>/approve"
                      data-confirm="Möchtest du diese Soll-Konfiguration (Baseline) freigeben? Eine bestehende aktive Baseline für diesen Service wird automatisch abgelöst."
                      data-confirm-title="Baseline freigeben"
                      data-confirm-type="primary"
                      data-confirm-btn="Freigeben &amp; Aktivieren"
                      class="inline-form">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-primary btn-sm">Freigeben &amp; Aktivieren</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <div class="grid-two-col">
            <dl class="meta-list">
                <dt>Bezugsservice:</dt>
                <dd><strong><?= $baseline->serviceCiName ? e($baseline->serviceCiName) : 'Global / Übergreifend' ?></strong></dd>

                <dt>Eingefroren am:</dt>
                <dd><?= e($baseline->createdAt->format('d.m.Y H:i')) ?> UTC</dd>

                <dt>Erstellt von:</dt>
                <dd><?= e($baseline->createdByName) ?></dd>

                <dt>Freigegeben von:</dt>
                <dd>
                    <?php if ($baseline->approvedByName): ?>
                        <?= e($baseline->approvedByName) ?> am <?= e($baseline->approvedAt?->format('d.m.Y H:i') ?? '') ?>
                    <?php else: ?>
                        <span class="text-muted">Noch nicht freigegeben</span>
                    <?php endif; ?>
                </dd>
            </dl>
            <div>
                <strong>Beschreibung:</strong>
                <p class="text-muted mb-0"><?= $baseline->description ? nl2br(e($baseline->description)) : 'Keine Beschreibung hinterlegt.' ?></p>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h3>Eingefrorene Inventarobjekte (CIs) (<?= (int) count($items) ?>)</h3>
        <form method="get" action="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="action-group">
            <select name="compare_with" class="form-control form-control-sm">
                <option value="">– Vergleich gegen aktuellen Ist-Stand –</option>
                <?php foreach ($allBaselines as $ob): ?>
                    <?php if ($ob->id !== $baseline->id): ?>
                        <option value="<?= (int) $ob->id ?>">Gegen <?= e($ob->baselineNumber) ?> (<?= e($ob->name) ?>)</option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Vergleichen</button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>CI-Nummer</th>
                    <th>Name</th>
                    <th>Typ</th>
                    <th>Status im Schnappschuss</th>
                    <th>IP-Adresse</th>
                    <th>Standort</th>
                    <th>Eingefrorene Attribute</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $snap = $item->snapshotData; ?>
                    <tr>
                        <td>
                            <a href="/cmdb/<?= (int) $item->ciId ?>" class="text-mono fw-bold">
                                <?= e($item->ciNumber) ?>
                            </a>
                        </td>
                        <td><?= e($item->ciName) ?></td>
                        <td><span class="badge badge-neutral"><?= e($item->ciType) ?></span></td>
                        <td><?= e((string) ($snap['status'] ?? '–')) ?></td>
                        <td><code><?= e((string) ($snap['ip_address'] ?? '–')) ?></code></td>
                        <td><?= e((string) ($snap['location'] ?? '–')) ?></td>
                        <td>
                            <?php if (!empty($snap['attributes']) && is_array($snap['attributes'])): ?>
                                <details>
                                    <summary class="text-primary">Attribute anzeigen (<?= (int) count($snap['attributes']) ?>)</summary>
                                    <pre class="cmdb-json-pre"><?= e((string) json_encode($snap['attributes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                </details>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right cell-nowrap">
                            <a href="/cmdb/<?= (int) $item->ciId ?>/topology" class="btn btn-outline btn-xs">Topologie</a>
                            <a href="/cmdb/<?= (int) $item->ciId ?>" class="btn btn-outline btn-xs">Öffnen</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
