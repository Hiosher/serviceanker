<?php
declare(strict_types=1);

/**
 * Central English translations for all 95 Backed Enums in App\Enums\* (F-074).
 */
return [
    'access_governance_entity_type' => [
        'label' => [
            'user'           => 'User',
            'role'           => 'Role',
            'group'          => 'Group',
            'service_center' => 'Service Center',
            'position'       => 'Organizational Position',
        ],
    ],
    'access_governance_finding_severity' => [
        'label' => [
            'critical' => 'Critical',
            'warning'  => 'Warning',
            'info'     => 'Notice',
        ],
    ],
    'ai_task' => [
        'label' => [
            'smart_search'             => 'Search & Ticket Deflection',
            'ticket_reply'             => 'Email & Reply Suggestions',
            'ticket_summary'           => 'Ticket Summary',
            'ticket_triage'            => 'Triage & Auto-Classification',
            'kb_draft'                 => 'Knowledge Article Draft (KB)',
            'procurement_doc_analysis'       => 'Document & Vendor Analysis (Application Procurement)',
            'vulnerability_advisory_summary' => 'Vulnerability Advisory Summary',
            'vulnerability_triage_draft'     => 'Vulnerability Triage Draft',
        ],
        'description' => [
            'smart_search'                   => 'Analyzes requester free-text input for keyword and intent extraction in the portal.',
            'ticket_reply'                   => 'Generates well-structured, empathetic reply drafts for agents in the ticket editor.',
            'ticket_summary'                 => 'Creates a concise 3-bullet executive summary for long ticket histories.',
            'ticket_triage'                  => 'Suggests the appropriate ITIL type, priority, and CMDB assets on ticket intake.',
            'kb_draft'                       => 'Generates an anonymized Knowledge Base article draft from a resolved ticket.',
            'procurement_doc_analysis'       => 'Evaluates uploaded vendor documents (product sheets, quotes, TOMs, DPA, certificates) and prefills intake and review gate checklists (e.g. InfoSec/Data Protection) with source citations.',
            'vulnerability_advisory_summary' => 'Summarizes complex vulnerability advisories (CERT-Bund, CSAF, CVE) into a concise non-binding executive and workaround draft.',
            'vulnerability_triage_draft'     => 'Generates non-binding impact assessment and rationale drafts (human-in-the-loop) based on advisory and CMDB/SBOM matches.',
        ],
    ],
    'application_deployment_model' => [
        'label' => [
            'saas'           => 'Cloud / SaaS (Software-as-a-Service)',
            'on_premise'     => 'On-Premise (Own Data Center)',
            'hybrid'         => 'Hybrid (Local Server + Cloud Services)',
            'desktop_client' => 'Local Workstation Software (Fat Client)',
            'mobile_app'     => 'Mobile Application (iOS / Android)',
        ],
    ],
    'approval_status' => [
        'label' => [
            'pending'   => 'Pending',
            'approved'  => 'Approved',
            'rejected'  => 'Rejected',
            'cancelled' => 'Cancelled',
        ],
    ],
    'broadcast_severity' => [
        'label' => [
            'info'     => 'Information',
            'warning'  => 'Warning',
            'critical' => 'Critical (Major Outage)',
        ],
    ],
    'broadcast_status' => [
        'label' => [
            'scheduled'     => 'Scheduled (Maintenance)',
            'investigating' => 'Investigating',
            'identified'    => 'Root Cause Identified',
            'monitoring'    => 'Monitoring / Verification',
            'resolved'      => 'Resolved / Completed',
        ],
    ],
    'change_category' => [
        'label' => [
            'release'         => 'Release',
            'update'          => 'Update',
            'maintenance'     => 'Maintenance',
            'emergency_patch' => 'Emergency Patch',
        ],
    ],
    'change_outcome' => [
        'label' => [
            'successful'             => 'Completed Successfully',
            'successful_with_issues' => 'Completed with Deviations',
            'failed_rolled_back'     => 'Failed (Rolled Back)',
            'cancelled'              => 'Cancelled Before Implementation',
        ],
    ],
    'change_phase' => [
        'label' => [
            'draft'        => 'Draft',
            'submitted'    => 'Submitted',
            'cab_review'   => 'CAB Review',
            'scheduled'    => 'Scheduled',
            'implementing' => 'Implementing',
            'pir_review'   => 'Post-Implementation Review (PIR)',
            'completed'    => 'Completed',
            'rejected'     => 'Rejected',
            'cancelled'    => 'Cancelled',
        ],
    ],
    'change_risk_level' => [
        'label' => [
            'low'      => 'Low',
            'medium'   => 'Medium',
            'high'     => 'High',
            'critical' => 'Critical',
        ],
    ],
    'change_target_type' => [
        'label' => [
            'cmdb_assets'     => 'CMDB Assets (1..n)',
            'deployment_type' => 'Deployment Type',
        ],
    ],
    'ci_access_control_status' => [
        'label' => [
            'unknown' => 'Unchecked',
            'yes'     => 'Yes (has access control system)',
            'no'      => 'No (no access control system)',
        ],
        'short_label' => [
            'unknown' => 'Unchecked',
            'yes'     => 'Yes',
            'no'      => 'No',
        ],
    ],
    'ci_baseline_status' => [
        'label' => [
            'draft'      => 'Draft',
            'approved'   => 'Approved',
            'active'     => 'Active',
            'superseded' => 'Superseded',
        ],
    ],
    'ci_drift_status' => [
        'label' => [
            'detected'             => 'Detected (Open)',
            'acknowledged'         => 'Under Review',
            'accepted_as_baseline' => 'Accepted as Baseline',
            'reverted'             => 'Reverted',
        ],
    ],
    'ci_drift_type' => [
        'label' => [
            'unauthorized_change' => 'Unauthorized Change',
            'baseline_divergence' => 'Baseline Divergence',
            'missing_ci'          => 'Missing Asset',
        ],
    ],
    'ci_policy_rule_type' => [
        'label' => [
            'missing_owner'          => 'Missing Owner',
            'missing_relationship'   => 'No CI Relationships',
            'unlinked_contract'      => 'Missing Maintenance Contract',
            'lifecycle_stale'        => 'Stale Lifecycle / No Sync',
            'inactive_owner'         => 'Inactive Owner / Vacant Position',
            'missing_field'          => 'Missing Required Field / Custom Attribute',
            'missing_baseline'       => 'Missing Approved Baseline',
            'open_drift'             => 'Open Configuration Drift',
            'unknown_access_control' => 'Unclassified Access Control Status',
            'exposed_critical_ci'    => 'Exposed / High-Criticality CI Missing Safeguards',
        ],
        'description' => [
            'missing_owner'          => 'Checks whether a business or technical owner (user or position) is assigned to the CI.',
            'missing_relationship'   => 'Checks whether the CI is linked to at least one other CI or service.',
            'unlinked_contract'      => 'Checks whether the CI is linked to at least one active maintenance or support contract.',
            'lifecycle_stale'        => 'Checks whether the CI has neither been updated nor synchronized for more than the configured number of days.',
            'inactive_owner'         => 'Checks whether assigned users are active and assigned positions have at least one active holder.',
            'missing_field'          => 'Checks whether a selected core field or custom attribute is filled on the CI.',
            'missing_baseline'       => 'Checks whether the CI is included in at least one approved or active configuration baseline.',
            'open_drift'             => 'Checks whether unresolved configuration drifts exist for the CI.',
            'unknown_access_control' => 'Checks whether it has been classified if the CI is an access-controlled system for recertification.',
            'exposed_critical_ci'    => 'Checks whether exposed or high-criticality CIs meet the required minimum safeguards.',
        ],
    ],
    'ci_policy_severity' => [
        'label' => [
            'info'     => 'Information',
            'warning'  => 'Warning',
            'critical' => 'Critical',
        ],
    ],
    'ci_relation_type' => [
        'label' => [
            'depends_on'   => 'depends on',
            'connects_to'  => 'connects to',
            'runs_on'      => 'runs on',
            'installed_on' => 'installed on',
            'backup_of'    => 'backup of',
        ],
    ],
    'ci_status' => [
        'label' => [
            'operational'    => 'Operational',
            'degraded'       => 'Degraded',
            'maintenance'    => 'Maintenance',
            'decommissioned' => 'Decommissioned',
        ],
    ],
    'ci_type' => [
        'label' => [
            'server'        => 'Server',
            'workstation'   => 'Workstation',
            'network'       => 'Network Device',
            'software'      => 'Software',
            'cloud_service' => 'Cloud Service',
            'database'      => 'Database',
        ],
    ],
    'cmdb_conflict_status' => [
        'label' => [
            'open'            => 'Open',
            'resolved_local'  => 'ServiceAnker Wins (Local)',
            'resolved_remote' => 'Source System Wins (Remote)',
            'ignored'         => 'Ignored',
        ],
    ],
    'cmdb_number_counter_scope' => [
        'label' => [
            'per_type' => 'Per-Type Counter',
            'shared'   => 'Shared Inventory Counter Circle',
        ],
    ],
    'cmdb_number_field' => [
        'label' => [
            'ci_number' => 'CI Number',
            'asset_tag' => 'Asset Tag',
        ],
    ],
    'cmdb_number_reset_period' => [
        'label' => [
            'never'   => 'Never (Continuous)',
            'yearly'  => 'Yearly',
            'monthly' => 'Monthly',
        ],
    ],
    'cmdb_provider_type' => [
        'label' => [
            'idoit'        => 'i-doit (JSON-RPC 2.0)',
            'snipeit'      => 'Snipe-IT (REST API)',
            'generic_rest' => 'Generic REST Connector',
        ],
    ],
    'cmdb_queue_status' => [
        'label' => [
            'pending'    => 'Pending',
            'processing' => 'Processing',
            'completed'  => 'Successfully Transferred',
            'failed'     => 'Failed',
            'conflict'   => 'Conflict',
        ],
    ],
    'cmdb_sync_mode' => [
        'label' => [
            'read_only'     => 'Read-Only (Inbound Sync)',
            'bidirectional' => 'Bidirectional (Inbound & Outbound Write-Back)',
        ],
    ],
    'cmdb_sync_status' => [
        'label' => [
            'synced'            => 'Synced',
            'pending_writeback' => 'Pending Write-Back',
            'conflict'          => 'Sync Conflict',
            'error'             => 'Error',
        ],
    ],
    'collision_mode' => [
        'label' => [
            'viewing' => 'is viewing this ticket',
            'typing'  => 'is composing a reply or status change',
        ],
    ],
    'color_scheme' => [
        'label' => [
            'blue'    => 'ServiceAnker Blue (Default)',
            'teal'    => 'Ocean & Teal',
            'emerald' => 'Emerald & Nature',
            'indigo'  => 'Royal Indigo',
            'amber'   => 'Amber & Copper',
            'slate'   => 'Slate & Monochrome',
            'custom'  => 'Custom Corporate Design',
        ],
        'short_label' => [
            'blue'    => 'Default Blue',
            'teal'    => 'Ocean / Teal',
            'emerald' => 'Emerald',
            'indigo'  => 'Indigo',
            'amber'   => 'Amber / Copper',
            'slate'   => 'Slate / Neutral',
            'custom'  => 'Custom',
        ],
        'description' => [
            'blue'    => 'Classic, crisp ITSM blue with a dark slate sidebar and cool slate typography.',
            'teal'    => 'Calm, eye-friendly teal and ocean tones with deep ocean typography for shift operations.',
            'emerald' => 'Confident emerald green with a deep forest sidebar and balanced natural typography.',
            'indigo'  => 'Modern indigo-violet with a midnight-blue sidebar and high-contrast indigo-slate typography.',
            'amber'   => 'Warm copper and amber palette with an anthracite sidebar and warm espresso-stone typography.',
            'slate'   => 'Understated, near-monochrome graphite and slate theme for maximum content focus.',
            'custom'  => 'Separate Light & Dark color configuration (7 core colors + 20 fine-tuning tokens incl. surfaces, borders, topbar & WCAG checks).',
        ],
    ],
    'dark_mode_mood' => [
        'label' => [
            'neutral' => 'Neutral Charcoal (Color-neutral dark)',
            'slate'   => 'Deep Slate (Cool enterprise slate)',
            'tinted'  => 'Subtly Brand-Tinted (Derived from accent hue)',
        ],
        'description' => [
            'neutral' => 'Balanced, color-neutral charcoal surfaces – ideal for warm, red, amber, or neutral brand colors.',
            'slate'   => 'Classic dark slate surfaces matching the default ServiceAnker dark theme.',
            'tinted'  => 'Dark surfaces subtly tinted with your primary and sidebar hues.',
        ],
    ],
    'brand_logo_display' => [
        'label' => [
            'logo_and_title' => 'Logo + Portal Title side by side',
            'logo_only'      => 'Logo only (Wordmark – visually hide portal title)',
        ],
        'description' => [
            'logo_and_title' => 'Displays the uploaded symbol logo alongside the portal title in sidebar and login views.',
            'logo_only'      => 'Displays only the uploaded wordmark logo (the portal title stays active for screen readers and browser tabs).',
        ],
    ],
    'contract_status' => [
        'label' => [
            'active'      => 'Active',
            'terminating' => 'Notice Given',
            'expired'     => 'Expired',
            'cancelled'   => 'Cancelled',
        ],
    ],
    'contract_type' => [
        'label' => [
            'maintenance' => 'Maintenance Contract',
            'leasing'     => 'Leasing Agreement',
            'saas'        => 'SaaS Subscription',
            'framework'   => 'Framework Agreement',
            'support'     => 'Support Agreement',
        ],
    ],
    'contract_document_category' => [
        'label' => [
            'main_contract'            => 'Main Contract',
            'addendum'                 => 'Addendum / Amendment',
            'sla'                      => 'SLA / Service Specification',
            'avv_gdpr'                 => 'DPA / Data Privacy (GDPR)',
            'toms_security'            => 'TOMs / Security',
            'termination_confirmation' => 'Termination Confirmation',
            'offer_pricing'            => 'Offer / Price List',
            'other'                    => 'Other',
        ],
    ],
    'contract_policy_severity' => [
        'label' => [
            'info'     => 'Info',
            'warning'  => 'Warning',
            'critical' => 'Critical',
        ],
    ],
    'contract_policy_rule_type' => [
        'label' => [
            'expired_while_active'              => 'Expired end date while active',
            'cancellation_deadline_approaching' => 'Critical or missed cancellation deadline',
            'inactive_responsible_user'         => 'Inactive contract owner',
            'missing_document'                  => 'Missing required document (by category)',
            'decommissioned_asset_linked'       => 'Decommissioned CMDB asset linked',
            'missing_cost_amount'               => 'Missing cost amount (cost-bearing)',
            'stale_contract_review'             => 'Contract not reviewed recently',
            'license_non_compliant'             => 'Linked license pool non-compliant',
            'unlinked_contract'                 => 'Orphan contract (no CIs/licenses)',
        ],
        'description' => [
            'expired_while_active'              => 'Checks whether an active contract has an end date in the past.',
            'cancellation_deadline_approaching' => 'Checks whether the cancellation cutoff of an active contract has passed or is within the configured threshold.',
            'inactive_responsible_user'         => 'Checks whether the assigned contract owner has an active user account.',
            'missing_document'                  => 'Checks whether active contracts have at least one document in the selected category.',
            'decommissioned_asset_linked'       => 'Checks whether an active contract is still linked to a decommissioned or retired configuration item (CI).',
            'missing_cost_amount'               => 'Checks whether active cost-bearing contracts have a cost amount recorded.',
            'stale_contract_review'             => 'Checks whether an active contract has not been updated or reviewed within the configured period.',
            'license_non_compliant'             => 'Checks whether an active contract is linked to an overbooked or expired software license pool.',
            'unlinked_contract'                 => 'Checks whether an active contract has neither linked configuration items (CIs) nor software licenses.',
        ],
    ],
    'custom_field_type' => [
        'label' => [
            'text'           => 'Single-Line Text',
            'textarea'       => 'Multi-Line Text',
            'number'         => 'Numeric Value',
            'select'         => 'Dropdown Select',
            'date'           => 'Date',
            'checkbox'       => 'Checkbox',
            'cmdb_ci'        => 'CMDB Item (Select)',
            'cmdb_attribute' => 'CMDB Attribute',
        ],
    ],
    'deflection_action' => [
        'label' => [
            'resolved_by_kb'   => 'Resolved by Knowledge Base (Deflected)',
            'service_selected' => 'Catalog Service Selected',
            'incident_created' => 'Incident Reported',
            'abandoned'        => 'Search Abandoned Without Action',
        ],
    ],
    'deflection_result_type' => [
        'label' => [
            'kb_article'   => 'Knowledge Base Article',
            'service_item' => 'Service Catalog Item',
        ],
    ],
    'deployment_environment' => [
        'label' => [
            'docker_local'     => 'Docker Compose (Integrated DB: local-db)',
            'docker_external'  => 'Docker Compose (External DB)',
            'linux_bare_metal' => 'Linux Bare-Metal (Apache / Nginx)',
            'windows_iis'      => 'Windows Server (IIS & PHP-FastCGI)',
        ],
        'short_label' => [
            'docker_local'     => 'Docker (Integrated DB)',
            'docker_external'  => 'Docker (External DB)',
            'linux_bare_metal' => 'Linux Bare-Metal',
            'windows_iis'      => 'Windows Server (IIS)',
        ],
    ],
    'email_direction' => [
        'label' => [
            'outbound' => 'Outbound',
            'inbound'  => 'Inbound',
        ],
    ],
    'email_recipient_type' => [
        'label' => [
            'requester'   => 'Requester',
            'third_party' => 'External Third Party / Vendor',
        ],
    ],
    'export_format' => [
        'label' => [
            'csv'  => 'CSV (Delimiter-Separated)',
            'pdf'  => 'PDF / Print Version',
            'json' => 'JSON (Structured Data Format)',
        ],
    ],
    'data_package_format' => [
        'label' => [
            'zip'  => 'ZIP Package (manifest.json + CSV per target object)',
            'json' => 'Multi-Entity JSON Bundle (.json)',
        ],
    ],
    'impact' => [
        'label' => [
            'low'      => 'Low',
            'medium'   => 'Medium',
            'high'     => 'High',
            'critical' => 'Critical',
        ],
    ],
    'import_export_domain' => [
        'label' => [
            'cmdb'         => 'Inventory (CMDB)',
            'locations'    => 'Locations & Rooms',
            'irm'          => 'Identity & Rights (IRM)',
            'contracts'    => 'Contracts & Licenses',
            'users'        => 'Users & Groups',
            'knowledge'    => 'Knowledge Base',
            'service_desk' => 'Service Desk Master Data',
        ],
    ],
    'data_access_action' => [
        'label' => [
            'import'           => 'Import',
            'export'           => 'Export',
            'manage_templates' => 'Manage Templates',
        ],
    ],
    'import_export_type' => [
        'label' => [
            'import' => 'Import',
            'export' => 'Export',
        ],
    ],
    'import_job_status' => [
        'label' => [
            'previewed'   => 'Validated (Preview)',
            'running'     => 'Running',
            'completed'   => 'Completed Successfully',
            'failed'      => 'Failed',
            'rolled_back' => 'Rolled Back (Error)',
        ],
    ],
    'import_mode' => [
        'label' => [
            'upsert'      => 'Match & Update (Upsert)',
            'insert_only' => 'Insert New Records Only',
            'update_only' => 'Update Existing Records Only',
        ],
        'description' => [
            'upsert'      => 'Creates new entries and updates existing records based on the identifier.',
            'insert_only' => 'Creates new records exclusively. Existing identifiers are rejected.',
            'update_only' => 'Updates existing records exclusively. Unknown records are ignored or flagged as errors.',
        ],
    ],
    'import_transaction_mode' => [
        'label' => [
            'rollback_on_error' => 'Strict Transaction (All-or-Nothing / Rollback on Error)',
            'skip_errors'       => 'Skip Invalid Rows (Best-Effort with Error Log)',
        ],
        'description' => [
            'rollback_on_error' => 'Aborts the entire import and restores the previous state as soon as at least one record fails (default).',
            'skip_errors'       => 'Imports all valid records and generates a downloadable error file with rejected rows.',
        ],
    ],
    'irm_assignment_type' => [
        'label' => [
            'position_based'   => 'Position-Based (Target Blueprint)',
            'direct_exception' => 'Direct Special Entitlement (Exception)',
        ],
    ],
    'irm_campaign_status' => [
        'label' => [
            'active'    => 'Active',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ],
    ],
    'irm_campaign_trigger_source' => [
        'label' => [
            'manual'    => 'Manual',
            'scheduled' => 'Scheduled (Automatic)',
        ],
    ],
    'irm_certification_interval' => [
        'label' => [
            'none'        => 'No Schedule',
            'quarterly'   => 'Quarterly (3 Months)',
            'semi_annual' => 'Semi-Annual (6 Months)',
            'annual'      => 'Annual (12 Months)',
        ],
    ],
    'irm_schedule_compliance_status' => [
        'label' => [
            'unscheduled'           => 'No Schedule',
            'on_track'              => 'On Track',
            'due_soon'              => 'Due Soon',
            'overdue'               => 'Due / Overdue',
            'active_campaign'       => 'Campaign Active',
            'awaiting_snapshot'     => 'Awaiting Snapshot',
            'blocked'               => 'Blocked',
            'paused_decommissioned' => 'Paused (Decommissioned)',
        ],
    ],
    'irm_campaign_type' => [
        'label' => [
            'soll_soll' => 'Target-Target Recertification (Internal Review)',
            'soll_ist'  => 'Target-Actual Recertification (Target System Reconciliation)',
            'combined'  => 'Target-Target + Target-Actual Recertification (Two-Phase)',
        ],
        'short_label' => [
            'soll_soll' => 'Target-Target',
            'soll_ist'  => 'Target-Actual',
            'combined'  => 'Combined (Target-Target + Target-Actual)',
        ],
    ],
    'irm_campaign_phase' => [
        'label' => [
            'soll_soll' => 'Phase 1: Target-Target (Target Blueprint Review)',
            'soll_ist'  => 'Phase 2: Target-Actual (Target System Reconciliation)',
        ],
        'short_label' => [
            'soll_soll' => 'Phase 1: Target-Target',
            'soll_ist'  => 'Phase 2: Target-Actual',
        ],
    ],
    'irm_soll_capture_provision_mode' => [
        'label' => [
            'document_only' => 'Document in target blueprint only (permission already exists in target system)',
            'provision'     => 'Document in target blueprint & queue for provisioning (GRANT job)',
        ],
    ],
    'irm_decision' => [
        'label' => [
            'pending'     => 'Pending',
            'confirmed'   => 'Confirmed',
            'revoked'     => 'Revoked',
            'regularized' => 'Regularized (Exception)',
        ],
    ],
    'irm_delta_status' => [
        'label' => [
            'conform'      => 'Compliant (Target = Actual)',
            'unauthorized' => 'Unauthorized / Access Creep (Actual Without Target)',
            'missing'      => 'Missing (Target Without Actual)',
            'orphan'       => 'Orphan Account',
        ],
        'short_label' => [
            'conform'      => 'Compliant',
            'unauthorized' => 'Unauthorized',
            'missing'      => 'Missing',
            'orphan'       => 'Orphan',
        ],
    ],
    'irm_entitlement_mapping_field' => [
        'label' => [
            'identifier' => 'Technical Identifier (identifier / group / role key)',
            'name'       => 'Entitlement Name (plain text)',
        ],
    ],
    'irm_entitlement_status' => [
        'label' => [
            'active'               => 'Active',
            'pending_provisioning' => 'Pending Provisioning',
            'pending_revocation'   => 'Pending Revocation',
            'revoked'              => 'Revoked',
            'expired'              => 'Expired',
        ],
    ],
    'irm_provisioning_type' => [
        'label' => [
            'ldap_group'            => 'LDAP / Active Directory Group',
            'manual_ticket'         => 'Manual Task for Access Manager',
            'webhook'               => 'REST Webhook / External Interface',
            'internal_serviceanker' => 'ServiceAnker (Built-in)',
        ],
    ],
    'irm_connector_type' => [
        'label' => [
            'webhook'               => 'External Webhook (HTTP)',
            'internal_serviceanker' => 'ServiceAnker (Built-in)',
        ],
    ],
    'irm_connector_auth_type' => [
        'label' => [
            'none'           => 'No Authentication',
            'bearer'         => 'Bearer Token (Authorization Header)',
            'api_key_header' => 'API Key (Custom Header)',
            'hmac_sha256'    => 'HMAC-SHA256 Signature (X-ServiceAnker-Signature)',
        ],
    ],
    'irm_queue_action' => [
        'label' => [
            'grant'  => 'Grant Entitlement',
            'revoke' => 'Revoke Entitlement',
        ],
    ],
    'irm_queue_status' => [
        'label' => [
            'pending'           => 'Pending',
            'processing'        => 'Processing',
            'awaiting_approval' => 'Awaiting 4-Eyes Approval',
            'completed'         => 'Completed',
            'failed'            => 'Failed',
        ],
    ],
    'irm_risk_level' => [
        'label' => [
            'low'      => 'Low',
            'medium'   => 'Medium',
            'high'     => 'High',
            'critical' => 'Critical',
        ],
    ],
    'irm_user_mapping_field' => [
        'label' => [
            'email'       => 'Email Address',
            'username'    => 'Username',
            'employee_id' => 'Employee ID',
        ],
    ],
    'kedb_status' => [
        'label' => [
            'open'                 => 'Under Analysis',
            'workaround_available' => 'Workaround Available',
            'permanently_fixed'    => 'Permanently Fixed',
            'closed'               => 'Closed',
        ],
    ],
    'ldap_encryption' => [
        'label' => [
            'none'     => 'No Encryption (Plaintext)',
            'starttls' => 'StartTLS (Port 389)',
            'ldaps'    => 'LDAPS (SSL/TLS, Port 636)',
        ],
    ],
    'ldap_sync_status' => [
        'label' => [
            'success' => 'Successful',
            'warning' => 'Completed with Warnings',
            'failed'  => 'Failed',
        ],
    ],
    'license_model' => [
        'label' => [
            'named_user'      => 'Named User',
            'device'          => 'Device',
            'per_core'        => 'Per Core (CPU Cores)',
            'site_enterprise' => 'Site / Enterprise License',
        ],
    ],
    'llm_provider' => [
        'label' => [
            'ollama'            => 'Ollama (On-Premise / Local Daemon)',
            'openai_compatible' => 'OpenAI-Compatible (v1/chat/completions)',
        ],
    ],
    'mim_responder_role' => [
        'label' => [
            'commander'      => 'Incident Commander (Lead)',
            'tech_lead'      => 'Technical Lead',
            'communications' => 'Communications Lead (Stakeholders)',
            'scribe'         => 'Scribe',
        ],
        'description' => [
            'commander'      => 'Holds overall operational responsibility, leads the War Room, and makes final decisions.',
            'tech_lead'      => 'Coordinates technical root-cause analysis, workarounds, and service restoration.',
            'communications' => 'Drafts and sends stakeholder broadcasts and updates the status page.',
            'scribe'         => 'Documents findings, timeline events, and prepares the Post-Incident Review.',
        ],
    ],
    'macro_action_type' => [
        'label' => [
            'set_status'              => 'Change Ticket Status',
            'assign_user'             => 'Assign Agent',
            'set_priority'            => 'Change Priority & SLA',
            'add_comment'             => 'Add Comment / Note',
            'send_email'              => 'Send Email to Requester / Recipient',
            'transfer_service_center' => 'Transfer to Service Center',
            'set_follow_up'           => 'Set Follow-up',
        ],
        'description' => [
            'set_status'              => 'Updates the ticket status according to the ITIL state machine (including optional resolution summary).',
            'assign_user'             => 'Assigns the ticket to the executing agent ("Assign to me"), a specific agent, or unassigns it.',
            'set_priority'            => 'Overrides Impact and Urgency and recalculates the resulting priority.',
            'add_comment'             => 'Adds a public comment or internal agent note with resolved placeholders.',
            'send_email'              => 'Sends an outbound email with resolved placeholders via the Service Center mailbox.',
            'transfer_service_center' => 'Transfers the ticket to another Service Center with a full audit trail.',
            'set_follow_up'           => 'Sets or reschedules an internal ticket follow-up with a relative offset.',
        ],
    ],
    'mail_post_process_action' => [
        'label' => [
            'mark_read'       => 'Mark as Read',
            'move_to_archive' => 'Move to Archive Folder',
            'delete'          => 'Delete After Import',
        ],
    ],
    'mail_provider_type' => [
        'label' => [
            'ms_graph'  => 'Microsoft Graph (OAuth 2.0)',
            'imap_smtp' => 'Classic (IMAP / SMTP)',
        ],
    ],
    'mail_queue_status' => [
        'label' => [
            'queued'    => 'Queued',
            'sending'   => 'Sending',
            'sent'      => 'Sent',
            'failed'    => 'Failed',
            'cancelled' => 'Cancelled',
        ],
    ],
    'mail_sync_status' => [
        'label' => [
            'success' => 'Successful',
            'warning' => 'Warning',
            'failed'  => 'Failed',
        ],
    ],
    'mail_auth_check_mode' => [
        'label' => [
            'off'    => 'Disabled (No Header Check)',
            'soft'   => 'Soft Warning (Warn in Log & Record)',
            'strict' => 'Strict (Quarantine on Auth Failure/Spoofing)',
        ],
    ],
    'mail_quarantine_status' => [
        'label' => [
            'pending'   => 'Pending',
            'released'  => 'Released',
            'discarded' => 'Discarded',
            'expired'   => 'Expired',
        ],
    ],
    'transfer_notification_mode' => [
        'label' => [
            'agents'             => 'All active agents',
            'distribution_email' => 'Distribution address',
            'disabled'           => 'Disabled',
        ],
        'description' => [
            'agents'             => 'Notifies all active agents assigned to the target Service Center (directly and via groups) according to their personal notification preferences.',
            'distribution_email' => 'Sends a single notification email to the distribution address configured below.',
            'disabled'           => 'Does not send automatic email notifications when tickets are transferred to this Service Center.',
        ],
    ],
    'major_incident_event_type' => [
        'label' => [
            'status_update'  => 'Status Update',
            'action_taken'   => 'Action Taken',
            'finding'        => 'Finding / Diagnosis',
            'decision'       => 'Decision Made',
            'broadcast_sent' => 'Stakeholder Broadcast',
        ],
    ],
    'major_incident_status' => [
        'label' => [
            'active'     => 'Active (Crisis)',
            'monitoring' => 'Monitoring',
            'mitigated'  => 'Mitigated',
            'resolved'   => 'Resolved',
            'closed'     => 'Closed (PIR Approved)',
        ],
    ],
    'module_request_status' => [
        'label' => [
            'pending'  => 'Pending (Dual-Control Review)',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ],
    ],
    'notification_event' => [
        'label' => [
            'ticket_assigned'                     => 'Ticket Assigned to Me',
            'ticket_commented'                    => 'New Requester Reply / Comment',
            'ticket_created'                      => 'Ticket Receipt Confirmation',
            'ticket_status_changed'               => 'Ticket Status Changed',
            'ticket_auto_close_warning'           => 'Reminder Before Automatic Ticket Closure',
            'ticket_auto_closed'                  => 'Ticket Automatically Closed',
            'ticket_follow_up_due'                => 'Ticket Follow-up Due',
            'ticket_transferred'                  => 'Ticket Transferred to Service Center',
            'ticket_reclassified'                 => 'Ticket Reclassified (New Ticket Number)',
            'ticket_collaborator_added'           => 'Invited to Collaborate on Ticket',
            'ticket_collaborator_completed'       => 'Ticket Collaboration Completed',
            'ticket_co_requester_added'           => 'Added as Co-Requester on Ticket',
            'sla_warning'                         => 'SLA Warning Threshold Reached',
            'sla_breached'                        => 'SLA Breach & Escalation',
            'approval_requested'                  => 'Pending Approval Request',
            'approval_decided'                    => 'Approval Decision Made',
            'change_cab_review'                   => 'CAB Review for Change',
            'change_decided'                      => 'Change Approved or Rejected',
            'major_incident_broadcast'            => 'Major Incident Alert & Crisis Updates',
            'contract_cancellation_warning'       => 'Contract Cancellation Deadline Warning',
            'procurement_gate_assigned'           => 'Review Gate Assignment & Action Required',
            'procurement_clarification_requested' => 'Clarification Request on Procurement',
            'procurement_clarification_answered'  => 'Clarification Answered',
            'procurement_completed'               => 'Procurement Request Fully Approved',
            'procurement_rejected'                => 'Procurement Request Rejected',
            'procurement_email_received'          => 'Inbound Email Reply in Procurement Dossier',
            'vulnerability_critical_detected'     => 'Critical Vulnerability / KEV Detected',
            'vulnerability_sla_warning'           => 'Vulnerability SLA Warning Reached',
            'vulnerability_sla_breached'          => 'Vulnerability SLA Breached',
            'vulnerability_exception_requested'   => 'Risk Acceptance / Exception Requested (4-Eyes)',
            'vulnerability_exception_decided'     => 'Risk Acceptance / Exception Decided',
            'vulnerability_exception_expiring'    => 'Approved Exception Expiring Soon',
            'vulnerability_regression_reopened'   => 'Vulnerability Re-Detected (Regression)',
            'auth_password_reset'                 => 'Password Reset & Security Links',
        ],
        'description' => [
            'ticket_assigned'                     => 'Notifies the agent as soon as an incident or request is directly assigned.',
            'ticket_commented'                    => 'Notifies requesters, co-requesters, and agents about new public comments on a ticket.',
            'ticket_created'                      => 'Receipt confirmation with ticket number and subject sent to the requester.',
            'ticket_status_changed'               => 'Informs the requester about status changes (e.g. In Progress, Pending Customer, Resolved).',
            'ticket_auto_close_warning'           => 'Reminds the requester before a resolved ticket is automatically closed after the waiting period.',
            'ticket_auto_closed'                  => 'Informs the requester once a resolved ticket has been closed automatically after the waiting period.',
            'ticket_follow_up_due'                => 'Notifies the assigned agent (or team leads for unassigned tickets) once a ticket follow-up becomes due.',
            'ticket_transferred'                  => 'Informs the target Service Center about a transferred ticket.',
            'ticket_reclassified'                 => 'Informs requesters and co-requesters when a ticket is reclassified between Incident and Service Request and assigned a new number.',
            'ticket_collaborator_added'           => 'Notifies invited users, groups, IRM positions, or Service Centers about a ticket collaboration request.',
            'ticket_collaborator_completed'       => 'Notifies the requesting and assigned agents when a collaboration is marked as completed.',
            'ticket_co_requester_added'           => 'Informs you as soon as you are added as an additional requester (co-requester) on a ticket.',
            'sla_warning'                         => 'Warns the agent or team lead before an SLA deadline approaches (e.g. at 80% elapsed time).',
            'sla_breached'                        => 'Escalation alert when the guaranteed net SLA resolution time is exceeded.',
            'approval_requested'                  => 'Notifies supervisors or subject-matter owners about pending approvals.',
            'approval_decided'                    => 'Informs requesters and agents about approval or rejection of a request.',
            'change_cab_review'                   => 'Invites Change Advisory Board members to perform a formal review.',
            'change_decided'                      => 'Informs change owners and teams about the CAB decision outcome.',
            'major_incident_broadcast'            => 'Urgent alert when a Major Incident (P1) is declared, plus live status updates.',
            'contract_cancellation_warning'       => 'Reminds contract owners ahead of upcoming cancellation deadlines.',
            'procurement_gate_assigned'           => 'Notifies reviewers (Architecture, InfoSec, DPO, Works Council, Purchasing) when a review gate becomes active.',
            'procurement_clarification_requested' => 'Notifies the applicant when a reviewer requests clarification on intake details or documents.',
            'procurement_clarification_answered'  => 'Notifies the responsible reviewer as soon as the applicant answers an open clarification.',
            'procurement_completed'               => 'Notifies applicants, reviewers, and distribution lists about final approval and conditions.',
            'procurement_rejected'                => 'Notifies the applicant about the rejection of the procurement request including rationale.',
            'procurement_email_received'          => 'Notifies the original sender and involved reviewers when an external email reply (e.g. from a vendor) arrives in the procurement dossier.',
            'vulnerability_critical_detected'     => 'Alerts on new critical vulnerabilities or actively exploited CISA KEV advisories.',
            'vulnerability_sla_warning'           => 'Warns ahead of an approaching vulnerability remediation SLA deadline.',
            'vulnerability_sla_breached'          => 'Escalates when a mandatory vulnerability remediation deadline is exceeded.',
            'vulnerability_exception_requested'   => 'Notifies approvers (CISO / Team Lead) about a new dual-control risk acceptance request.',
            'vulnerability_exception_decided'     => 'Informs the requester about approval or rejection of an exception request.',
            'vulnerability_exception_expiring'    => 'Reminds 14 days before a time-limited risk acceptance expires.',
            'vulnerability_regression_reopened'   => 'Alerts when a previously closed vulnerability re-appears in a subsequent scan.',
            'auth_password_reset'                 => 'Transactional security message for password resets (mandatory, cannot be disabled).',
        ],
        'category_label' => [
            'ticketing'      => 'Ticketing & Service Desk',
            'sla'            => 'SLA Monitoring & Deadlines',
            'approval'       => 'Approvals & Authorizations',
            'change'         => 'Change Management (CAB)',
            'major_incident' => 'Major Incident Management (MIM)',
            'contract'       => 'Contracts & License Deadlines',
            'procurement'    => 'Application Procurement & Onboarding',
            'vulnerability'  => 'Vulnerability Management',
            'security'       => 'Security & Authentication',
            'default'        => 'General',
        ],
    ],
    'notification_preset' => [
        'label' => [
            'urgent_only' => 'Urgent & Assignments Only',
            'my_work'     => 'Default (My Records)',
            'all'         => 'Full Feed (All)',
            'none'        => 'No Emails (Muted)',
            'custom'      => 'Customized',
        ],
        'description' => [
            'urgent_only' => 'Recommended for 2nd/3rd-level support: only direct assignments, SLA escalations, approval requests, and major incidents.',
            'my_work'     => 'Recommended for active agents: all records where you are the agent, requester, or approver.',
            'all'         => 'Enable all notifications including Service Center transfers and status updates.',
            'none'        => 'Disable all email notifications (except mandatory security emails).',
            'custom'      => 'Custom selection of individual notification events.',
        ],
    ],
    'permission_grant_status' => [
        'label' => [
            'pending'  => 'Pending (Dual-Control Review)',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'revoked'  => 'Revoked',
        ],
    ],
    'permission_grant_type' => [
        'label' => [
            'permission'           => 'Permission Assignment',
            'role_assignment'      => 'Privileged Role Assignment',
            'dual_control_removal' => 'Dual-Control Removal',
        ],
    ],
    'priority' => [
        'label' => [
            'p1_critical' => 'P1 – Critical',
            'p2_high'     => 'P2 – High',
            'p3_medium'   => 'P3 – Medium',
            'p4_low'      => 'P4 – Low',
        ],
    ],
    'problem_status' => [
        'label' => [
            'draft'               => 'Draft',
            'under_investigation' => 'Under Investigation',
            'workaround_found'    => 'Workaround Found',
            'known_error'         => 'Known Error (KEDB)',
            'resolved'            => 'Resolved',
            'closed'              => 'Closed',
        ],
    ],
    'procurement_document_category' => [
        'label' => [
            'product_sheet'        => 'Product Sheet / Service Description',
            'offer'                => 'Quote / Pricing & Licensing Sheet',
            'toms_security'        => 'TOMs (Technical & Organizational Measures)',
            'avv_gdpr'             => 'DPA / Data Protection & Subprocessor List',
            'security_certificate' => 'Security Certificate (ISO 27001, BSI C5, SOC 2, Pentest)',
            'architecture_diagram' => 'Architecture, Interface & SSO Specification',
            'works_council'        => 'Works / Staff Council Documentation',
            'dossier_pdf'          => 'Archived Approval & Compliance Dossier (PDF)',
            'general'              => 'Other Vendor Document',
        ],
        'target_audience_hint' => [
            'product_sheet'        => 'For Applicant & Architecture',
            'offer'                => 'For Purchasing & Budget Review',
            'toms_security'        => 'For Information Security (InfoSec)',
            'avv_gdpr'             => 'For Data Protection Officer (DPO)',
            'security_certificate' => 'For InfoSec & Audit',
            'architecture_diagram' => 'For Enterprise Architecture',
            'works_council'        => 'For Works / Staff Council',
            'dossier_pdf'          => 'Full Dossier',
            'general'              => 'All Departments',
        ],
    ],
    'procurement_gate_status' => [
        'label' => [
            'locked'                   => 'Waiting for Previous Stage',
            'pending'                  => 'Ready for Review',
            'in_progress'              => 'In Review',
            'clarification_requested'  => 'Clarification Requested',
            'approved'                 => 'Approved',
            'approved_with_conditions' => 'Approved with Conditions',
            'rejected'                 => 'Rejected',
            'skipped_by_condition'     => 'Not Required (Conditionally Skipped)',
        ],
    ],
    'procurement_sla_status' => [
        'label' => [
            'on_track'  => 'On Track',
            'warning'   => 'Warning Threshold Reached',
            'breached'  => 'Deadline Breached',
            'paused'    => 'Paused (Waiting for Input)',
            'completed' => 'Completed',
        ],
    ],
    'procurement_status' => [
        'label' => [
            'draft'                    => 'Draft',
            'submitted'                => 'Submitted',
            'in_review'                => 'In Departmental Review',
            'clarification_needed'     => 'Clarification Open',
            'approved'                 => 'Approved',
            'approved_with_conditions' => 'Approved with Conditions',
            'purchasing'               => 'In Purchasing',
            'rollout'                  => 'Technical Provisioning',
            'completed'                => 'Completed (Operational)',
            'rejected'                 => 'Rejected',
            'cancelled'                => 'Cancelled',
        ],
    ],
    'procurement_test_status' => [
        'label' => [
            'pending'                => 'Open',
            'passed'                 => 'Passed',
            'passed_with_conditions' => 'Passed with Minor Issues',
            'failed'                 => 'Failed',
        ],
    ],
    'report_type' => [
        'label' => [
            'kpi_summary'      => 'ITIL KPI Summary (MTTR, FCR, Net SLA)',
            'sla_performance'  => 'SLA Compliance & Response Times',
            'ticket_volume'    => 'Ticket Volume & Backlog Trend',
            'audit_compliance' => 'Audit & Compliance Trail',
            'csat_feedback'    => 'Customer Satisfaction & Feedback (CSAT)',
        ],
    ],
    'service_center_member_role' => [
        'label' => [
            'agent' => 'Agent',
            'lead'  => 'Team Lead',
        ],
        'description' => [
            'agent' => 'Standard handling of tickets, collaborations, and assigned records in the Service Center.',
            'lead'  => 'Operational lead of the Service Center (center-scoped lead privileges, SLA escalations, and team lead approvals).',
        ],
    ],
    'service_health_status' => [
        'label' => [
            'operational'   => 'Operational',
            'degraded'      => 'Degraded Performance',
            'partial_outage' => 'Partial Outage',
            'major_outage'  => 'Major Outage',
            'maintenance'   => 'Under Maintenance',
        ],
    ],
    'sla_status' => [
        'label' => [
            'on_track' => 'On Track',
            'paused'   => 'Paused',
            'warning'  => 'Warning',
            'breached' => 'Breached',
            'met'      => 'Met',
        ],
    ],
    'state_machine_mode' => [
        'label' => [
            'itil'   => 'Strict ITIL v4 Ruleset (Default)',
            'custom' => 'Customizable Status Transitions (Flexible)',
        ],
    ],
    'system_email_template' => [
        'label' => [
            'ticket_created'                      => 'Ticket Receipt Confirmation',
            'ticket_assigned'                     => 'Ticket Assigned to Agent',
            'ticket_status_changed'               => 'Ticket Status Change',
            'ticket_auto_close_warning'           => 'Ticket: Pre-Closure Warning',
            'ticket_auto_closed'                  => 'Ticket: Automatic Closure',
            'ticket_follow_up_due'                => 'Ticket: Follow-up Due',
            'ticket_transferred'                  => 'Ticket Transferred to Service Center',
            'ticket_reclassified'                 => 'Ticket: Reclassified (New Ticket Number)',
            'ticket_collaborator_added'           => 'Ticket: Invited to Collaborate',
            'ticket_collaborator_completed'       => 'Ticket: Collaboration Completed',
            'ticket_co_requester_added'           => 'Ticket: Added as Co-Requester',
            'ticket_commented'                    => 'Ticket: New Public Comment',
            'ticket_csat_survey'                  => 'Customer Satisfaction Survey (CSAT)',
            'approval_requested'                  => 'Approval Requested',
            'approval_decided'                    => 'Approval Decided',
            'sla_warning'                         => 'SLA Warning',
            'sla_breached'                        => 'SLA Breach & Escalation',
            'procurement_gate_assigned'           => 'Procurement: Review Gate Assigned',
            'procurement_clarification_requested' => 'Procurement: Clarification Requested',
            'procurement_clarification_answered'  => 'Procurement: Clarification Answered',
            'procurement_completed'               => 'Procurement: Approved (Applicant)',
            'procurement_completed_distribution'  => 'Procurement: Approval Dossier (Distribution List)',
            'procurement_rejected'                => 'Procurement: Request Rejected',
            'procurement_sla_escalation'          => 'Procurement: SLA Escalation',
            'procurement_email_received'          => 'Procurement: Inbound Email Reply',
            'broadcast_resolved'                  => 'Status Page: Incident Resolved (All-Clear)',
            'vulnerability_critical_detected'     => 'Vulnerabilities: Critical / CISA KEV Detected',
            'vulnerability_sla_warning'           => 'Vulnerabilities: Remediation SLA Warning',
            'vulnerability_sla_breached'          => 'Vulnerabilities: Remediation SLA Breached',
            'vulnerability_exception_requested'   => 'Vulnerabilities: Dual-Control Exception Requested',
            'vulnerability_exception_decided'     => 'Vulnerabilities: Dual-Control Exception Decided',
            'vulnerability_exception_expiring'    => 'Vulnerabilities: Expiring Exceptions & Exclusion Rules',
            'vulnerability_regression_reopened'   => 'Vulnerabilities: Reopened / Regression / New Matches',
            'auth_password_reset'                 => 'Password Reset (Security Link)',
        ],
        'description' => [
            'ticket_created'                      => 'Receipt confirmation sent to the requester immediately after ticket creation.',
            'ticket_assigned'                     => 'Notification sent to the assigned agent upon direct assignment.',
            'ticket_status_changed'               => 'Informs the requester about status changes including optional note, resolution, and SLA pause.',
            'ticket_auto_close_warning'           => 'One-time reminder email sent to the requester before a resolved ticket is automatically closed.',
            'ticket_auto_closed'                  => 'Closure notification email sent to the requester after a resolved ticket was automatically closed.',
            'ticket_follow_up_due'                => 'One-time reminder email sent to the assigned agent (or team leads) when an internal ticket follow-up is due.',
            'ticket_transferred'                  => 'Informs the target Service Center when a ticket is transferred.',
            'ticket_reclassified'                 => 'Informs requesters and co-requesters about a ticket reclassification including previous and new ticket numbers and alias notice.',
            'ticket_collaborator_added'           => 'Notifies invited collaborators (person, group, IRM position, or Service Center) with a direct link to the ticket.',
            'ticket_collaborator_completed'       => 'Informs requesting and assigned agents once a collaboration is completed.',
            'ticket_co_requester_added'           => 'Notifies newly added co-requesters with a direct link to the ticket.',
            'ticket_commented'                    => 'Notifies the remaining requesters and co-requesters about new public portal comments on a ticket.',
            'ticket_csat_survey'                  => 'Invitation to submit a 1-click satisfaction rating after ticket resolution.',
            'approval_requested'                  => 'Invites authorized approvers and deputies to review and decide a ticket approval (including quorum info).',
            'approval_decided'                    => 'Informs requesting and assigned agents about an approval decision or cancellation.',
            'sla_warning'                         => 'Warning alert to agent or team lead when the SLA warning threshold is reached.',
            'sla_breached'                        => 'Escalation alert when the net SLA resolution deadline is exceeded.',
            'procurement_gate_assigned'           => 'Informs responsible departmental reviewers as soon as a review gate becomes active.',
            'procurement_clarification_requested' => 'Notifies the applicant about an open clarification request from departmental review.',
            'procurement_clarification_answered'  => 'Informs the reviewer about the submitted answer to their clarification request.',
            'procurement_completed'               => 'Informs the applicant about final approval including conditions.',
            'procurement_completed_distribution'  => 'Informs configured completion distribution lists (e.g. Purchasing, Controlling) about the approval dossier.',
            'procurement_rejected'                => 'Informs the applicant about the rejection of the procurement request.',
            'procurement_sla_escalation'          => 'Multi-stage escalation email when procurement SLA deadlines are exceeded.',
            'procurement_email_received'          => 'Informs involved reviewers or the sender when an external email reply (e.g. from a vendor) arrives in the procurement dossier.',
            'broadcast_resolved'                  => 'All-clear email sent to subscribers of a status page incident broadcast.',
            'vulnerability_critical_detected'     => 'Informs the responsible Service Center about newly detected critical or CISA KEV findings (single or consolidated).',
            'vulnerability_sla_warning'           => 'Consolidated remediation SLA warning per Service Center for open vulnerability findings.',
            'vulnerability_sla_breached'          => 'Consolidated escalation alert per Service Center when remediation SLA deadlines are exceeded.',
            'vulnerability_exception_requested'   => 'Immediate alert to eligible dual-control approvers (excluding the requester) about a new exception request.',
            'vulnerability_exception_decided'     => 'Informs the requester whether their exception request was approved or rejected.',
            'vulnerability_exception_expiring'    => 'Consolidated 14-day deadline reminder for expiring risk acceptances and periodically reviewed exclusion rules.',
            'vulnerability_regression_reopened'   => 'Consolidated alert for scanner regressions or advisories reopened after inventory reconciliation.',
            'auth_password_reset'                 => 'Security email containing a one-time link to reset the password (mandatory, cannot be disabled).',
        ],
        'category_label' => [
            'ticketing'   => 'Ticketing & Service Desk',
            'sla'         => 'SLA Monitoring & Deadlines',
            'procurement' => 'Application Procurement & Onboarding',
            'status_page'   => 'System Status & Service Monitoring',
            'vulnerability' => 'Vulnerability Management',
            'security'      => 'Security & Authentication',
            'default'     => 'General',
        ],
    ],
    'system_module' => [
        'label' => [
            'ticketing'                       => 'Incident & Request Management',
            'change_management'               => 'Enterprise Change Management',
            'cmdb'                            => 'CMDB & Inventory Management',
            'irm'                             => 'Identity & Rights Management (IRM)',
            'knowledge_base'                  => 'Knowledge Base',
            'reporting_csat'                  => 'Reports, KPIs & CSAT',
            'status_page'                     => 'System Status & Service Monitoring',
            'ai_assistant'                    => 'Artificial Intelligence & LLM Assistants',
            'problem_management'              => 'Problem Management & Root Cause Analysis (RCA)',
            'major_incidents'                 => 'Major Incident Management & Live War Room',
            'canned_responses_macros'         => 'Canned Responses & Action Macros',
            'contract_and_license_management' => 'IT Contract Management & License Compliance (SAM)',
            'app_procurement'                 => 'Application Procurement & Software Onboarding',
            'scim'                            => 'SCIM 2.0 Identity Provisioning',
            'self_service_orders'             => 'Self-Service Orders & Requests',
            'vulnerability_management'        => 'Vulnerability Management',
        ],
        'description' => [
            'ticketing'                       => 'Intake and fulfillment of incidents, service requests, SLAs, and inbound ticket email polling.',
            'change_management'               => 'Planning, CAB approvals, and deployment of changes including a dedicated change calendar.',
            'cmdb'                            => 'Management of Configuration Items (CIs), relationships, QR labels, and discovery.',
            'irm'                             => 'Target permission blueprints, recertification campaigns, actual-state imports, and provisioning queue.',
            'knowledge_base'                  => 'Article and FAQ management for self-help resolution and ticket deflection.',
            'reporting_csat'                  => 'Statistical KPIs, customer satisfaction surveys, and audit cockpit.',
            'status_page'                     => 'Public and internal service status overview for core IT services and maintenance windows.',
            'ai_assistant'                    => 'Task-based language models for search, reply drafts, ticket summaries, and triage.',
            'problem_management'              => 'Grouping recurring incidents, structured 5-Why root cause analysis, KEDB integration, and workaround broadcasting.',
            'major_incidents'                 => 'Crisis workflow for P1 major incidents, incident swarming, stakeholder broadcasts, and real-time War Room.',
            'canned_responses_macros'         => 'Reusable response templates with dynamic placeholders (/shortcut) and 1-click action chains for ticket handling.',
            'contract_and_license_management' => 'Maintenance, leasing, and SaaS contracts with automated deadline alerts (90/60/30 days), license compliance cockpit, and DIN 66399 disposal records.',
            'app_procurement'                 => 'Multi-stage software onboarding with visual GUI blueprint designer, parallel review gates (InfoSec, Data Protection, Architecture, Purchasing), AI document analysis (TOMs/DPA), 1-click go-live transition, and PDF compliance dossier.',
            'scim'                            => 'Standardized REST API (RFC 7643 / 7644) for automated user and group provisioning from cloud IdPs (Entra ID, Okta).',
            'self_service_orders'             => 'Streamlined order view (/orders) for end users when ticketing is disabled: personal requests, entitlements, approvals, and provisioning queue. Can be disabled if unused.',
            'vulnerability_management'        => 'Enterprise vulnerability management with public feeds (CERT-Bund, CSAF, CISA KEV, NVD, EPSS, OSV), SBOM inventory, external scanners (OpenVAS, Tenable, Defender, Qualys, Wazuh, SARIF), context-based risk scoring, dual-control exceptions, patch campaigns, and BSI/NIS2 compliance reports.',
        ],
    ],
    'ticket_collaboration_status' => [
        'label' => [
            'open'      => 'Open',
            'completed' => 'Completed',
            'removed'   => 'Removed',
        ],
    ],
    'ticket_collaboration_target_type' => [
        'label' => [
            'user'           => 'Person',
            'custom_group'   => 'Group',
            'ldap_group'     => 'LDAP Group',
            'irm_position'   => 'IRM Position',
            'service_center' => 'Service Center',
        ],
    ],
    'ticket_follow_up_status' => [
        'label' => [
            'scheduled' => 'Scheduled',
            'due'       => 'Due',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ],
    ],

    'ticket_status' => [
        'label' => [
            'new'              => 'New',
            'assigned'         => 'Assigned',
            'in_progress'      => 'In Progress',
            'pending_customer' => 'Pending Customer',
            'pending_vendor'   => 'Pending Vendor',
            'resolved'         => 'Resolved',
            'closed'           => 'Closed',
        ],
    ],
    'ticket_type' => [
        'label' => [
            'incident'        => 'Incident',
            'service_request' => 'Service Request',
            'problem'         => 'Problem',
        ],
        'short_label' => [
            'incident'        => 'Incident',
            'service_request' => 'Request',
            'problem'         => 'Problem',
        ],
    ],
    'urgency' => [
        'label' => [
            'low'      => 'Low',
            'medium'   => 'Medium',
            'high'     => 'High',
            'critical' => 'Critical',
        ],
    ],
    'user_role' => [
        'label' => [
            'requester'     => 'Requester',
            'agent'         => 'Agent',
            'teamlead'      => 'Team Lead',
            'approver'      => 'Approver',
            'revisor'       => 'Auditor',
            'asset_manager' => 'Asset Manager',
            'admin'         => 'Administrator',
        ],
    ],
    'webhook_payload_format' => [
        'label' => [
            'generic_json' => 'Generic JSON (REST / Custom API)',
            'ms_teams'     => 'Microsoft Teams (Connector / Adaptive Card)',
            'slack'        => 'Slack / Mattermost (Incoming Webhook)',
        ],
    ],
    'webhook_status' => [
        'label' => [
            'queued'  => 'Queued',
            'sending' => 'Sending',
            'success' => 'Successful',
            'failed'  => 'Failed',
        ],
    ],
    'workflow_approver_source' => [
        'label' => [
            'role'                => 'Role (RBAC)',
            'ci_owner'            => 'CI Data Owner from CMDB',
            'user'                => 'Fixed User',
            'irm_supervisor'      => 'Requester Supervisor (IRM Hierarchy)',
            'irm_position'        => 'IRM Position (Organizational Position)',
            'custom_group'        => 'Permission Group (ServiceAnker)',
            'ldap_group'          => 'LDAP Group',
            'service_center_lead' => 'Responsible Service Center Team Lead',
        ],
    ],
    'workflow_condition_operator' => [
        'label' => [
            'equals'       => 'Equals (=)',
            'not_equals'   => 'Not Equals (!=)',
            'in'           => 'Contained in List',
            'is_not_empty' => 'Not Empty',
        ],
    ],
    'workflow_step_status' => [
        'label' => [
            'waiting'     => 'Waiting',
            'in_progress' => 'In Progress',
            'completed'   => 'Completed',
            'failed'      => 'Failed / Rejected',
            'aborted'     => 'Aborted',
            'skipped'     => 'Skipped',
        ],
    ],
    'workflow_step_type' => [
        'label' => [
            'approval'    => 'Approval',
            'sub_request' => 'Sub-Request (Child Ticket)',
            'subtask'     => 'Sub-Task (Checklist)',
            'webhook'     => 'Automated Action (Webhook)',
        ],
    ],
    'ci_security_criticality' => [
        'label' => [
            'normal'    => 'Normal (Standard)',
            'high'      => 'High',
            'very_high' => 'Very High (Critical Infrastructure)',
        ],
    ],
    'ci_network_exposure' => [
        'label' => [
            'isolated'         => 'Isolated / Air-Gap',
            'internal'         => 'Internal Network',
            'dmz'              => 'DMZ / Perimeter',
            'internet_exposed' => 'Internet-Exposed',
        ],
    ],
    'vulnerability_severity' => [
        'label' => [
            'critical' => 'Critical',
            'high'     => 'High',
            'medium'   => 'Medium',
            'low'      => 'Low',
            'info'     => 'Info',
        ],
    ],
    'vulnerability_finding_status' => [
        'label' => [
            'open'                 => 'Open',
            'triaged'              => 'Triaged',
            'in_remediation'       => 'In Remediation',
            'pending_verification' => 'Pending Verification (Re-Scan)',
            'verified_fixed'       => 'Verified Fixed',
            'risk_accepted'        => 'Risk Accepted (4-Eyes)',
            'mitigated'            => 'Mitigated (Compensated)',
            'false_positive'       => 'False Positive',
            'reopened'             => 'Reopened (Regression)',
        ],
    ],
    'vulnerability_advisory_triage_status' => [
        'label' => [
            'pending'      => 'Pending Review',
            'affected'     => 'Affected',
            'not_affected' => 'Not Affected',
            'monitoring'   => 'Monitoring',
        ],
    ],
    'vulnerability_exception_type' => [
        'label' => [
            'risk_acceptance'      => 'Time-Limited Risk Acceptance',
            'compensating_control' => 'Compensating Control',
            'false_positive'       => 'False Positive',
        ],
    ],
    'vulnerability_exception_status' => [
        'label' => [
            'pending'  => 'Pending Approval (4-Eyes)',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'expired'  => 'Expired',
            'revoked'  => 'Revoked',
        ],
    ],
    'vulnerability_sla_status' => [
        'label' => [
            'on_track' => 'On Track',
            'warning'  => 'Warning',
            'breached' => 'Breached',
            'paused'   => 'Paused (Exception)',
            'met'      => 'Met',
            'exempt'   => 'Exempt',
        ],
    ],
    'software_component_source' => [
        'label' => [
            'manual'         => 'Manual',
            'discovery'      => 'Discovery',
            'sbom_cyclonedx' => 'SBOM (CycloneDX)',
            'sbom_spdx'      => 'SBOM (SPDX)',
        ],
    ],
    'vulnerability_feed_provider' => [
        'label' => [
            'cert_bund_csaf' => 'CERT-Bund / BSI WID (CSAF 2.0)',
            'cert_bund_rss'  => 'CERT-Bund / BSI WID (RSS/Atom)',
            'csaf_generic'   => 'CSAF 2.0 Provider (Generic)',
            'cisa_kev'       => 'CISA KEV (Actively Exploited)',
            'nvd_api'        => 'NVD CVE API 2.0',
            'first_epss'     => 'FIRST EPSS (Exploit Probability)',
            'osv_api'        => 'OSV.dev / GitHub Advisory (SBOM)',
        ],
    ],
    'advisory_match_type' => [
        'label' => [
            'cpe_exact'         => 'CPE 2.3 Match',
            'purl_exact'        => 'PURL / SBOM Match',
            'sbom_version'      => 'SBOM Product/Version',
            'sam_license'       => 'Software License (SAM)',
            'ci_attribute'      => 'CMDB Attribute',
            'watchlist_keyword' => 'Product Watchlist',
        ],
    ],
    'match_confidence' => [
        'label' => [
            'high'   => 'High',
            'medium' => 'Medium',
            'low'    => 'Low',
        ],
    ],
    'scanner_provider_type' => [
        'label' => [
            'generic_json' => 'ServiceAnker Generic JSON',
            'sarif'        => 'SARIF 2.1.0 (Trivy / Grype / Semgrep)',
            'csv_custom'   => 'Configurable CSV Import',
            'openvas'      => 'Greenbone / OpenVAS',
            'tenable'      => 'Tenable / Nessus',
            'defender_tvm' => 'Microsoft Defender Vulnerability Mgmt',
            'qualys'       => 'Qualys VMDR',
            'wazuh'        => 'Wazuh Vulnerability Detector',
        ],
    ],
    'scanner_integration_mode' => [
        'label' => [
            'pull'        => 'Scheduled Pull (Cron)',
            'push'        => 'REST Push API / Webhook',
            'upload_only' => 'Manual File Upload',
        ],
    ],
    'scan_scope' => [
        'label' => [
            'full'        => 'Full Scan (Auto-Close Active)',
            'delta'       => 'Delta Scan (Partial Check)',
            'single_host' => 'Single-Host Scan',
        ],
    ],
    'unmatched_host_status' => [
        'label' => [
            'pending'    => 'Pending Triage',
            'linked'     => 'Linked to CI',
            'ci_created' => 'Created as CI',
            'ignored'    => 'Ignored',
        ],
    ],
    'vulnerability_campaign_status' => [
        'label' => [
            'open'                 => 'Open',
            'in_progress'          => 'In Progress',
            'pending_verification' => 'Pending Verification',
            'completed'            => 'Completed',
            'cancelled'            => 'Cancelled',
        ],
    ],
    'vulnerability_itsm_target_type' => [
        'label' => [
            'change'         => 'Change',
            'ticket'         => 'Ticket / Incident',
            'problem'        => 'Problem (RCA)',
            'major_incident' => 'Major Incident',
        ],
    ],
    'vulnerability_automation_action' => [
        'label' => [
            'create_emergency_change_draft' => 'Create Emergency Change Draft',
            'create_incident'               => 'Create Incident',
            'trigger_webhook'               => 'Trigger Outbound Webhook',
        ],
    ],
    'vulnerability_exclusion_match_scope' => [
        'label' => [
            'vendor'         => 'Entire Vendor',
            'vendor_product' => 'Vendor & Product',
            'product'        => 'Product (Any Vendor)',
            'cpe_prefix'     => 'CPE 2.3 Prefix',
            'purl_prefix'    => 'PURL Prefix',
            'ecosystem'      => 'Package Ecosystem (e.g. npm, PyPI)',
        ],
    ],
    'vulnerability_correlation_scope' => [
        'label' => [
            'full'      => 'Full Reconciliation (CMDB, SBOM, SAM & Watchlists)',
            'watchlist' => 'Product Watchlist',
            'ci'        => 'CMDB Asset / SBOM',
        ],
    ],
    'location_type' => [
        'label' => [
            'site'     => 'Site',
            'building' => 'Building',
            'floor'    => 'Floor',
            'room'     => 'Room',
        ],
    ],
    'service_center_support_level' => [
        'label' => [
            'first_level'  => '1st-Level (First Contact / Service Desk)',
            'second_level' => '2nd-Level (Specialist Team / Escalation)',
        ],
        'short' => [
            'first_level'  => '1st-Level',
            'second_level' => '2nd-Level',
        ],
    ],
    'log_severity' => [
        'label' => [
            'error'   => 'Error & Fatal',
            'warning' => 'Warning',
            'notice'  => 'Notice & Deprecated',
            'info'    => 'Info & Other',
        ],
    ],
];
