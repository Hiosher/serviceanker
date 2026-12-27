<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\UrlSafetyValidator;
use App\DTOs\TestLdapBindDto;
use App\DTOs\TestLdapConnectionDto;
use App\Enums\LdapEncryption;
use App\Models\LdapConfig;
use App\Models\LdapUserRecord;
use App\Services\Contracts\LdapClientInterface;

/**
 * Konkrete `ext-ldap`-Implementierung des Verzeichnisdienst-Clients (F-014 / F-037).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Kapselt Verbindungsaufbau, LDAPS-/StartTLS-Aushandlung, Binär-`objectGUID`-Konvertierung,
 *   `userAccountControl`-Bitmaskenprüfung (`& 2` für deaktivierte AD-Konten) sowie RFC-4515-Filter-Escaping.
 * - Unterstützt einen injizierbaren Mock-Handler für deterministische Integrationstests ohne Netzwerkzugriff.
 */
class LdapClientService implements LdapClientInterface
{
    /** @var (callable(string, array<mixed>): mixed)|null */
    private static $mockHandler = null;

    public static function setMockHandler(?callable $handler): void
    {
        self::$mockHandler = $handler;
    }

    // =========================================================================
    // 1. VERBINDUNGS-, BIND- & BENUTZER-OPERATIONEN
    // =========================================================================

    public function testConnection(TestLdapConnectionDto $dto): array
    {
        if (self::$mockHandler !== null) {
            $result = (self::$mockHandler)('testConnection', [$dto]);
            if ($result !== null) {
                return $result;
            }
        }

        if (!function_exists('ldap_connect')) {
            return [
                'success' => false,
                'message' => 'PHP LDAP Erweiterung (ext-ldap) ist nicht installiert.',
            ];
        }

        $safeHost = UrlSafetyValidator::assertSafeHost($dto->host, allowPrivate: true, contextLabel: 'LDAP-Host');
        $scheme = $dto->encryption === LdapEncryption::LDAPS ? 'ldaps://' : 'ldap://';
        $uri = "{$scheme}{$safeHost}:{$dto->port}";

        $conn = @ldap_connect($uri);
        if ($conn === false) {
            return [
                'success' => false,
                'message' => "Verbindung zu {$uri} konnte nicht initialisiert werden.",
            ];
        }

        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, $dto->timeout);
        $this->configureTls($conn, $dto->verifyCert, $dto->caCertPath);

        if ($dto->encryption === LdapEncryption::STARTTLS) {
            $tlsSuccess = @ldap_start_tls($conn);
            if (!$tlsSuccess) {
                $error = ldap_error($conn);
                @ldap_unbind($conn);
                return [
                    'success' => false,
                    'message' => "StartTLS-Handshake fehlgeschlagen: {$error}",
                ];
            }
        }

        @ldap_unbind($conn);

        return [
            'success' => true,
            'message' => "Erfolgreich mit {$uri} verbunden" . ($dto->encryption->isSecure() ? " ({$dto->encryption->label()})" : "") . '.',
        ];
    }

    public function testBind(TestLdapBindDto $dto): array
    {
        if (self::$mockHandler !== null) {
            $result = (self::$mockHandler)('testBind', [$dto]);
            if ($result !== null) {
                return $result;
            }
        }

        if (!function_exists('ldap_connect')) {
            return [
                'success' => false,
                'message' => 'PHP LDAP Erweiterung (ext-ldap) ist nicht installiert.',
            ];
        }

        $safeHost = UrlSafetyValidator::assertSafeHost($dto->host, allowPrivate: true, contextLabel: 'LDAP-Host');
        $scheme = $dto->encryption === LdapEncryption::LDAPS ? 'ldaps://' : 'ldap://';
        $uri = "{$scheme}{$safeHost}:{$dto->port}";

        $conn = @ldap_connect($uri);
        if ($conn === false) {
            return [
                'success' => false,
                'message' => "Verbindung zu {$uri} konnte nicht initialisiert werden.",
            ];
        }

        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, $dto->timeout);
        $this->configureTls($conn, $dto->verifyCert, $dto->caCertPath);

        if ($dto->encryption === LdapEncryption::STARTTLS) {
            if (!@ldap_start_tls($conn)) {
                $err = ldap_error($conn);
                @ldap_unbind($conn);
                return ['success' => false, 'message' => "StartTLS fehlgeschlagen: {$err}"];
            }
        }

        $bindSuccess = @ldap_bind($conn, $dto->bindDn, $dto->bindPassword);
        if (!$bindSuccess) {
            $err = ldap_error($conn);
            @ldap_unbind($conn);
            return [
                'success' => false,
                'message' => "Bind mit DN '{$dto->bindDn}' fehlgeschlagen: {$err}",
            ];
        }

        @ldap_unbind($conn);

        return [
            'success' => true,
            'message' => "Erfolgreich als '{$dto->bindDn}' authentifiziert.",
        ];
    }

    public function authenticate(LdapConfig $config, string $username, string $password): bool
    {
        if ($password === '' || str_contains($password, "\0")) {
            return false;
        }

        if (self::$mockHandler !== null) {
            $res = (self::$mockHandler)('authenticate', [$config, $username, $password]);
            if ($res !== null) {
                return (bool) $res;
            }
        }

        $userRecord = $this->findUserByUsername($config, $username);
        if ($userRecord === null) {
            return false;
        }

        $safeHost = UrlSafetyValidator::assertSafeHost($config->host, allowPrivate: true, contextLabel: 'LDAP-Host');
        $scheme = $config->encryption === LdapEncryption::LDAPS ? 'ldaps://' : 'ldap://';
        $uri = "{$scheme}{$safeHost}:{$config->port}";

        $conn = @ldap_connect($uri);
        if ($conn === false) {
            return false;
        }

        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, 5);
        $this->configureTls($conn, $config->verifyCert, $config->caCertPath);

        if ($config->encryption === LdapEncryption::STARTTLS) {
            if (!@ldap_start_tls($conn)) {
                @ldap_unbind($conn);
                return false;
            }
        }

        $bindOk = @ldap_bind($conn, $userRecord->dn, $password);
        @ldap_unbind($conn);

        return (bool) $bindOk;
    }

    public function findUserByUsername(LdapConfig $config, string $username): ?LdapUserRecord
    {
        if (self::$mockHandler !== null) {
            $res = (self::$mockHandler)('findUserByUsername', [$config, $username]);
            if ($res !== null) {
                return $res instanceof LdapUserRecord ? $res : null;
            }
        }

        $escapedUsername = $this->escapeFilter($username);
        $filter = str_replace('{username}', $escapedUsername, $config->userSearchFilter);

        $results = $this->searchUsers($config, $filter);
        return $results[0] ?? null;
    }

    public function searchUsers(LdapConfig $config, ?string $customFilter = null, array $attributes = []): array
    {
        if (self::$mockHandler !== null) {
            $res = (self::$mockHandler)('searchUsers', [$config, $customFilter, $attributes]);
            if ($res !== null && is_array($res)) {
                return $res;
            }
        }

        if (!function_exists('ldap_connect')) {
            throw new \RuntimeException('PHP LDAP Erweiterung (ext-ldap) ist nicht installiert.');
        }

        $conn = $this->connectAndBindServiceAccount($config);
        if ($conn === null) {
            throw new \RuntimeException('Verbindung oder Service-Account-Bind zum LDAP-Server fehlgeschlagen.');
        }

        $filter = $customFilter ?? $config->userSyncFilter;
        if (empty($attributes)) {
            $attributes = [
                $config->attribute('username', 'sAMAccountName'),
                $config->attribute('email', 'mail'),
                $config->attribute('first_name', 'givenName'),
                $config->attribute('last_name', 'sn'),
                $config->attribute('department', 'department'),
                $config->attribute('phone', 'telephoneNumber'),
                $config->attribute('guid', 'objectGUID'),
                'memberOf',
                'userAccountControl',
                'entryUUID',
                'dn',
            ];
        }

        $search = @ldap_search($conn, $config->baseDn, $filter, $attributes);
        if ($search === false) {
            $err = @ldap_error($conn);
            @ldap_unbind($conn);
            throw new \RuntimeException('LDAP-Benutzersuche fehlgeschlagen: ' . ($err ?: 'Unbekannter Fehler'));
        }

        $entries = @ldap_get_entries($conn, $search);
        @ldap_unbind($conn);

        if ($entries === false || !isset($entries['count'])) {
            throw new \RuntimeException('LDAP-Ergebnisse konnten nicht ausgelesen werden.');
        }

        $records = [];
        for ($i = 0; $i < (int) $entries['count']; $i++) {
            $entry = $entries[$i];
            $record = $this->hydrateUserEntry($entry, $config);
            if ($record !== null) {
                $records[] = $record;
            }
        }

        return $records;
    }

    public function searchGroups(LdapConfig $config, ?string $filter = null): array
    {
        if (self::$mockHandler !== null) {
            $res = (self::$mockHandler)('searchGroups', [$config, $filter]);
            if ($res !== null && is_array($res)) {
                return $res;
            }
        }

        if (!function_exists('ldap_connect')) {
            throw new \RuntimeException('PHP LDAP Erweiterung (ext-ldap) ist nicht installiert.');
        }

        $conn = $this->connectAndBindServiceAccount($config);
        if ($conn === null) {
            throw new \RuntimeException('Verbindung oder Service-Account-Bind zum LDAP-Server fehlgeschlagen.');
        }

        $baseDn = !empty($config->groupBaseDn) ? $config->groupBaseDn : $config->baseDn;
        $searchFilter = $filter ?? $config->groupSearchFilter;

        $search = @ldap_search($conn, $baseDn, $searchFilter, ['dn', 'cn', 'description']);
        if ($search === false) {
            @ldap_unbind($conn);
            return [];
        }

        $entries = @ldap_get_entries($conn, $search);
        @ldap_unbind($conn);

        if ($entries === false || !isset($entries['count'])) {
            return [];
        }

        $groups = [];
        for ($i = 0; $i < (int) $entries['count']; $i++) {
            $entry = $entries[$i];
            $dn = $entry['dn'] ?? null;
            $cn = $entry['cn'][0] ?? ($entry['cn'] ?? '');
            $desc = $entry['description'][0] ?? ($entry['description'] ?? null);

            if ($dn !== null) {
                $groups[] = [
                    'dn' => (string) $dn,
                    'cn' => (string) $cn,
                    'description' => $desc !== null ? (string) $desc : null,
                ];
            }
        }

        return $groups;
    }

    // =========================================================================
    // 2. GRUPPEN-MODIFIKATION & INTERNE PROTOKOLL-HELFER
    // =========================================================================

    public function addMemberToGroup(LdapConfig $config, string $groupDn, string $userDn): bool
    {
        if (!function_exists('ldap_connect') || !function_exists('ldap_mod_add')) {
            return false;
        }

        $conn = $this->connectAndBindServiceAccount($config);
        if ($conn === null) {
            return false;
        }

        try {
            $entry = ['member' => $userDn];
            $result = @ldap_mod_add($conn, $groupDn, $entry);
            if (!$result) {
                // Versuche alternativer Attributname 'memberUid' für Posix-Gruppen
                $entryPosix = ['memberUid' => $userDn];
                $result = @ldap_mod_add($conn, $groupDn, $entryPosix);
            }
            return (bool) $result;
        } finally {
            @ldap_unbind($conn);
        }
    }

    public function removeMemberFromGroup(LdapConfig $config, string $groupDn, string $userDn): bool
    {
        if (!function_exists('ldap_connect') || !function_exists('ldap_mod_del')) {
            return false;
        }

        $conn = $this->connectAndBindServiceAccount($config);
        if ($conn === null) {
            return false;
        }

        try {
            $entry = ['member' => $userDn];
            $result = @ldap_mod_del($conn, $groupDn, $entry);
            if (!$result) {
                $entryPosix = ['memberUid' => $userDn];
                $result = @ldap_mod_del($conn, $groupDn, $entryPosix);
            }
            return (bool) $result;
        } finally {
            @ldap_unbind($conn);
        }
    }

    /**
     * @return resource|\LDAP\Connection|null
     */
    private function connectAndBindServiceAccount(LdapConfig $config): mixed
    {
        $safeHost = UrlSafetyValidator::assertSafeHost($config->host, allowPrivate: true, contextLabel: 'LDAP-Host');
        $scheme = $config->encryption === LdapEncryption::LDAPS ? 'ldaps://' : 'ldap://';
        $uri = "{$scheme}{$safeHost}:{$config->port}";

        $conn = @ldap_connect($uri);
        if ($conn === false) {
            return null;
        }

        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, 5);
        $this->configureTls($conn, $config->verifyCert, $config->caCertPath);

        if ($config->encryption === LdapEncryption::STARTTLS) {
            if (!@ldap_start_tls($conn)) {
                @ldap_unbind($conn);
                return null;
            }
        }

        $bindPassword = '';
        if (!empty($config->bindPasswordEncrypted)) {
            $decrypted = Crypto::decrypt($config->bindPasswordEncrypted);
            if ($decrypted === null) {
                @ldap_unbind($conn);
                return null;
            }
            $bindPassword = $decrypted;
        }

        $bindSuccess = @ldap_bind($conn, $config->bindDn, $bindPassword);
        if (!$bindSuccess) {
            @ldap_unbind($conn);
            return null;
        }

        return $conn;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function hydrateUserEntry(array $entry, LdapConfig $config): ?LdapUserRecord
    {
        $dn = $entry['dn'] ?? null;
        if ($dn === null) {
            return null;
        }

        $usernameAttr = strtolower($config->attribute('username', 'sAMAccountName'));
        $emailAttr = strtolower($config->attribute('email', 'mail'));
        $firstNameAttr = strtolower($config->attribute('first_name', 'givenName'));
        $lastNameAttr = strtolower($config->attribute('last_name', 'sn'));
        $deptAttr = strtolower($config->attribute('department', 'department'));
        $phoneAttr = strtolower($config->attribute('phone', 'telephoneNumber'));
        $guidAttr = strtolower($config->attribute('guid', 'objectGUID'));

        $username = $this->getFirstAttributeValue($entry, $usernameAttr);
        if ($username === null || $username === '') {
            return null;
        }

        $email = $this->getFirstAttributeValue($entry, $emailAttr) ?? ($username . '@domain.local');
        $firstName = $this->getFirstAttributeValue($entry, $firstNameAttr) ?? $username;
        $lastName = $this->getFirstAttributeValue($entry, $lastNameAttr) ?? '';
        $department = $this->getFirstAttributeValue($entry, $deptAttr);
        $phone = $this->getFirstAttributeValue($entry, $phoneAttr);

        // Extract GUID
        $guidRaw = $entry[$guidAttr][0] ?? ($entry[$guidAttr] ?? null);
        $guid = null;
        if ($guidRaw !== null) {
            $guid = self::binaryGuidToString((string) $guidRaw);
        }
        if ($guid === null || $guid === '') {
            $guid = $this->getFirstAttributeValue($entry, 'entryuuid') ?? md5($dn);
        }

        // Active Directory account disabled check: userAccountControl & 2 == 2
        $isActive = true;
        $uac = $this->getFirstAttributeValue($entry, 'useraccountcontrol');
        if ($uac !== null && is_numeric($uac)) {
            $uacInt = (int) $uac;
            if (($uacInt & 2) === 2) {
                $isActive = false;
            }
        }

        // Extract groups (memberOf)
        $groups = [];
        if (isset($entry['memberof'])) {
            $count = (int) ($entry['memberof']['count'] ?? 0);
            for ($j = 0; $j < $count; $j++) {
                if (isset($entry['memberof'][$j])) {
                    $groups[] = (string) $entry['memberof'][$j];
                }
            }
        }

        return new LdapUserRecord(
            guid: $guid,
            dn: (string) $dn,
            username: $username,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            department: $department,
            phone: $phone,
            groups: $groups,
            isActive: $isActive,
            rawAttributes: $entry
        );
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function getFirstAttributeValue(array $entry, string $attribute): ?string
    {
        $attribute = strtolower($attribute);
        if (isset($entry[$attribute])) {
            $val = $entry[$attribute][0] ?? $entry[$attribute];
            return is_string($val) && $val !== '' ? $val : null;
        }
        return null;
    }

    /**
     * Converts a 16-byte binary Active Directory objectGUID into standard UUID string format.
     */
    public static function binaryGuidToString(string $binary): string
    {
        if (strlen($binary) !== 16) {
            // Already a string or non-binary representation
            return $binary;
        }

        $b = array_values(unpack('C*', $binary) ?: []);
        if (count($b) < 16) {
            return bin2hex($binary);
        }

        return sprintf(
            '%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x',
            $b[3], $b[2], $b[1], $b[0],
            $b[5], $b[4],
            $b[7], $b[6],
            $b[8], $b[9],
            $b[10], $b[11], $b[12], $b[13], $b[14], $b[15]
        );
    }

    private function configureTls(mixed $conn, bool $verifyCert, ?string $caCertPath): void
    {
        $appEnv = strtolower(trim((string) \App\Core\Env::get('APP_ENV', 'production')));
        $isDevOrTest = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);
        if (!$verifyCert && !$isDevOrTest) {
            throw new \App\Exceptions\ValidationException(
                'Das Deaktivieren der LDAP-TLS-Zertifikatsprüfung ist außerhalb expliziter Entwicklungs-/Testumgebungen unzulässig.'
            );
        }

        $reqCertOpt = ($verifyCert || !$isDevOrTest)
            ? (defined('LDAP_OPT_X_TLS_DEMAND') ? LDAP_OPT_X_TLS_DEMAND : 2)
            : (defined('LDAP_OPT_X_TLS_NEVER') ? LDAP_OPT_X_TLS_NEVER : 0);

        if (defined('LDAP_OPT_X_TLS_REQUIRE_CERT')) {
            @ldap_set_option($conn, LDAP_OPT_X_TLS_REQUIRE_CERT, $reqCertOpt);
        }

        if (!empty($caCertPath) && strpbrk($caCertPath, "\r\n\0") === false) {
            $resolvedCa = realpath($caCertPath);
            $allowedRoots = array_filter([
                realpath(dirname(__DIR__, 2) . '/storage/ssl'),
                realpath('/etc/ssl/certs'),
                realpath('/etc/pki/tls/certs'),
            ], static fn(string|false $p): bool => is_string($p) && $p !== '');

            $isAllowedPath = false;
            if ($resolvedCa !== false && is_file($resolvedCa)) {
                foreach ($allowedRoots as $root) {
                    if ($resolvedCa === $root || str_starts_with($resolvedCa, rtrim($root, '/') . '/')) {
                        $isAllowedPath = true;
                        break;
                    }
                }
            }

            if ($isAllowedPath && defined('LDAP_OPT_X_TLS_CACERTFILE')) {
                @ldap_set_option($conn, LDAP_OPT_X_TLS_CACERTFILE, $resolvedCa);
            }
        }

        // TLS-Kontext pro Verbindung aktivieren, ohne globale Prozess-Umgebungsvariablen zu überschreiben
        if ($conn !== null && defined('LDAP_OPT_X_TLS_NEWCTX')) {
            @ldap_set_option($conn, LDAP_OPT_X_TLS_NEWCTX, 0);
        }
    }

    private function escapeFilter(string $str): string
    {
        if (function_exists('ldap_escape')) {
            return ldap_escape($str, '', LDAP_ESCAPE_FILTER);
        }

        return strtr($str, [
            '\\' => '\5c',
            '*'  => '\2a',
            '('  => '\28',
            ')'  => '\29',
            "\0" => '\00',
        ]);
    }
}
