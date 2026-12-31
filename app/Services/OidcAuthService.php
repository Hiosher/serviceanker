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

        \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: false, resolveDns: ($this->httpTransport === null), contextLabel: 'OIDC Discovery-URL');
        $this->assertHttpsInProduction($url, 'OIDC Discovery-URL');

        $response = $this->httpRequest($url, 'GET', ['Accept: application/json']);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new ValidationException("OIDC-Discovery fehlgeschlagen (HTTP {$response['status']}).");
        }

        $data = json_decode($response['body'], true);
        if (!is_array($data) || empty($data['issuer']) || empty($data['authorization_endpoint']) || empty($data['token_endpoint'])) {
            throw new ValidationException('Das abgerufene Discovery-Dokument enthält nicht alle erforderlichen OIDC-Endpunkte (issuer, authorization_endpoint, token_endpoint).');
        }

        $authEndpoint = (string) $data['authorization_endpoint'];
        $tokenEndpoint = (string) $data['token_endpoint'];
        $userinfoEndpoint = isset($data['userinfo_endpoint']) && $data['userinfo_endpoint'] !== '' ? (string) $data['userinfo_endpoint'] : null;
        $jwksUri = isset($data['jwks_uri']) && $data['jwks_uri'] !== '' ? (string) $data['jwks_uri'] : null;
        $endSessionEndpoint = isset($data['end_session_endpoint']) && $data['end_session_endpoint'] !== '' ? (string) $data['end_session_endpoint'] : null;

        \App\Core\UrlSafetyValidator::assertSafeHttpUrl($authEndpoint, 'OIDC authorization_endpoint');
        $this->assertHttpsInProduction($authEndpoint, 'OIDC authorization_endpoint');
        \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($tokenEndpoint, allowPrivate: false, resolveDns: false, contextLabel: 'OIDC token_endpoint');
        $this->assertHttpsInProduction($tokenEndpoint, 'OIDC token_endpoint');
        if ($userinfoEndpoint !== null) {
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($userinfoEndpoint, allowPrivate: false, resolveDns: false, contextLabel: 'OIDC userinfo_endpoint');
            $this->assertHttpsInProduction($userinfoEndpoint, 'OIDC userinfo_endpoint');
        }
        if ($jwksUri !== null) {
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($jwksUri, allowPrivate: false, resolveDns: false, contextLabel: 'OIDC jwks_uri');
            $this->assertHttpsInProduction($jwksUri, 'OIDC jwks_uri');
        }
        if ($endSessionEndpoint !== null) {
            \App\Core\UrlSafetyValidator::assertSafeHttpUrl($endSessionEndpoint, 'OIDC end_session_endpoint');
            $this->assertHttpsInProduction($endSessionEndpoint, 'OIDC end_session_endpoint');
        }

        return new OidcDiscoveryDto(
            issuer:                 (string) $data['issuer'],
            authorizationEndpoint:  $authEndpoint,
            tokenEndpoint:          $tokenEndpoint,
            userinfoEndpoint:       $userinfoEndpoint,
            jwksUri:                $jwksUri,
            endSessionEndpoint:     $endSessionEndpoint,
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
        ?OidcDiscoveryDto $discovery = null,
        ?string $expectedNonce = null
    ): array {
        if (trim($expectedState) === '' || trim($dto->state) === '' || !hash_equals($expectedState, $dto->state)) {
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

        // Kryptografische JWS-Signatur- und Claim-Prüfung (iss, aud, azp, exp, nbf, nonce) über JWKS
        $claims = $this->verifyAndDecodeIdToken((string) $tokens['id_token'], $config, $disc, $expectedNonce);

        // Optional UserInfo Endpoint abfragen, falls vorhanden (mit sub-Abgleich nach OIDC Core 5.3.2)
        if (!empty($tokens['access_token']) && is_string($tokens['access_token']) && $disc->userinfoEndpoint !== null) {
            try {
                $userinfoResp = $this->httpRequest($disc->userinfoEndpoint, 'GET', [
                    'Authorization: Bearer ' . $tokens['access_token'],
                    'Accept: application/json',
                ]);
                if ($userinfoResp['status'] >= 200 && $userinfoResp['status'] < 300) {
                    $userinfoData = json_decode($userinfoResp['body'], true);
                    if (is_array($userinfoData)) {
                        // OIDC Core 5.3.2: UserInfo-Claims dürfen ausschließlich übernommen werden,
                        // wenn das UserInfo-sub-Claim vorhanden ist und exakt dem ID-Token-sub entspricht.
                        $idTokenSub = (string) ($claims['sub'] ?? '');
                        $userInfoSub = isset($userinfoData['sub']) && is_string($userinfoData['sub']) ? $userinfoData['sub'] : '';
                        if ($idTokenSub !== '' && $userInfoSub !== '' && hash_equals($idTokenSub, $userInfoSub)) {
                            $claims = array_merge($userinfoData, $claims);
                        }
                    }
                }
            } catch (Throwable) {
                // UserInfo ist optional, verifizierte ID-Token-Claims reichen aus
            }
        }

        // Claims extrahieren & Mapping anwenden
        $oidcSub = (string) ($claims['sub'] ?? $claims['oid'] ?? '');
        if ($oidcSub === '') {
            throw new ValidationException('ID-Token enthält keinen eindeutigen Identifikator (sub/oid Claim fehlt).');
        }

        $mapping = $config->claimMapping;
        $emailClaimKey = $mapping['email'] ?? 'email';
        $explicitEmail = isset($claims[$emailClaimKey]) && is_string($claims[$emailClaimKey]) && trim($claims[$emailClaimKey]) !== ''
            ? trim($claims[$emailClaimKey])
            : '';
        $email = $explicitEmail !== ''
            ? $explicitEmail
            : (string) ($claims['preferred_username'] ?? $claims['upn'] ?? '');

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

        // Rollen-Bestimmung anhand von Claims (ohne automatische Erhebung auf privilegierte 4AP-/Admin-/Revisor-Rollen)
        $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
        try {
            $dcStmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
            if ($dcStmt !== false) {
                $dbDual = array_values(array_map('strval', $dcStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                if ($dbDual !== []) {
                    $dualControlSlugs = array_values(array_unique(array_merge($dualControlSlugs, $dbDual)));
                }
            }
        } catch (Throwable) {
            // In Tests ohne Live-PDO Fallback nutzen
        }

        $roleId = $config->defaultRoleId;
        $roleClaimKey = $mapping['roles'] ?? 'roles';
        $idpRoles = (array) ($claims[$roleClaimKey] ?? $claims['groups'] ?? []);

        $allRoles = $this->roleRepository->findAll();
        $rolesById = [];
        foreach ($allRoles as $r) {
            $rolesById[$r->id] = $r;
        }

        if (!empty($idpRoles)) {
            foreach ($allRoles as $r) {
                $slugStr = is_string($r->slug) ? $r->slug : (isset($r->slug->value) ? $r->slug->value : '');
                $rolePerms = $r->permissionSlugs;
                if ($rolePerms === []) {
                    try {
                        $rolePerms = $this->roleRepository->findPermissionSlugsByRoleId($r->id);
                    } catch (Throwable) {
                        // Fail-Closed: Rolle bei Fehler nicht als unprivilegiert annehmen
                        continue;
                    }
                }
                $isPrivilegedRole = in_array($slugStr, ['admin', 'revisor'], true)
                    || in_array($r->baseRole->value, ['admin', 'revisor'], true)
                    || array_intersect($rolePerms, $dualControlSlugs) !== [];
                if ($isPrivilegedRole) {
                    continue;
                }
                if (in_array($slugStr, $idpRoles, true) || in_array($r->name, $idpRoles, true)) {
                    $roleId = $r->id;
                    break;
                }
            }
        }

        // Defense-in-Depth (SEC-08): Auch defaultRoleId zur Login-Zeit erneut gegen Live-4AP-Berechtigungen prüfen
        $selectedRole = $rolesById[$roleId] ?? $this->roleRepository->findById($roleId);
        if ($selectedRole !== null) {
            $selectedSlug = is_string($selectedRole->slug) ? $selectedRole->slug : (isset($selectedRole->slug->value) ? $selectedRole->slug->value : '');
            $selectedPerms = $selectedRole->permissionSlugs;
            if ($selectedPerms === []) {
                try {
                    $selectedPerms = $this->roleRepository->findPermissionSlugsByRoleId($selectedRole->id);
                } catch (Throwable) {
                    throw new ValidationException('Standardrolle für OIDC-Provisioning konnte nicht gegen 4-Augen-Regeln verifiziert werden.');
                }
            }
            $selectedIsPrivileged = in_array($selectedSlug, ['admin', 'revisor'], true)
                || in_array($selectedRole->baseRole->value, ['admin', 'revisor'], true)
                || array_intersect($selectedPerms, $dualControlSlugs) !== [];
            if ($selectedIsPrivileged) {
                // Fail-Safe auf unprivilegierte Requester-Rolle zurückfallen oder abbrechen
                $fallbackRole = $this->roleRepository->findBySlug('requester');
                if ($fallbackRole === null) {
                    throw new ValidationException('Die konfigurierte OIDC-Standardrolle ist privilegiert und darf nicht per JIT-Provisioning vergeben werden.');
                }
                $roleId = $fallbackRole->id;
            }
        }

        $now = $this->clock->now();
        $emailVerified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === true;

        // JIT Provisioning & Login
        $this->pdo->beginTransaction();
        try {
            $user = $this->userRepository->findByOidcSub($oidcSub);

            if ($user === null) {
                // Bestehenden Account nur bei explizit verifiziertem E-Mail-Claim verknüpfen (Anti-Takeover)
                $existingByIdentifier = $this->userRepository->findByIdentifier($email);
                if ($existingByIdentifier !== null) {
                    if ($explicitEmail === '' || !$emailVerified) {
                        throw new ValidationException('Konto-Verknüpfung per E-Mail abgelehnt: Der Identity-Provider hat keinen verifizierten E-Mail-Claim geliefert.');
                    }
                    if ($existingByIdentifier->oidcSub !== null && $existingByIdentifier->oidcSub !== '') {
                        throw new ValidationException('Dieses Benutzerkonto ist bereits mit einem anderen SSO-Identifikator verknüpft.');
                    }
                    if ($existingByIdentifier->isAnonymized || !$existingByIdentifier->isActive) {
                        throw new ValidationException('Dieses Benutzerkonto ist deaktiviert oder anonymisiert.');
                    }
                    $existingPerms = [];
                    try {
                        $existingPerms = $this->roleRepository->findPermissionSlugsByRoleId($existingByIdentifier->roleId);
                    } catch (Throwable) {
                        throw new ValidationException('Berechtigungsprüfung für OIDC-Konto-Verknüpfung fehlgeschlagen (Fail-Closed).');
                    }
                    if (
                        in_array($existingByIdentifier->role->value, ['admin', 'revisor'], true)
                        || in_array($existingByIdentifier->roleSlug, ['admin', 'revisor'], true)
                        || array_intersect($existingPerms, $dualControlSlugs) !== []
                    ) {
                        throw new ValidationException('Administrator-, Prüfer- oder 4AP-Konten dürfen aus Sicherheitsgründen nicht automatisch per OIDC-E-Mail verknüpft werden.');
                    }
                    $this->userRepository->updateOidcSub($existingByIdentifier->id, $oidcSub);
                    $user = $existingByIdentifier;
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

            if ($user === null || !$user->isActive || $user->isAnonymized) {
                throw new ValidationException('Dieses Benutzerkonto ist deaktiviert oder gesperrt.');
            }

            if ($user->isLocked($now)) {
                throw new ValidationException('Dieses Benutzerkonto ist wegen zu vieler Fehlversuche vorübergehend gesperrt.');
            }

            $willRequireMfa = $user->totpEnabled || in_array($user->roleSlug, $config->enforceMfaRoles, true);

            // Erfolgreichen Login erst abschließen, wenn keine MFA-Challenge mehr folgt (Lockout-Schutz)
            if (!$willRequireMfa) {
                $this->userRepository->recordSuccessfulLogin($user->id, $now);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $user->id,
                entityType:  'auth',
                entityId:    $user->id,
                action:      $willRequireMfa ? 'oidc_primary_auth_mfa_pending' : 'login_succeeded',
                oldValues:   null,
                newValues:   [
                    'username'    => $user->username,
                    'auth_method' => 'oidc',
                    'provider'    => $config->providerName,
                    'oidc_sub'    => $oidcSub,
                    'mfa_pending' => $willRequireMfa,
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
     * Verifiziert JWS-Signatur (RS256/RS384/RS512, ES256/ES384/ES512 über JWKS) sowie OIDC Standard-Claims.
     *
     * @return array<string, mixed>
     */
    public function verifyAndDecodeIdToken(
        string $jwt,
        OidcConfig $config,
        OidcDiscoveryDto $discovery,
        ?string $expectedNonce = null
    ): array {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '' || $parts[2] === '') {
            throw new ValidationException('Ungültiges JWS ID-Token-Format (Header.Payload.Signatur erforderlich).');
        }

        $headerJson = base64_decode(strtr($parts[0], '-_', '+/'), true);
        $header = is_string($headerJson) ? json_decode($headerJson, true) : null;
        if (!is_array($header) || empty($header['alg'])) {
            throw new ValidationException('Ungültiger ID-Token-Header.');
        }

        $alg = strtoupper((string) $header['alg']);
        $opensslAlg = match ($alg) {
            'RS256', 'ES256' => OPENSSL_ALGO_SHA256,
            'RS384', 'ES384' => OPENSSL_ALGO_SHA384,
            'RS512', 'ES512' => OPENSSL_ALGO_SHA512,
            default          => throw new ValidationException("Nicht unterstützter oder unsicherer JWT-Signaturalgorithmus '{$alg}'."),
        };

        if (empty($discovery->jwksUri)) {
            throw new ValidationException('OIDC-Discovery enthält keine jwks_uri zur Verifikation des ID-Tokens.');
        }

        $jwksResp = $this->httpRequest($discovery->jwksUri, 'GET', ['Accept: application/json']);
        if ($jwksResp['status'] < 200 || $jwksResp['status'] >= 300) {
            throw new ValidationException("Abruf des JWKS-Endpunkts fehlgeschlagen (HTTP {$jwksResp['status']}).");
        }

        $jwks = json_decode($jwksResp['body'], true);
        if (!is_array($jwks) || empty($jwks['keys']) || !is_array($jwks['keys'])) {
            throw new ValidationException('JWKS-Antwort enthält keine gültigen Schlüssel.');
        }

        $kid = isset($header['kid']) ? (string) $header['kid'] : null;
        $pemKey = $this->resolvePublicKeyPemFromJwks($jwks['keys'], $kid, $alg);
        $publicKey = openssl_pkey_get_public($pemKey);
        if ($publicKey === false) {
            throw new ValidationException('Öffentlicher Signaturschlüssel aus JWKS konnte nicht geladen werden.');
        }

        $signatureRaw = base64_decode(strtr($parts[2], '-_', '+/'), true);
        if ($signatureRaw === false || $signatureRaw === '') {
            throw new ValidationException('Ungültige Base64URL-Kodierung der ID-Token-Signatur.');
        }

        $verifySig = str_starts_with($alg, 'ES')
            ? $this->ecdsaRawToDer($signatureRaw)
            : $signatureRaw;

        $verified = openssl_verify($parts[0] . '.' . $parts[1], $verifySig, $publicKey, $opensslAlg);
        if ($verified !== 1) {
            throw new ValidationException('Kryptografische Signaturprüfung des OIDC ID-Tokens fehlgeschlagen.');
        }

        $claims = $this->parseJwtPayload($jwt);
        $nowTs = $this->clock->now()->getTimestamp();
        $clockSkew = 60;

        $iss = isset($claims['iss']) ? rtrim((string) $claims['iss'], '/') : '';
        if ($iss === '' || $iss !== rtrim($discovery->issuer, '/')) {
            throw new ValidationException('ID-Token Issuer (iss) stimmt nicht mit dem konfigurierten Identity-Provider überein.');
        }

        $aud = $claims['aud'] ?? null;
        if (is_string($aud)) {
            if ($aud !== $config->clientId) {
                throw new ValidationException('ID-Token Audience (aud) stimmt nicht mit der Client-ID überein.');
            }
        } elseif (is_array($aud)) {
            if (!in_array($config->clientId, $aud, true)) {
                throw new ValidationException('ID-Token Audience (aud) enthält die konfigurierte Client-ID nicht.');
            }
            if (count($aud) > 1) {
                $azp = (string) ($claims['azp'] ?? '');
                if ($azp !== $config->clientId) {
                    throw new ValidationException('ID-Token Authorized Party (azp) stimmt bei Multi-Audience nicht mit der Client-ID überein.');
                }
            }
        } else {
            throw new ValidationException('ID-Token enthält kein gültiges aud-Claim.');
        }

        // SA-AUD-L08 (OIDC Core 1.0 §3.1.3.7 #5): Wenn azp vorhanden ist, muss es auch bei Single-Audience der Client-ID entsprechen
        if (array_key_exists('azp', $claims) && $claims['azp'] !== null && (string) $claims['azp'] !== $config->clientId) {
            throw new ValidationException('ID-Token Authorized Party (azp) stimmt nicht mit der konfigurierten Client-ID überein.');
        }

        if (!isset($claims['exp']) || !is_numeric($claims['exp']) || ((int) $claims['exp'] + $clockSkew) < $nowTs) {
            throw new ValidationException('Das OIDC ID-Token ist bereits abgelaufen (exp).');
        }

        if (isset($claims['nbf']) && is_numeric($claims['nbf']) && ((int) $claims['nbf'] - $clockSkew) > $nowTs) {
            throw new ValidationException('Das OIDC ID-Token ist noch nicht gültig (nbf).');
        }

        if ($expectedNonce !== null && $expectedNonce !== '') {
            $tokenNonce = isset($claims['nonce']) ? (string) $claims['nonce'] : '';
            if ($tokenNonce === '' || !hash_equals($expectedNonce, $tokenNonce)) {
                throw new ValidationException('ID-Token Nonce stimmt nicht mit der Login-Anfrage überein.');
            }
        }

        return $claims;
    }

    /**
     * @param list<array<string, mixed>> $keys
     */
    private function resolvePublicKeyPemFromJwks(array $keys, ?string $kid, string $alg): string
    {
        $expectedKty = str_starts_with($alg, 'RS') ? 'RSA' : 'EC';
        $expectedEcCurve = match ($alg) {
            'ES256' => 'P-256',
            'ES384' => 'P-384',
            'ES512' => 'P-521',
            default => null,
        };

        foreach ($keys as $jwk) {
            if (!is_array($jwk)) {
                continue;
            }
            if ($kid !== null && ($jwk['kid'] ?? null) !== $kid) {
                continue;
            }
            if (isset($jwk['use']) && $jwk['use'] !== 'sig') {
                continue;
            }
            if (isset($jwk['alg']) && strtoupper((string) $jwk['alg']) !== $alg) {
                continue;
            }
            if (isset($jwk['kty']) && strtoupper((string) $jwk['kty']) !== $expectedKty) {
                continue;
            }
            if ($expectedEcCurve !== null && isset($jwk['crv']) && (string) $jwk['crv'] !== $expectedEcCurve) {
                continue;
            }

            if (!empty($jwk['x5c'][0]) && is_string($jwk['x5c'][0])) {
                $certPem = "-----BEGIN CERTIFICATE-----\n"
                    . chunk_split(preg_replace('/\s+/', '', $jwk['x5c'][0]) ?? '', 64, "\n")
                    . "-----END CERTIFICATE-----\n";
                $pub = openssl_pkey_get_public($certPem);
                if ($pub !== false) {
                    $details = openssl_pkey_get_details($pub);
                    if (is_array($details) && !empty($details['key'])) {
                        $expectedOpenSslType = $expectedKty === 'RSA' ? OPENSSL_KEYTYPE_RSA : OPENSSL_KEYTYPE_EC;
                        if (($details['type'] ?? null) !== $expectedOpenSslType) {
                            continue;
                        }
                        if ($expectedEcCurve !== null) {
                            $expectedOpenSslCurve = match ($expectedEcCurve) {
                                'P-256' => 'prime256v1',
                                'P-384' => 'secp384r1',
                                'P-521' => 'secp521r1',
                                default => null,
                            };
                            $actualCurve = (string) ($details['ec']['curve_name'] ?? '');
                            if ($expectedOpenSslCurve === null || $actualCurve !== $expectedOpenSslCurve) {
                                continue;
                            }
                        }
                        return (string) $details['key'];
                    }
                }
            }

            if ($expectedKty === 'RSA' && !empty($jwk['n']) && !empty($jwk['e'])) {
                return $this->rsaJwkToPem((string) $jwk['n'], (string) $jwk['e']);
            }

            if ($expectedKty === 'EC' && !empty($jwk['crv']) && !empty($jwk['x']) && !empty($jwk['y'])) {
                if ($expectedEcCurve !== null && (string) $jwk['crv'] !== $expectedEcCurve) {
                    continue;
                }
                return $this->ecJwkToPem((string) $jwk['crv'], (string) $jwk['x'], (string) $jwk['y']);
            }
        }

        throw new ValidationException('Kein passender öffentlicher Signaturschlüssel (JWK) im JWKS gefunden.');
    }

    private function rsaJwkToPem(string $nB64u, string $eB64u): string
    {
        $n = base64_decode(strtr($nB64u, '-_', '+/'), true);
        $e = base64_decode(strtr($eB64u, '-_', '+/'), true);
        if ($n === false || $e === false || $n === '' || $e === '') {
            throw new ValidationException('Ungültige RSA-JWK-Komponenten.');
        }

        $rsaPubKeySeq = $this->derSequence(
            $this->derInteger($n) . $this->derInteger($e)
        );
        // OID 1.2.840.113549.1.1.1 (rsaEncryption) + NULL
        $algId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $spki = $this->derSequence($algId . $this->derBitString($rsaPubKeySeq));

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private function ecJwkToPem(string $crv, string $xB64u, string $yB64u): string
    {
        $x = base64_decode(strtr($xB64u, '-_', '+/'), true);
        $y = base64_decode(strtr($yB64u, '-_', '+/'), true);
        if ($x === false || $y === false || $x === '' || $y === '') {
            throw new ValidationException('Ungültige EC-JWK-Koordinaten.');
        }

        $curveOid = match ($crv) {
            'P-256' => "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07",
            'P-384' => "\x06\x05\x2b\x81\x04\x00\x22",
            'P-521' => "\x06\x05\x2b\x81\x04\x00\x23",
            default => throw new ValidationException("Nicht unterstützte EC-Kurve '{$crv}'."),
        };
        // id-ecPublicKey (1.2.840.10045.2.1)
        $ecPubKeyOid = "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01";
        $algId = $this->derSequence($ecPubKeyOid . $curveOid);
        $uncompressedPoint = "\x04" . $x . $y;
        $spki = $this->derSequence($algId . $this->derBitString($uncompressedPoint));

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private function ecdsaRawToDer(string $raw): string
    {
        $len = strlen($raw);
        if ($len < 2 || ($len % 2) !== 0) {
            throw new ValidationException('Ungültige Länge der ECDSA-Signatur.');
        }
        $half = intdiv($len, 2);
        return $this->derSequence(
            $this->derInteger(substr($raw, 0, $half)) . $this->derInteger(substr($raw, $half))
        );
    }

    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        $temp = ltrim(pack('N', $length), "\x00");
        return chr(0x80 | strlen($temp)) . $temp;
    }

    private function derInteger(string $unsignedBytes): string
    {
        $bytes = ltrim($unsignedBytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        } elseif ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . $this->derLength(strlen($bytes)) . $bytes;
    }

    private function derBitString(string $data): string
    {
        $payload = "\x00" . $data;
        return "\x03" . $this->derLength(strlen($payload)) . $payload;
    }

    private function derSequence(string $content): string
    {
        return "\x30" . $this->derLength(strlen($content)) . $content;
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
        $this->assertHttpsInProduction($url, 'OIDC Endpunkt-URL');
        $safeHeaders = \App\Core\UrlSafetyValidator::assertSafeHttpHeaders($headers);

        if ($this->httpTransport !== null) {
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: false, resolveDns: false, contextLabel: 'OIDC Endpunkt-URL');
            return ($this->httpTransport)($url, $method, $safeHeaders, $body);
        }

        $validatedUrl = \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: false, resolveDns: true, contextLabel: 'OIDC Endpunkt-URL', requireDnsResolution: true);

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Initialisierung der cURL-Verbindung fehlgeschlagen.');
        }

        curl_setopt_array($ch, [
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $safeHeaders,
        ]);
        \App\Core\UrlSafetyValidator::applyCurlOptions($ch, $validatedUrl['host'], $validatedUrl['port'], $validatedUrl['resolved_ips']);

        if ($body !== null && in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $execResult = \App\Core\UrlSafetyValidator::execCurlBounded($ch, 2 * 1024 * 1024);
        curl_close($ch);

        if ($execResult['truncated']) {
            throw new RuntimeException("HTTP-Antwort von {$url} überschreitet die maximal zulässige Größe.");
        }

        if ($execResult['body'] === false) {
            throw new RuntimeException("HTTP-Verbindungsfehler bei {$url}: {$execResult['error']}");
        }

        return [
            'status'  => $execResult['http_code'],
            'body'    => $execResult['body'],
            'headers' => [],
        ];
    }

    private function assertHttpsInProduction(string $url, string $label): void
    {
        $appEnv = strtolower(trim((string) \App\Core\Env::get('APP_ENV', 'production')));
        if (in_array($appEnv, ['local', 'dev', 'development', 'testing'], true)) {
            return;
        }
        $scheme = strtolower((string) parse_url(trim($url), PHP_URL_SCHEME));
        if ($scheme !== 'https') {
            throw new ValidationException("{$label} muss außerhalb von Dev-/Test-Umgebungen zwingend HTTPS verwenden.");
        }
    }
}
