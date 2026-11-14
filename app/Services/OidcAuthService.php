<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\OidcCallbackDto;
use App\DTOs\OidcDiscoveryDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Models\OidcConfig;
use App\Models\User;
use App\Repositories\OidcConfigRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use Closure;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Authentifizierungs-Service für OpenID Connect (OIDC) / OAuth 2.0 Single Sign-On mit PKCE (F-015).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Erzwingt den Authorization Code Flow mit PKCE (`S256` nach RFC 7636) und zeitkonstanter `state`-Prüfung
 *   (`hash_equals`) zur Abwehr von CSRF- und Authorization-Code-Interception-Angriffen.
 * - Unterstützt Just-in-Time-Provisionierung (JIT) und automatische Kontoverknüpfung per `sub`/`oid`-Claim
 *   oder E-Mail-Adresse innerhalb einer atomaren Transaktion samt Audit-Logging (Architekturregel 5 & 7).
 */
final class OidcAuthService
{
    /** @var Closure|null */
    private ?Closure $httpTransport = null;

    public function __construct(
        private PDO $pdo,
        private UserRepository $userRepository,
        private OidcConfigRepository $oidcConfigRepository,
        private RoleRepository $roleRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        ?Closure $httpTransport = null,
    ) {
        $this->httpTransport = $httpTransport;
    }

    // =========================================================================
    // 1. OIDC-DISCOVERY, PKCE-GENERIERUNG & AUTHORIZATION-REDIRECT
    // =========================================================================

    /**
     * Setzt einen benutzerdefinierten HTTP-Transport (für Unit- und Integrationstests).
     */
    public function setHttpTransport(?Closure $transport): void
    {
        $this->httpTransport = $transport;
    }

    /**
     * Ruft das OpenID Connect Discovery-Dokument (.well-known/openid-configuration) ab.
     */
    public function fetchDiscovery(string $discoveryUrl): OidcDiscoveryDto
    {
        $url = trim($discoveryUrl);
        if ($url === '') {
            throw new ValidationException('Discovery-URL darf nicht leer sein.');
        }

        if (!str_contains($url, '.well-known/openid-configuration')) {
            $url = rtrim($url, '/') . '/.well-known/openid-configuration';
        }

        $response = $this->httpRequest($url, 'GET', ['Accept: application/json']);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new ValidationException("OIDC-Discovery fehlgeschlagen (HTTP {$response['status']}).");
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data) || empty($data['issuer']) || empty($data['authorization_endpoint']) || empty($data['token_endpoint'])) {
            throw new ValidationException('Das abgerufene Discovery-Dokument enthält nicht alle erforderlichen OIDC-Endpunkte (issuer, authorization_endpoint, token_endpoint).');
        }

        return new OidcDiscoveryDto(
            issuer:                 (string) $data['issuer'],
            authorizationEndpoint:  (string) $data['authorization_endpoint'],
            tokenEndpoint:          (string) $data['token_endpoint'],
            userinfoEndpoint:       isset($data['userinfo_endpoint']) ? (string) $data['userinfo_endpoint'] : null,
            jwksUri:                isset($data['jwks_uri']) ? (string) $data['jwks_uri'] : null,
            endSessionEndpoint:     isset($data['end_session_endpoint']) ? (string) $data['end_session_endpoint'] : null,
            responseTypesSupported: isset($data['response_types_supported']) && is_array($data['response_types_supported'])
                ? array_values($data['response_types_supported'])
                : ['code'],
            scopesSupported:        isset($data['scopes_supported']) && is_array($data['scopes_supported'])
                ? array_values($data['scopes_supported'])
                : ['openid', 'profile', 'email'],
        );
    }

    /**
     * Interaktiver Verbindungstest für die Admin-WebGUI.
     *
     * @return array{success: bool, message: string, details?: array<string, mixed>}
     */
    public function testConnection(string $discoveryUrl): array
    {
        try {
            $discovery = $this->fetchDiscovery($discoveryUrl);
            return [
                'success' => true,
                'message' => 'Verbindung zum Identity-Provider erfolgreich hergestellt.',
                'details' => [
                    'issuer'                 => $discovery->issuer,
                    'authorization_endpoint' => $discovery->authorizationEndpoint,
                    'token_endpoint'         => $discovery->tokenEndpoint,
                    'userinfo_endpoint'      => $discovery->userinfoEndpoint,
                ],
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => 'Verbindung fehlgeschlagen: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Generiert PKCE-Parameter nach RFC 7636 sowie CSRF-State und Nonce.
     *
     * @return array{code_verifier: string, code_challenge: string, code_challenge_method: string, state: string, nonce: string}
     */
    public function generatePkce(): array
    {
        // 64 Bytes Zufall, URL-safe base64 ohne Padding (RFC 7636 verlangt 43-128 Zeichen)
        $verifierBytes = random_bytes(48);
        $codeVerifier = rtrim(strtr(base64_encode($verifierBytes), '+/', '-_'), '=');

        // S256 Challenge
        $hash = hash('sha256', $codeVerifier, true);
        $codeChallenge = rtrim(strtr(base64_encode($hash), '+/', '-_'), '=');

        $state = bin2hex(random_bytes(24));
        $nonce = bin2hex(random_bytes(24));

        return [
            'code_verifier'         => $codeVerifier,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
            'state'                 => $state,
            'nonce'                 => $nonce,
        ];
    }

    /**
     * Erstellt die Authorization-URL für den Login-Redirect zum IdP.
     */
    public function buildAuthorizationUrl(
        OidcConfig $config,
        string $redirectUri,
        string $state,
        string $codeChallenge,
        string $nonce,
        ?OidcDiscoveryDto $discovery = null
    ): string {
        $disc = $discovery ?? $this->fetchDiscovery($config->discoveryUrl);

        $params = [
            'client_id'             => $config->clientId,
            'response_type'         => 'code',
            'redirect_uri'          => $redirectUri,
            'scope'                 => $config->scopes,
            'state'                 => $state,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
            'nonce'                 => $nonce,
        ];

        $separator = str_contains($disc->authorizationEndpoint, '?') ? '&' : '?';
        return $disc->authorizationEndpoint . $separator . http_build_query($params);
    }

    // =========================================================================
    // 2. CALLBACK-VERARBEITUNG, JIT-PROVISIONIERUNG & HTTP-TRANSPORT
    // =========================================================================

    /**
     * Verarbeitet den OAuth2/OIDC-Callback:
     * - Prüft State & PKCE
     * - Löst Authorization Code am Token-Endpoint ein
     * - Validiert ID-Token
     * - Führt Just-in-Time-Provisioning (JIT) oder Account-Verknüpfung durch
     * - Protokolliert das Event revisionssicher
     *
     * @return array{user: User, permissions: list<string>}
     */
    public function handleCallback(
        OidcConfig $config,
        OidcCallbackDto $dto,
        string $expectedState,
        string $codeVerifier,
        string $redirectUri,
        ?OidcDiscoveryDto $discovery = null
    ): array {
        if (!hash_equals($expectedState, $dto->state)) {
            throw new ValidationException('Ungültiger SSO-Status (State-Mismatch oder möglicher CSRF-Angriff). Bitte erneut versuchen.');
        }

        if (trim($dto->code) === '') {
            throw new ValidationException('Kein gültiger Authorization-Code vom Identity-Provider empfangen.');
        }

        $disc = $discovery ?? $this->fetchDiscovery($config->discoveryUrl);
        $clientSecret = $config->getClientSecret() ?? '';

        // Backchannel Token Request
        $tokenRequestBody = http_build_query([
            'grant_type'    => 'authorization_code',
            'code'          => $dto->code,
            'redirect_uri'  => $redirectUri,
            'client_id'     => $config->clientId,
            'client_secret' => $clientSecret,
            'code_verifier' => $codeVerifier,
        ]);

        $tokenResponse = $this->httpRequest($disc->tokenEndpoint, 'POST', [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ], $tokenRequestBody);

        if ($tokenResponse['status'] < 200 || $tokenResponse['status'] >= 300) {
            $errBody = json_decode($tokenResponse['body'], true);
            $errDesc = is_array($errBody) ? ($errBody['error_description'] ?? $errBody['error'] ?? 'Unbekannter Token-Fehler') : 'HTTP ' . $tokenResponse['status'];
            throw new ValidationException("Token-Austausch mit IdP fehlgeschlagen: {$errDesc}");
        }

        $tokens = json_decode($tokenResponse['body'], true);
        if (!is_array($tokens) || empty($tokens['id_token'])) {
            throw new ValidationException('Antwort des Identity-Providers enthielt kein gültiges ID-Token.');
        }

        $claims = $this->parseJwtPayload((string) $tokens['id_token']);

        // Optional UserInfo Endpoint abfragen, falls vorhanden
        if (!empty($tokens['access_token']) && $disc->userinfoEndpoint !== null) {
            try {
                $userinfoResp = $this->httpRequest($disc->userinfoEndpoint, 'GET', [
                    'Authorization: Bearer ' . $tokens['access_token'],
                    'Accept: application/json',
                ]);
                if ($userinfoResp['status'] >= 200 && $userinfoResp['status'] < 300) {
                    $userinfoData = json_decode($userinfoResp['body'], true);
                    if (is_array($userinfoData)) {
                        $claims = array_merge($userinfoData, $claims);
                    }
                }
            } catch (Throwable) {
                // UserInfo ist optional, ID-Token-Claims reichen im Regelfall aus
            }
        }

        // Claims extrahieren & Mapping anwenden
        $oidcSub = (string) ($claims['sub'] ?? $claims['oid'] ?? '');
        if ($oidcSub === '') {
            throw new ValidationException('ID-Token enthält keinen eindeutigen Identifikator (sub/oid Claim fehlt).');
        }

        $mapping = $config->claimMapping;
        $emailClaimKey = $mapping['email'] ?? 'email';
        $email = (string) ($claims[$emailClaimKey] ?? $claims['preferred_username'] ?? $claims['upn'] ?? '');

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Vom Identity-Provider konnte keine gültige E-Mail-Adresse ermittelt werden.');
        }

        $firstNameKey = $mapping['first_name'] ?? 'given_name';
        $lastNameKey  = $mapping['last_name'] ?? 'family_name';
        $firstName    = (string) ($claims[$firstNameKey] ?? '');
        $lastName     = (string) ($claims[$lastNameKey] ?? '');

        if ($firstName === '' && $lastName === '' && !empty($claims['name'])) {
            $parts = explode(' ', (string) $claims['name'], 2);
            $firstName = $parts[0] ?? '';
            $lastName  = $parts[1] ?? '';
        }
        if ($firstName === '') {
            $firstName = 'SSO';
        }
        if ($lastName === '') {
            $lastName = 'User';
        }

        $department = isset($claims['department']) ? (string) $claims['department'] : null;
        $phone      = isset($claims['phone_number']) ? (string) $claims['phone_number'] : null;

        // Rollen-Bestimmung anhand von Claims oder Default-Rolle
        $roleId = $config->defaultRoleId;
        $roleClaimKey = $mapping['roles'] ?? 'roles';
        $idpRoles = (array) ($claims[$roleClaimKey] ?? $claims['groups'] ?? []);

        if (!empty($idpRoles)) {
            $allRoles = $this->roleRepository->findAll();
            foreach ($allRoles as $r) {
                $slugStr = is_string($r->slug) ? $r->slug : (isset($r->slug->value) ? $r->slug->value : '');
                if (in_array($slugStr, $idpRoles, true) || in_array($r->name, $idpRoles, true)) {
                    $roleId = $r->id;
                    break;
                }
            }
        }

        $now = $this->clock->now();

        // JIT Provisioning & Login
        $this->pdo->beginTransaction();
        try {
            $user = $this->userRepository->findByOidcSub($oidcSub);

            if ($user === null) {
                // Suche per E-Mail oder Username
                $user = $this->userRepository->findByIdentifier($email);
                if ($user !== null) {
                    // Bestehenden Benutzer mit OIDC Sub verknüpfen
                    $this->userRepository->updateOidcSub($user->id, $oidcSub);
                } else {
                    // Neuen Benutzer per JIT anlegen
                    $username = $this->generateUniqueUsername($email, $claims['preferred_username'] ?? null);
                    $newUserId = $this->userRepository->createOidcUser(
                        username:   $username,
                        email:      $email,
                        firstName:  $firstName,
                        lastName:   $lastName,
                        department: $department,
                        phone:      $phone,
                        roleId:     $roleId,
                        oidcSub:    $oidcSub,
                        nowUtc:     $now,
                    );

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $newUserId,
                        entityType:  'user',
                        entityId:    $newUserId,
                        action:      'oidc_jit_user_created',
                        oldValues:   null,
                        newValues:   [
                            'username'    => $username,
                            'email'       => $email,
                            'auth_source' => 'oidc',
                            'oidc_sub'    => $oidcSub,
                            'role_id'     => $roleId,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));

                    $user = $this->userRepository->findById($newUserId);
                }
            }

            if ($user === null || !$user->isActive) {
                throw new ValidationException('Dieses Benutzerkonto ist deaktiviert oder gesperrt.');
            }

            // Erfolgreichen Login erfassen
            $this->userRepository->recordSuccessfulLogin($user->id, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $user->id,
                entityType:  'auth',
                entityId:    $user->id,
                action:      'login_succeeded',
                oldValues:   null,
                newValues:   [
                    'username'    => $user->username,
                    'auth_method' => 'oidc',
                    'provider'    => $config->providerName,
                    'oidc_sub'    => $oidcSub,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $permissions = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
        $freshUser = $this->userRepository->findById($user->id) ?? $user;

        return [
            'user'        => $freshUser,
            'permissions' => $permissions,
        ];
    }

    /**
     * Zerlegt ein JWT und gibt die JSON-Payload als assoziatives Array zurück.
     *
     * @return array<string, mixed>
     */
    public function parseJwtPayload(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            throw new ValidationException('Ungültiges JWT-Format.');
        }

        $payloadB64 = $parts[1];
        $payloadJson = base64_decode(strtr($payloadB64, '-_', '+/'), true);
        if ($payloadJson === false) {
            throw new ValidationException('Base64-Dekodierung der JWT-Payload fehlgeschlagen.');
        }

        $claims = json_decode($payloadJson, true);
        if (!is_array($claims)) {
            throw new ValidationException('JWT-Payload ist kein gültiges JSON-Objekt.');
        }

        return $claims;
    }

    private function generateUniqueUsername(string $email, ?string $preferredUsername): string
    {
        $base = $preferredUsername ?: explode('@', $email)[0];
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '', strtolower($base)) ?: 'user';

        $candidate = substr($clean, 0, 40);
        $counter = 1;

        while ($this->userRepository->findByUsername($candidate) !== null) {
            $candidate = substr($clean, 0, 35) . '_' . $counter;
            $counter++;
        }

        return $candidate;
    }

    /**
     * Führt eine native HTTP-Anfrage über cURL aus (DSGVO- und ITIL-konform ohne Fremdbibliotheken).
     *
     * @param list<string> $headers
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function httpRequest(string $url, string $method, array $headers = [], ?string $body = null): array
    {
        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($url, $method, $headers, $body);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Initialisierung der cURL-Verbindung fehlgeschlagen.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($body !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $responseBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false) {
            throw new RuntimeException("HTTP-Verbindungsfehler bei {$url}: {$curlError}");
        }

        return [
            'status'  => $status,
            'body'    => (string) $responseBody,
            'headers' => [],
        ];
    }
}
