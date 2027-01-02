<?php
declare(strict_types=1);

/**
 * Translations for the ITIL standard roles and all 136 granular RBAC permissions
 * by technical slug (EN, F-074).
 * Custom roles and custom permissions automatically fall back to their database text.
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
        'asset_manager' => [
            'name'        => 'Asset Manager',
            'description' => 'CMDB and asset lifecycle management.',
        ],
        'admin' => [
            'name'        => 'System Administrator',
            'description' => 'Full access to system configuration, roles, modules, integrations, and governance.',
        ],
    ],
    'permissions' => [
        // Ticketing & Categories
        'ticket__create'                     => 'Create new incidents and service requests',
        'ticket__view__own'                  => 'View own submitted tickets',
        'ticket__view__all'                  => 'View all tickets in the system',
        'ticket__work'                       => 'Work on tickets, change status, and write internal notes',
        'ticket__assign'                     => 'Assign tickets to agents or support groups',
        'ticket__link_master'                => 'Bundle incidents into master/child tickets',
        'ticket__transfer_center'            => 'Transfer tickets to another service center',
        'ticket__reclassify'                 => 'Reclassify tickets between Incident and Service Request',
        'ticket__collaborate'                => 'Invite additional users, groups, IRM positions, or service centers to collaborate on tickets',
        'ticket__approval__request'          => 'Request ad-hoc approvals during ticket handling and cancel pending ad-hoc requests',
        'ticket__email__send'                => 'Compose and send emails from incidents and requests to requesters and third parties',
        'template__use'                      => 'Apply templates for incidents and service requests',
        'category__view'                     => 'View categories and service center mappings',
        'category__manage'                   => 'Manage categories centrally, assign service centers, and sort order',
        'user__deputies__manage'             => 'Manage personal deputies for approvals and authorization workflows',

        // Approval & SLA
        'approval__decide'                   => 'Approve or reject service requests and changes',
        'approval__override'                 => 'Override and decide foreign approvals, procurement gates, and access reviews with mandatory justification (dual control)',
        'sla__override'                      => 'Override SLA profile or priority with mandatory justification',

        // Change Management
        'change__view'                       => 'Access change overview, change calendar, and change details',
        'change__create'                     => 'Create and submit Change Requests (RfC)',
        'change__edit'                       => 'Edit Change Requests, assignments, comments, attachments, subtasks, and emails',
        'change__approve'                    => 'Approve and reject Change Requests in CAB and workflow approvals',
        'change__implement'                  => 'Execute changes, advance phases, and complete Post-Implementation Reviews (PIR)',
        'change__manage'                     => 'Manage deployment types, change templates, and emergency escalations',
        'change__approve_emergency'          => 'Fast-track and retrospective approval for emergency security patches',

        // Problem Management
        'problem__view'                      => 'View problem records and root cause analyses',
        'problem__create'                    => 'Create new problem records',
        'problem__edit'                      => 'Edit problem records and root cause analyses',
        'problem__broadcast'                 => 'Broadcast workarounds to linked incidents',
        'problem__link_incident'             => 'Link and resolve incidents via problem records',
        'problem__close'                     => 'Close problem records',
        'problem__delete'                    => 'Permanently delete problem records',
        'problem__manage'                    => 'Full problem management administration',

        // Major Incident Management
        'major_incident__view'               => 'View major incidents and war rooms',
        'major_incident__declare'            => 'Escalate incidents to major incidents',
        'major_incident__contribute'         => 'Collaborate in the war room and add timeline updates',
        'major_incident__broadcast'          => 'Send stakeholder broadcasts',
        'major_incident__manage'             => 'Coordinate major incident management and swarm teams',
        'major_incident__close'              => 'Close major incidents and approve PIR',

        // Canned Responses & Macros
        'canned_response__view'              => 'View canned responses',
        'canned_response__use'               => 'Use canned responses in ticket editor and email composer',
        'canned_response__manage'            => 'Create, edit, and delete canned responses',
        'macro__view'                        => 'View 1-click action macros and their action chains',
        'macro__use'                         => 'Execute 1-click action macros on tickets',
        'macro__manage'                      => 'Create, edit, and delete 1-click action macros',

        // CMDB, SACM & External CMDB Connectors
        'cmdb__view'                         => 'View configuration items (assets) and relationships',
        'cmdb__manage'                       => 'Create and edit configuration items',
        'cmdb__api_ingest'                   => 'Use CMDB ingest API for automated discovery scanners',
        'cmdb__baseline_manage'              => 'Create, freeze, approve, and compare configuration baselines',
        'cmdb__drift_view'                   => 'View detected configuration drifts and deviations',
        'cmdb__drift_manage'                 => 'Resolve, accept, or remediate detected configuration drifts',
        'cmdb__policy_manage'                => 'Manage configuration health policy rules and run audits manually',
        'cmdb__topology_view'                => 'View interactive topology and blast-radius maps',
        'cmdb__external__manage'             => 'Manage external CMDB connectors and credentials',
        'cmdb__external__sync'               => 'Trigger manual CMDB synchronization and inspect sync status',
        'cmdb__external__resolve_conflicts'  => 'View and resolve CMDB attribute conflicts',

        // Contracts, Licenses (SAM) & Disposal
        'contract__view'                     => 'View contracts and linked assets/licenses',
        'contract__create'                   => 'Create new contracts',
        'contract__edit'                     => 'Edit existing contracts and link assets',
        'contract__delete'                   => 'Delete contracts',
        'contract__manage'                   => 'Full contract management',
        'contract__policy_manage'            => 'Manage contract health policy rules and run audits manually',
        'license__view'                      => 'View license pools and compliance dashboard',
        'license__assign'                    => 'Assign or revoke licenses for users or CIs',
        'license__manage'                    => 'Create, edit, and manage license pools',
        'asset__dispose'                     => 'Record DIN 66399 disposal certificates and retire assets',

        // Application Procurement & Software Onboarding
        'procurement__create'                => 'Submit new application procurement requests and track own requests',
        'procurement__view__all'             => 'View all procurement dossiers and review gates',
        'procurement__gate__decide'          => 'Review and decide assigned departmental gates (Architecture, ISO, DPO, Works Council, Purchasing)',
        'procurement__manage'                => 'Administratively manage procurement workflows, reassign gates, and finalize cases',
        'procurement__blueprint__manage'     => 'Configure process blueprints, phases, review gates, checklists, and conditions in the visual designer',
        'procurement__gate__reopen'          => 'Reopen previously decided review gates with justification',
        'procurement__gate__adhoc'           => 'Insert ad-hoc review gates into an active procurement workflow',
        'procurement__clarification__request'=> 'Send structured clarification requests to procurement applicants',
        'procurement__transition'            => 'Trigger 1-click go-live transition (CMDB CI, SAM contract, license pool & rollout change)',
        'procurement__pdf__export'           => 'Download complete procurement and compliance dossier as PDF',
        'procurement__email__send'           => 'Send, reply to, and forward emails directly from procurement dossiers and manage vendor SLA pauses',
        'procurement__gate__assign'          => 'Assign or reassign procurement review gates to positions, roles, service centers, or users',
        'procurement__reporting'             => 'View procurement process reporting, analyze SLA KPIs, and export reports',

        // Knowledge Base, Deflection & AI/LLM
        'kb__view'                           => 'Read knowledge base articles',
        'kb__manage'                         => 'Author and publish knowledge base articles',
        'deflection__use'                    => 'Use smart search and ticket deflection',
        'deflection__view'                   => 'View ticket deflection statistics and logs',
        'llm_config__manage'                 => 'Manage LLM configuration for smart search and intent detection',
        'llm_config__view'                   => 'View LLM configuration and connection test status',

        // Service Status Page
        'service_status__view'               => 'View status page, maintenance windows, and service incidents',
        'service_status__manage'             => 'Manage maintenance windows, monitored status services, and broadcasts',

        // Identity & Rights Management (IRM)
        'irm__admin'                         => 'Full IRM access: positions, target models, connector configuration, and queue overview',
        'irm__positions__manage'             => 'Create and maintain organizational positions and assign employees',
        'irm__entitlements__manage'          => 'Manage CI entitlements and target access matrix',
        'irm__ci__manage_entitlements'       => 'Manage target matrix for own CIs and approve exceptions',
        'irm__certification__review'         => 'Conduct periodic recertifications (access reviews)',
        'irm__fulfillment__process'          => 'Process manual provisioning and revocation orders',
        'irm__team__view_rights'             => 'View actual entitlements of direct reports',
        'irm__requests__approve_supervisor'  => 'Line-manager approval of entitlement requests',
        'irm__catalog__request'              => 'Request entitlements via the service catalog',
        'irm__target_systems__import'        => 'Import target-system actual entitlements and manage import templates',
        'irm__audit__view'                   => 'View audit-proof IRM reports and recertification history',
        'irm__reports__export'               => 'Export IRM reports and target-actual variance lists',

        // SCIM, SSO & MFA
        'scim__manage'                       => 'Manage SCIM 2.0 identity provisioning, bearer tokens, and group mappings',
        'scim__view'                         => 'Audit-proof read access to SCIM configuration, tokens, and provisioning logs',
        'auth_security__manage'              => 'Manage OIDC single sign-on, global MFA policies, and reset user MFA',
        'auth_security__view'                => 'Audit-proof read access to security configurations and SSO/MFA logs',
        'user__self_mfa'                     => 'Enroll own account in TOTP multi-factor authentication and generate recovery codes',

        // Data Import & Export
        'data__templates__manage'            => 'Manage import and export templates across all domains',
        'data__policies__manage'             => 'Manage granular target-object import, export, and template policies per role',
        'data__history__view'                => 'View import job history and audit logs',
        'data__cmdb__import'                 => 'Import configuration items and inventory data',
        'data__cmdb__export'                 => 'Export configuration items and inventory data',
        'data__locations__import'            => 'Import hierarchical locations, buildings, floors, and rooms',
        'data__locations__export'            => 'Export hierarchical locations, buildings, floors, and rooms',
        'data__irm__import'                  => 'Import organizational positions and entitlements (IRM)',
        'data__irm__export'                  => 'Export organizational positions and entitlements (IRM)',
        'data__contracts__import'            => 'Import contracts and software licenses',
        'data__contracts__export'            => 'Export contracts and software licenses',
        'data__users__import'                => 'Import user master data and custom groups (without 4-eyes privilege escalation)',
        'data__users__export'                => 'Export user master data and custom groups (without credentials)',
        'data__knowledge__import'            => 'Import knowledge base articles',
        'data__knowledge__export'            => 'Export knowledge base articles',
        'data__service_desk__import'         => 'Import service desk master data (categories, canned responses, service centers)',
        'data__service_desk__export'         => 'Export service desk master data (categories, canned responses, service centers)',

        // Reporting, CSAT, Webhooks & Audit
        'report__view'                       => 'View KPI dashboards and SLA reports',
        'report__export'                     => 'Export reports as CSV or PDF',
        'csat__manage'                       => 'Manage CSAT surveys, global settings, and questionnaires',
        'csat__view'                         => 'View CSAT KPIs, feedback results, and satisfaction reports',
        'webhook__manage'                    => 'Manage webhook subscriptions, inbound API tokens, and monitor webhook queue',
        'webhook__view'                      => 'View webhook configurations, delivery logs, and queue status',
        'audit__view'                        => 'Search and review the tamper-evident audit trail',
        'audit__view_ip'                     => 'View unredacted IP addresses in the audit log and auditor cockpit (dual control)',
        'template__view'                     => 'View template configuration and history',
        'service_center__view_all'           => 'System-wide read access to all service centers',
        'mail_account__view'                 => 'Audit-proof read access to email accounts',

        // System & User Administration
        'user__view'                         => 'View user and role directory',
        'user__manage'                       => 'Create, edit, lock users, and assign roles',
        'role__manage'                       => 'Manage roles and permission matrix',
        'system__settings'                   => 'Manage system configuration, SLA profiles, holidays, and workflows',
        'system__logs__view'                 => 'View, search, and download redacted system log files under storage/logs/ in the web GUI',
        'system__modules__manage'            => 'Manage system modules and feature toggles under dual control',
        'gdpr__execute'                      => 'Execute GDPR pseudonymization for aged records',
        'template__manage'                   => 'Manage ticket and service catalog templates',
        'service_center__manage'             => 'Create, edit service centers, and assign agents',
        'mail_account__manage'               => 'Create, edit, and test email accounts',
        'mail__manage'                       => 'Manage general mail administration, global limits, and templates',
        'mail_queue__manage'                 => 'Mail monitor: retry or cancel pending queued emails',
        'mail_monitor__view'                 => 'View mail monitor: inspect queue status and ingest logs',
        'ldap__manage'                       => 'Manage LDAP configuration and group mappings',
        'ldap__sync'                         => 'Trigger manual LDAP synchronization',
        'ldap__view'                         => 'View LDAP configuration, group mappings, and sync history',
        'ssl__manage'                        => 'Manage SSL/TLS certificates and HTTPS enforcement',
        'admin__database__manage'            => 'Connect external enterprise databases, run connection tests, and execute live migrations',
        'user__notifications__manage'        => 'Configure personal email notification preferences and apply presets',
        'user__quick_links__manage'          => 'Create, reorder, and manage personal topbar quick links',
        'search__global'                     => 'Use cross-module global search in the topbar',
        'cmdb__sbom__manage'                 => 'Maintain software/SBOM components (CycloneDX/SPDX) and security criticality on CMDB assets',
        'vulnerability__view'                => 'View vulnerability advisory catalog and findings in assigned service centers',
        'vulnerability__view_own_assets'     => 'View findings for CMDB assets owned by the user or their organizational position',
        'vulnerability__view_all'            => 'View organization-wide overview of all vulnerability findings',
        'vulnerability__manage'              => 'Create, assign, comment on, import, and remediate vulnerability findings',
        'vulnerability__triage'              => 'Triage advisories (affected / not affected), resolve Shadow-IT hosts, and document risk overrides',
        'vulnerability__exception__request'  => 'Request risk acceptances, compensating controls, and false positives',
        'vulnerability__exception__approve'  => 'Approve or reject risk acceptances and exceptions under dual control',
        'vulnerability__settings__manage'    => 'Configure remediation SLAs, public feeds, scanner connectors, and automation rules',
        'vulnerability__report'              => 'Access vulnerability KPIs and export compliance PDF and CSV reports',
        'location__view'                     => 'View sites, buildings, floors, and rooms',
        'location__manage'                   => 'Create, edit, deactivate, and delete sites, buildings, floors, and rooms',
    ],
];
