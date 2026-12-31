<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Env;
use App\Core\SystemClock;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveHttpsEnforcementDto;
use App\DTOs\SaveSslCertificateDto;
use App\DTOs\SslCertificateDetailsDto;
use App\DTOs\SslSettingsDto;
use App\Exceptions\ValidationException;
use App\Repositories\SslSettingsRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für die Verwaltung von SSL/TLS-Zertifikaten, HTTPS-Erzwingung und HSTS-Headern (F-024).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Prüft vor dem Speichern kryptografisch via `openssl_x509_check_private_key`, ob Zertifikat und privater Schlüssel
 *   zusammenpassen, und weist abgelaufene Zertifikate ab (Schutz vor administrativer Aussperrung bei `force_https`).
 * - Verschlüsselt den privaten Schlüssel in der Datenbank mit AES-256-GCM (`App\Core\Crypto`), setzt im Dateisystem
 *   Dateirechte `0600` und nimmt den privaten Schlüssel niemals in Audit-Log-Einträge auf.
 */
class SslCertificateService
{
    private SslSettingsRepository $repository;
    private ClockInterface $clock;
    private AuditLoggerService $auditLogger;
    private string $storageDir;
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        ?SslSettingsRepository $repository = null,
        ?AuditLoggerService $auditLogger = null,
        ?ClockInterface $clock = null,
        ?string $storageDir = null
    ) {
        $this->utc = new DateTimeZone('UTC');
        $this->repository = $repository ?? new SslSettingsRepository($pdo);
        $this->clock = $clock ?? new SystemClock();
        $this->auditLogger = $auditLogger ?? new AuditLoggerService(new \App\Repositories\AuditLogRepository($pdo), $this->clock);

        $defaultStorage = (string) Env::get('SSL_STORAGE_PATH', dirname(__DIR__, 2) . '/storage/ssl');
        $this->storageDir = $storageDir ?? $defaultStorage;
    }

    // =========================================================================
    // 1. ZERTIFIKATS-METADATEN & HTTPS/HSTS-STATUSABFRAGE
    // =========================================================================

    public function getCertificateDetails(): SslCertificateDetailsDto
    {
        $installed = $this->repository->get('ssl.certificate_installed', '0') === '1';
        $certPem = $this->repository->get('ssl.certificate_pem');

        if (!$installed || empty($certPem)) {
            // Prüfe Fallback auf Dateisystem falls in storage/ssl hinterlegt
            $certFile = $this->storageDir . '/cert.pem';
            if (file_exists($certFile)) {
                $filePem = (string) file_get_contents($certFile);
                if (!empty($filePem)) {
                    $certPem = $filePem;
                    $installed = true;
                }
            }
        }

        if (!$installed || empty($certPem)) {
            return new SslCertificateDetailsDto(installed: false);
        }

        $parsed = @openssl_x509_parse($certPem, true);
        if ($parsed === false || !is_array($parsed)) {
            return new SslCertificateDetailsDto(installed: false);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $nowTimestamp = $now->getTimestamp();

        $validFromTs = (int) ($parsed['validFrom_time_t'] ?? 0);
        $validToTs = (int) ($parsed['validTo_time_t'] ?? 0);

        $validFrom = $validFromTs > 0 ? (new DateTimeImmutable('@' . $validFromTs))->setTimezone($this->utc) : null;
        $validUntil = $validToTs > 0 ? (new DateTimeImmutable('@' . $validToTs))->setTimezone($this->utc) : null;

        $isExpired = $validToTs > 0 && $nowTimestamp > $validToTs;
        $daysRemaining = $validToTs > 0 ? (int) floor(($validToTs - $nowTimestamp) / 86400) : 0;
        if ($daysRemaining < 0) {
            $daysRemaining = 0;
        }

        $commonName = (string) ($parsed['subject']['CN'] ?? $parsed['subject']['commonName'] ?? '');
        $organization = (string) ($parsed['subject']['O'] ?? $parsed['subject']['organizationName'] ?? '');
        $issuerCn = (string) ($parsed['issuer']['CN'] ?? $parsed['issuer']['commonName'] ?? '');
        $issuerOrg = (string) ($parsed['issuer']['O'] ?? $parsed['issuer']['organizationName'] ?? '');

        // SANs (Subject Alternative Names) parsen
        $sans = [];
        $sanString = (string) ($parsed['extensions']['subjectAltName'] ?? '');
        if ($sanString !== '') {
            $parts = explode(',', $sanString);
            foreach ($parts as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $sans[] = $trimmed;
                }
            }
        }

        // Schlüsseldetails ermitteln
        $keyType = null;
        $keyBits = null;
        $pubKeyRes = @openssl_pkey_get_public($certPem);
        if ($pubKeyRes !== false) {
            $details = openssl_pkey_get_details($pubKeyRes);
            if (is_array($details)) {
                $keyBits = (int) ($details['bits'] ?? 0);
                $typeConst = (int) ($details['type'] ?? -1);
                $keyType = match ($typeConst) {
                    OPENSSL_KEYTYPE_RSA => 'RSA',
                    OPENSSL_KEYTYPE_DSA => 'DSA',
                    OPENSSL_KEYTYPE_DH  => 'DH',
                    OPENSSL_KEYTYPE_EC  => 'EC (Elliptic Curve)',
                    default             => 'Unbekannt',
                };
            }
        }

        $fingerprint = @openssl_x509_fingerprint($certPem, 'sha256');
        $hasChain = !empty($this->repository->get('ssl.chain_pem')) || file_exists($this->storageDir . '/chain.pem');

        return new SslCertificateDetailsDto(
            installed:          true,
            commonName:         $commonName !== '' ? $commonName : null,
            organization:       $organization !== '' ? $organization : null,
            issuerCommonName:   $issuerCn !== '' ? $issuerCn : null,
            issuerOrganization: $issuerOrg !== '' ? $issuerOrg : null,
            validFrom:          $validFrom,
            validUntil:         $validUntil,
            daysRemaining:      $daysRemaining,
            isExpired:          $isExpired,
            sans:               $sans,
            serialNumber:       isset($parsed['serialNumberHex']) ? (string) $parsed['serialNumberHex'] : (string) ($parsed['serialNumber'] ?? null),
            signatureAlgorithm: (string) ($parsed['signatureTypeLN'] ?? $parsed['signatureTypeSN'] ?? null),
            keyType:            $keyType,
            keyBits:            $keyBits > 0 ? $keyBits : null,
            fingerprintSha256:  $fingerprint !== false ? strtoupper((string) $fingerprint) : null,
            hasChain:           $hasChain,
        );
    }

    public function getSettings(): SslSettingsDto
    {
        $forceHttps = $this->repository->get('ssl.force_https', '0') === '1';
        $hstsEnabled = $this->repository->get('ssl.hsts_enabled', '1') === '1';
        $hstsMaxAge = (int) $this->repository->get('ssl.hsts_max_age', '31536000');
        $hstsIncludeSubdomains = $this->repository->get('ssl.hsts_include_subdomains', '1') === '1';
        $hstsPreload = $this->repository->get('ssl.hsts_preload', '0') === '1';

        $details = $this->getCertificateDetails();

        return new SslSettingsDto(
            forceHttps:            $forceHttps,
            hstsEnabled:           $hstsEnabled,
            hstsMaxAge:            $hstsMaxAge,
            hstsIncludeSubdomains: $hstsIncludeSubdomains,
            hstsPreload:           $hstsPreload,
            certificateDetails:    $details,
        );
    }

    public function isForceHttpsEnabled(): bool
    {
        return $this->repository->get('ssl.force_https', '0') === '1';
    }

    // =========================================================================
    // 2. KRYPTOGRAFISCHE VALIDIERUNG, ZERTIFIKATS-INSTALLATION & HSTS-PFLEGE
    // =========================================================================

    /**
     * @return array{certPem: string, keyPem: string, chainPem: ?string, metadata: array<string, mixed>}
     */
    public function validateAndExtractCertificate(SaveSslCertificateDto $dto): array
    {
        $certPem = trim($dto->certificatePem);
        $keyPem = trim($dto->privateKeyPem);
        $chainPem = $dto->chainPem !== null ? trim($dto->chainPem) : null;
        if ($chainPem === '') {
            $chainPem = null;
        }

        // 1. Zertifikat-Format prüfen
        if (!str_contains($certPem, '-----BEGIN CERTIFICATE-----') || !str_contains($certPem, '-----END CERTIFICATE-----')) {
            throw new ValidationException('Das Zertifikat entspricht keinem gültigen PEM-Format (erwartet: -----BEGIN CERTIFICATE-----).');
        }

        $parsed = @openssl_x509_parse($certPem, true);
        if ($parsed === false || !is_array($parsed)) {
            throw new ValidationException('Das SSL/TLS-Zertifikat konnte nicht geparst werden. Bitte überprüfe die Zertifikatsdaten.');
        }

        // 2. Privaten Schlüssel prüfen
        if (!str_contains($keyPem, '-----BEGIN') || !str_contains($keyPem, 'PRIVATE KEY-----')) {
            throw new ValidationException('Der private Schlüssel entspricht keinem gültigen PEM-Format (erwartet: -----BEGIN ... PRIVATE KEY-----).');
        }

        $passphrase = $dto->passphrase ?? '';
        $pkey = @openssl_pkey_get_private($keyPem, $passphrase);
        if ($pkey === false) {
            if ($passphrase !== '') {
                throw new ValidationException('Die Passphrase für den privaten Schlüssel ist ungültig oder der Schlüssel ist beschädigt.');
            }
            throw new ValidationException('Der private Schlüssel konnte nicht geladen werden. Ist er eventuell passwortgeschützt?');
        }

        // Unverschlüsselten Key PEM exportieren falls er durch Passphrase entschlüsselt wurde
        $unencryptedKeyPem = $keyPem;
        if ($passphrase !== '') {
            $exported = '';
            if (openssl_pkey_export($pkey, $exported)) {
                $unencryptedKeyPem = trim($exported);
            }
        }

        // 3. Schlüsselpaar-Kombination prüfen (Gehört der private Schlüssel zum Zertifikat?)
        $matches = @openssl_x509_check_private_key($certPem, $pkey);
        if (!$matches) {
            throw new ValidationException('Der angegebene private Schlüssel passt kryptografisch nicht zu diesem SSL/TLS-Zertifikat.');
        }

        // 4. Gültigkeitsdauer prüfen (Ablauf UND Gültigkeitsbeginn inkl. 5 Min. Clock-Skew, LOW-08)
        $validFromTs = (int) ($parsed['validFrom_time_t'] ?? 0);
        $validToTs = (int) ($parsed['validTo_time_t'] ?? 0);
        $nowTs = $this->clock->now()->getTimestamp();
        $validFromCheckTs = max($nowTs, time());
        if ($validFromTs > 0 && ($validFromCheckTs + 300) < $validFromTs) {
            $notBeforeDate = (new DateTimeImmutable('@' . $validFromTs))->setTimezone($this->utc)->format('d.m.Y H:i:s T');
            throw new ValidationException("Das Zertifikat ist noch nicht gültig (gültig ab {$notBeforeDate}).");
        }
        if ($validToTs > 0 && $nowTs > $validToTs) {
            $expiryDate = (new DateTimeImmutable('@' . $validToTs))->setTimezone($this->utc)->format('d.m.Y H:i:s T');
            throw new ValidationException("Das Zertifikat ist ungültig: Es ist bereits am {$expiryDate} abgelaufen.");
        }

        // 4b. Kryptografische Mindeststärke prüfen (RSA/DSA >= 2048 Bit, EC >= 256 Bit, keine SHA1/MD5-Signaturen)
        $sigAlg = strtolower((string) ($parsed['signatureTypeLN'] ?? $parsed['signatureTypeSN'] ?? ''));
        if (str_contains($sigAlg, 'sha1') || str_contains($sigAlg, 'md5')) {
            throw new ValidationException('Unsicherer Signaturalgorithmus im Zertifikat erkannt (SHA-1/MD5 nicht zulässig; mindestens SHA-256 erforderlich).');
        }
        $keyDetails = @openssl_pkey_get_details($pkey);
        if (is_array($keyDetails)) {
            $bits = (int) ($keyDetails['bits'] ?? 0);
            $type = (int) ($keyDetails['type'] ?? -1);
            if ($type === OPENSSL_KEYTYPE_EC && $bits < 256) {
                throw new ValidationException("Zu schwacher Elliptic-Curve-Schlüssel ({$bits} Bit; mindestens 256 Bit erforderlich).");
            }
            if (in_array($type, [OPENSSL_KEYTYPE_RSA, OPENSSL_KEYTYPE_DSA], true) && $bits < 2048) {
                throw new ValidationException("Zu schwacher RSA/DSA-Schlüssel ({$bits} Bit; mindestens 2048 Bit erforderlich).");
            }
        }

        // 5. Optionale Zertifikatskette kryptografisch per openssl_x509_parse() prüfen (LOW-08)
        if ($chainPem !== null) {
            if (!preg_match_all('/-----BEGIN CERTIFICATE-----[\s\S]+?-----END CERTIFICATE-----/', $chainPem, $chainBlocks) || $chainBlocks[0] === []) {
                throw new ValidationException('Die Zertifikatskette (Chain/Intermediate) muss im gültigen PEM-Format vorliegen.');
            }
            foreach ($chainBlocks[0] as $block) {
                $parsedChain = @openssl_x509_parse($block);
                if ($parsedChain === false) {
                    throw new ValidationException('Mindestens ein Zertifikat in der Zertifikatskette (Chain/Intermediate) ist ungültig.');
                }
            }
        }

        $commonName = (string) ($parsed['subject']['CN'] ?? $parsed['subject']['commonName'] ?? '');
        $issuerCn = (string) ($parsed['issuer']['CN'] ?? $parsed['issuer']['commonName'] ?? '');
        $validUntilStr = $validToTs > 0 ? (new DateTimeImmutable('@' . $validToTs))->setTimezone($this->utc)->format('Y-m-d H:i:s') : null;
        $fingerprint = @openssl_x509_fingerprint($certPem, 'sha256');

        return [
            'certPem'  => $certPem,
            'keyPem'   => $unencryptedKeyPem,
            'chainPem' => $chainPem,
            'metadata' => [
                'common_name' => $commonName,
                'issuer'      => $issuerCn,
                'valid_until' => $validUntilStr,
                'fingerprint' => $fingerprint !== false ? strtoupper((string) $fingerprint) : null,
            ],
        ];
    }

    public function saveCertificate(
        SaveSslCertificateDto $dto,
        int $actorUserId,
        string $ipAddress,
        string $userAgent
    ): SslCertificateDetailsDto {
        $validated = $this->validateAndExtractCertificate($dto);

        $certPem  = $validated['certPem'];
        $keyPem   = $validated['keyPem'];
        $chainPem = $validated['chainPem'];
        $metadata = $validated['metadata'];

        $now = $this->clock->now()->setTimezone($this->utc);

        // Privaten Schlüssel vor DB-Speicherung mit AES-256-GCM verschlüsseln
        $encryptedKey = Crypto::encrypt($keyPem);

        $this->pdo->beginTransaction();
        try {
            // In Datenbank speichern
            $this->repository->saveCertificateData(
                certPem:         $certPem,
                encryptedKeyPem: $encryptedKey,
                chainPem:        $chainPem,
                metadata:        $metadata,
                nowUtc:          $now
            );

            // Revisionssicherer Audit-Log (OHNE privaten Schlüssel!)
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'ssl_certificate_installed',
                oldValues:   null,
                newValues:   [
                    'common_name' => $metadata['common_name'] ?? null,
                    'issuer'      => $metadata['issuer'] ?? null,
                    'valid_until' => $metadata['valid_until'] ?? null,
                    'fingerprint' => $metadata['fingerprint'] ?? null,
                    'has_chain'   => $chainPem !== null,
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

        // Dateien im Dateisystem ablegen (0600 für Private Key)
        $this->writeCertificateFiles($certPem, $keyPem, $chainPem);

        return $this->getCertificateDetails();
    }

    public function removeCertificate(
        int $actorUserId,
        string $ipAddress,
        string $userAgent
    ): void {
        $current = $this->getCertificateDetails();
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->repository->deleteCertificateData($now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'ssl_certificate_removed',
                oldValues:   [
                    'common_name' => $current->commonName,
                    'valid_until' => $current->validUntil?->format('Y-m-d H:i:s'),
                    'fingerprint' => $current->fingerprintSha256,
                ],
                newValues:   [
                    'installed'   => false,
                    'force_https' => false,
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

        // Dateien im Dateisystem entfernen
        $this->deleteCertificateFiles();
    }

    public function saveEnforcementSettings(
        SaveHttpsEnforcementDto $dto,
        int $actorUserId,
        string $ipAddress,
        string $userAgent
    ): SslSettingsDto {
        if ($dto->hstsMaxAge < 0 || $dto->hstsMaxAge > 63072000) {
            throw new ValidationException('Die HSTS max-age muss zwischen 0 und 63.072.000 Sekunden (2 Jahre) liegen.');
        }

        $installed = $this->repository->get('ssl.certificate_installed', '0') === '1';

        // Sicherheitsprüfung: HTTPS-Erzwingung darf nur aktiviert werden, wenn ein Zertifikat vorhanden ist
        if ($dto->forceHttps && !$installed) {
            throw new ValidationException('HTTPS kann nicht erzwungen werden, solange kein gültiges SSL/TLS-Zertifikat hinterlegt ist. Bitte binde zuerst ein Zertifikat ein.');
        }

        $oldSettings = $this->getSettings();
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->repository->saveEnforcementSettings(
                forceHttps:            $dto->forceHttps,
                hstsEnabled:           $dto->hstsEnabled,
                hstsMaxAge:            $dto->hstsMaxAge,
                hstsIncludeSubdomains: $dto->hstsIncludeSubdomains,
                hstsPreload:           $dto->hstsPreload,
                nowUtc:                $now
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'ssl_https_settings_updated',
                oldValues:   [
                    'force_https'              => $oldSettings->forceHttps,
                    'hsts_enabled'             => $oldSettings->hstsEnabled,
                    'hsts_max_age'             => $oldSettings->hstsMaxAge,
                    'hsts_include_subdomains'  => $oldSettings->hstsIncludeSubdomains,
                    'hsts_preload'             => $oldSettings->hstsPreload,
                ],
                newValues:   [
                    'force_https'              => $dto->forceHttps,
                    'hsts_enabled'             => $dto->hstsEnabled,
                    'hsts_max_age'             => $dto->hstsMaxAge,
                    'hsts_include_subdomains'  => $dto->hstsIncludeSubdomains,
                    'hsts_preload'             => $dto->hstsPreload,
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

        return $this->getSettings();
    }

    private function writeCertificateFiles(string $certPem, string $keyPem, ?string $chainPem): void
    {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0700, true);
        }

        if (is_link($this->storageDir) || !is_writable($this->storageDir)) {
            return;
        }

        $certPath = $this->storageDir . '/cert.pem';
        $keyPath  = $this->storageDir . '/privkey.pem';
        $chainPath = $this->storageDir . '/chain.pem';
        $fullchainPath = $this->storageDir . '/fullchain.pem';

        foreach ([$certPath, $keyPath, $chainPath, $fullchainPath] as $targetPath) {
            if (is_link($targetPath)) {
                throw new \RuntimeException('SSL-Zieldatei darf kein Symlink sein.');
            }
        }

        file_put_contents($certPath, $certPem . "\n");
        @chmod($certPath, 0644);

        // SA-AUD-L04: Privaten Schlüssel atomar mit umask(0077) + fopen('xb') + rename() schreiben
        // (keine TOCTOU-Phase mit Standardrechten und kein unsicherer file_put_contents-Fallback)
        $tmpKeyPath = $keyPath . '.tmp.' . bin2hex(random_bytes(8));
        $oldUmask = umask(0077);
        try {
            $fh = @fopen($tmpKeyPath, 'xb');
            if ($fh === false) {
                throw new \RuntimeException('Temporäre Schlüsseldatei konnte nicht sicher angelegt werden.');
            }
            try {
                $payload = $keyPem . "\n";
                $written = fwrite($fh, $payload);
                fflush($fh);
            } finally {
                fclose($fh);
            }
            if ($written === false || $written !== strlen($keyPem) + 1) {
                @unlink($tmpKeyPath);
                throw new \RuntimeException('Privater Schlüssel konnte nicht vollständig geschrieben werden.');
            }
            @chmod($tmpKeyPath, 0600);
            if (!@rename($tmpKeyPath, $keyPath)) {
                @unlink($tmpKeyPath);
                throw new \RuntimeException('Privater Schlüssel konnte nicht atomar verschoben werden.');
            }
        } finally {
            umask($oldUmask);
        }

        if ($chainPem !== null && trim($chainPem) !== '') {
            file_put_contents($chainPath, $chainPem . "\n");
            @chmod($chainPath, 0644);

            $fullchain = rtrim($certPem) . "\n" . ltrim($chainPem) . "\n";
            file_put_contents($fullchainPath, $fullchain);
            @chmod($fullchainPath, 0644);
        } else {
            if (file_exists($chainPath)) {
                @unlink($chainPath);
            }
            file_put_contents($fullchainPath, $certPem . "\n");
            @chmod($fullchainPath, 0644);
        }
    }

    private function deleteCertificateFiles(): void
    {
        $files = [
            $this->storageDir . '/cert.pem',
            $this->storageDir . '/privkey.pem',
            $this->storageDir . '/chain.pem',
            $this->storageDir . '/fullchain.pem',
        ];

        foreach ($files as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
    }
}
