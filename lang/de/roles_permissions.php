<?php
declare(strict_types=1);

/**
 * Übersetzungen der 6 ITIL-Standardrollen nach technischem Slug (DE, F-074).
 * Custom-Rollen greifen automatisch auf ihren DB-Namen zurück.
 */
return [
    'roles' => [
        'requester' => [
            'name'        => 'Melder / Endanwender (Requester)',
            'description' => 'Erstellt Incidents und Service Requests im Self-Service-Portal und verfolgt eigene Tickets.',
        ],
        'agent' => [
            'name'        => 'Service Desk Agent',
            'description' => 'Bearbeitet Incidents und Service Requests, pflegt Assets (CMDB) und verfasst interne Notizen.',
        ],
        'teamlead' => [
            'name'        => 'Teamleiter / Service Owner',
            'description' => 'Steuert Ticket-Zuweisungen, überwacht Team-SLAs, koordiniert Major Incidents und sieht KPIs.',
        ],
        'approver' => [
            'name'        => 'Genehmiger / CAB-Mitglied (Approver)',
            'description' => 'Prüft und entscheidet über Freigabeanträge bei Service Requests und Infrastruktur-Changes.',
        ],
        'revisor' => [
            'name'        => 'IT-Revisor (Prüfer)',
            'description' => 'Schreibgeschützter Vollzugriff auf Audit-Logs, Berichte, SLA-Kennzahlen und Compliance-Nachweise.',
        ],
        'admin' => [
            'name'        => 'Systemadministrator',
            'description' => 'Vollzugriff auf Systemkonfiguration, Rollen, Module, Schnittstellen und Governance.',
        ],
    ],
];
