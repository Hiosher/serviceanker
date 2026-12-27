<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\DTOs\OidcCallbackDto;
use App\DTOs\OidcDiscoveryDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveOidcConfigDto;
use App\Enums\AuthSource;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\OidcConfig;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\OidcConfigRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AssetLabelService;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\OidcAuthService;
use App\Services\TotpService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

if (!class_exists('Tests\Unit\OidcMockPdo')) {
    class OidcMockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
    }
}

final class OidcAndMfaIntegrationTest
{
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            private int $ts = 1700000000;
            public function now(): DateTimeImmutable {
                return (new DateTimeImmutable())->setTimestamp($this->ts);
            }
            public function setTimestamp(int $ts): void {
                $this->ts = $ts;
            }
        };
    }

    private function assert(bool $condition, string $message = 'Assertion failed'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new \RuntimeException("Assertion #{$this->assertions} fehlgeschlagen: {$message}");
        }
    }

    public function runAll(): void
    {
        $this->testStrictTypingAndDtoImmutability();
        $this->testEnums();
        $this->testBase32EncodingAndDecoding();
        $this->testRfc6238TotpGenerationAndWindowVerification();
        $this->testOtpAuthUriAndSvgQrCodeGeneration();
        $this->testRecoveryCodesLifecycle();
        $this->testPkceGenerationAndVerification();
        $this->testOidcDiscoveryAndAuthorizationUrl();
        $this->testJwtPayloadParsing();
        $this->testOidcConfigRepositoryEncryptionAndRetrieval();
        $this->testTotpServiceEnableAndVerificationFlow();
        $this->testOidcAuthServiceJitProvisioning();
        $this->testViewRendering();

        echo "  [OK] OidcAndMfaIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testStrictTypingAndDtoImmutability(): void
    {
        $dto = new SaveOidcConfigDto(
            providerName:    'Keycloak SSO',
            isEnabled:       true,
            discoveryUrl:    'https://sso.example.com/.well-known/openid-configuration',
            clientId:        'serviceanker-client',
            clientSecret:    'super-secret-123',
            scopes:          'openid profile email groups',
            claimMapping:    ['email' => 'mail', 'roles' => 'realm_access.roles'],
            defaultRoleId:   2,
            enforceMfaRoles: ['admin', 'revisor'],
            actorUserId:     1,
            ipAddress:       '127.0.0.1',
            userAgent:       'PHPUnit',
        );

        $ref = new ReflectionClass($dto);
        $this->assert($ref->isReadOnly(), 'SaveOidcConfigDto muss readonly sein.');
        $this->assert($dto->providerName === 'Keycloak SSO', 'Provider-Name stimmt.');
        $this->assert($dto->isEnabled === true, 'isEnabled stimmt.');
        $this->assert($dto->enforceMfaRoles === ['admin', 'revisor'], 'MFA-Rollen stimmen.');

        $cbDto = new OidcCallbackDto(
            code:         'auth-code-xyz',
            state:        'state-123',
            sessionState: 'sess-456',
            ipAddress:    '192.168.1.1',
            userAgent:    'Mozilla/5.0',
        );
        $this->assert((new ReflectionClass($cbDto))->isReadOnly(), 'OidcCallbackDto muss readonly sein.');
        $this->assert($cbDto->code === 'auth-code-xyz', 'Code stimmt.');
    }

    private function testEnums(): void
    {
        $this->assert(AuthSource::LOCAL->value === 'local', 'AuthSource::LOCAL stimmt.');
        $this->assert(AuthSource::LDAP->value === 'ldap', 'AuthSource::LDAP stimmt.');
        $this->assert(AuthSource::OIDC->value === 'oidc', 'AuthSource::OIDC stimmt.');
        $this->assert(AuthSource::OIDC->isExternal() === true, 'AuthSource::OIDC ist extern.');
        $this->assert(AuthSource::LOCAL->isExternal() === false, 'AuthSource::LOCAL ist nicht extern.');
    }

    private function testBase32EncodingAndDecoding(): void
    {
        $totp = new TotpService(
            pdo:            new OidcMockPdo(),
            userRepository: $this->createMockUserRepository(),
            auditLogger:    $this->createMockAuditLogger(),
            clock:          $this->clock,
        );

        // RFC 4648 Base32 Test Vectors
        $tests = [
            ''       => '',
            'f'      => 'MY',
            'fo'     => 'MZXQ',
            'foo'    => 'MZXW6',
            'foob'   => 'MZXW6YQ',
            'fooba'  => 'MZXW6YTB',
            'foobar' => 'MZXW6YTBOI',
        ];

        foreach ($tests as $plain => $expectedB32) {
            $encoded = $totp->base32Encode($plain);
            $this->assert($encoded === $expectedB32, "Base32 Encode '{$plain}' -> '{$encoded}' erwartet '{$expectedB32}'");
            $decoded = $totp->base32Decode($expectedB32);
            $this->assert($decoded === $plain, "Base32 Decode '{$expectedB32}' -> '{$decoded}' erwartet '{$plain}'");
        }

        $secret = $totp->generateSecret(20);
        $this->assert(strlen($secret) === 32, "20 Bytes Base32 Secret hat Länge 32 Zeichen (ist: " . strlen($secret) . ")");
    }

    private function testRfc6238TotpGenerationAndWindowVerification(): void
    {
        $totp = new TotpService(
            pdo:            new OidcMockPdo(),
            userRepository: $this->createMockUserRepository(),
            auditLogger:    $this->createMockAuditLogger(),
            clock:          $this->clock,
        );

        // RFC 6238 Test Secret: ASCII "12345678901234567890" (20 Bytes) -> Base32 "GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        // Known vector at timestamp 59s: interval floor(59/30)=1 -> 287082
        $otp59 = $totp->generateOtp($secret, 59);
        $this->assert($otp59 === '287082', "RFC 6238 Test Vector bei 59s erwartet '287082', erhalten: {$otp59}");

        // Known vector at timestamp 1111111109s: interval floor(1111111109/30)=37037036 -> 081804
        $otp111 = $totp->generateOtp($secret, 1111111109);
        $this->assert($otp111 === '081804', "RFC 6238 Test Vector bei 1111111109s erwartet '081804', erhalten: {$otp111}");

        // Window-Verifikation bei t=1000s
        $t = 1000;
        $codeExact = $totp->generateOtp($secret, $t);
        $codePast  = $totp->generateOtp($secret, $t - 30);
        $codeFarPast = $totp->generateOtp($secret, $t - 90);
        $codeFuture = $totp->generateOtp($secret, $t + 30);

        $this->assert($totp->verifyCode($secret, $codeExact, 1, $t), 'Exakter Code verifiziert.');
        $this->assert($totp->verifyCode($secret, $codePast, 1, $t), 'Code aus Intervall -1 verifiziert.');
        $this->assert($totp->verifyCode($secret, $codeFuture, 1, $t), 'Code aus Intervall +1 verifiziert.');
        $this->assert(!$totp->verifyCode($secret, $codeFarPast, 1, $t), 'Code aus Intervall -3 wird abgelehnt (außerhalb Toleranzfenster).');
        $this->assert(!$totp->verifyCode($secret, '000000', 1, $t), 'Falscher Code wird abgelehnt.');
        $this->assert(!$totp->verifyCode($secret, 'abc', 1, $t), 'Ungültige Zeichen werden abgelehnt.');
    }

    private function testOtpAuthUriAndSvgQrCodeGeneration(): void
    {
        $totp = new TotpService(
            pdo:            new OidcMockPdo(),
            userRepository: $this->createMockUserRepository(),
            auditLogger:    $this->createMockAuditLogger(),
            clock:          $this->clock,
        );

        $uri = $totp->generateOtpAuthUri('alex.admin@serviceanker.local', 'JBSWY3DPEHPK3PXP', 'ServiceAnker');
        $this->assert(str_starts_with($uri, 'otpauth://totp/'), 'URI beginnt mit otpauth://totp/');
        $this->assert(str_contains($uri, 'secret=JBSWY3DPEHPK3PXP'), 'URI enthält Secret.');
        $this->assert(str_contains($uri, 'issuer=ServiceAnker'), 'URI enthält Issuer.');

        $svg = $totp->generateQrCodeSvg($uri);
        $this->assert(str_starts_with($svg, '<svg'), 'SVG beginnt mit <svg.');
        $this->assert(str_contains($svg, '</svg>'), 'SVG schließt mit </svg>.');
        $this->assert(str_contains($svg, 'viewBox'), 'SVG besitzt ein viewBox-Attribut.');
    }

    private function testRecoveryCodesLifecycle(): void
    {
        $totp = new TotpService(
            pdo:            new OidcMockPdo(),
            userRepository: $this->createMockUserRepository(),
            auditLogger:    $this->createMockAuditLogger(),
            clock:          $this->clock,
        );

        $codes = $totp->generateRecoveryCodes(8);
        $this->assert(count($codes) === 8, '8 Notfall-Codes generiert.');
        foreach ($codes as $c) {
            $this->assert(preg_match('/^[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}$/', $c) === 1, "Code '{$c}' hat das Format xxxx-xxxx-xxxx-xxxx.");
        }

        $code = $codes[0];
        $hash1 = $totp->hashRecoveryCode($code);
        $hash2 = $totp->hashRecoveryCode(strtoupper($code));
        $hash3 = $totp->hashRecoveryCode(str_replace('-', '', $code));
        $this->assert($hash1 === $hash2, 'Hash ist case-insensitiv.');
        $this->assert($hash1 === $hash3, 'Hash ignoriert Bindestriche.');
    }

    private function testPkceGenerationAndVerification(): void
    {
        $oidcSvc = new OidcAuthService(
            pdo:                  new OidcMockPdo(),
            userRepository:       $this->createMockUserRepository(),
            oidcConfigRepository: $this->createMockOidcConfigRepository(),
            roleRepository:       $this->createMockRoleRepository(),
            auditLogger:          $this->createMockAuditLogger(),
            clock:                $this->clock,
        );

        $pkce = $oidcSvc->generatePkce();
        $this->assert(!empty($pkce['code_verifier']), 'Code Verifier vorhanden.');
        $this->assert(!empty($pkce['code_challenge']), 'Code Challenge vorhanden.');
        $this->assert($pkce['code_challenge_method'] === 'S256', 'Methode ist S256.');
        $this->assert(!empty($pkce['state']), 'State vorhanden.');
        $this->assert(!empty($pkce['nonce']), 'Nonce vorhanden.');

        // Prüfe RFC 7636 S256 Berechnung: challenge = base64url(sha256(verifier))
        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $pkce['code_verifier'], true)), '+/', '-_'), '=');
        $this->assert($pkce['code_challenge'] === $expectedChallenge, 'PKCE Challenge stimmt exakt mit SHA256-Hash des Verifiers überein.');
    }

    private function testOidcDiscoveryAndAuthorizationUrl(): void
    {
        $oidcSvc = new OidcAuthService(
            pdo:                  new OidcMockPdo(),
            userRepository:       $this->createMockUserRepository(),
            oidcConfigRepository: $this->createMockOidcConfigRepository(),
            roleRepository:       $this->createMockRoleRepository(),
            auditLogger:          $this->createMockAuditLogger(),
            clock:                $this->clock,
            httpTransport:        function (string $url, string $method, array $headers, ?string $body): array {
                if (str_contains($url, 'openid-configuration')) {
                    return [
                        'status' => 200,
                        'body'   => json_encode([
                            'issuer'                 => 'https://login.microsoftonline.com/tenant-123/v2.0',
                            'authorization_endpoint' => 'https://login.microsoftonline.com/tenant-123/oauth2/v2.0/authorize',
                            'token_endpoint'         => 'https://login.microsoftonline.com/tenant-123/oauth2/v2.0/token',
                            'userinfo_endpoint'      => 'https://graph.microsoft.com/oidc/userinfo',
                        ]),
                        'headers' => [],
                    ];
                }
                return ['status' => 404, 'body' => '', 'headers' => []];
            }
        );

        $disc = $oidcSvc->fetchDiscovery('https://login.microsoftonline.com/tenant-123/v2.0');
        $this->assert($disc->issuer === 'https://login.microsoftonline.com/tenant-123/v2.0', 'Discovery Issuer stimmt.');
        $this->assert($disc->authorizationEndpoint === 'https://login.microsoftonline.com/tenant-123/oauth2/v2.0/authorize', 'Auth-Endpoint stimmt.');

        $config = new OidcConfig(
            id:                    1,
            providerName:          'Microsoft Entra ID',
            isEnabled:             true,
            discoveryUrl:          'https://login.microsoftonline.com/tenant-123/v2.0',
            clientId:              'app-id-789',
            clientSecretEncrypted: Crypto::encrypt('secret-xyz') ?? '',
            scopes:                'openid profile email',
            claimMapping:          ['email' => 'email'],
            defaultRoleId:         1,
            defaultRoleName:       'Requester',
            enforceMfaRoles:       [],
            createdAt:             new DateTimeImmutable(),
            updatedAt:             new DateTimeImmutable(),
        );

        $authUrl = $oidcSvc->buildAuthorizationUrl($config, 'https://serviceanker.local/auth/oidc/callback', 'state123', 'challenge456', 'nonce789', $disc);
        $this->assert(str_starts_with($authUrl, 'https://login.microsoftonline.com/tenant-123/oauth2/v2.0/authorize?'), 'Auth-URL beginnt mit Endpunkt.');
        $this->assert(str_contains($authUrl, 'client_id=app-id-789'), 'Auth-URL enthält client_id.');
        $this->assert(str_contains($authUrl, 'code_challenge=challenge456'), 'Auth-URL enthält code_challenge.');
        $this->assert(str_contains($authUrl, 'code_challenge_method=S256'), 'Auth-URL enthält S256.');
    }

    private function testJwtPayloadParsing(): void
    {
        $oidcSvc = new OidcAuthService(
            pdo:                  new OidcMockPdo(),
            userRepository:       $this->createMockUserRepository(),
            oidcConfigRepository: $this->createMockOidcConfigRepository(),
            roleRepository:       $this->createMockRoleRepository(),
            auditLogger:          $this->createMockAuditLogger(),
            clock:                $this->clock,
        );

        $payload = [
            'sub'                => 'oidc-user-sub-001',
            'email'              => 'max.mustermann@example.com',
            'given_name'         => 'Max',
            'family_name'        => 'Mustermann',
            'preferred_username' => 'mmustermann',
            'roles'              => ['agent', 'cmdb_user'],
        ];

        $headerB64  = rtrim(strtr(base64_encode(json_encode(['alg' => 'RS256'])), '+/', '-_'), '=');
        $payloadB64 = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $jwt = "{$headerB64}.{$payloadB64}.dummy-signature";

        $parsed = $oidcSvc->parseJwtPayload($jwt);
        $this->assert($parsed['sub'] === 'oidc-user-sub-001', 'JWT Sub stimmt.');
        $this->assert($parsed['email'] === 'max.mustermann@example.com', 'JWT E-Mail stimmt.');
        $this->assert($parsed['given_name'] === 'Max', 'JWT Vorname stimmt.');
        $this->assert($parsed['roles'] === ['agent', 'cmdb_user'], 'JWT Rollen stimmen.');
    }

    private function testOidcConfigRepositoryEncryptionAndRetrieval(): void
    {
        $plainSecret = 'my-super-secret-entra-key-12345';
        $encrypted = Crypto::encrypt($plainSecret);
        $this->assert($encrypted !== null && $encrypted !== $plainSecret, 'Client Secret erfolgreich verschlüsselt.');

        $config = new OidcConfig(
            id:                    1,
            providerName:          'Enterprise SSO',
            isEnabled:             true,
            discoveryUrl:          'https://example.com/.well-known/openid-configuration',
            clientId:              'client-123',
            clientSecretEncrypted: $encrypted,
            scopes:                'openid profile email',
            claimMapping:          ['email' => 'mail'],
            defaultRoleId:         1,
            defaultRoleName:       'Requester',
            enforceMfaRoles:       ['admin'],
            createdAt:             new DateTimeImmutable(),
            updatedAt:             new DateTimeImmutable(),
        );

        $this->assert($config->getClientSecret() === $plainSecret, 'getClientSecret() entschlüsselt das Secret korrekt.');
    }

    private function testTotpServiceEnableAndVerificationFlow(): void
    {
        $mockUserRepo = $this->createMockUserRepository();
        $mockAudit = $this->createMockAuditLogger();

        $totp = new TotpService(
            pdo:            new OidcMockPdo(),
            userRepository: $mockUserRepo,
            auditLogger:    $mockAudit,
            clock:          $this->clock,
        );

        $secret = $totp->generateSecret();
        $validCode = $totp->generateOtp($secret, $this->clock->now()->getTimestamp());

        // 1. Aktivierung mit gültigem Bestätigungscode
        $recoveryCodes = $totp->enableTotp(
            userId:           1,
            secret:           $secret,
            confirmationCode: $validCode,
            actorUserId:      1,
            ipAddress:        '127.0.0.1',
            userAgent:        'TestBrowser',
        );

        $this->assert(count($recoveryCodes) === 8, '8 Recovery-Codes bei Aktivierung erhalten.');
        $this->assert(count($this->recordedAuditLogs) > 0, 'Audit-Log für MFA-Aktivierung geschrieben.');
        $this->assert($this->recordedAuditLogs[0]->action === 'mfa_enabled', 'Action ist mfa_enabled.');

        // 2. Fehlerfall: Falscher Bestätigungscode
        $failed = false;
        try {
            $totp->enableTotp(1, $secret, '000000', 1, '127.0.0.1', 'TestBrowser');
        } catch (ValidationException) {
            $failed = true;
        }
        $this->assert($failed, 'Falscher Bestätigungscode wirft ValidationException.');
    }

    private function testOidcAuthServiceJitProvisioning(): void
    {
        $mockUserRepo = $this->createMockUserRepository();
        $mockAudit = $this->createMockAuditLogger();
        $mockRoleRepo = $this->createMockRoleRepository();

        $b64u = static fn(string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        $privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $keyDetails = is_object($privateKey) || is_resource($privateKey) ? openssl_pkey_get_details($privateKey) : false;
        $this->assert(is_array($keyDetails) && !empty($keyDetails['rsa']['n']) && !empty($keyDetails['rsa']['e']), 'RSA-Testschlüssel für OIDC JWKS erzeugt.');

        $jwksPayload = json_encode([
            'keys' => [[
                'kty' => 'RSA',
                'use' => 'sig',
                'alg' => 'RS256',
                'kid' => 'test-key-1',
                'n'   => $b64u($keyDetails['rsa']['n']),
                'e'   => $b64u($keyDetails['rsa']['e']),
            ]],
        ]);

        $nowTs = $this->clock->now()->getTimestamp();
        $payload = [
            'iss'                => 'https://login.microsoftonline.com/tenant/v2.0',
            'aud'                => 'client-123',
            'iat'                => $nowTs,
            'exp'                => $nowTs + 3600,
            'sub'                => 'sub-jit-new-user-999',
            'email'              => 'jit.user@example.com',
            'given_name'         => 'Erika',
            'family_name'        => 'Musterfrau',
            'preferred_username' => 'emusterfrau',
            'roles'              => ['agent'],
        ];

        $headerB64  = $b64u((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-key-1']));
        $payloadB64 = $b64u((string) json_encode($payload));
        $rawSig = '';
        $signedOk = openssl_sign("{$headerB64}.{$payloadB64}", $rawSig, $privateKey, OPENSSL_ALGO_SHA256);
        $this->assert($signedOk, 'Test-ID-Token mit RS256 signiert.');
        $signedIdToken = "{$headerB64}.{$payloadB64}." . $b64u($rawSig);

        $oidcSvc = new OidcAuthService(
            pdo:                  new OidcMockPdo(),
            userRepository:       $mockUserRepo,
            oidcConfigRepository: $this->createMockOidcConfigRepository(),
            roleRepository:       $mockRoleRepo,
            auditLogger:          $mockAudit,
            clock:                $this->clock,
            httpTransport:        function (string $url, string $method, array $headers, ?string $body) use ($signedIdToken, $jwksPayload): array {
                if (str_contains($url, 'keys')) {
                    return [
                        'status'  => 200,
                        'body'    => (string) $jwksPayload,
                        'headers' => [],
                    ];
                }
                if (str_contains($url, 'token')) {
                    return [
                        'status' => 200,
                        'body'   => json_encode([
                            'access_token' => 'access-token-123',
                            'id_token'     => $signedIdToken,
                            'token_type'   => 'Bearer',
                        ]),
                        'headers' => [],
                    ];
                }
                return ['status' => 404, 'body' => '', 'headers' => []];
            }
        );

        $disc = new OidcDiscoveryDto(
            issuer:                'https://login.microsoftonline.com/tenant/v2.0',
            authorizationEndpoint: 'https://login.microsoftonline.com/tenant/oauth2/v2.0/authorize',
            tokenEndpoint:         'https://login.microsoftonline.com/tenant/oauth2/v2.0/token',
            jwksUri:               'https://login.microsoftonline.com/tenant/discovery/v2.0/keys',
        );

        $config = new OidcConfig(
            id:                    1,
            providerName:          'Microsoft Entra ID',
            isEnabled:             true,
            discoveryUrl:          'https://login.microsoftonline.com/tenant/v2.0',
            clientId:              'client-123',
            clientSecretEncrypted: Crypto::encrypt('secret-xyz') ?? '',
            scopes:                'openid profile email',
            claimMapping:          ['email' => 'email', 'first_name' => 'given_name', 'last_name' => 'family_name', 'roles' => 'roles'],
            defaultRoleId:         1,
            defaultRoleName:       'Requester',
            enforceMfaRoles:       [],
            createdAt:             new DateTimeImmutable(),
            updatedAt:             new DateTimeImmutable(),
        );

        $dto = new OidcCallbackDto(
            code:      'auth-code-123',
            state:     'valid-state-abc',
            ipAddress: '127.0.0.1',
            userAgent: 'Browser',
        );

        $result = $oidcSvc->handleCallback($config, $dto, 'valid-state-abc', 'code-verifier-123', 'https://example.com/callback', $disc);
        $this->assert($result['user'] instanceof User, 'Benutzer wurde provisioniert.');
        $this->assert($result['user']->email === 'jit.user@example.com', 'E-Mail der provisionierten Benutzerin stimmt.');
        $this->assert($result['user']->authSource === 'oidc', 'Auth-Quelle ist oidc.');
    }

    private function testViewRendering(): void
    {
        // 1. Rendert views/admin/security/sso.php fehlerfrei
        $config = new OidcConfig(
            id:                    1,
            providerName:          'Test SSO',
            isEnabled:             true,
            discoveryUrl:          'https://sso.example.com/.well-known/openid-configuration',
            clientId:              'client-xyz',
            clientSecretEncrypted: Crypto::encrypt('secret') ?? '',
            scopes:                'openid profile email',
            claimMapping:          ['email' => 'mail', 'first_name' => 'given_name', 'last_name' => 'family_name', 'roles' => 'roles', 'groups' => 'groups'],
            defaultRoleId:         1,
            defaultRoleName:       'Requester',
            enforceMfaRoles:       ['admin', 'revisor'],
            createdAt:             new DateTimeImmutable(),
            updatedAt:             new DateTimeImmutable(),
        );

        $roles = [
            new Role(id: 1, slug: 'requester', name: 'Requester', description: null, isSystem: true, baseRole: UserRole::REQUESTER, createdAt: new DateTimeImmutable()),
            new Role(id: 2, slug: 'agent', name: 'Agent', description: null, isSystem: true, baseRole: UserRole::AGENT, createdAt: new DateTimeImmutable()),
            new Role(id: 3, slug: 'admin', name: 'Admin', description: null, isSystem: true, baseRole: UserRole::ADMIN, createdAt: new DateTimeImmutable()),
        ];

        $redirectUri = 'http://localhost:8080/auth/oidc/callback';

        ob_start();
        extract([
            'config'      => $config,
            'roles'       => $roles,
            'redirectUri' => $redirectUri,
        ], EXTR_SKIP);
        require dirname(__DIR__, 2) . '/views/admin/security/sso.php';
        $html = (string) ob_get_clean();

        $this->assert(str_contains($html, 'id="sso-config-form"'), 'SSO Admin-View Formular gerendert.');
        $this->assert(str_contains($html, 'http://localhost:8080/auth/oidc/callback'), 'Redirect-URI im HTML enthalten.');
        $this->assert(str_contains($html, 'Requester (requester)'), 'Rollen-Optionen mit sauberem String-Slug gerendert.');
        $this->assert(str_contains($html, 'value="admin"') && str_contains($html, 'checked'), 'Admin MFA-Checkbox ist gecheckt.');
        $this->assert(!str_contains($html, 'HTTP 500'), 'Kein 500-Fehler im gerenderten View.');
    }

    private function createMockUserRepository(): UserRepository
    {
        return new class(new OidcMockPdo()) extends UserRepository {
            /** @var array<int, User> */
            public array $users = [];
            private int $autoId = 1;

            public function __construct(PDO $pdo) {
                parent::__construct($pdo);
                $this->users[1] = new User(
                    id: 1, roleId: 1, role: UserRole::REQUESTER, roleName: 'Requester',
                    username: 'testuser', email: 'test@example.com', passwordHash: 'hash',
                    firstName: 'Test', lastName: 'User', department: null, phone: null,
                    isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable()
                );
            }

            public function findById(int $id): ?User {
                return $this->users[$id] ?? null;
            }

            public function findByIdentifier(string $identifier): ?User {
                foreach ($this->users as $u) {
                    if ($u->username === $identifier || $u->email === $identifier) {
                        return $u;
                    }
                }
                return null;
            }

            public function findByOidcSub(string $sub): ?User {
                foreach ($this->users as $u) {
                    if ($u->oidcSub === $sub) {
                        return $u;
                    }
                }
                return null;
            }

            public function findByUsername(string $username): ?User {
                foreach ($this->users as $u) {
                    if ($u->username === $username) {
                        return $u;
                    }
                }
                return null;
            }

            public function createOidcUser(
                string $username, string $email, string $firstName, string $lastName,
                ?string $department, ?string $phone, int $roleId, string $oidcSub,
                DateTimeImmutable $nowUtc
            ): int {
                $id = ++$this->autoId;
                $this->users[$id] = new User(
                    id: $id, roleId: $roleId, role: UserRole::REQUESTER, roleName: 'Requester',
                    username: $username, email: $email, passwordHash: 'dummy',
                    firstName: $firstName, lastName: $lastName, department: $department, phone: $phone,
                    isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc, authSource: 'oidc',
                    oidcSub: $oidcSub
                );
                return $id;
            }

            public function updateTotp(int $userId, ?string $secretEncrypted, bool $enabled, ?string $recoveryCodesHash): void {
                if (isset($this->users[$userId])) {
                    $u = $this->users[$userId];
                    $this->users[$userId] = new User(
                        id: $u->id, roleId: $u->roleId, role: $u->role, roleName: $u->roleName,
                        username: $u->username, email: $u->email, passwordHash: $u->passwordHash,
                        firstName: $u->firstName, lastName: $u->lastName, department: $u->department, phone: $u->phone,
                        isActive: $u->isActive, isAnonymized: $u->isAnonymized, anonymizedAt: $u->anonymizedAt,
                        failedLoginAttempts: $u->failedLoginAttempts, lockedUntil: $u->lockedUntil, lastLoginAt: $u->lastLoginAt,
                        createdAt: $u->createdAt, updatedAt: new DateTimeImmutable(), authSource: $u->authSource,
                        oidcSub: $u->oidcSub, totpSecretEncrypted: $secretEncrypted, totpEnabled: $enabled,
                        totpRecoveryCodesHash: $recoveryCodesHash
                    );
                }
            }

            public function recordSuccessfulLogin(int $userId, DateTimeImmutable $nowUtc): void {}
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.create']; }
        };
    }

    private function createMockOidcConfigRepository(): OidcConfigRepository
    {
        return new class(new OidcMockPdo()) extends OidcConfigRepository {
            public ?OidcConfig $config = null;
            public function get(): ?OidcConfig { return $this->config; }
        };
    }

    private function createMockRoleRepository(): RoleRepository
    {
        return new class(new OidcMockPdo()) extends RoleRepository {
            public function findAll(): array {
                return [
                    new Role(id: 1, slug: 'requester', name: 'Requester', description: null, isSystem: true, baseRole: UserRole::REQUESTER, createdAt: new DateTimeImmutable()),
                    new Role(id: 2, slug: 'agent', name: 'Agent', description: null, isSystem: true, baseRole: UserRole::AGENT, createdAt: new DateTimeImmutable()),
                    new Role(id: 3, slug: 'admin', name: 'Admin', description: null, isSystem: true, baseRole: UserRole::ADMIN, createdAt: new DateTimeImmutable()),
                ];
            }
            public function findById(int $id): ?Role {
                foreach ($this->findAll() as $r) {
                    if ($r->id === $id) {
                        return $r;
                    }
                }
                return null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return [];
            }
        };
    }

    /** @var list<RecordAuditLogDto> */
    public array $recordedAuditLogs = [];

    private function createMockAuditLogger(): AuditLoggerService
    {
        $storage = &$this->recordedAuditLogs;
        $repo = new class(new OidcMockPdo(), $storage) extends AuditLogRepository {
            /**
             * @param list<RecordAuditLogDto> $storage
             */
            public function __construct(PDO $pdo, private array &$storage) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->storage[] = $dto;
                return count($this->storage);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }
}
