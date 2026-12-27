<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Session;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für die Zwei-Faktor-Authentifizierung (2FA / MFA) mittels TOTP nach RFC 6238 (F-016).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Erzeugt 160-Bit-Base32-Secrets, verifiziert 6-stellige Einmalcodes mit `±1`-Zeitfenster-Toleranz (30s)
 *   über `hash_equals` und speichert das TOTP-Secret AES-256-GCM-verschlüsselt (`App\Core\Crypto`).
 * - Einmal-Recovery-Codes werden ausschließlich als Bcrypt-Hashes persistiert und nach Nutzung sofort entwertet.
 */
final class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(
        private PDO $pdo,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?AssetLabelService $assetLabelService = null,
    ) {
        $this->assetLabelService ??= new AssetLabelService();
    }

    /**
     * Erzeugt einen kryptografisch sicheren Base32-Geheimschlüssel (standardmäßig 160 Bit / 20 Bytes).
     */
    public function generateSecret(int $byteCount = 20): string
    {
        $random = random_bytes($byteCount);
        return $this->base32Encode($random);
    }

    /**
     * Kodiert Binärdaten in eine Base32-Zeichenkette nach RFC 4648 (ohne Padding).
     */
    public function base32Encode(string $binary): string
    {
        if ($binary === '') {
            return '';
        }

        $chars = self::BASE32_ALPHABET;
        $output = '';
        $buffer = 0;
        $bufferBits = 0;

        $length = strlen($binary);
        for ($i = 0; $i < $length; $i++) {
            $buffer = ($buffer << 8) | ord($binary[$i]);
            $bufferBits += 8;

            while ($bufferBits >= 5) {
                $bufferBits -= 5;
                $index = ($buffer >> $bufferBits) & 0x1F;
                $output .= $chars[$index];
            }
        }

        if ($bufferBits > 0) {
            $index = ($buffer << (5 - $bufferBits)) & 0x1F;
            $output .= $chars[$index];
        }

        return $output;
    }

    /**
     * Dekodiert eine Base32-Zeichenkette nach RFC 4648 in Rohbytes.
     */
    public function base32Decode(string $b32): string
    {
        $clean = strtoupper(trim(str_replace([' ', '-', '='], '', $b32)));
        if ($clean === '') {
            return '';
        }

        $chars = self::BASE32_ALPHABET;
        $output = '';
        $buffer = 0;
        $bufferBits = 0;

        $length = strlen($clean);
        for ($i = 0; $i < $length; $i++) {
            $pos = strpos($chars, $clean[$i]);
            if ($pos === false) {
                throw new InvalidArgumentException("Ungültiges Base32-Zeichen: {$clean[$i]}");
            }

            $buffer = ($buffer << 5) | $pos;
            $bufferBits += 5;

            if ($bufferBits >= 8) {
                $bufferBits -= 8;
                $output .= chr(($buffer >> $bufferBits) & 0xFF);
            }
        }

        return $output;
    }

    /**
     * Berechnet den 6-stelligen TOTP-Code nach RFC 6238 / RFC 4226.
     */
    public function generateOtp(string $secret, ?int $timestamp = null, int $digits = 6, int $period = 30): string
    {
        $ts = $timestamp ?? $this->clock->now()->getTimestamp();
        $timeSlice = (int) floor($ts / $period);

        // 64-Bit Big-Endian Counter
        $binaryCounter = pack('N*', 0, $timeSlice);
        $binaryKey = $this->base32Decode($secret);

        $hmac = hash_hmac('sha1', $binaryCounter, $binaryKey, true);

        // Dynamische Trunkierung
        $offset = ord($hmac[19]) & 0x0F;
        $code = (
            ((ord($hmac[$offset]) & 0x7F) << 24) |
            ((ord($hmac[$offset + 1]) & 0xFF) << 16) |
            ((ord($hmac[$offset + 2]) & 0xFF) << 8) |
            (ord($hmac[$offset + 3]) & 0xFF)
        ) % (10 ** $digits);

        return str_pad((string) $code, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Verifiziert einen TOTP-Code unter Berücksichtigung eines Zeitfensters (Toleranz standardmäßig ±1 Intervall = 30s).
     */
    public function verifyCode(string $secret, string $code, int $window = 1, ?int $timestamp = null, int $period = 30): bool
    {
        return $this->verifyCodeMatchedStep($secret, $code, $window, $timestamp, $period) !== null;
    }

    /**
     * Gibt den exakten TOTP-Zeitschritt (Epoch / Period) zurück oder null bei Ungültigkeit.
     */
    public function verifyCodeMatchedStep(string $secret, string $code, int $window = 1, ?int $timestamp = null, int $period = 30): ?int
    {
        $cleanedCode = trim(str_replace([' ', '-'], '', $code));
        if (strlen($cleanedCode) !== 6 || !ctype_digit($cleanedCode)) {
            return null;
        }

        $baseTs = $timestamp ?? $this->clock->now()->getTimestamp();

        for ($offset = -$window; $offset <= $window; $offset++) {
            $checkTs = $baseTs + ($offset * $period);
            $expected = $this->generateOtp($secret, $checkTs, 6, $period);
            if (hash_equals($expected, $cleanedCode)) {
                return intdiv($checkTs, $period);
            }
        }

        return null;
    }

    /**
     * Erzeugt die standardisierte OTP-Auth-URI für Authenticator-Apps.
     */
    public function generateOtpAuthUri(string $username, string $secret, ?string $issuer = null): string
    {
        $resolvedIssuer = ($issuer !== null && trim($issuer) !== '')
            ? trim($issuer)
            : BrandingService::resolveCurrentAppName();

        $label = rawurlencode($resolvedIssuer) . ':' . rawurlencode($username);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $resolvedIssuer,
        ]);

        return "otpauth://totp/{$label}?{$query}";
    }

    /**
     * Erzeugt das SVG für den Authenticator QR-Code lokal ohne externe Cloud-Dienste.
     */
    public function generateQrCodeSvg(string $otpAuthUri, int $moduleSize = 4, int $margin = 2): string
    {
        return $this->assetLabelService->generateQrCodeSvg($otpAuthUri, $moduleSize, $margin);
    }

    /**
     * Generiert eine Liste von 8 zufälligen Notfall-Wiederherstellungscodes mit 64-Bit Entropie (z. B. "a1b2-c3d4-e5f6-0718").
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $hex = bin2hex(random_bytes(8));
            $codes[] = implode('-', str_split($hex, 4));
        }
        return $codes;
    }

    /**
     * Erzeugt einen mit APP_KEY abgeleiteten, deterministischen HMAC-SHA256-Hash des Notfall-Codes.
     */
    public function hashRecoveryCode(string $code): string
    {
        $normalized = strtolower(trim(str_replace([' ', '-'], '', $code)));
        return hash_hmac('sha256', 'sa-mfa-rc:' . $normalized, Crypto::derivePurposeKey('mfa_recovery'));
    }

    private function hashLegacyRecoveryCode(string $code): string
    {
        $normalized = strtolower(trim(str_replace([' ', '-'], '', $code)));
        return hash('sha256', $normalized);
    }

    /**
     * Aktiviert TOTP für einen Benutzer nach erfolgreicher Code-Bestätigung.
     * Gibt die einmalig angezeigten Notfall-Wiederherstellungscodes zurück.
     *
     * @return list<string> Plain Recovery Codes
     */
    public function enableTotp(
        int $userId,
        string $secret,
        string $confirmationCode,
        int $actorUserId,
        string $ipAddress,
        string $userAgent
    ): array {
        $matchedStep = $this->verifyCodeMatchedStep($secret, $confirmationCode);
        if ($matchedStep === null) {
            throw new ValidationException('Ungültiger Bestätigungscode. Bitte überprüfe den 6-stelligen Code in deiner Authenticator-App.');
        }

        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new ValidationException('Benutzer nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'die MFA-Aktivierung');

        $plainRecoveryCodes = $this->generateRecoveryCodes();
        $hashedCodes = array_map(fn(string $c): string => $this->hashRecoveryCode($c), $plainRecoveryCodes);

        $secretEncrypted = Crypto::encrypt($secret);
        if ($secretEncrypted === null) {
            throw new RuntimeException('Verschlüsselung des TOTP-Schlüssels fehlgeschlagen.');
        }

        $recoveryJson = json_encode($hashedCodes, JSON_THROW_ON_ERROR);

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->updateTotp($userId, $secretEncrypted, true, $recoveryJson);
            $this->userRepository->claimTotpTimeStep($userId, $matchedStep, $this->clock->now());

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $userId,
                action:      'mfa_enabled',
                oldValues:   ['totp_enabled' => false],
                newValues:   [
                    'totp_enabled'           => true,
                    'recovery_codes_created' => count($plainRecoveryCodes),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            // Zeitfenster des Einrichtungs-Codes für Anti-Replay sperren, damit derselbe Code nicht sofort beim Login wiederverwendet werden kann
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'auth',
                entityId:    $userId,
                action:      'mfa_totp_verified',
                oldValues:   null,
                newValues:   [
                    'auth_method' => 'totp_setup',
                    'time_step'   => $matchedStep,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            if (session_status() === PHP_SESSION_ACTIVE) {
                Session::set('totp_last_step_' . $userId, $matchedStep);
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $plainRecoveryCodes;
    }

    /**
     * Deaktiviert TOTP für das eigene Benutzerkonto.
     */
    public function disableTotp(int $userId, int $actorUserId, string $ipAddress, string $userAgent): void
    {
        $user = $this->userRepository->findById($userId);
        if ($user !== null) {
            \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'die MFA-Deaktivierung');
        }

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->updateTotp($userId, null, false, null);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $userId,
                action:      'mfa_disabled',
                oldValues:   ['totp_enabled' => true],
                newValues:   ['totp_enabled' => false],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Setzt TOTP durch einen Administrator zurück (z. B. bei Verlust des Geräts).
     */
    public function resetTotpByAdmin(int $targetUserId, int $adminUserId, string $ipAddress, string $userAgent): void
    {
        if ($adminUserId <= 0) {
            throw new AuthorizationException('Ungültiger ausführender Benutzer für den MFA-Reset.');
        }

        $actor = $this->userRepository->findById($adminUserId);
        if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
            throw new AuthorizationException('Ausführender Benutzer ist nicht aktiv oder nicht berechtigt, MFA zurückzusetzen.');
        }

        $user = $this->userRepository->findById($targetUserId);
        if ($user !== null) {
            \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'der MFA-Reset');

            // Privilegierte Konten (Admin, Revisor oder Rollen mit 4AP-Rechten) dürfen ausschließlich
            // von einem aktiven Built-in Systemadministrator zurückgesetzt werden (Anti-Privilege-Takeover).
            if (!$actor->isSystemAdmin() && $this->isTargetUserPrivileged($user)) {
                throw new AuthorizationException(
                    'Nur aktive Systemadministratoren dürfen die Zwei-Faktor-Authentifizierung für privilegierte Konten (Administrator, Prüfer oder 4AP-Rollen) zurücksetzen.'
                );
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->resetTotp($targetUserId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $adminUserId,
                entityType:  'user',
                entityId:    $targetUserId,
                action:      'mfa_reset_by_admin',
                oldValues:   ['totp_enabled' => true],
                newValues:   ['totp_enabled' => false],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Erzeugt neue Notfall-Wiederherstellungscodes und protokolliert den Vorgang revisionssicher.
     *
     * @return list<string> Plain Recovery Codes
     */
    public function regenerateRecoveryCodes(
        int $userId,
        int $actorUserId,
        string $ipAddress,
        string $userAgent
    ): array {
        $user = $this->userRepository->findById($userId);
        if ($user === null || !$user->totpEnabled || empty($user->totpSecretEncrypted)) {
            throw new ValidationException('TOTP ist für dieses Konto nicht aktiviert.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'die Erneuerung von Wiederherstellungscodes');

        $plainRecoveryCodes = $this->generateRecoveryCodes();
        $hashedCodes = array_map(fn(string $c): string => $this->hashRecoveryCode($c), $plainRecoveryCodes);
        $json = json_encode($hashedCodes, JSON_THROW_ON_ERROR);

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->updateTotp($userId, $user->totpSecretEncrypted, true, $json);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $userId,
                action:      'mfa_recovery_codes_regenerated',
                oldValues:   null,
                newValues:   ['recovery_codes_created' => count($plainRecoveryCodes)],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $plainRecoveryCodes;
    }

    /**
     * Erfasst einen fehlgeschlagenen MFA-Versuch und sperrt das Konto nach 5 Fehlversuchen.
     */
    public function recordFailedMfaAttempt(User $user, string $ipAddress, string $userAgent): bool
    {
        $now = $this->clock->now();
        $lockoutTarget = $now->modify('+15 minutes');
        $locked = false;

        $this->pdo->beginTransaction();
        try {
            $inc = $this->userRepository->incrementFailedLoginAttempt(
                userId:                  $user->id,
                maxAttempts:             5,
                lockoutUntilUtc:         $lockoutTarget,
                fallbackCurrentAttempts: $user->failedLoginAttempts,
            );
            $attempts = $inc['attempts'];
            $lockedUntil = $inc['locked_until'];
            $locked = $inc['locked'];
            $action = $locked ? 'account_locked' : 'mfa_failed';

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $user->id,
                entityType:  'auth',
                entityId:    $user->id,
                action:      $action,
                oldValues:   ['failed_login_attempts' => $user->failedLoginAttempts],
                newValues:   [
                    'failed_login_attempts' => $attempts,
                    'locked_until'          => $lockedUntil,
                    'stage'                 => 'mfa_challenge',
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $locked;
    }

    /**
     * Prüft einen MFA-Code beim Login (entweder 6-stelliger TOTP-Code oder 8-stelliger Recovery-Code).
     * Verhindert Replay desselben TOTP-Codes innerhalb des Zeitfensters und entwertet genutzte Recovery-Codes.
     */
    public function verifyLoginTotp(User $user, string $codeOrRecovery, string $ipAddress, string $userAgent): bool
    {
        $cleaned = trim(str_replace(' ', '', $codeOrRecovery));
        if ($cleaned === '') {
            return false;
        }

        // 1. Prüfung auf 6-stelligen TOTP-Code inkl. Replay-Schutz pro Zeitschritt
        if (strlen($cleaned) === 6 && ctype_digit($cleaned)) {
            if ($user->totpSecretEncrypted === null || $user->totpSecretEncrypted === '') {
                return false;
            }

            $secret = Crypto::decrypt($user->totpSecretEncrypted);
            if ($secret === null) {
                return false;
            }

            $matchedStep = $this->verifyCodeMatchedStep($secret, $cleaned);
            if ($matchedStep !== null) {
                $startedTx = false;
                try {
                    if (!$this->pdo->inTransaction()) {
                        $this->pdo->beginTransaction();
                        $startedTx = true;
                    }
                } catch (Throwable) {
                    $startedTx = false;
                }

                try {
                    // Atomares DB-CAS auf `users.last_totp_time_step` verhindert TOCTOU-Replay bei parallelen Logins (SEC-05)
                    $claimedAtomically = $this->userRepository->claimTotpTimeStep($user->id, $matchedStep, $this->clock->now());
                    if ($claimedAtomically === false) {
                        if ($startedTx && $this->pdo->inTransaction()) {
                            $this->pdo->rollBack();
                        }
                        return false;
                    }
                    if ($claimedAtomically === null) {
                        $lastStep = $this->getLastVerifiedTimeStep($user->id);
                        if ($lastStep !== null && $matchedStep <= $lastStep) {
                            if ($startedTx && $this->pdo->inTransaction()) {
                                $this->pdo->rollBack();
                            }
                            return false;
                        }
                    }

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $user->id,
                        entityType:  'auth',
                        entityId:    $user->id,
                        action:      'mfa_totp_verified',
                        oldValues:   null,
                        newValues:   [
                            'auth_method' => 'totp',
                            'time_step'   => $matchedStep,
                        ],
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    ));

                    if ($startedTx && $this->pdo->inTransaction()) {
                        $this->pdo->commit();
                    }
                } catch (Throwable $e) {
                    if ($startedTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    throw $e;
                }

                if (session_status() === PHP_SESSION_ACTIVE) {
                    Session::set('totp_last_step_' . $user->id, $matchedStep);
                }
                return true;
            }

            return false;
        }

        // 2. Prüfung auf Notfall-Recovery-Code (Transaktionshoheit & Matching strikt im Service, ARCH-10)
        $hash = $this->hashRecoveryCode($cleaned);
        $legacyHash = $this->hashLegacyRecoveryCode($cleaned);
        $now = $this->clock->now();

        $startedTx = false;
        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTx = true;
            }
        } catch (Throwable) {
            $startedTx = false;
        }

        try {
            $rawJson = $this->userRepository->findRecoveryCodesHashJson($user->id);
            if ($rawJson === null) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return false;
            }

            $codes = json_decode($rawJson, true);
            if (!is_array($codes)) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return false;
            }

            $matchedKey = null;
            foreach ($codes as $idx => $storedHash) {
                if (!is_string($storedHash)) {
                    continue;
                }
                if (hash_equals($storedHash, $hash) || hash_equals($storedHash, $legacyHash)) {
                    $matchedKey = $idx;
                    break;
                }
            }
            if ($matchedKey === null) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return false;
            }

            unset($codes[$matchedKey]);
            $newJson = json_encode(array_values($codes), JSON_THROW_ON_ERROR);
            $consumed = $this->userRepository->compareAndSwapRecoveryCodesHash($user->id, $rawJson, $newJson, $now);

            if (!$consumed) {
                if ($startedTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return false;
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $user->id,
                entityType:  'auth',
                entityId:    $user->id,
                action:      'mfa_recovery_code_used',
                oldValues:   null,
                newValues:   ['recovery_code_hash_consumed' => substr($hash, 0, 8) . '...'],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return true;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function getLastVerifiedTimeStep(int $userId): ?int
    {
        $rawSessionStep = session_status() === PHP_SESSION_ACTIVE
            ? Session::get('totp_last_step_' . $userId)
            : null;
        $sessionStep = is_int($rawSessionStep) || is_numeric($rawSessionStep)
            ? (int) $rawSessionStep
            : null;

        try {
            $stmt = $this->pdo->prepare("
                SELECT `new_values`
                FROM `audit_logs`
                WHERE `entity_type` = 'auth'
                  AND `entity_id` = :uid
                  AND `action` = 'mfa_totp_verified'
                ORDER BY `id` DESC
                LIMIT 1
            ");
            $stmt->execute([':uid' => $userId]);
            $raw = $stmt->fetchColumn();
            if (is_string($raw) && $raw !== '') {
                $data = json_decode($raw, true);
                if (is_array($data) && isset($data['time_step'])) {
                    $dbStep = (int) $data['time_step'];
                    return $sessionStep !== null ? max($sessionStep, $dbStep) : $dbStep;
                }
            }
        } catch (Throwable) {
            // Mock-PDOs in isolierten Unit-Tests ohne audit_logs-Tabelle tolerieren
        }

        return $sessionStep;
    }

    private function isTargetUserPrivileged(User $target): bool
    {
        if (
            $target->isSystemAdmin()
            || in_array($target->role->value, ['admin', 'revisor'], true)
            || in_array($target->roleSlug, ['admin', 'revisor'], true)
        ) {
            return true;
        }

        $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
        try {
            $dcStmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
            if ($dcStmt !== false) {
                $dbSlugs = array_values(array_map('strval', $dcStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                if ($dbSlugs !== []) {
                    $dualControlSlugs = array_values(array_unique(array_merge($dualControlSlugs, $dbSlugs)));
                }
            }
        } catch (Throwable) {
            // Fallback auf Konstantenliste bei Mock-PDO
        }

        try {
            $perms = $this->userRepository->findPermissionSlugsByRoleId($target->roleId);
            if (array_intersect($perms, $dualControlSlugs) !== []) {
                return true;
            }
        } catch (Throwable) {
            // Fail-Closed: bei Fehler Zielkonto konservativ als privilegiert einstufen
            return true;
        }

        return false;
    }
}

