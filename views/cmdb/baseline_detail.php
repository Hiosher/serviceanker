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
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2>Baseline <?= e($baseline->baselineNumber) ?>: <?= e($baseline->name) ?></h2>
                <span class="badge <?= e($baseline->status->badgeClass()) ?>"><?= e($baseline->status->label()) ?></span>
            </div>
            <p class="text-muted text-sm mt-xs">Eingefrorener Soll-Stand vom <?= e($baseline->createdAt->format('d.m.Y H:i')) ?> UTC</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">&larr; Zurück zu Baselines</a>
            <a href="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="btn btn-outline btn-sm">Live-Diff berechnen</a>
            <?php if ($baseline->status === \App\Enums\CiBaselineStatus::DRAFT && (\App\Core\Session::hasPermission('cmdb.baseline_manage') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                <form method="post" action="/cmdb/baselines/<?= (int) $baseline->id ?>/approve"
                      data-confirm="Möchtest du diese Baseline freigeben? Eine bestehende aktive Baseline für diesen Service wird automatisch abgelöst."
                      data-confirm-title="Baseline freigeben"
                      data-confirm-type="primary"
                      data-confirm-btn="Freigeben &amp; Aktivieren"
                      style="display:inline;">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-primary btn-sm">Freigeben &amp; Aktivieren</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid grid-2 gap-md p-md border-top">
        <div>
            <table class="table-sm">
                <tr>
                    <td class="text-muted" style="width: 140px;">Bezugsservice:</td>
                    <td><strong><?= $baseline->serviceCiName ? e($baseline->serviceCiName) : 'Global / Übergreifend' ?></strong></td>
                </tr>
                <tr>
                    <td class="text-muted">Erstellt von:</td>
                    <td><?= e($baseline->createdByName) ?> am <?= e($baseline->createdAt->format('d.m.Y H:i')) ?></td>
                </tr>
                <tr>
                    <td class="text-muted">Freigegeben von:</td>
                    <td>
                        <?php if ($baseline->approvedByName): ?>
                            <?= e($baseline->approvedByName) ?> am <?= e($baseline->approvedAt?->format('d.m.Y H:i') ?? '') ?>
                        <?php else: ?>
                            <span class="text-muted">Noch nicht freigegeben</span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>
        <div>
            <strong>Beschreibung:</strong>
            <p class="text-sm text-muted mt-xs"><?= $baseline->description ? nl2br(e($baseline->description)) : 'Keine Beschreibung hinterlegt.' ?></p>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h3>Eingefrorene Configuration Items (<?= count($items) ?>)</h3>
        <form method="get" action="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="d-flex gap-2">
            <select name="compare_with" class="form-control form-control-sm" style="max-width: 250px;">
                <option value="">-- Diff gegen Live-Stand --</option>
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
        <table class="table">
            <thead>
                <tr>
                    <th>CI-Nummer</th>
                    <th>Name</th>
                    <th>Typ</th>
                    <th>Status im Snapshot</th>
                    <th>IP-Adresse</th>
                    <th>Standort</th>
                    <th>Eingefrorene Attribute & Relationen</th>
                    <th class="text-right">Live-Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $snap = $item->snapshotData; ?>
                    <tr>
                        <td>
                            <a href="/cmdb/<?= (int) $item->ciId ?>" class="font-bold">
                                <?= e($item->ciNumber) ?>
                            </a>
                        </td>
                        <td><?= e($item->ciName) ?></td>
                        <td><span class="badge badge-neutral"><?= e($item->ciType) ?></span></td>
                        <td><?= e((string) ($snap['status'] ?? '–')) ?></td>
                        <td><?= e((string) ($snap['ip_address'] ?? '–')) ?></td>
                        <td><?= e((string) ($snap['location'] ?? '–')) ?></td>
                        <td>
                            <?php if (!empty($snap['attributes'])): ?>
                                <details class="text-xs">
                                    <summary class="cursor-pointer text-primary">Attribute anzeigen (<?= count($snap['attributes']) ?>)</summary>
                                    <pre class="bg-light p-xs rounded mt-xs text-xs"><?= e(json_encode($snap['attributes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                </details>
                            <?php else: ?>
                                <span class="text-muted text-xs">–</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right">
                            <a href="/cmdb/<?= (int) $item->ciId ?>/topology" class="btn btn-outline btn-xs">Topologie</a>
                            <a href="/cmdb/<?= (int) $item->ciId ?>" class="btn btn-outline btn-xs">CI öffnen</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

