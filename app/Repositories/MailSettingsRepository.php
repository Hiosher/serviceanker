<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveGlobalMailSettingsDto;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MailSettingsRepository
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
        $stmt = $this->pdo->query("SELECT `setting_key`, `setting_value` FROM `system_settings`");
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
        return $results;
    }

    public function set(string $key, ?string $value, DateTimeImmutable $nowUtc): void
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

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

    public function loadGlobalMailSettings(): SaveGlobalMailSettingsDto
    {
        $all = $this->getAll();

        return new SaveGlobalMailSettingsDto(
            rateLimitWindowMinutes: isset($all['mail_rate_limit_window_minutes']) ? (int) $all['mail_rate_limit_window_minutes'] : 15,
            rateLimitMaxEmails:     isset($all['mail_rate_limit_max_emails']) ? (int) $all['mail_rate_limit_max_emails'] : 5,
            maxAttachmentSizeMb:    isset($all['mail_max_attachment_size_mb']) ? (int) $all['mail_max_attachment_size_mb'] : 10,
            globalDisclaimerHtml:   $all['mail_global_disclaimer_html'] ?? null,
            globalDisclaimerText:   $all['mail_global_disclaimer_text'] ?? null,
            fallbackSenderName:     !empty($all['mail_fallback_sender_name']) ? $all['mail_fallback_sender_name'] : 'ServiceAnker Service Desk',
            fallbackSenderEmail:    !empty($all['mail_fallback_sender_email']) ? $all['mail_fallback_sender_email'] : 'servicedesk@serviceanker.local',
            loopProtectionEnabled:  ($all['mail_loop_protection_enabled'] ?? '1') === '1',
            autoReplyEnabled:       ($all['mail_auto_reply_enabled'] ?? '1') === '1',
            quarantineRetentionDays: isset($all['mail_quarantine_retention_days']) ? max(1, (int) $all['mail_quarantine_retention_days']) : 30,
        );
    }

    public function persistGlobalMailSettings(SaveGlobalMailSettingsDto $dto, DateTimeImmutable $nowUtc): void
    {
        $this->set('mail_rate_limit_window_minutes', (string) $dto->rateLimitWindowMinutes, $nowUtc);
        $this->set('mail_rate_limit_max_emails', (string) $dto->rateLimitMaxEmails, $nowUtc);
        $this->set('mail_max_attachment_size_mb', (string) $dto->maxAttachmentSizeMb, $nowUtc);
        $this->set('mail_global_disclaimer_html', $dto->globalDisclaimerHtml ?? '', $nowUtc);
        $this->set('mail_global_disclaimer_text', $dto->globalDisclaimerText ?? '', $nowUtc);
        $this->set('mail_fallback_sender_name', $dto->fallbackSenderName, $nowUtc);
        $this->set('mail_fallback_sender_email', $dto->fallbackSenderEmail, $nowUtc);
        $this->set('mail_loop_protection_enabled', $dto->loopProtectionEnabled ? '1' : '0', $nowUtc);
        $this->set('mail_auto_reply_enabled', $dto->autoReplyEnabled ? '1' : '0', $nowUtc);
        $this->set('mail_quarantine_retention_days', (string) max(1, $dto->quarantineRetentionDays), $nowUtc);
    }
}
