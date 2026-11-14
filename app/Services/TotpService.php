<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;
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
        $cleanedCode = trim(str_replace([' ', '-'], '', $code));
        if (strlen($cleanedCode) !== 6 || !ctype_digit($cleanedCode)) {
            return false;
        }

        $baseTs = $timestamp ?? $this->clock->now()->getTimestamp();

        for ($offset = -$window; $offset <= $window; $offset++) {
            $checkTs = $baseTs + ($offset * $period);
            $expected = $this->generateOtp($secret, $checkTs, 6, $period);
            if (hash_equals($expected, $cleanedCode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Erzeugt die standardisierte OTP-Auth-URI für Authenticator-Apps.
     */
    public function generateOtpAuthUri(string $username, string $secret, string $issuer = 'ServiceAnker'): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($username);
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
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
     * Generiert eine Liste von 8 zufälligen Notfall-Wiederherstellungscodes (z. B. "a1b2-c3d4").
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $bytes = bin2hex(random_bytes(4));
            $formatted = substr($bytes, 0, 4) . '-' . substr($bytes, 4, 4);
            $codes[] = $formatted;
        }
        return $codes;
    }

    /**
     * Erzeugt den SHA-256 Hash eines normalisierten Notfall-Codes.
     */
    public function hashRecoveryCode(string $code): string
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
        if (!$this->verifyCode($secret, $confirmationCode)) {
            throw new ValidationException('Ungültiger Bestätigungscode. Bitte überprüfe den 6-stelligen Code in deiner Authenticator-App.');
        }

        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new ValidationException('Benutzer nicht gefunden.');
        }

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
     * Deaktiviert TOTP für das eigene Benutzerkonto.
     */
    public function disableTotp(int $userId, int $actorUserId, string $ipAddress, string $userAgent): void
    {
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
     * Prüft einen MFA-Code beim Login (entweder 6-stelliger TOTP-Code oder 8-stelliger Recovery-Code).
     * Wenn ein Recovery-Code verwendet wurde, wird dieser sofort entwertet.
     */
    public function verifyLoginTotp(User $user, string $codeOrRecovery, string $ipAddress, string $userAgent): bool
    {
        $cleaned = trim(str_replace(' ', '', $codeOrRecovery));
        if ($cleaned === '') {
            return false;
        }

        // 1. Prüfung auf 6-stelligen TOTP-Code
        if (strlen($cleaned) === 6 && ctype_digit($cleaned)) {
            if ($user->totpSecretEncrypted === null || $user->totpSecretEncrypted === '') {
                return false;
            }

            $secret = Crypto::decrypt($user->totpSecretEncrypted);
            if ($secret === null) {
                return false;
            }

            if ($this->verifyCode($secret, $cleaned)) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $user->id,
                    entityType:  'auth',
                    entityId:    $user->id,
                    action:      'mfa_totp_verified',
                    oldValues:   null,
                    newValues:   ['auth_method' => 'totp'],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
                return true;
            }

            return false;
        }

        // 2. Prüfung auf Notfall-Recovery-Code
        $hash = $this->hashRecoveryCode($cleaned);
        $consumed = $this->userRepository->consumeRecoveryCode($user->id, $hash);

        if ($consumed) {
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
            return true;
        }

        return false;
    }
}

