<?php
declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

class SslSettingsRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `system_settings` WHERE `setting_key` = :key LIMIT 1");
        $stmt->execute([':key' => $key]);

        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? (string) $val : $default;
    }

    /**
     * @return array<string, string>
     */
    public function getAll(): array
    {
        $stmt = $this->pdo->query("SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` LIKE 'ssl.%'");
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
        return $results;
    }

    public function set(string $key, ?string $value, ?DateTimeImmutable $nowUtc = null): void
    {
        $now = $nowUtc ?? new DateTimeImmutable('now', $this->utc);
        $timestamp = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
        $checkStmt->execute([':key' => $key]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `system_settings`
                SET `setting_value` = :value,
                    `updated_at`    = :updated_at
                WHERE `setting_key` = :key
            ");
            $stmt->execute([
                ':value'      => $value,
                ':updated_at' => $timestamp,
                ':key'        => $key,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`)
            VALUES (:key, :value, :created_at, :updated_at)
        ");

        $stmt->execute([
            ':key'        => $key,
            ':value'      => $value,
            ':created_at' => $timestamp,
            ':updated_at' => $timestamp,
        ]);
    }

    public function delete(string $key): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `system_settings` WHERE `setting_key` = :key");
        $stmt->execute([':key' => $key]);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function saveCertificateData(
        string $certPem,
        string $encryptedKeyPem,
        ?string $chainPem,
        array $metadata = [],
        ?DateTimeImmutable $nowUtc = null
    ): void {
        $now = $nowUtc ?? new DateTimeImmutable('now', $this->utc);

        $this->set('ssl.certificate_installed', '1', $now);
        $this->set('ssl.certificate_pem', $certPem, $now);
        $this->set('ssl.private_key_pem', $encryptedKeyPem, $now);
        $this->set('ssl.chain_pem', $chainPem !== null && trim($chainPem) !== '' ? $chainPem : null, $now);

        if (isset($metadata['common_name'])) {
            $this->set('ssl.common_name', (string) $metadata['common_name'], $now);
        }
        if (isset($metadata['valid_until'])) {
            $this->set('ssl.valid_until', (string) $metadata['valid_until'], $now);
        }
        if (isset($metadata['issuer'])) {
            $this->set('ssl.issuer', (string) $metadata['issuer'], $now);
        }
        if (isset($metadata['fingerprint'])) {
            $this->set('ssl.fingerprint', (string) $metadata['fingerprint'], $now);
        }
    }

    public function deleteCertificateData(?DateTimeImmutable $nowUtc = null): void
    {
        $now = $nowUtc ?? new DateTimeImmutable('now', $this->utc);

        $this->set('ssl.certificate_installed', '0', $now);
        $this->set('ssl.certificate_pem', null, $now);
        $this->set('ssl.private_key_pem', null, $now);
        $this->set('ssl.chain_pem', null, $now);
        $this->set('ssl.common_name', null, $now);
        $this->set('ssl.valid_until', null, $now);
        $this->set('ssl.issuer', null, $now);
        $this->set('ssl.fingerprint', null, $now);

        // Wenn kein Zertifikat mehr vorhanden ist, HTTPS-Erzwingung automatisch deaktivieren
        $this->set('ssl.force_https', '0', $now);
    }

    public function saveEnforcementSettings(
        bool $forceHttps,
        bool $hstsEnabled,
        int $hstsMaxAge,
        bool $hstsIncludeSubdomains,
        bool $hstsPreload,
        ?DateTimeImmutable $nowUtc = null
    ): void {
        $now = $nowUtc ?? new DateTimeImmutable('now', $this->utc);

        $this->set('ssl.force_https', $forceHttps ? '1' : '0', $now);
        $this->set('ssl.hsts_enabled', $hstsEnabled ? '1' : '0', $now);
        $this->set('ssl.hsts_max_age', (string) $hstsMaxAge, $now);
        $this->set('ssl.hsts_include_subdomains', $hstsIncludeSubdomains ? '1' : '0', $now);
        $this->set('ssl.hsts_preload', $hstsPreload ? '1' : '0', $now);
    }
}
