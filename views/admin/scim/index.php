<?php
/**
 * @var list<\App\Models\ScimApiToken> $tokens
 * @var list<\App\Models\ScimGroupMapping> $mappings
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\ServiceCenter> $centers
 * @var \App\DTOs\Module\ModuleStatusInfoDto $status
 * @var string $scimBaseUrl
 */
use App\Core\Session;
use App\Middleware\CsrfMiddleware;

$newScimToken = Session::getFlash('new_scim_token');
?>
<div class="mb-4 flex-between">
    <div>
        <h2>SCIM 2.0 Identity Provisioning</h2>
        <p class="text-muted">Automatisierte Benutzer- und Gruppenbereitstellung aus Cloud-IdPs (Microsoft Entra ID, Okta) gemäß RFC 7643 &amp; RFC 7644.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="/admin/settings" class="btn btn-outline btn-sm">&larr; Zurück zu den Einstellungen</a>
    </div>
</div>

<?php if ($newScimToken): ?>
    <div class="alert alert-warning mb-4" style="border-left: 5px solid #f59e0b; background: #fffbeb; padding: 1.25rem; border-radius: 6px;">
        <h4 style="color: #b45309; margin-top:0; display:flex; align-items:center; gap:0.5rem;">
            <?= svg_icon('shield') ?> Neues SCIM Bearer-Token generiert
        </h4>
        <p class="mb-2" style="color: #92400e; font-size: 0.95rem;">
            <strong>Wichtig:</strong> Kopiere dieses Bearer-Token jetzt. Aus Sicherheitsgründen wird es im Klartext <strong>nicht wieder angezeigt</strong>!
        </p>
        <div class="d-flex align-items-center gap-2">
            <input type="text" id="new_scim_token_field" class="form-control font-monospace" style="font-weight:700; background:#ffffff; color:#0f172a;" value="<?= e($newScimToken) ?>" readonly>
            <button type="button" class="btn btn-primary" onclick="navigator.clipboard.writeText(document.getElementById('new_scim_token_field').value); window.ServiceAnker ? window.ServiceAnker.toast.success('SCIM-Token in die Zwischenablage kopiert!') : null;">
                <?= svg_icon('copy') ?> Kopieren
            </button>
        </div>
    </div>
<?php endif; ?>

<!-- Modulstatus & Endpunkt-Informationen -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <h3 class="card-title">Schnittstellen-Konfiguration &amp; Status</h3>
        <div>
            <?php if ($status->isEnabled): ?>
                <span class="badge bg-success"><?= svg_icon('check-circle') ?> SCIM Aktiv</span>
            <?php else: ?>
                <span class="badge bg-warning"><?= svg_icon('alert-octagon') ?> SCIM Inaktiv (Modul deaktiviert)</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label text-muted small">SCIM 2.0 Basis-URL (Endpoint)</label>
                <div class="d-flex align-items-center gap-2">
                    <input type="text" class="form-control font-monospace text-sm" value="<?= e($scimBaseUrl) ?>" readonly id="scim_base_url_field">
                    <button type="button" class="btn btn-outline btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('scim_base_url_field').value); window.ServiceAnker ? window.ServiceAnker.toast.success('Basis-URL kopiert!') : null;">
                        <?= svg_icon('copy') ?>
                    </button>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label text-muted small">Unterstützte Ressourcen</label>
                <div class="text-sm">
                    <code>/Users</code> (Benutzer CRUD &amp; PATCH), <code>/Groups</code> (Rollen-Sync), <code>/ServiceProviderConfig</code>, <code>/Schemas</code>
                </div>
            </div>
        </div>
        <?php if (!$status->isEnabled): ?>
            <div class="alert alert-info mt-3 mb-0" style="font-size:0.9rem;">
                Hinweis: Das SCIM-Modul ist derzeit in den Systemeinstellungen deaktiviert. Alle Anfragen an <code>/api/scim/v2/*</code> antworten mit HTTP 503.
                Du kannst das Modul unter <a href="/admin/settings?tab=modules">Systemeinstellungen &rarr; Modulverwaltung</a> über das Vier-Augen-Prinzip aktivieren.
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Tokens -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header flex-between">
                <h3 class="card-title">SCIM API-Tokens</h3>
                <span class="badge bg-secondary"><?= count($tokens) ?> Tokens</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($tokens)): ?>
                    <div class="p-4 text-center text-muted">
                        Es wurden noch keine SCIM API-Tokens generiert.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Präfix</th>
                                    <th>Status</th>
                                    <th>Gültig bis</th>
                                    <th>Zuletzt genutzt</th>
                                    <th class="text-end">Aktion</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tokens as $t): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($t->name) ?></strong>
                                            <?php if ($t->createdByName): ?>
                                                <br><small class="text-muted">Erstellt von <?= e($t->createdByName) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><code><?= e($t->tokenPrefix) ?></code></td>
                                        <td>
                                            <?php if (!$t->isActive): ?>
                                                <span class="badge bg-danger">Widerrufen</span>
                                            <?php elseif ($t->isExpired(new DateTimeImmutable())): ?>
                                                <span class="badge bg-warning">Abgelaufen</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Aktiv</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-sm">
                                            <?= $t->expiresAt ? e($t->expiresAt->format('d.m.Y H:i')) : '<span class="text-muted">Unbegrenzt</span>' ?>
                                        </td>
                                        <td class="text-sm text-muted">
                                            <?= $t->lastUsedAt ? e($t->lastUsedAt->format('d.m.Y H:i')) : 'Nie' ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($t->isActive): ?>
                                                <form action="/admin/scim/tokens/<?= $t->id ?>/revoke" method="POST" data-confirm="Möchtest du dieses SCIM-Token wirklich widerrufen? Eingehende IdP-Synchronisationen über dieses Token werden sofort blockiert." data-confirm-title="SCIM-Token widerrufen" style="display:inline;">
                                                    <?= CsrfMiddleware::field() ?>
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="Token widerrufen">
                                                        Widerrufen
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted text-sm">–</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Token generieren Formular -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Neues SCIM-Token erzeugen</h3>
            </div>
            <div class="card-body">
                <form action="/admin/scim/tokens" method="POST">
                    <?= CsrfMiddleware::field() ?>
                    <div class="mb-3">
                        <label for="token_name" class="form-label">Name / System <span class="text-danger">*</span></label>
                        <input type="text" id="token_name" name="name" class="form-control" required placeholder="z. B. Entra ID Provisioning Agent" maxlength="100">
                        <div class="form-text">Beschreibender Name zur Wiedererkennung im Audit-Trail.</div>
                    </div>
                    <div class="mb-3">
                        <label for="expires_days" class="form-label">Gültigkeitsdauer</label>
                        <select id="expires_days" name="expires_days" class="form-select">
                            <option value="30">30 Tage</option>
                            <option value="90" selected>90 Tage (Empfohlen)</option>
                            <option value="180">180 Tage</option>
                            <option value="365">1 Jahr (365 Tage)</option>
                            <option value="0">Unbegrenzt (Nicht empfohlen)</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <?= svg_icon('key') ?> Token generieren
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Mappings Liste -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header flex-between">
                <h3 class="card-title">Gruppen- &amp; Rollen-Mappings</h3>
                <span class="badge bg-secondary"><?= count($mappings) ?> Mappings</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($mappings)): ?>
                    <div class="p-4 text-center text-muted">
                        Es wurden noch keine SCIM Gruppen-Mappings angelegt. Benutzer ohne gemappte Gruppe erhalten die Standardrolle <em>Requester</em>.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>IdP-Gruppenname</th>
                                    <th>Ziel-Rolle</th>
                                    <th>Ziel-Service-Center</th>
                                    <th class="text-end">Aktion</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mappings as $m): ?>
                                    <tr>
                                        <td><strong><?= e($m->scimGroupName) ?></strong></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= e($m->roleName ?? $m->roleSlug ?? 'Unbekannt') ?></span>
                                        </td>
                                        <td>
                                            <?= $m->serviceCenterName ? e($m->serviceCenterName) : '<span class="text-muted">–</span>' ?>
                                        </td>
                                        <td class="text-end">
                                            <form action="/admin/scim/mappings/<?= $m->id ?>/delete" method="POST" data-confirm="Möchtest du dieses Gruppen-Mapping wirklich löschen?" data-confirm-title="Gruppen-Mapping löschen" style="display:inline;">
                                                <?= CsrfMiddleware::field() ?>
                                                <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                    Löschen
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Mapping anlegen Formular -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Neues Mapping anlegen</h3>
            </div>
            <div class="card-body">
                <form action="/admin/scim/mappings" method="POST">
                    <?= CsrfMiddleware::field() ?>
                    <div class="mb-3">
                        <label for="scim_group_name" class="form-label">IdP-Gruppenname <span class="text-danger">*</span></label>
                        <input type="text" id="scim_group_name" name="scim_group_name" class="form-control" required placeholder="z. B. SG-ServiceDesk-Agents oder Entra-Admins" maxlength="150">
                        <div class="form-text">Exakter Gruppenname wie im Identity Provider (Entra ID, Okta) übermittelt.</div>
                    </div>
                    <div class="mb-3">
                        <label for="target_role_id" class="form-label">Ziel-Rolle (ServiceAnker) <span class="text-danger">*</span></label>
                        <select id="target_role_id" name="target_role_id" class="form-select" required>
                            <option value="">– Bitte Rolle wählen –</option>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= $r->id ?>"><?= e($r->name) ?> (<?= e($r->slug) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="target_service_center_id" class="form-label">Ziel-Service-Center (Optional)</label>
                        <select id="target_service_center_id" name="target_service_center_id" class="form-select">
                            <option value="">– Kein Service-Center zuweisen –</option>
                            <?php foreach ($centers as $c): ?>
                                <option value="<?= $c->id ?>"><?= e($c->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Weist den Benutzer bei Zuweisung dieser Gruppe automatisch diesem Service-Center zu.</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <?= svg_icon('plus') ?> Mapping speichern
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

