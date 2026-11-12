<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Natives, serverseitiges Rendering von ITIL-Diagrammen in responsives Vektor-SVG.
 *
 * Eliminiert die Notwendigkeit von Mermaid.js oder externen CDN-Bibliotheken (Zero-Dependency & Offline-First).
 */
final class NativeDiagramRenderer
{
    /**
     * Wandelt Mermaid-Quellcode serverseitig in ein responsives Inline-SVG um.
     */
    public static function render(string $code): string
    {
        $trimmed = trim($code);
        if (str_starts_with($trimmed, 'stateDiagram') || str_starts_with($trimmed, 'stateDiagram-v2')) {
            return self::renderStateDiagram($trimmed);
        }

        if (str_starts_with($trimmed, 'graph') || str_starts_with($trimmed, 'flowchart')) {
            return self::renderArchitectureDiagram($trimmed);
        }

        if (str_starts_with($trimmed, 'sequenceDiagram')) {
            return self::renderSequenceDiagram($trimmed);
        }

        return self::renderGenericDiagram($trimmed);
    }

    /**
     * Rendert das ITIL Ticket-Lebenszyklus-Zustandsdiagramm als natives SVG.
     */
    public static function renderStateDiagram(string $code): string
    {
        ob_start();
        ?>
<div class="native-diagram-card my-4 p-3 bg-white border rounded shadow-sm text-center" style="overflow-x:auto;">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom text-muted small px-2">
        <span style="font-weight:600;display:inline-flex;align-items:center;gap:0.35rem;"><?= IconHelper::render('refresh', ['class' => 'icon']) ?> ITIL-Ticketstatus &amp; Lebenszyklus (State Machine)</span>
        <span class="badge badge-success" style="font-size:0.7rem;">Natives Vektor-SVG</span>
    </div>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 980 420" style="width:100%; max-width:980px; height:auto; display:block; margin:0 auto; font-family:system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;">
        <defs>
            <marker id="arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#64748b" />
            </marker>
            <marker id="arrow-amber" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#d97706" />
            </marker>
            <marker id="arrow-green" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#059669" />
            </marker>
            <marker id="arrow-blue" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#2563eb" />
            </marker>
            <filter id="shadow" x="-5%" y="-5%" width="110%" height="115%">
                <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#0f172a" flood-opacity="0.06"/>
            </filter>
        </defs>

        <!-- Haupt-Verbindungslinien (Horizontal) -->
        <path d="M 45 200 L 80 200" stroke="#64748b" stroke-width="2" marker-end="url(#arrow)"/>
        <path d="M 190 200 L 230 200" stroke="#64748b" stroke-width="2" marker-end="url(#arrow)"/>
        <path d="M 340 200 L 380 200" stroke="#64748b" stroke-width="2" marker-end="url(#arrow)"/>
        <path d="M 530 200 L 600 200" stroke="#059669" stroke-width="2.5" marker-end="url(#arrow-green)"/>
        <path d="M 720 200 L 760 200" stroke="#64748b" stroke-width="2" marker-end="url(#arrow)"/>
        <path d="M 870 200 L 910 200" stroke="#64748b" stroke-width="2" marker-end="url(#arrow)"/>

        <!-- Abzweig: PendingCustomer (Oben) -->
        <path d="M 435 170 L 435 110" stroke="#d97706" stroke-width="2" stroke-dasharray="4 3" marker-end="url(#arrow-amber)"/>
        <path d="M 475 110 L 475 170" stroke="#2563eb" stroke-width="2" marker-end="url(#arrow-blue)"/>

        <!-- Abzweig: PendingVendor (Unten) -->
        <path d="M 435 230 L 435 290" stroke="#d97706" stroke-width="2" stroke-dasharray="4 3" marker-end="url(#arrow-amber)"/>
        <path d="M 475 290 L 475 230" stroke="#2563eb" stroke-width="2" marker-end="url(#arrow-blue)"/>

        <!-- Wiedereröffnungs-Schleife: Resolved -> InProgress -->
        <path d="M 660 230 C 660 380, 500 380, 500 232" fill="none" stroke="#dc2626" stroke-width="2" stroke-dasharray="5 3" marker-end="url(#arrow)"/>

        <!-- Start-Knoten -->
        <circle cx="30" cy="200" r="14" fill="#0f172a" />
        <text x="30" y="235" text-anchor="middle" font-size="11" fill="#64748b" font-weight="600">Start</text>

        <!-- Status 1: New -->
        <g filter="url(#shadow)">
            <rect x="80" y="170" width="110" height="60" rx="8" fill="#eff6ff" stroke="#3b82f6" stroke-width="2"/>
            <text x="135" y="198" text-anchor="middle" font-size="14" font-weight="bold" fill="#1e40af">New</text>
            <text x="135" y="216" text-anchor="middle" font-size="10.5" fill="#3b82f6">Erstellt</text>
        </g>

        <!-- Status 2: Assigned -->
        <g filter="url(#shadow)">
            <rect x="230" y="170" width="110" height="60" rx="8" fill="#eef2ff" stroke="#6366f1" stroke-width="2"/>
            <text x="285" y="198" text-anchor="middle" font-size="14" font-weight="bold" fill="#3730a3">Assigned</text>
            <text x="285" y="216" text-anchor="middle" font-size="10.5" fill="#6366f1">Zugewiesen</text>
        </g>

        <!-- Status 3: InProgress -->
        <g filter="url(#shadow)">
            <rect x="380" y="170" width="150" height="60" rx="8" fill="#fffbeb" stroke="#f59e0b" stroke-width="2.5"/>
            <text x="455" y="198" text-anchor="middle" font-size="14" font-weight="bold" fill="#92400e">InProgress</text>
            <text x="455" y="216" text-anchor="middle" font-size="10.5" fill="#b45309">In Bearbeitung</text>
        </g>

        <!-- Status: PendingCustomer (Oben) -->
        <g filter="url(#shadow)">
            <rect x="360" y="50" width="190" height="60" rx="8" fill="#fefce8" stroke="#ca8a04" stroke-width="2"/>
            <text x="455" y="76" text-anchor="middle" font-size="13" font-weight="bold" fill="#854d0e">PendingCustomer</text>
            <text x="455" y="96" text-anchor="middle" font-size="10.5" fill="#ca8a04">Warten auf Kunde (Frist pausiert)</text>
        </g>

        <!-- Status: PendingVendor (Unten) -->
        <g filter="url(#shadow)">
            <rect x="360" y="290" width="190" height="60" rx="8" fill="#fefce8" stroke="#ca8a04" stroke-width="2"/>
            <text x="455" y="316" text-anchor="middle" font-size="13" font-weight="bold" fill="#854d0e">PendingVendor</text>
            <text x="455" y="336" text-anchor="middle" font-size="10.5" fill="#ca8a04">Warten auf Drittanbieter (Frist pausiert)</text>
        </g>

        <!-- Status 4: Resolved -->
        <g filter="url(#shadow)">
            <rect x="600" y="170" width="120" height="60" rx="8" fill="#ecfdf5" stroke="#10b981" stroke-width="2.5"/>
            <text x="660" y="198" text-anchor="middle" font-size="14" font-weight="bold" fill="#065f46">Resolved</text>
            <text x="660" y="216" text-anchor="middle" font-size="10.5" fill="#059669">Gelöst (Pflichtfeld!)</text>
        </g>

        <!-- Status 5: Closed -->
        <g filter="url(#shadow)">
            <rect x="760" y="170" width="110" height="60" rx="8" fill="#f8fafc" stroke="#64748b" stroke-width="2"/>
            <text x="815" y="198" text-anchor="middle" font-size="14" font-weight="bold" fill="#1e293b">Closed</text>
            <text x="815" y="216" text-anchor="middle" font-size="10.5" fill="#64748b">Geschlossen</text>
        </g>

        <!-- Ende-Knoten -->
        <circle cx="930" cy="200" r="16" fill="#ffffff" stroke="#0f172a" stroke-width="2"/>
        <circle cx="930" cy="200" r="10" fill="#0f172a"/>
        <text x="930" y="235" text-anchor="middle" font-size="11" fill="#64748b" font-weight="600">Ende</text>

        <!-- Beschriftungen auf Pfaden -->
        <rect x="535" y="188" width="55" height="18" rx="4" fill="#ffffff" stroke="#e2e8f0" />
        <text x="562" y="201" text-anchor="middle" font-size="9" font-weight="bold" fill="#059669">Lösung</text>

        <rect x="525" y="358" width="120" height="18" rx="4" fill="#ffffff" stroke="#fecaca" />
        <text x="585" y="371" text-anchor="middle" font-size="9" font-weight="bold" fill="#b91c1c">Wiedereröffnung</text>
    </svg>
</div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Rendert die ServiceAnker High-Level Schichtenarchitektur als natives SVG.
     */
    public static function renderArchitectureDiagram(string $code): string
    {
        ob_start();
        ?>
<div class="native-diagram-card my-4 p-3 bg-white border rounded shadow-sm" style="overflow-x:auto;">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom text-muted small px-2">
        <span style="font-weight:600;display:inline-flex;align-items:center;gap:0.35rem;"><?= IconHelper::render('layers', ['class' => 'icon']) ?> ServiceAnker – High-Level Schichtenarchitektur (Clean Layering)</span>
        <span class="badge badge-success" style="font-size:0.7rem;">Natives Vektor-SVG</span>
    </div>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 920 740" style="width:100%; max-width:920px; height:auto; display:block; margin:0 auto; font-family:system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;">
        <defs>
            <marker id="arch-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#475569" />
            </marker>
            <marker id="arch-arrow-blue" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#2563eb" />
            </marker>
            <filter id="arch-shadow" x="-3%" y="-3%" width="106%" height="108%">
                <feDropShadow dx="0" dy="2" stdDeviation="2.5" flood-color="#0f172a" flood-opacity="0.05"/>
            </filter>
        </defs>

        <!-- TOP ENTRY: Client & WebServer -->
        <g filter="url(#arch-shadow)">
            <rect x="50" y="20" width="370" height="48" rx="6" fill="#eff6ff" stroke="#3b82f6" stroke-width="1.5"/>
            <text x="235" y="49" text-anchor="middle" font-size="12" font-weight="600" fill="#1e40af">Browser / REST-API Client / Webhook</text>

            <path d="M 420 44 L 500 44" stroke="#2563eb" stroke-width="2" marker-end="url(#arch-arrow-blue)"/>
            <text x="460" y="38" text-anchor="middle" font-size="9" font-weight="bold" fill="#2563eb">HTTPS</text>

            <rect x="500" y="20" width="370" height="48" rx="6" fill="#0f172a" stroke="#1e293b" stroke-width="1.5"/>
            <text x="685" y="49" text-anchor="middle" font-size="12" font-weight="600" fill="#f8fafc">Webserver / Entrypoint (public/index.php)</text>
        </g>

        <!-- DOWN ARROW TO MIDDLEWARE -->
        <path d="M 685 68 L 685 105" stroke="#475569" stroke-width="2" marker-end="url(#arch-arrow)"/>

        <!-- LAYER 1: Core Pipeline & Middleware -->
        <g filter="url(#arch-shadow)">
            <rect x="50" y="110" width="820" height="95" rx="8" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.5"/>
            <text x="70" y="132" font-size="12" font-weight="bold" fill="#334155">1. Core Pipeline &amp; Middleware-Stack</text>

            <rect x="70" y="145" width="145" height="44" rx="5" fill="#ffffff" stroke="#94a3b8" />
            <text x="142" y="172" text-anchor="middle" font-size="10.5" font-weight="500">HttpsEnforcement</text>

            <path d="M 215 167 L 230 167" stroke="#64748b" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="230" y="145" width="145" height="44" rx="5" fill="#ffffff" stroke="#94a3b8" />
            <text x="302" y="172" text-anchor="middle" font-size="10.5" font-weight="500">MaintenanceMode</text>

            <path d="M 375 167 L 390 167" stroke="#64748b" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="390" y="145" width="135" height="44" rx="5" fill="#ffffff" stroke="#94a3b8" />
            <text x="457" y="172" text-anchor="middle" font-size="10.5" font-weight="500">CsrfMiddleware</text>

            <path d="M 525 167 L 540 167" stroke="#64748b" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="540" y="145" width="145" height="44" rx="5" fill="#ffffff" stroke="#94a3b8" />
            <text x="612" y="172" text-anchor="middle" font-size="10.5" font-weight="500">RevisorReadOnly</text>

            <path d="M 685 167 L 700 167" stroke="#64748b" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="700" y="145" width="150" height="44" rx="5" fill="#eff6ff" stroke="#3b82f6" stroke-width="1.5"/>
            <text x="775" y="172" text-anchor="middle" font-size="11" font-weight="bold" fill="#1d4ed8">App\Core\Router</text>
        </g>

        <!-- DOWN ARROW TO CONTROLLER -->
        <path d="M 460 205 L 460 240" stroke="#475569" stroke-width="2" marker-end="url(#arch-arrow)"/>

        <!-- LAYER 2: Controller Layer -->
        <g filter="url(#arch-shadow)">
            <rect x="50" y="245" width="820" height="85" rx="8" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.5"/>
            <text x="70" y="267" font-size="12" font-weight="bold" fill="#334155">2. Controller Layer (HTTP Request Dispatching)</text>

            <rect x="100" y="278" width="330" height="38" rx="5" fill="#ffffff" stroke="#64748b" />
            <text x="265" y="302" text-anchor="middle" font-size="11" font-weight="500">Web Controllers (HTML Views / PHP Templates)</text>

            <rect x="490" y="278" width="330" height="38" rx="5" fill="#ffffff" stroke="#64748b" />
            <text x="655" y="302" text-anchor="middle" font-size="11" font-weight="500">API Controllers (JSON Envelopes &amp; Webhooks)</text>
        </g>

        <!-- DOWN ARROW WITH DTO BADGE -->
        <path d="M 460 330 L 460 370" stroke="#2563eb" stroke-width="2.5" marker-end="url(#arch-arrow-blue)"/>
        <rect x="365" y="340" width="190" height="20" rx="4" fill="#eff6ff" stroke="#93c5fd" />
        <text x="460" y="354" text-anchor="middle" font-size="9.5" font-weight="bold" fill="#1d4ed8">Typisierte readonly class DTOs</text>

        <!-- LAYER 3: Service Layer -->
        <g filter="url(#arch-shadow)">
            <rect x="50" y="375" width="820" height="105" rx="8" fill="#f0fdf4" stroke="#86efac" stroke-width="1.5"/>
            <text x="70" y="397" font-size="12" font-weight="bold" fill="#166534">3. Service Layer (ITIL-Geschäftslogik &amp; Transaktionshoheit)</text>

            <rect x="80" y="410" width="520" height="52" rx="6" fill="#ffffff" stroke="#22c55e" stroke-width="1.5"/>
            <text x="340" y="432" text-anchor="middle" font-size="11.5" font-weight="bold" fill="#15803d">App\Services\*</text>
            <text x="340" y="450" text-anchor="middle" font-size="10" fill="#4b5563">TicketStateMachine, Change, CMDB, IRM, SLA, MailAccount, DualControl ...</text>

            <rect x="630" y="410" width="220" height="52" rx="6" fill="#ffffff" stroke="#16a34a" />
            <text x="740" y="432" text-anchor="middle" font-size="11" font-weight="bold" fill="#15803d">EventDispatcher</text>
            <text x="740" y="450" text-anchor="middle" font-size="10" fill="#4b5563">Asynchrone Ereignisse</text>
        </g>

        <!-- DOWN ARROW TO REPOSITORIES -->
        <path d="M 460 480 L 460 515" stroke="#475569" stroke-width="2" marker-end="url(#arch-arrow)"/>

        <!-- LAYER 4: Persistence Layer -->
        <g filter="url(#arch-shadow)">
            <rect x="50" y="520" width="820" height="90" rx="8" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1.5"/>
            <text x="70" y="542" font-size="12" font-weight="bold" fill="#334155">4. Persistence Layer &amp; Multi-DB Normalisierung</text>

            <rect x="80" y="555" width="220" height="42" rx="5" fill="#ffffff" stroke="#64748b" />
            <text x="190" y="581" text-anchor="middle" font-size="11" font-weight="500">App\Repositories\*</text>

            <path d="M 300 576 L 330 576" stroke="#64748b" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="330" y="555" width="220" height="42" rx="5" fill="#ffffff" stroke="#64748b" />
            <text x="440" y="581" text-anchor="middle" font-size="11" font-weight="500">QueryNormalizer</text>

            <path d="M 550 576 L 580 576" stroke="#64748b" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="580" y="555" width="270" height="42" rx="5" fill="#f1f5f9" stroke="#0f172a" stroke-width="1.5"/>
            <text x="715" y="581" text-anchor="middle" font-size="11" font-weight="bold" fill="#0f172a">PDO (MySQL 8.4 / PostgreSQL / MSSQL)</text>
        </g>

        <!-- DOWN ARROW TO WORKER LAYER -->
        <path d="M 460 610 L 460 645" stroke="#475569" stroke-width="2" marker-end="url(#arch-arrow)"/>

        <!-- LAYER 5: Background & CLI Processing -->
        <g filter="url(#arch-shadow)">
            <rect x="50" y="650" width="820" height="75" rx="8" fill="#fffbeb" stroke="#fcd34d" stroke-width="1.5"/>
            <text x="70" y="670" font-size="12" font-weight="bold" fill="#92400e">5. Asynchrone Hintergrund-Worker &amp; CLI Daemon (Supervisor / Cron)</text>

            <rect x="80" y="680" width="230" height="34" rx="4" fill="#ffffff" stroke="#d97706" />
            <text x="195" y="702" text-anchor="middle" font-size="10.5" font-weight="500">bin/worker.php &amp; cli/cron_*</text>

            <path d="M 310 697 L 340 697" stroke="#d97706" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="340" y="680" width="240" height="34" rx="4" fill="#ffffff" stroke="#d97706" />
            <text x="460" y="702" text-anchor="middle" font-size="10.5" font-weight="500">Flock Lockfile &amp; Drain-Guard</text>

            <path d="M 580 697 L 610 697" stroke="#d97706" stroke-width="1.5" marker-end="url(#arch-arrow)"/>

            <rect x="610" y="680" width="240" height="34" rx="4" fill="#ffffff" stroke="#d97706" />
            <text x="730" y="702" text-anchor="middle" font-size="10.5" font-weight="500">mail_queue &amp; webhook_queue</text>
        </g>
    </svg>
</div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Rendert Mermaid Sequenzdiagramme als natives, responsives Vektor-SVG.
     */
    public static function renderSequenceDiagram(string $code): string
    {
        $lines = array_map('trim', explode("\n", trim($code)));

        $participants = [];
        $events = [];
        $autonumber = false;
        $counter = 1;

        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '%%')) {
                continue;
            }
            if ($line === 'sequenceDiagram') {
                continue;
            }
            if ($line === 'autonumber') {
                $autonumber = true;
                continue;
            }

            // Participant / Actor Definition
            if (preg_match('/^(actor|participant)\s+([a-zA-Z0-9_]+)(?:\s+as\s+(.*))?$/i', $line, $m)) {
                $type = strtolower($m[1]);
                $id = $m[2];
                $label = isset($m[3]) && trim($m[3]) !== '' ? trim($m[3], '"\' ') : $id;
                $participants[$id] = [
                    'id'    => $id,
                    'type'  => $type,
                    'label' => $label,
                ];
                continue;
            }

            // Alt / Else / End Verzweigungen
            if (preg_match('/^alt(?:\s+(.*))?$/i', $line, $m)) {
                $events[] = ['type' => 'alt_start', 'label' => trim($m[1] ?? '')];
                continue;
            }
            if (preg_match('/^else(?:\s+(.*))?$/i', $line, $m)) {
                $events[] = ['type' => 'alt_else', 'label' => trim($m[1] ?? '')];
                continue;
            }
            if (preg_match('/^end$/i', $line)) {
                $events[] = ['type' => 'alt_end'];
                continue;
            }

            // Nachrichten: A->>B: text, A-->>B: text, A->B: text, A-->B: text
            if (preg_match('/^([a-zA-Z0-9_]+)\s*(-->>|->>|-->|->)\s*([a-zA-Z0-9_]+)\s*:\s*(.*)$/', $line, $m)) {
                $from = $m[1];
                $arrow = $m[2];
                $to = $m[3];
                $text = trim($m[4]);

                if (!isset($participants[$from])) {
                    $participants[$from] = ['id' => $from, 'type' => 'participant', 'label' => $from];
                }
                if (!isset($participants[$to])) {
                    $participants[$to] = ['id' => $to, 'type' => 'participant', 'label' => $to];
                }

                $numPrefix = $autonumber ? ($counter++ . '. ') : '';

                $events[] = [
                    'type'     => 'message',
                    'from'     => $from,
                    'to'       => $to,
                    'arrow'    => $arrow,
                    'isDashed' => str_contains($arrow, '--'),
                    'text'     => $numPrefix . $text,
                ];
                continue;
            }
        }

        if (empty($participants)) {
            return self::renderGenericDiagram($code);
        }

        // Layout-Berechnung
        $partCount = count($participants);
        $colWidth = 170;
        $sideMargin = 60;
        $width = max(900, ($partCount * $colWidth) + ($sideMargin * 2));
        $spacing = ($width - ($sideMargin * 2)) / max(1, $partCount - 1);

        $partKeys = array_keys($participants);
        $partX = [];
        foreach ($partKeys as $idx => $id) {
            $partX[$id] = (int) round($sideMargin + ($idx * $spacing));
        }

        // Y-Höhen für Events und Alt-Blöcke berechnen
        $currentY = 90;
        $eventY = [];
        $altStack = [];
        $altBlocks = [];

        foreach ($events as $eIdx => $ev) {
            if ($ev['type'] === 'alt_start') {
                $currentY += 20;
                $altStack[] = [
                    'startY'   => $currentY - 15,
                    'label'    => $ev['label'],
                    'sections' => [
                        ['label' => $ev['label'], 'startY' => $currentY - 15],
                    ],
                ];
            } elseif ($ev['type'] === 'alt_else') {
                $currentY += 15;
                if (!empty($altStack)) {
                    $topIdx = count($altStack) - 1;
                    $altStack[$topIdx]['sections'][] = [
                        'label'  => $ev['label'],
                        'startY' => $currentY,
                    ];
                }
            } elseif ($ev['type'] === 'alt_end') {
                $currentY += 15;
                if (!empty($altStack)) {
                    $block = array_pop($altStack);
                    $block['endY'] = $currentY;
                    $altBlocks[] = $block;
                }
            } elseif ($ev['type'] === 'message') {
                $isSelf = $ev['from'] === $ev['to'];
                $currentY += $isSelf ? 48 : 42;
                $eventY[$eIdx] = $currentY;
            }
        }

        $bottomY = $currentY + 45;
        $totalHeight = $bottomY + 70;

        ob_start();
        ?>
<div class="native-diagram-card my-4 p-3 bg-white border rounded shadow-sm text-center" style="overflow-x:auto;">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom text-muted small px-2">
        <span style="font-weight:600;display:inline-flex;align-items:center;gap:0.35rem;"><?= IconHelper::render('zap', ['class' => 'icon']) ?> ITIL Sequenzdiagramm (Interaktionsmuster)</span>
        <span class="badge badge-success" style="font-size:0.7rem;">Natives Vektor-SVG</span>
    </div>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 <?= $width ?> <?= $totalHeight ?>" style="width:100%; max-width:<?= $width ?>px; height:auto; display:block; margin:0 auto; font-family:system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;">
        <defs>
            <marker id="seq-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#2563eb" />
            </marker>
            <marker id="seq-arrow-dashed" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                <path d="M 0 1 L 10 5 L 0 9 z" fill="#64748b" />
            </marker>
            <filter id="seq-shadow" x="-5%" y="-5%" width="110%" height="115%">
                <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#0f172a" flood-opacity="0.06"/>
            </filter>
        </defs>

        <!-- Vertikale Lebenslinien (Lifelines) -->
        <?php foreach ($participants as $id => $p): 
            $x = $partX[$id];
        ?>
            <line x1="<?= $x ?>" y1="65" x2="<?= $x ?>" y2="<?= $bottomY ?>" stroke="#cbd5e1" stroke-width="1.5" stroke-dasharray="4 4" />
        <?php endforeach; ?>

        <!-- Alt / Else / Fallback Blöcke -->
        <?php 
        $altMinX = min($partX) - 35;
        $altMaxX = max($partX) + 35;
        $altWidth = $altMaxX - $altMinX;
        foreach ($altBlocks as $block): 
            $blockStartY = $block['startY'];
            $blockEndY = $block['endY'];
            $blockHeight = $blockEndY - $blockStartY;
        ?>
            <g>
                <rect x="<?= $altMinX ?>" y="<?= $blockStartY ?>" width="<?= $altWidth ?>" height="<?= $blockHeight ?>" rx="6" fill="#f8fafc" fill-opacity="0.75" stroke="#cbd5e1" stroke-width="1.2" stroke-dasharray="3 3"/>
                <?php foreach ($block['sections'] as $sIdx => $sec): 
                    $secY = $sec['startY'];
                    $badgeText = $sIdx === 0 ? ('alt ' . ($sec['label'] !== '' ? '[' . $sec['label'] . ']' : '')) : ('else ' . ($sec['label'] !== '' ? '[' . $sec['label'] . ']' : ''));
                ?>
                    <?php if ($sIdx > 0): ?>
                        <line x1="<?= $altMinX ?>" y1="<?= $secY ?>" x2="<?= $altMaxX ?>" y2="<?= $secY ?>" stroke="#cbd5e1" stroke-width="1.2" stroke-dasharray="3 3"/>
                    <?php endif; ?>
                    <rect x="<?= $altMinX ?>" y="<?= $secY ?>" width="<?= min(320, strlen($badgeText) * 7.5 + 16) ?>" height="20" rx="3" fill="#e2e8f0" />
                    <text x="<?= $altMinX + 8 ?>" y="<?= $secY + 14 ?>" font-size="10" font-weight="bold" fill="#475569"><?= htmlspecialchars($badgeText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></text>
                <?php endforeach; ?>
            </g>
        <?php endforeach; ?>

        <!-- Nachrichten / Pfeile -->
        <?php foreach ($events as $eIdx => $ev): 
            if ($ev['type'] !== 'message') continue;
            $y = $eventY[$eIdx];
            $fromX = $partX[$ev['from']];
            $toX = $partX[$ev['to']];
            $isSelf = $ev['from'] === $ev['to'];
            $isDashed = $ev['isDashed'];
            $strokeColor = $isDashed ? '#64748b' : '#2563eb';
            $markerId = $isDashed ? 'url(#seq-arrow-dashed)' : 'url(#seq-arrow)';
            $text = htmlspecialchars($ev['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ?>
            <?php if ($isSelf): ?>
                <!-- Self-Call Loop -->
                <path d="M <?= $fromX ?> <?= $y - 12 ?> L <?= $fromX + 32 ?> <?= $y - 12 ?> L <?= $fromX + 32 ?> <?= $y + 10 ?> L <?= $fromX + 3 ?> <?= $y + 10 ?>" fill="none" stroke="<?= $strokeColor ?>" stroke-width="1.8" marker-end="<?= $markerId ?>"/>
                <rect x="<?= $fromX + 38 ?>" y="<?= $y - 10 ?>" width="<?= min(380, strlen($text) * 6.5 + 12) ?>" height="18" rx="3" fill="#ffffff" fill-opacity="0.9" stroke="#e2e8f0" stroke-width="0.8"/>
                <text x="<?= $fromX + 44 ?>" y="<?= $y + 3 ?>" font-size="10" font-weight="500" fill="#1e293b"><?= $text ?></text>
            <?php else: ?>
                <!-- Horizontal Call -->
                <?php
                $dirRight = $toX > $fromX;
                $startX = $dirRight ? $fromX : $fromX;
                $targetX = $dirRight ? ($toX - 2) : ($toX + 2);
                $midX = ($fromX + $toX) / 2;
                $textWidth = min(380, strlen($text) * 6.5 + 14);
                ?>
                <line x1="<?= $startX ?>" y1="<?= $y ?>" x2="<?= $targetX ?>" y2="<?= $y ?>" stroke="<?= $strokeColor ?>" stroke-width="1.8" stroke-dasharray="<?= $isDashed ? '5 3' : 'none' ?>" marker-end="<?= $markerId ?>" />
                <rect x="<?= $midX - ($textWidth / 2) ?>" y="<?= $y - 17 ?>" width="<?= $textWidth ?>" height="16" rx="3" fill="#ffffff" fill-opacity="0.95" stroke="#e2e8f0" stroke-width="0.8"/>
                <text x="<?= $midX ?>" y="<?= $y - 5 ?>" text-anchor="middle" font-size="10.2" font-weight="500" fill="#0f172a"><?= $text ?></text>
            <?php endif; ?>
        <?php endforeach; ?>

        <!-- Teilnehmer-Köpfe (Oben & Unten) -->
        <?php foreach (['top' => 15, 'bottom' => $bottomY] as $pos => $boxY): ?>
            <?php foreach ($participants as $id => $p): 
                $x = $partX[$id];
                $boxWidth = 140;
                $boxHeight = 44;
                $rectX = $x - ($boxWidth / 2);
                $isActor = $p['type'] === 'actor';
                $fillColor = $isActor ? '#eff6ff' : '#f8fafc';
                $strokeColor = $isActor ? '#3b82f6' : '#cbd5e1';
                $textColor = $isActor ? '#1e40af' : '#1e293b';
                $label = htmlspecialchars($p['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            ?>
                <g filter="url(#seq-shadow)">
                    <rect x="<?= $rectX ?>" y="<?= $boxY ?>" width="<?= $boxWidth ?>" height="<?= $boxHeight ?>" rx="6" fill="<?= $fillColor ?>" stroke="<?= $strokeColor ?>" stroke-width="1.5"/>
                    <?php if ($isActor): ?>
                        <text x="<?= $x ?>" y="<?= $boxY + 20 ?>" text-anchor="middle" font-size="11" font-weight="bold" fill="<?= $textColor ?>"><?= $label ?></text>
                    <?php else: ?>
                        <text x="<?= $x ?>" y="<?= $boxY + 22 ?>" text-anchor="middle" font-size="10.5" font-weight="600" fill="<?= $textColor ?>"><?= $label ?></text>
                    <?php endif; ?>
                    <text x="<?= $x ?>" y="<?= $boxY + 36 ?>" text-anchor="middle" font-size="8.5" fill="#64748b"><?= htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></text>
                </g>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </svg>
</div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Fallback für sonstige Diagramme.
     */
    private static function renderGenericDiagram(string $code): string
    {
        return '<div class="native-diagram-card my-4 p-3 bg-white border rounded shadow-sm text-center">'
            . '<div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom text-muted small px-2">'
            . '<span style="font-weight:600;display:inline-flex;align-items:center;gap:0.35rem;">' . IconHelper::render('bar-chart', ['class' => 'icon']) . ' ITIL-Diagramm</span>'
            . '<span class="badge badge-neutral" style="font-size:0.7rem;">Quellcode</span>'
            . '</div>'
            . '<pre class="bg-light p-3 rounded text-start mb-0" style="overflow-x:auto;"><code>' . htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></pre>'
            . '</div>';
    }
}
