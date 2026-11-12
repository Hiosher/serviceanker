<?php
/**
 * @var list<\App\Models\User> $users
 * @var string $nextNumber
 * @var list<\App\Enums\ContractStatus> $contractStatuses
 * @var list<\App\Enums\ContractType> $contractTypes
 */
$currentUserId = (int) \App\Core\Session::get('user_id', 0);
?>
<div class="mb-lg flex-between">
    <a href="/contracts" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zur Übersicht</a>
</div>

<div class="card form-card-medium">
    <div class="card-header">
        <h2>Neuen IT-Vertrag anlegen</h2>
    </div>
    <div class="card-body">
        <form method="post" action="/contracts" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="contract_number">Vertragsnummer *</label>
                    <input type="text" id="contract_number" name="contract_number" class="form-control" required value="<?= e($nextNumber) ?>">
                    <small class="text-muted">Eindeutige interne oder externe Vertragsnummer.</small>
                </div>
                <div class="form-group mb-0">
                    <label for="title">Vertragstitel *</label>
                    <input type="text" id="title" name="title" class="form-control" required placeholder="z. B. Wartungsvertrag Netzwerk-Switches">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="contract_type">Vertragstyp *</label>
                    <select id="contract_type" name="contract_type" class="form-control" required>
                        <?php foreach ($contractTypes as $tp): ?>
                            <option value="<?= e($tp->value) ?>"><?= e($tp->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="vendor_name">Lieferant / Partner / Hersteller *</label>
                    <input type="text" id="vendor_name" name="vendor_name" class="form-control" required placeholder="z. B. Cisco Systems GmbH, Dell Technologies">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cost_amount">Kostenbetrag (&euro;)</label>
                    <input type="number" step="0.01" id="cost_amount" name="cost_amount" class="form-control" placeholder="z. B. 12500.00">
                </div>
                <div class="form-group mb-0">
                    <label for="cost_interval">Zahlungsintervall</label>
                    <select id="cost_interval" name="cost_interval" class="form-control">
                        <option value="yearly">Jährlich</option>
                        <option value="monthly">Monatlich</option>
                        <option value="one_time">Einmalig</option>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cost_center">Kostenstelle (KST)</label>
                    <input type="text" id="cost_center" name="cost_center" class="form-control" placeholder="z. B. KST-4200 (IT-Infrastruktur)">
                </div>
                <div class="form-group mb-0">
                    <label for="responsible_user_id">Fachlicher Verantwortlicher *</label>
                    <select id="responsible_user_id" name="responsible_user_id" class="form-control" data-searchable="true" required>
                        <option value="">– Verantwortlichen auswählen –</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u->id ?>" <?= $u->id === $currentUserId ? 'selected' : '' ?>>
                                <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="start_date">Vertragsbeginn *</label>
                    <input type="date" id="start_date" name="start_date" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="end_date">Vertragsende / Laufzeitende</label>
                    <input type="date" id="end_date" name="end_date" class="form-control">
                    <small class="text-muted">Leer lassen bei unbefristeter Laufzeit.</small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cancellation_period_days">Kündigungsfrist (in Tagen) *</label>
                    <input type="number" id="cancellation_period_days" name="cancellation_period_days" class="form-control" required value="90">
                    <small class="text-muted">Tage vor Laufzeitende für Kündigungsstichtag (Standard: 90 Tage).</small>
                </div>
                <div class="form-group mb-0">
                    <label for="auto_renewal_months">Automatische Verlängerung (in Monaten)</label>
                    <input type="number" id="auto_renewal_months" name="auto_renewal_months" class="form-control" value="12">
                    <small class="text-muted">Dauer der stillschweigenden Verlängerung (Standard: 12 Monate).</small>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="status">Vertragsstatus *</label>
                <select id="status" name="status" class="form-control" required>
                    <?php foreach ($contractStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="notes">Notizen &amp; Vertragsdetails</label>
                <textarea id="notes" name="notes" rows="3" class="form-control" placeholder="Vertragsklauseln, Kündigungsmodalitäten, Servicevereinbarungen (SLA)…"></textarea>
            </div>

            <div class="form-actions-end">
                <a href="/contracts" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Vertrag anlegen</button>
            </div>
        </form>
    </div>
</div>
