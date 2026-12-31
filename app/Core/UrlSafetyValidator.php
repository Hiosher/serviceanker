<?php
declare(strict_types=1);

namespace App\Core;

use App\Exceptions\ValidationException;

/**
 * Zentrale Validierungs- und Härtungshilfe für ausgehende URLs, UI-Links und Trusted Proxies.
 *
 * Verantwortlichkeiten & Sicherheits-Invarianten:
 * - Verhindert SSRF (CWE-918) durch strikte Protokollprüfung (HTTP/HTTPS), Deaktivierung von Redirects,
 *   Verbot eingebetteter Zugangsdaten, DNS-Auflösung und Blockierung von Cloud-Metadaten / Link-Local-Zielen.
 * - Unterstützt konfigurierbare On-Premise-Ausnahmen über `ALLOW_PRIVATE_NETWORK_URLS` und
 *   `PRIVATE_NETWORK_ALLOWLIST` (.env), ohne Cloud-Metadaten jemals freizugeben.
 * - Ermöglicht IP-Pinning via `CURLOPT_RESOLVE` gegen DNS-Rebinding.
 */
final class UrlSafetyValidator
{
    /** @var list<string> Immer gesperrte Link-Local-/Cloud-Metadaten-Hostnamen */
    private const BLOCKED_METADATA_HOSTS = [
        '169.254.169.254',
        'metadata.google.internal',
        'metadata.goog',
        'instance-data',
        'fd00:ec2::254',
    ];

    /** @var list<string> Standardmäßige Loopback-/Localhost-Hostnamen */
    private const LOOPBACK_HOSTNAMES = [
        'localhost',
        'localhost.localdomain',
        'ip6-localhost',
        'ip6-loopback',
    ];

    /**
     * Validiert eine ausgehende URL (Webhooks, OIDC, External CMDB, LLM) gegen SSRF-Risiken.
     *
     * @return array{url: string, scheme: string, host: string, port: int, resolved_ips: list<string>}
     */
    public static function assertSafeOutgoingUrl(
        string $url,
        bool $allowPrivate = false,
        bool $resolveDns = true,
        string $contextLabel = 'Ziel-URL',
        bool $requireDnsResolution = false
    ): array {
        DemoMode::assertOutboundAllowed($contextLabel);

        $url = trim($url);
        if ($url === '' || strpbrk($url, "\r\n\0") !== false) {
            throw new ValidationException("Die angegebene {$contextLabel} ist ungültig.");
        }

        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            throw new ValidationException("Die angegebene {$contextLabel} ist ungültig.");
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new ValidationException("{$contextLabel}-Adressen müssen das HTTP- oder HTTPS-Protokoll verwenden.");
        }

        if (isset($parsed['user']) || isset($parsed['pass'])) {
            throw new ValidationException("Eingebettete Zugangsdaten in der {$contextLabel} sind aus Sicherheitsgründen unzulässig.");
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new ValidationException("Die angegebene {$contextLabel} ist ungültig.");
        }

        $host = trim((string) ($parsed['host'] ?? ''), '[]');
        $normalizedHost = rtrim(strtolower($host), '.');
        if ($normalizedHost === '' || strpbrk($normalizedHost, " \t\r\n\0/\\@") !== false) {
            throw new ValidationException("Die angegebene {$contextLabel} enthält keinen gültigen Hostnamen.");
        }

        $port = isset($parsed['port']) ? (int) $parsed['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            throw new ValidationException("Der Port der {$contextLabel} ist ungültig.");
        }

        if (in_array($normalizedHost, self::BLOCKED_METADATA_HOSTS, true)) {
            throw new ValidationException('Zugriff auf Cloud-Metadaten-Endpunkte ist aus Sicherheitsgründen untersagt.');
        }

        $envAllowPrivate = filter_var(Env::get('ALLOW_PRIVATE_NETWORK_URLS', 'false'), FILTER_VALIDATE_BOOL);
        $effectiveAllowPrivate = $allowPrivate || $envAllowPrivate;

        // Numerische/oktale/hexadezimale IPv4-Notationen (z. B. 2130706433, 0177.0.0.1, 0x7f000001) normalisieren
        $normalizedLiteralIp = self::normalizeIpLiteral(rtrim($host, '.'));
        if ($normalizedLiteralIp !== null) {
            self::assertIpAllowed($normalizedLiteralIp, $normalizedHost, $effectiveAllowPrivate);
            return [
                'url'          => $url,
                'scheme'       => $scheme,
                'host'         => $host,
                'port'         => $port,
                'resolved_ips' => [$normalizedLiteralIp],
            ];
        }

        // Bekannte Loopback-Hostnamen vor DNS-Lookup prüfen (inkl. FQDN mit abschließendem Punkt wie localhost.)
        if (in_array($normalizedHost, self::LOOPBACK_HOSTNAMES, true) || str_ends_with($normalizedHost, '.localhost')) {
            if (!$effectiveAllowPrivate && !self::isHostAllowlisted($normalizedHost)) {
                throw new ValidationException('Zugriff auf lokale Loopback-Endpunkte (localhost) ist ohne explizite Freigabe untersagt.');
            }
        }

        $resolvedIps = [];
        if ($resolveDns) {
            $resolvedIps = self::resolveHostIps($normalizedHost);
            if ($requireDnsResolution && $resolvedIps === []) {
                throw new ValidationException(
                    "Der Hostname '{$host}' der {$contextLabel} konnte nicht über DNS aufgelöst werden."
                );
            }
            foreach ($resolvedIps as $ip) {
                self::assertIpAllowed($ip, $normalizedHost, $effectiveAllowPrivate);
            }
        }

        return [
            'url'          => $url,
            'scheme'       => $scheme,
            'host'         => $host,
            'port'         => $port,
            'resolved_ips' => $resolvedIps,
        ];
    }

    /**
     * Validiert einen Hostnamen oder eine IP-Adresse für Nicht-HTTP-Verbindungen (z. B. LDAP, SMTP, IMAP, DB).
     */
    public static function assertSafeHost(
        string $host,
        bool $allowPrivate = true,
        string $contextLabel = 'Host',
        bool $resolveDns = true,
        bool $requireDnsResolution = false,
    ): string {
        DemoMode::assertOutboundAllowed($contextLabel);

        $clean = trim($host);
        $unbracketed = trim($clean, '[]');
        $normalized = rtrim(strtolower($unbracketed), '.');

        if (
            $normalized === ''
            || strlen($normalized) > 253
            || str_contains($normalized, '://')
            || str_starts_with($normalized, '-')
            || strpbrk($normalized, " \t\r\n\0/\\@?#;,'\"={}") !== false
        ) {
            throw new ValidationException("Der angegebene {$contextLabel} ist ungültig.");
        }

        // SA-AUD-L01: Strikte Allowlist (gültiges IP-Literal oder RFC-1123-Hostname) statt bloßer Denylist
        $literalIp = self::normalizeIpLiteral($normalized);
        if ($literalIp === null) {
            if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $normalized) !== 1) {
                throw new ValidationException("Der angegebene {$contextLabel} ist kein gültiger Hostname (RFC 1123) oder IP-Adresse.");
            }
        }

        if (in_array($normalized, self::BLOCKED_METADATA_HOSTS, true)) {
            throw new ValidationException('Zugriff auf Cloud-Metadaten-Endpunkte ist aus Sicherheitsgründen untersagt.');
        }

        if ($literalIp !== null) {
            self::assertIpAllowed($literalIp, $normalized, $allowPrivate);
        } else {
            if (in_array($normalized, self::LOOPBACK_HOSTNAMES, true) || str_ends_with($normalized, '.localhost')) {
                if (!$allowPrivate && !self::isHostAllowlisted($normalized)) {
                    throw new ValidationException("Zugriff auf lokale Loopback-Endpunkte ({$contextLabel}) ist untersagt.");
                }
            }
            if ($resolveDns) {
                $resolvedIps = self::resolveHostIps($normalized);
                if ($requireDnsResolution && $resolvedIps === []) {
                    throw new ValidationException("Der Hostname '{$clean}' ({$contextLabel}) konnte nicht über DNS aufgelöst werden.");
                }
                foreach ($resolvedIps as $ip) {
                    self::assertIpAllowed($ip, $normalized, $allowPrivate);
                }
            }
        }

        return $clean;
    }

    /**
     * Validiert einen Nicht-HTTP-Host (z. B. SMTP) und liefert eine validierte Ziel-IP zum DNS-Pinning (SA-AUD-L01).
     *
     * @return array{host: string, connect_ip: string}
     */
    public static function resolveSafeHostIp(
        string $host,
        bool $allowPrivate = true,
        string $contextLabel = 'Host',
        bool $requireDnsResolution = true,
    ): array {
        $clean = self::assertSafeHost($host, $allowPrivate, $contextLabel, resolveDns: true, requireDnsResolution: $requireDnsResolution);
        $normalized = rtrim(strtolower(trim($clean, '[]')), '.');
        $literalIp = self::normalizeIpLiteral($normalized);
        if ($literalIp !== null) {
            return ['host' => $clean, 'connect_ip' => $literalIp];
        }

        $ips = self::resolveHostIps($normalized);
        foreach ($ips as $ip) {
            self::assertIpAllowed($ip, $normalized, $allowPrivate);
        }
        if ($ips === []) {
            if ($requireDnsResolution) {
                throw new ValidationException("Der Hostname '{$clean}' ({$contextLabel}) konnte nicht über DNS aufgelöst werden.");
            }
            return ['host' => $clean, 'connect_ip' => $clean];
        }

        return ['host' => $clean, 'connect_ip' => $ips[0]];
    }

    /**
     * Prüft, ob eine URL für die Darstellung als externer Hyperlink im Browser sicher ist (kein javascript:/data:/vbscript:).
     */
    public static function isSafeHttpUrl(?string $url): bool
    {
        if ($url === null) {
            return false;
        }

        $url = trim($url);
        if ($url === '' || strpbrk($url, "\r\n\0") !== false) {
            return false;
        }

        $parsed = parse_url($url);
        if (!is_array($parsed) || empty($parsed['host'])) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        return in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Validiert optionale UI-Hyperlinks wie Konferenz-Bridge-URLs bei Eingabe/Speicherung.
     */
    public static function assertSafeHttpUrl(?string $url, string $fieldLabel = 'URL'): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        if (!self::isSafeHttpUrl($trimmed)) {
            throw new ValidationException("Die angegebene {$fieldLabel} muss mit http:// oder https:// beginnen und eine gültige Web-Adresse sein.");
        }

        return $trimmed;
    }

    /**
     * Wendet gehärtete cURL-Optionen an (keine Redirects, nur HTTP/HTTPS, strikte TLS-Prüfung,
     * Deaktivierung von Umgebungs-Proxys gegen CURLOPT_RESOLVE-Bypass sowie optionales DNS-Pinning).
     *
     * @param list<string> $resolvedIps
     */
    public static function applyCurlOptions(\CurlHandle $ch, string $host, int $port, array $resolvedIps = []): void
    {
        DemoMode::assertOutboundAllowed("HTTP-Verbindung ({$host})");

        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        // SA-AUD-M01: Umgebungs-Proxys (http_proxy/https_proxy/all_proxy) standardmäßig deaktivieren,
        // damit libcurl CURLOPT_RESOLVE-Pinning nicht still umgeht (Opt-in ausschließlich via applyOptionalCorporateProxy).
        curl_setopt($ch, CURLOPT_PROXY, '');
        curl_setopt($ch, CURLOPT_NOPROXY, '*');

        if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }

        if ($resolvedIps !== [] && filter_var($host, FILTER_VALIDATE_IP) === false) {
            $pinIp = $resolvedIps[0];
            $formattedIp = str_contains($pinIp, ':') ? '[' . $pinIp . ']' : $pinIp;
            curl_setopt($ch, CURLOPT_RESOLVE, ["{$host}:{$port}:{$formattedIp}"]);
        }
    }

    /**
     * Prüft für Anti-Credential-Rebinding, ob zwei Ziel-URLs denselben Endpunkt (ohne HTTPS-Downgrade,
     * mit identischem Host, effektivem Port, Pfad und Query-String) adressieren (SA-AUD-M02).
     */
    public static function isSameCredentialTarget(string $oldUrl, string $newUrl): bool
    {
        $oldTrim = trim($oldUrl);
        $newTrim = trim($newUrl);
        if ($oldTrim === '' || $newTrim === '') {
            return false;
        }

        $oldParts = parse_url($oldTrim);
        $newParts = parse_url($newTrim);
        if (!is_array($oldParts) || !is_array($newParts)) {
            return false;
        }

        $oldScheme = strtolower((string) ($oldParts['scheme'] ?? ''));
        $newScheme = strtolower((string) ($newParts['scheme'] ?? ''));
        if (!in_array($oldScheme, ['http', 'https'], true) || !in_array($newScheme, ['http', 'https'], true)) {
            return false;
        }
        if ($oldScheme === 'https' && $newScheme !== 'https') {
            return false;
        }

        $oldHost = rtrim(strtolower(trim((string) ($oldParts['host'] ?? ''), '[]')), '.');
        $newHost = rtrim(strtolower(trim((string) ($newParts['host'] ?? ''), '[]')), '.');
        if ($oldHost === '' || $oldHost !== $newHost) {
            return false;
        }

        $oldPort = (int) ($oldParts['port'] ?? ($oldScheme === 'https' ? 443 : 80));
        $newPort = (int) ($newParts['port'] ?? ($newScheme === 'https' ? 443 : 80));
        $isDefaultTlsUpgrade = ($oldScheme === 'http' && $newScheme === 'https' && $oldPort === 80 && $newPort === 443);
        if ($oldPort !== $newPort && !$isDefaultTlsUpgrade) {
            return false;
        }

        $oldPath = rtrim((string) ($oldParts['path'] ?? ''), '/');
        $newPath = rtrim((string) ($newParts['path'] ?? ''), '/');
        if ($oldPath !== $newPath) {
            return false;
        }

        $oldQuery = (string) ($oldParts['query'] ?? '');
        $newQuery = (string) ($newParts['query'] ?? '');
        return $oldQuery === $newQuery;
    }

    /**
     * Validiert ausgehende HTTP-Header gegen CRLF- und NUL-Byte-Injektion (CWE-113 / SA-AUD-M05).
     *
     * @param array<int, mixed> $headers
     * @return list<string>
     */
    public static function assertSafeHttpHeaders(array $headers): array
    {
        $safe = [];
        foreach ($headers as $header) {
            if (!is_string($header)) {
                throw new ValidationException('Ungültiger ausgehender HTTP-Header.');
            }
            if ($header === '' || strpbrk($header, "\r\n\0") !== false) {
                throw new ValidationException('Ausgehender HTTP-Header enthält unzulässige Steuerzeichen (CR/LF/NUL).');
            }
            $safe[] = $header;
        }
        return $safe;
    }

    /**
     * Ermittelt, ob ein ausgehender Request an `$targetHost` tatsächlich über den Corporate-Proxy
     * (`OUTBOUND_HTTP_PROXY`) geroutet wird und nicht durch `OUTBOUND_PROXY_NO_PROXY` direkt läuft (SA-H14).
     */
    public static function willUseCorporateProxy(string $targetHost, bool $useCorporateProxy = true): bool
    {
        if (!$useCorporateProxy) {
            return false;
        }

        $proxyUrl = trim((string) Env::get('OUTBOUND_HTTP_PROXY', ''));
        if ($proxyUrl === '') {
            return false;
        }

        $noProxy = trim((string) Env::get('OUTBOUND_PROXY_NO_PROXY', 'localhost,127.0.0.1,::1'));
        return !self::hostMatchesNoProxy($targetHost, $noProxy);
    }

    /**
     * Wendet optional den konfigurierten Corporate-HTTP(S)-Proxy (`OUTBOUND_HTTP_PROXY`) an,
     * sofern der Zielhost nicht in `OUTBOUND_PROXY_NO_PROXY` ausgeschlossen ist (F-082).
     * Validiert die Proxy-URL selbst strikt gegen Cloud-Metadaten und Header-Injection.
     */
    public static function applyOptionalCorporateProxy(\CurlHandle $ch, string $targetHost, bool $useCorporateProxy = true): bool
    {
        if (!self::willUseCorporateProxy($targetHost, $useCorporateProxy)) {
            return false;
        }

        $proxyUrl = trim((string) Env::get('OUTBOUND_HTTP_PROXY', ''));

        if (strpbrk($proxyUrl, "\r\n\0") !== false) {
            throw new ValidationException('Ungültige OUTBOUND_HTTP_PROXY-Konfiguration.');
        }

        $parsed = parse_url($proxyUrl);
        if (!is_array($parsed)) {
            throw new ValidationException('Die konfigurierte OUTBOUND_HTTP_PROXY-URL ist ungültig.');
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new ValidationException('OUTBOUND_HTTP_PROXY muss das HTTP- oder HTTPS-Protokoll verwenden.');
        }

        $proxyHost = rtrim(strtolower(trim((string) ($parsed['host'] ?? ''), '[]')), '.');
        if ($proxyHost === '' || in_array($proxyHost, self::BLOCKED_METADATA_HOSTS, true)) {
            throw new ValidationException('OUTBOUND_HTTP_PROXY verweist auf ein unzulässiges Ziel.');
        }

        curl_setopt($ch, CURLOPT_PROXY, $proxyUrl);
        curl_setopt($ch, CURLOPT_NOPROXY, '');
        // Bei Proxy-Betrieb erfolgt die Namensauflösung am Proxy statt lokal gepinnt
        curl_setopt($ch, CURLOPT_RESOLVE, []);

        return true;
    }

    public static function hostMatchesNoProxy(string $host, string $noProxyList): bool
    {
        $cleanHost = rtrim(strtolower(trim($host, " \t[]")), '.');
        if ($cleanHost === '' || trim($noProxyList) === '') {
            return false;
        }

        $isIp = filter_var($cleanHost, FILTER_VALIDATE_IP) !== false;
        foreach (explode(',', $noProxyList) as $rawEntry) {
            $entry = rtrim(strtolower(trim($rawEntry)), '.');
            if ($entry === '') {
                continue;
            }
            if ($entry === '*') {
                return true;
            }
            if (!str_contains($entry, '/') && preg_match('/^([^:]+):\d+$/', $entry, $pm) === 1) {
                $entry = rtrim($pm[1], '.');
            }
            if ($isIp && self::ipInCidrOrEqual($cleanHost, $entry)) {
                return true;
            }
            $normalizedDomain = ltrim($entry, '.');
            if ($cleanHost === $normalizedDomain || str_ends_with($cleanHost, '.' . $normalizedDomain)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Führt einen konfigurierten cURL-Handle mit harter Obergrenze für die Antwortgröße aus (Memory-Exhaustion-Schutz).
     *
     * @return array{body: string|false, http_code: int, error: string, errno: int, truncated: bool}
     */
    public static function execCurlBounded(\CurlHandle $ch, int $maxBytes = 5242880): array
    {
        $buffer = '';
        $truncated = false;
        $safeMax = max(1024, $maxBytes);

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($handle, string $chunk) use (&$buffer, &$truncated, $safeMax): int {
            $chunkLen = strlen($chunk);
            if ((strlen($buffer) + $chunkLen) > $safeMax) {
                $truncated = true;
                return 0;
            }
            $buffer .= $chunk;
            return $chunkLen;
        });

        $ok = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $error = $errno !== 0 ? curl_error($ch) : '';

        if ($truncated) {
            return [
                'body'      => false,
                'http_code' => $httpCode,
                'error'     => 'Maximale zulässige HTTP-Antwortgröße überschritten.',
                'errno'     => $errno,
                'truncated' => true,
            ];
        }

        return [
            'body'      => $ok === false ? false : $buffer,
            'http_code' => $httpCode,
            'error'     => $error,
            'errno'     => $errno,
            'truncated' => false,
        ];
    }

    /**
     * Prüft, ob eine IP-Adresse in einer kommagetrennten IP-/CIDR-Liste (z. B. TRUSTED_PROXIES) enthalten ist.
     */
    public static function ipMatchesAllowlist(string $ip, string $commaSeparatedList): bool
    {
        $ip = trim($ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        foreach (explode(',', $commaSeparatedList) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            if ($entry === '*') {
                return true;
            }
            if (self::ipInCidrOrEqual($ip, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function resolveHostIps(string $host): array
    {
        $ips = [];

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip']) && is_string($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    }
                    if (!empty($rec['ipv6']) && is_string($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }

        $v4List = @gethostbynamel($host);
        if (is_array($v4List)) {
            foreach ($v4List as $v4) {
                $ips[] = $v4;
            }
        }

        return array_values(array_unique($ips));
    }

    private static function assertIpAllowed(string $ip, string $host, bool $allowPrivate): void
    {
        // IPv4-mapped / Übergangs-IPv6 (::ffff:..., ::/96, NAT64, 6to4, Teredo) auf zugrundeliegende IPv4 zurückführen
        $effectiveIp = self::unwrapMappedIpv4($ip) ?? $ip;

        // Unspezifizierte Adressen immer blockieren
        if ($effectiveIp === '0.0.0.0' || $effectiveIp === '::' || self::ipInCidrOrEqual($effectiveIp, '0.0.0.0/8') || self::ipInCidrOrEqual($ip, '::')) {
            throw new ValidationException('Zugriff auf unspezifizierte Netzwerkadressen (0.0.0.0 / ::) ist aus Sicherheitsgründen untersagt.');
        }

        // Link-Local & Cloud-Metadaten immer blockieren (niemals per ENV umgehbar, inkl. Alibaba 100.100.100.200, SA-AUD-L01)
        if (
            self::ipInCidrOrEqual($effectiveIp, '169.254.0.0/16')
            || self::ipInCidrOrEqual($effectiveIp, '100.100.100.200/32')
            || self::ipInCidrOrEqual($effectiveIp, 'fe80::/10')
            || self::ipInCidrOrEqual($effectiveIp, 'fd00:ec2::254')
            || self::ipInCidrOrEqual($ip, 'fe80::/10')
            || self::ipInCidrOrEqual($ip, 'fd00:ec2::254')
        ) {
            throw new ValidationException('Zugriff auf Cloud-Metadaten- oder Link-Local-Endpunkte ist aus Sicherheitsgründen untersagt.');
        }

        // Multicast immer blockieren
        if (
            self::ipInCidrOrEqual($effectiveIp, '224.0.0.0/4')
            || self::ipInCidrOrEqual($effectiveIp, 'ff00::/8')
            || self::ipInCidrOrEqual($ip, 'ff00::/8')
        ) {
            throw new ValidationException('Zugriff auf Multicast-Adressen ist aus Sicherheitsgründen untersagt.');
        }

        if ($allowPrivate || self::isHostAllowlisted($host, [$effectiveIp])) {
            return;
        }

        // Private, Loopback-, CGNAT-, ULA-, Reservierte & IPv6-Übergangsnetze blockieren
        $restrictedRanges = [
            '127.0.0.0/8',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '100.64.0.0/10',
            '192.0.0.0/24',
            '198.18.0.0/15',
            '240.0.0.0/4',
            '::1/128',
            '::/96',
            '::ffff:0:0/96',
            '::ffff:0:0:0/96',
            '64:ff9b::/96',
            '64:ff9b:1::/48',
            '2001::/32',
            '2002::/16',
            'fc00::/7',
            'fec0::/10',
        ];

        foreach ($restrictedRanges as $cidr) {
            if (self::ipInCidrOrEqual($effectiveIp, $cidr) || self::ipInCidrOrEqual($ip, $cidr)) {
                throw new ValidationException(
                    "Zugriff auf interne oder private Netzwerkadressen ({$effectiveIp}) ist ohne explizite Allowlist-Freigabe untersagt."
                );
            }
        }
    }

    /**
     * @param list<string> $ips
     */
    private static function isHostAllowlisted(string $host, array $ips = []): bool
    {
        $raw = trim((string) Env::get('PRIVATE_NETWORK_ALLOWLIST', ''));
        if ($raw === '') {
            return false;
        }

        $lowerHost = rtrim(strtolower(trim($host, '[]')), '.');
        foreach (explode(',', $raw) as $entry) {
            $entry = rtrim(strtolower(trim($entry)), '.');
            if ($entry === '') {
                continue;
            }
            if ($lowerHost === $entry) {
                return true;
            }
            foreach ($ips as $ip) {
                if (self::ipInCidrOrEqual($ip, $entry)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function normalizeIpLiteral(string $host): ?string
    {
        $clean = trim($host, '[]');
        if (filter_var($clean, FILTER_VALIDATE_IP) !== false) {
            return $clean;
        }

        // Reine Dezimal-/Hex-Integers oder Oktal-IPv4-Darstellungen (z. B. 2130706433, 0x7f000001, 0177.0.0.1, 127.1)
        // deterministisch nach BSD/libc inet_aton-Semantik in kanonisches IPv4 auflösen (Schutz gegen libcurl-Bypass)
        if (preg_match('/^(?:0x[0-9a-f]+|0[0-7]*|[1-9]\d*)(?:\.(?:0x[0-9a-f]+|0[0-7]*|[1-9]\d*)){0,3}$/i', $clean) === 1) {
            $parts = explode('.', $clean);
            $nums = [];
            foreach ($parts as $part) {
                if (preg_match('/^0x([0-9a-f]+)$/i', $part, $m) === 1) {
                    $hex = ltrim($m[1], '0');
                    $hex = $hex === '' ? '0' : $hex;
                    if (strlen($hex) > 8) {
                        return null;
                    }
                    $val = (int) hexdec($hex);
                } elseif (preg_match('/^0([0-7]+)$/', $part, $m) === 1) {
                    $oct = octdec($m[1]);
                    if (!is_int($oct) || $oct > 0xFFFFFFFF) {
                        return null;
                    }
                    $val = $oct;
                } else {
                    $dec = ltrim($part, '0');
                    $dec = $dec === '' ? '0' : $dec;
                    if (strlen($dec) > 10 || (int) $dec > 0xFFFFFFFF) {
                        return null;
                    }
                    $val = (int) $dec;
                }
                $nums[] = $val;
            }

            $ipInt = match (count($nums)) {
                1 => ($nums[0] <= 0xFFFFFFFF) ? $nums[0] : null,
                2 => ($nums[0] <= 0xFF && $nums[1] <= 0xFFFFFF) ? (($nums[0] << 24) | $nums[1]) : null,
                3 => ($nums[0] <= 0xFF && $nums[1] <= 0xFF && $nums[2] <= 0xFFFF) ? (($nums[0] << 24) | ($nums[1] << 16) | $nums[2]) : null,
                4 => ($nums[0] <= 0xFF && $nums[1] <= 0xFF && $nums[2] <= 0xFF && $nums[3] <= 0xFF)
                    ? (($nums[0] << 24) | ($nums[1] << 16) | ($nums[2] << 8) | $nums[3])
                    : null,
                default => null,
            };

            if ($ipInt !== null) {
                return long2ip($ipInt);
            }
        }

        return null;
    }

    private static function unwrapMappedIpv4(string $ip): ?string
    {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return null;
        }

        // ::ffff:0:0/96 (IPv4-mapped IPv6)
        if (substr($packed, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
            return inet_ntop(substr($packed, 12)) ?: null;
        }

        // ::ffff:0:0:0/96 (RFC 2765 IPv4-translated IPv6, SA-AUD-L01)
        if (substr($packed, 0, 12) === str_repeat("\x00", 8) . "\xff\xff\x00\x00") {
            return inet_ntop(substr($packed, 12)) ?: null;
        }

        // ::/96 (IPv4-kompatibles IPv6, außer :: und ::1)
        if (substr($packed, 0, 12) === str_repeat("\x00", 12)) {
            $tail = substr($packed, 12);
            if ($tail !== "\x00\x00\x00\x00" && $tail !== "\x00\x00\x00\x01") {
                return inet_ntop($tail) ?: null;
            }
        }

        // NAT64: 64:ff9b::/96 (RFC 6052 Well-Known Prefix)
        if (substr($packed, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\x00", 8)) {
            return inet_ntop(substr($packed, 12)) ?: null;
        }

        // NAT64: 64:ff9b:1::/48 (RFC 8215 Local-Use Prefix: /96-Suffix oder RFC-6052-/48-Offsets 6..7 + 9..10, SA-AUD-L01)
        if (substr($packed, 0, 6) === "\x00\x64\xff\x9b\x00\x01") {
            if (substr($packed, 6, 6) === str_repeat("\x00", 6)) {
                return inet_ntop(substr($packed, 12)) ?: null;
            }
            if ($packed[8] === "\x00") {
                return inet_ntop(substr($packed, 6, 2) . substr($packed, 9, 2)) ?: null;
            }
            return inet_ntop(substr($packed, 12)) ?: null;
        }

        // 6to4: 2002::/16 (eingebettetes IPv4 in Byte 2..5)
        if (substr($packed, 0, 2) === "\x20\x02") {
            return inet_ntop(substr($packed, 2, 4)) ?: null;
        }

        // Teredo: 2001::/32 (eingebettetes IPv4 XOR 0xFFFFFFFF in den letzten 4 Bytes)
        if (substr($packed, 0, 4) === "\x20\x01\x00\x00") {
            return inet_ntop(substr($packed, 12) ^ "\xff\xff\xff\xff") ?: null;
        }

        return null;
    }

    private static function ipInCidrOrEqual(string $ip, string $cidrOrIp): bool
    {
        if (!str_contains($cidrOrIp, '/')) {
            $ipBin = @inet_pton($ip);
            $targetBin = @inet_pton($cidrOrIp);
            return $ipBin !== false && $targetBin !== false && $ipBin === $targetBin;
        }

        [$subnet, $prefixStr] = explode('/', $cidrOrIp, 2);
        if (!ctype_digit($prefixStr)) {
            return false;
        }

        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        $prefix = (int) $prefixStr;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }

        $bytes = intdiv($prefix, 8);
        $remainderBits = $prefix % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }

        if ($remainderBits > 0) {
            $mask = (0xFF << (8 - $remainderBits)) & 0xFF;
            if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) {
                return false;
            }
        }

        return true;
    }
}
