<?php
/**
 * @var \App\Models\User $user
 * @var list<\App\Models\UserDeputy> $myDeputies
 * @var list<\App\Models\UserDeputy> $representedByMe
 * @var list<\App\Models\User> $assignableUsers
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Genehmigungs-Stellvertreter</h2>
        <a href="/profile" class="btn btn-secondary">
            &larr; Zurück zum Profil
        </a>
    </div>

    <div class="card-body">
        <div class="deputy-info-box">
            <div class="text-primary">
                <?= svg_icon('shield') ?>
            </div>
            <div class="text-sm text-muted">
                <strong>Revisionssichere Vertretung:</strong> Wenn dein Stellvertreter eine Genehmigung für dich erteilt oder ablehnt, wird dies im Änderungsprotokoll (Audit-Trail) und im Vorgangsverlauf transparent dokumentiert (<em>„in Stellvertretung entschieden durch...“</em>).
            </div>
        </div>

        <!-- 1. Meine Stellvertreter -->
        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Meine hinterlegten Stellvertreter</legend>

            <?php if (empty($myDeputies)): ?>
                <p class="text-muted text-sm">
                    Du hast derzeit keine Stellvertreter hinterlegt. Anstehende Genehmigungsschritte können nur von dir selbst oder Systemadministratoren entschieden werden.
                </p>
            <?php else: ?>
                <div class="table-responsive mb-md">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Stellvertreter</th>
                                <th>E-Mail</th>
                                <th>Gültigkeitszeitraum</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myDeputies as $deputy): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($deputy->deputyName ?? 'Benutzer #' . $deputy->deputyUserId) ?></strong>
                                    </td>
                                    <td class="text-muted">
                                        <?= e($deputy->deputyEmail ?? '–') ?>
                                    </td>
                                    <td class="text-mono text-xs">
                                        <?php if ($deputy->validFrom || $deputy->validUntil): ?>
                                            <?= e($deputy->validFrom ? date('d.m.Y', strtotime($deputy->validFrom)) : 'sofort') ?>
                                            &ndash;
                                            <?= e($deputy->validUntil ? date('d.m.Y', strtotime($deputy->validUntil)) : 'unbefristet') ?>
                                        <?php else: ?>
                                            <span class="text-muted">Dauerhaft / Unbefristet</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($deputy->isCurrentlyValid()): ?>
                                            <span class="badge badge-success">Aktiv &amp; Gültig</span>
                                        <?php elseif (!$deputy->isActive): ?>
                                            <span class="badge badge-neutral">Deaktiviert</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Außerhalb Zeitraum</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center whitespace-nowrap">
                                        <form method="post" action="/profile/deputies/<?= e($deputy->id) ?>/toggle" class="d-inline">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" title="<?= $deputy->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                <?= $deputy->isActive ? 'Pausieren' : 'Aktivieren' ?>
                                            </button>
                                        </form>
                                        <form method="post" action="/profile/deputies/<?= e($deputy->id) ?>/delete" class="d-inline" data-confirm="Möchtest du diese Stellvertretung wirklich entfernen?" data-confirm-title="Stellvertretung entfernen">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="Löschen">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- Formular: Neuen Stellvertreter hinzufügen -->
            <div class="deputy-add-box">
                <h3 class="text-sm fw-bold mt-0 mb-md">Neuen Stellvertreter benennen</h3>
                <form method="post" action="/profile/deputies" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="deputy-form-grid">
                        <div class="form-group mb-0">
                            <label for="deputy_user_id">Kollege / Benutzer *</label>
                            <select id="deputy_user_id" name="deputy_user_id" class="form-control form-control-sm" required>
                                <option value="">– Benutzer auswählen –</option>
                                <?php foreach ($assignableUsers as $u): ?>
                                    <option value="<?= e($u->id) ?>">
                                        <?= e($u->fullName()) ?> (<?= e($u->roleName) ?><?= $u->department ? ' · ' . e($u->department) : '' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="valid_from">Gültig ab</label>
                            <input type="date" id="valid_from" name="valid_from" class="form-control form-control-sm">
                        </div>

                        <div class="form-group mb-0">
                            <label for="valid_until">Gültig bis</label>
                            <input type="date" id="valid_until" name="valid_until" class="form-control form-control-sm">
                        </div>
                    </div>

                    <div class="flex-end mt-md">
                        <button type="submit" class="btn btn-sm btn-primary">
                            <?= svg_icon('plus') ?> Stellvertreter hinzufügen
                        </button>
                    </div>
                </form>
            </div>
        </fieldset>

        <!-- 2. Für wen bin ich als Stellvertreter hinterlegt? -->
        <fieldset class="profile-fieldset">
            <legend class="profile-legend">Für wen vertrete ich Genehmigungen?</legend>

            <?php if (empty($representedByMe)): ?>
                <p class="text-muted text-sm mb-0">
                    Du bist derzeit von keinem Kollegen als Stellvertreter benannt.
                </p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Vertretene Person</th>
                                <th>E-Mail</th>
                                <th>Gültigkeitszeitraum</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($representedByMe as $rep): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($rep->userName ?? 'Benutzer #' . $rep->userId) ?></strong>
                                    </td>
                                    <td class="text-muted">
                                        <?= e($rep->userEmail ?? '–') ?>
                                    </td>
                                    <td class="text-mono text-xs">
                                        <?php if ($rep->validFrom || $rep->validUntil): ?>
                                            <?= e($rep->validFrom ? date('d.m.Y', strtotime($rep->validFrom)) : 'sofort') ?>
                                            &ndash;
                                            <?= e($rep->validUntil ? date('d.m.Y', strtotime($rep->validUntil)) : 'unbefristet') ?>
                                        <?php else: ?>
                                            <span class="text-muted">Dauerhaft / Unbefristet</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($rep->isCurrentlyValid()): ?>
                                            <span class="badge badge-success">Aktiv &amp; Vertretungsberechtigt</span>
                                        <?php elseif (!$rep->isActive): ?>
                                            <span class="badge badge-neutral">Deaktiviert</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Außerhalb Zeitraum</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </fieldset>
    </div>
</div>
