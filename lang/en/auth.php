<?php
declare(strict_types=1);

/**
 * Authentication, login, MFA, OIDC, password reset, and demo role switcher (EN, F-074).
 */
return [
    'login' => [
        'page_title'             => 'Sign In',
        'demo_badge'             => 'Public Live Demo',
        'demo_intro'             => 'Choose an ITIL role for instant 1-click access. All demo data resets automatically {schedule}.',
        'demo_footnote'          => 'Note: Outbound emails, webhooks, external connections, and mutations to demo accounts, maintenance mode, and live DB migrations are disabled to protect the demo.',
        'demo_manual_summary'    => 'Sign in manually with username & password',
        'identifier_label'       => 'Username or Email *',
        'identifier_ph_demo'     => 'e.g. admin or user@serviceanker.local',
        'identifier_ph'          => 'e.g. admin or admin@serviceanker.local',
        'password_label'         => 'Password *',
        'submit_btn'             => 'Sign In',
        'sso_fallback_btn'       => 'Sign in with Single Sign-On (SSO)',
        'or_local'               => 'or sign in locally',
        'forgot_password_link'   => 'Forgot password?',
        'dev_accounts_heading'   => 'Development Test Accounts:',
    ],

    'demo_roles' => [
        'requester_label'   => 'Requester',
        'requester_desc'    => 'Self-service portal, incident reporting, service catalog & orders',
        'agent_label'       => 'Agent',
        'agent_desc'        => 'Ticket handling, macros, CMDB assets & knowledge base',
        'teamlead_label'    => 'Team Lead',
        'teamlead_desc'     => 'Team queues, SLA oversight, major incidents & KPIs',
        'approver_label'    => 'Approver / CAB',
        'approver_desc'     => 'Review workflow, Change CAB & application procurement approvals',
        'revisor_label'     => 'Auditor',
        'revisor_desc'      => 'Read-only audit mode for audit trail & compliance reviews',
        'admin_label'       => 'Administrator',
        'admin_desc'        => 'System settings, blueprints, templates, roles & modules',
    ],

    'forgot_password' => [
        'page_title'     => 'Forgot Password',
        'heading'        => 'Forgot Password',
        'intro'          => 'Enter your username or registered email address. We will send you a secure link to reset your password.',
        'identifier_ph'  => 'e.g. jane.doe or jane@company.com',
        'submit_btn'     => 'Request Reset Link',
        'back_to_login'  => 'Back to Sign In',
    ],

    'mfa' => [
        'page_title'        => 'Two-Factor Authentication',
        'heading'           => 'Two-Factor Authentication',
        'subtitle_setup'    => 'MFA setup required for your account',
        'subtitle_verify'   => 'Security verification for {username}',
        'mandatory_prefix'  => 'MFA Required:',
        'mandatory_text'    => 'Two-factor authentication is mandatory for your role ({role}). Please scan the QR code with an authenticator app (e.g. Microsoft Authenticator, Google Authenticator, FreeOTP).',
        'manual_entry'      => 'Manual entry:',
        'verify_prompt'     => 'Please enter the 6-digit verification code from your authenticator app or an emergency recovery code.',
        'code_label_setup'  => '6-digit verification code to activate *',
        'code_label_verify' => 'One-time code or recovery code *',
        'submit_setup'      => 'Activate MFA & Continue',
        'submit_verify'     => 'Verify & Sign In',
        'back_to_login'     => 'Back to Sign In',
    ],

    'reset_password' => [
        'page_title'         => 'Set New Password',
        'heading'            => 'Set New Password',
        'for_account'        => 'For account:',
        'new_password_label' => 'New Password (at least 8 characters) *',
        'confirm_label'      => 'Confirm Password *',
        'submit_btn'         => 'Save New Password',
        'request_new_link'   => 'Request New Reset Link',
        'back_to_login'      => 'Back to Sign In',
    ],
];
