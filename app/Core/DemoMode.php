<?php
declare(strict_types=1);

namespace App\Core;

use App\Exceptions\ValidationException;

/**
 * Zentraler Konfigurations- und Guard-Helper für den öffentlichen Demo-Modus (F-073)
 * sowie konfigurierbare rechtliche Footer-Links (Impressum, Datenschutz, Projekt-Homepage).
 *
 * Sicherheits-Invarianten:
 * - Fail-Closed: Der Demo-Modus ist standardmäßig deaktiviert (`APP_DEMO_MODE=false`)
 *   und hat im regulären Produktivbetrieb keinerlei Auswirkungen.
 * - Bei aktivem Demo-Modus werden geschützte Seed-Konten vor Übernahme/Aussperrung bewahrt,
 *   ausgehende Netzwerkverbindungen (SMTP, Webhooks, LDAP, OIDC, IMAP/Graph, i-doit, LLM)
 *   unterbunden, Markenidentität & White-Labeling gegen Defacing gesperrt und destruktive
 *   Systemaktionen (Wartungsmodus, Live-DB-Migration) blockiert.
 * - Der optionale HTTP-Reset-Endpunkt erfordert zusätzlich ein starkes Secret (`>= 32` Zeichen)
 *   und zeitkonstanten Vergleich via `hash_equals()`.
 */
final class DemoMode
{
    public const MIN_RESET_TOKEN_LENGTH = 32;

    /** @var list<string> Alle geschützten Seed-Benutzernamen im Demo-Modus */
    private const PROTECTED_USERNAMES = [
        'admin',
        'admin2',
        'teamlead',
        'agent',
        'approver',
        'requester',
        'revisor',
    ];

    /** @var list<string> Standard-Rollen-Slugs, die im Demo-Modus nicht verändert werden dürfen */
    private const PROTECTED_ROLE_SLUGS = [
        'admin',
        'teamlead',
        'agent',
        'approver',
        'requester',
        'revisor',
        'asset_manager',
    ];

    /** @var list<string> Berechtigungen, die im öffentlichen Demo-Modus niemals vergeben oder aktiv sein dürfen */
    private const FORBIDDEN_DEMO_PERMISSIONS = [
        'audit.view_ip',
        'system.logs.view',
    ];

    /** @var list<string> Admin-Schnittstellen-, Webhook- & Verzeichnisdienst-Bereiche mit Schreibschutz im Demo-Modus */
    private const READ_ONLY_INTEGRATION_PREFIXES = [
        '/admin/ldap',
        '/admin/security/sso',
        '/admin/scim',
        '/admin/webhooks',
        '/irm/entitlements/connectors',
        '/admin/cmdb/external',
        '/admin/cmdb/api-keys',
        '/admin/mail-accounts',
        '/admin/mail',
        '/admin/llm',
        '/admin/settings/ai',
        '/admin/gdpr',
        '/admin/vulnerabilities',
    ];

    /** @var list<string> Zusätzliche schreibende Infrastruktur-/Integrations-Endpunkte (POST/PUT/PATCH/DELETE gesperrt) */
    private const BLOCKED_WRITE_PREFIXES = [
        '/api/ldap',
        '/api/scim',
        '/api/security/sso/test',
        '/api/cmdb/external',
        '/api/v1/cmdb/ingest',
        '/api/v1/cmdb/sbom/ingest',
        '/api/v1/cmdb/cis',
        '/api/v1/vulnerabilities/ingest',
        '/api/admin/vulnerabilities',
        '/api/v1/inbound/monitoring-alert',
        '/api/admin/mail-accounts',
        '/api/admin/mail',
        '/api/admin/llm',
        '/admin/settings/branding',
        '/admin/settings/ssl',
        '/admin/settings/https',
        '/admin/settings/maintenance',
        '/api/admin/maintenance/enable',
        '/api/admin/maintenance/disable',
        '/api/admin/maintenance/recover-stale-queues',
        '/api/admin/system/update-check',
        '/api/admin/database/test-connection',
        '/api/admin/database/start-migration',
        '/api/admin/database/migrate-schema',
        '/api/admin/database/transfer-chunk',
        '/api/admin/database/finalize',
        '/api/admin/database/cancel',
    ];

    /** @var list<string> Externe/Outbound-Endpunkte, die im Demo-Modus auch bei GET blockiert sind */
    private const BLOCKED_ANY_METHOD_PREFIXES = [
        '/auth/oidc',
        '/api/ldap/browse-groups',
        '/api/admin/llm/models',
        '/api/scim',
        '/api/admin/logs',
        '/admin/settings/system/logs',
    ];

    /**
     * Gibt zurück, ob der öffentliche Demo-Modus explizit per `APP_DEMO_MODE=true` aktiviert ist.
     */
    public static function isEnabled(): bool
    {
        return filter_var(Env::get('APP_DEMO_MODE', 'false'), FILTER_VALIDATE_BOOL);
    }

    /**
     * Gibt zurück, ob eine lokale Entwicklungs- oder Testumgebung vorliegt.
     */
    public static function isLocalDevEnvironment(): bool
    {
        $env = strtolower(trim((string) Env::get('APP_ENV', 'production')));
        return in_array($env, ['local', 'dev', 'development', 'testing'], true);
    }

    /**
     * Alle im Demo-Modus per 1-Klick anwählbaren ITIL-Standardrollen.
     *
     * @return array<string, array{username: string, role_slug: string, label: string, short_label: string, description: string, badge_class: string}>
     */
    public static function demoRoleAccounts(): array
    {
        return [
            'requester' => [
                'username'    => 'requester',
                'role_slug'   => 'requester',
                'label'       => Translator::trans('portal.demo.roles.requester.label'),
                'short_label' => Translator::trans('portal.demo.roles.requester.short_label'),
                'description' => Translator::trans('portal.demo.roles.requester.description'),
                'badge_class' => 'badge-neutral',
            ],
            'agent' => [
                'username'    => 'agent',
                'role_slug'   => 'agent',
                'label'       => Translator::trans('portal.demo.roles.agent.label'),
                'short_label' => Translator::trans('portal.demo.roles.agent.short_label'),
                'description' => Translator::trans('portal.demo.roles.agent.description'),
                'badge_class' => 'badge-info',
            ],
            'teamlead' => [
                'username'    => 'teamlead',
                'role_slug'   => 'teamlead',
                'label'       => Translator::trans('portal.demo.roles.teamlead.label'),
                'short_label' => Translator::trans('portal.demo.roles.teamlead.short_label'),
                'description' => Translator::trans('portal.demo.roles.teamlead.description'),
                'badge_class' => 'badge-primary',
            ],
            'approver' => [
                'username'    => 'approver',
                'role_slug'   => 'approver',
                'label'       => Translator::trans('portal.demo.roles.approver.label'),
                'short_label' => Translator::trans('portal.demo.roles.approver.short_label'),
                'description' => Translator::trans('portal.demo.roles.approver.description'),
                'badge_class' => 'badge-warning',
            ],
            'revisor' => [
                'username'    => 'revisor',
                'role_slug'   => 'revisor',
                'label'       => Translator::trans('portal.demo.roles.revisor.label'),
                'short_label' => Translator::trans('portal.demo.roles.revisor.short_label'),
                'description' => Translator::trans('portal.demo.roles.revisor.description'),
                'badge_class' => 'badge-revisor',
            ],
            'admin' => [
                'username'    => 'admin',
                'role_slug'   => 'admin',
                'label'       => Translator::trans('portal.demo.roles.admin.label'),
                'short_label' => Translator::trans('portal.demo.roles.admin.short_label'),
                'description' => Translator::trans('portal.demo.roles.admin.description'),
                'badge_class' => 'badge-danger',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function protectedUsernames(): array
    {
        return self::PROTECTED_USERNAMES;
    }

    public static function isProtectedUsername(string $username): bool
    {
        return in_array(strtolower(trim($username)), self::PROTECTED_USERNAMES, true);
    }

    /**
     * Verhindert das Ausführen kritischer Systemaktionen im öffentlichen Demo-Modus.
     */
    public static function assertNotDemoMode(string $actionLabel): void
    {
        if (self::isEnabled()) {
            throw new ValidationException(
                "Im öffentlichen Demo-Modus ist diese Aktion deaktiviert: {$actionLabel}."
            );
        }
    }

    /**
     * Blockiert sämtliche ausgehenden Netzwerkverbindungen im Demo-Modus (Anti-Spam / Anti-SSRF).
     */
    public static function assertOutboundAllowed(string $contextLabel = 'Externe Verbindungen'): void
    {
        if (self::isEnabled()) {
            throw new ValidationException(
                "Im öffentlichen Demo-Modus sind ausgehende Netzwerkverbindungen deaktiviert ({$contextLabel})."
            );
        }
    }

    /**
     * Schützt Seed-Demo-Benutzerkonten gegen Passwort-, MFA-, Rollen- oder Statusänderungen.
     */
    public static function assertDemoAccountMutable(string $username, string $actionLabel = 'Diese Kontoänderung'): void
    {
        if (self::isEnabled() && self::isProtectedUsername($username)) {
            throw new ValidationException(
                "Im öffentlichen Demo-Modus ist {$actionLabel} für das geschützte Demo-Konto '{$username}' deaktiviert."
            );
        }
    }

    /**
     * Prüft, ob es sich um eine geschützte Standard- bzw. Systemrolle handelt.
     */
    public static function isProtectedRole(bool $isSystem, string $slug = ''): bool
    {
        if ($isSystem) {
            return true;
        }
        return in_array(strtolower(trim($slug)), self::PROTECTED_ROLE_SLUGS, true);
    }

    /**
     * Verhindert das Bearbeiten oder Ändern von Standard-/Systemrollen im öffentlichen Demo-Modus.
     */
    public static function assertDemoRoleMutable(bool $isSystem, string $slug, string $actionLabel = 'Diese Rollenänderung'): void
    {
        if (self::isEnabled() && self::isProtectedRole($isSystem, $slug)) {
            throw new ValidationException(
                "Im öffentlichen Demo-Modus ist {$actionLabel} für die Standard-Rolle '{$slug}' deaktiviert."
            );
        }
    }

    /**
     * @return list<string>
     */
    public static function forbiddenPermissions(): array
    {
        return self::FORBIDDEN_DEMO_PERMISSIONS;
    }

    /**
     * Gibt true zurück, wenn eine Berechtigung im öffentlichen Demo-Modus strikt verboten ist (z. B. audit.view_ip).
     */
    public static function isPermissionForbiddenInDemo(string $permissionSlug): bool
    {
        return self::isEnabled()
            && in_array(strtolower(trim($permissionSlug)), self::FORBIDDEN_DEMO_PERMISSIONS, true);
    }

    /**
     * Blockiert die Vergabe oder Beantragung im Demo-Modus verbotener Berechtigungen.
     */
    public static function assertPermissionAllowedInDemo(string $permissionSlug): void
    {
        if (self::isPermissionForbiddenInDemo($permissionSlug)) {
            throw new ValidationException(
                "Im öffentlichen Demo-Modus darf die Berechtigung '{$permissionSlug}' aus Datenschutzgründen niemals vergeben werden."
            );
        }
    }

    /**
     * Filtert im Demo-Modus strikt verbotene Berechtigungen aus einer Laufzeit-Permission-Liste heraus.
     *
     * @param list<string> $permissions
     * @return list<string>
     */
    public static function filterRuntimePermissions(array $permissions): array
    {
        if (!self::isEnabled()) {
            return $permissions;
        }

        return array_values(array_filter(
            $permissions,
            static fn(string $slug): bool => !in_array(strtolower(trim($slug)), self::FORBIDDEN_DEMO_PERMISSIONS, true)
        ));
    }

    /**
     * Prüft, ob ein Web-Pfad zu den im Demo-Modus schreibgeschützten Schnittstellen-,
     * Webhook- oder Verzeichnisdienst-Bereichen gehört (für Hinweis-Banner & Middleware).
     */
    public static function isReadOnlyIntegrationPath(string $path): bool
    {
        return self::matchesAnyPrefix($path, self::READ_ONLY_INTEGRATION_PREFIXES);
    }

    /**
     * Prüft, ob ein HTTP-Request im öffentlichen Demo-Modus durch die Schnittstellen-/Integrationssperre
     * blockiert werden muss.
     */
    public static function isBlockedIntegrationRequest(string $method, string $path): bool
    {
        if (!self::isEnabled()) {
            return false;
        }

        if (self::matchesAnyPrefix($path, self::BLOCKED_ANY_METHOD_PREFIXES)) {
            return true;
        }

        $upperMethod = strtoupper(trim($method));
        if (in_array($upperMethod, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return false;
        }

        if (self::matchesAnyPrefix($path, self::READ_ONLY_INTEGRATION_PREFIXES)
            || self::matchesAnyPrefix($path, self::BLOCKED_WRITE_PREFIXES)) {
            return true;
        }

        // Dynamische Outbound-Sync-Endpunkte (z. B. OSV-Sync pro CI) im Demo-Modus blockieren (SEC-11)
        $normalized = '/' . ltrim(trim($path), '/');
        return preg_match('#^/cmdb/\d+/sbom/osv-sync/?$#', $normalized) === 1;
    }

    /**
     * @param list<string> $prefixes
     */
    private static function matchesAnyPrefix(string $path, array $prefixes): bool
    {
        $normalized = '/' . ltrim(trim($path), '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        foreach ($prefixes as $prefix) {
            if ($normalized === $prefix || str_starts_with($normalized, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    public static function resetScheduleLabel(): string
    {
        $configured = trim((string) Env::get('DEMO_RESET_SCHEDULE_LABEL', ''));
        return $configured !== '' ? $configured : Translator::trans('portal.demo.reset_schedule_default');
    }

    public static function homepageUrl(): string
    {
        return trim((string) Env::get('APP_HOMEPAGE_URL', 'https://serviceanker.org'));
    }

    public static function imprintUrl(): string
    {
        return trim((string) Env::get('APP_IMPRINT_URL', ''));
    }

    public static function privacyUrl(): string
    {
        return trim((string) Env::get('APP_PRIVACY_URL', ''));
    }

    public static function isResetTokenConfigured(): bool
    {
        $token = trim((string) Env::get('DEMO_RESET_TOKEN', ''));
        return strlen($token) >= self::MIN_RESET_TOKEN_LENGTH;
    }

    /**
     * Validiert das per HTTP-Header übergebene Reset-Token strikt fail-closed.
     */
    public static function verifyResetToken(string $submittedToken): bool
    {
        if (!self::isEnabled() || !self::isResetTokenConfigured()) {
            return false;
        }

        $expected = trim((string) Env::get('DEMO_RESET_TOKEN', ''));
        $submitted = trim($submittedToken);
        if ($submitted === '') {
            return false;
        }

        return hash_equals($expected, $submitted);
    }
}
