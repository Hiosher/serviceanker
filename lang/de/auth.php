<?php
declare(strict_types=1);

/**
 * Authentifizierung, Login, MFA, OIDC, Passwort-Reset & Demo-Rollenauswahl (DE, F-074).
 */
return [
    'login' => [
        'page_title'             => 'Anmeldung',
        'demo_badge'             => 'Öffentliche Live-Demo',
        'demo_intro'             => 'Wähle eine ITIL-Rolle für den direkten 1-Klick-Einstieg. Alle Demodaten werden {schedule} automatisch zurückgesetzt.',
        'demo_footnote'          => 'Hinweis: Ausgehende E-Mails, Webhooks, externe Verbindungen sowie Änderungen an Demo-Konten, Wartungsmodus und DB-Migration sind zum Schutz der Demo deaktiviert.',
        'demo_manual_summary'    => 'Manuell mit Benutzername & Kennwort anmelden',
        'identifier_label'       => 'Benutzername oder E-Mail *',
        'identifier_ph_demo'     => 'z.B. admin oder benutzer@serviceanker.local',
        'identifier_ph'          => 'z.B. admin oder admin@serviceanker.local',
        'password_label'         => 'Passwort *',
        'submit_btn'             => 'Anmelden',
        'sso_fallback_btn'       => 'Mit Single Sign-On (SSO) anmelden',
        'or_local'               => 'oder lokal anmelden',
        'forgot_password_link'   => 'Passwort vergessen?',
        'dev_accounts_heading'   => 'Entwicklungs-Testkonten:',
    ],

    'demo_roles' => [
        'requester_label'   => 'Melder (Requester)',
        'requester_desc'    => 'Self-Service-Portal, Störungen melden, Service-Katalog & Aufträge',
        'agent_label'       => 'Bearbeiter (Agent)',
        'agent_desc'        => 'Tickets bearbeiten, Makros, CMDB-Assets & Wissensdatenbank',
        'teamlead_label'    => 'Teamleitung (Teamlead)',
        'teamlead_desc'     => 'Team-Queues, SLA-Steuerung, Major Incidents & KPIs',
        'approver_label'    => 'Genehmiger (Approver / CAB)',
        'approver_desc'     => 'Workflow-, Change-CAB- & Beschaffungs-Freigaben prüfen',
        'revisor_label'     => 'Prüfer (Revisor)',
        'revisor_desc'      => 'Schreibgeschützter Prüfmodus für Audit-Trail & Compliance',
        'admin_label'       => 'Administrator (Admin)',
        'admin_desc'        => 'Systemeinstellungen, Blueprints, Vorlagen, Rollen & Module',
    ],

    'forgot_password' => [
        'page_title'     => 'Kennwort vergessen',
        'heading'        => 'Kennwort vergessen',
        'intro'          => 'Gib deinen Benutzernamen oder deine hinterlegte E-Mail-Adresse ein. Wir senden dir einen sicheren Link zur Kennwortvergabe per E-Mail.',
        'identifier_ph'  => 'z. B. max.mustermann oder max@firma.de',
        'submit_btn'     => 'Zurücksetzungs-Link anfordern',
        'back_to_login'  => 'Zurück zur Anmeldung',
    ],

    'mfa' => [
        'page_title'        => 'Zwei-Faktor-Authentifizierung',
        'heading'           => 'Zwei-Faktor-Authentifizierung',
        'subtitle_setup'    => 'MFA-Einrichtung für dein Konto erforderlich',
        'subtitle_verify'   => 'Sicherheitsüberprüfung für {username}',
        'mandatory_prefix'  => 'MFA-Pflicht:',
        'mandatory_text'    => 'Für deine Rolle ({role}) ist die Zwei-Faktor-Authentifizierung verpflichtend. Bitte scanne den QR-Code mit einer Authenticator-App (z. B. Microsoft Authenticator, Google Authenticator, FreeOTP).',
        'manual_entry'      => 'Manuelle Eingabe:',
        'verify_prompt'     => 'Bitte gib den 6-stelligen Bestätigungscode aus deiner Authenticator-App oder einen Notfall-Wiederherstellungscode ein.',
        'code_label_setup'  => '6-stelliger Bestätigungscode zur Aktivierung *',
        'code_label_verify' => 'Einmalkennwort oder Notfall-Code *',
        'submit_setup'      => 'MFA aktivieren & weiter',
        'submit_verify'     => 'Verifizieren & Anmelden',
        'back_to_login'     => 'Zurück zur Anmeldemaske',
    ],

    'reset_password' => [
        'page_title'         => 'Neues Kennwort festlegen',
        'heading'            => 'Neues Kennwort festlegen',
        'for_account'        => 'Für Benutzerkonto:',
        'new_password_label' => 'Neues Kennwort (mind. 8 Zeichen) *',
        'confirm_label'      => 'Kennwort wiederholen *',
        'submit_btn'         => 'Neues Kennwort speichern',
        'request_new_link'   => 'Neuen Zurücksetzungs-Link anfordern',
        'back_to_login'      => 'Zurück zur Anmeldung',
    ],
];
