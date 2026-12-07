<?php
declare(strict_types=1);

/**
 * Translations for the 6 ITIL standard roles by technical slug (EN, F-074).
 * Custom roles automatically fall back to their database display name.
 */
return [
    'roles' => [
        'requester' => [
            'name'        => 'Requester / End User',
            'description' => 'Submits incidents and service requests in the self-service portal and tracks own tickets.',
        ],
        'agent' => [
            'name'        => 'Service Desk Agent',
            'description' => 'Resolves incidents and service requests, maintains CMDB assets, and writes internal notes.',
        ],
        'teamlead' => [
            'name'        => 'Team Lead / Service Owner',
            'description' => 'Manages ticket assignments, monitors team SLAs, coordinates major incidents, and tracks KPIs.',
        ],
        'approver' => [
            'name'        => 'Approver / CAB Member',
            'description' => 'Reviews and decides on approval requests for service requests, changes, and procurements.',
        ],
        'revisor' => [
            'name'        => 'IT Auditor (Read-Only)',
            'description' => 'Read-only access to audit trails, compliance reports, SLA KPIs, and governance evidence.',
        ],
        'admin' => [
            'name'        => 'System Administrator',
            'description' => 'Full access to system configuration, roles, modules, integrations, and governance.',
        ],
    ],
];
