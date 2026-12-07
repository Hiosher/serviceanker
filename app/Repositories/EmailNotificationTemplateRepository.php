<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveEmailNotificationTemplateDto;
use App\Enums\SystemEmailTemplate;
use App\Models\EmailNotificationTemplate;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class EmailNotificationTemplateRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public static function buildScopeKey(SystemEmailTemplate $templateKey, ?int $serviceCenterId, string $locale = 'de'): string
    {
        $normalizedLocale = trim($locale) !== '' ? trim($locale) : 'de';
        if ($serviceCenterId !== null && $serviceCenterId > 0) {
            return 'sc:' . $serviceCenterId . ':' . $templateKey->value . ':' . $normalizedLocale;
        }

        return 'global:' . $templateKey->value . ':' . $normalizedLocale;
    }

    public function findByScopeKey(string $scopeKey): ?EmailNotificationTemplate
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ent.*,
                u.first_name AS updated_by_first_name,
                u.last_name AS updated_by_last_name
            FROM `email_notification_templates` ent
            LEFT JOIN `users` u ON u.id = ent.updated_by_user_id
            WHERE ent.scope_key = :scope_key
            LIMIT 1
        ");
        $stmt->execute([':scope_key' => $scopeKey]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByKeyAndScope(SystemEmailTemplate $templateKey, ?int $serviceCenterId): ?EmailNotificationTemplate
    {
        return $this->findByKeyScopeAndLocale($templateKey, $serviceCenterId, 'de');
    }

    public function findByKeyScopeAndLocale(
        SystemEmailTemplate $templateKey,
        ?int $serviceCenterId,
        string $locale = 'de',
    ): ?EmailNotificationTemplate {
        return $this->findByScopeKey(self::buildScopeKey($templateKey, $serviceCenterId, $locale));
    }

    /**
     * @return list<EmailNotificationTemplate>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                ent.*,
                u.first_name AS updated_by_first_name,
                u.last_name AS updated_by_last_name
            FROM `email_notification_templates` ent
            LEFT JOIN `users` u ON u.id = ent.updated_by_user_id
            ORDER BY ent.template_key ASC, ent.service_center_id ASC, ent.locale ASC
        ");

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $hydrated = $this->hydrate($row);
            if ($hydrated !== null) {
                $items[] = $hydrated;
            }
        }

        return $items;
    }

    /**
     * @return list<EmailNotificationTemplate>
     */
    public function findByLocale(string $locale): array
    {
        $normalizedLocale = trim($locale) !== '' ? trim($locale) : 'de';

        $stmt = $this->pdo->prepare("
            SELECT
                ent.*,
                u.first_name AS updated_by_first_name,
                u.last_name AS updated_by_last_name
            FROM `email_notification_templates` ent
            LEFT JOIN `users` u ON u.id = ent.updated_by_user_id
            WHERE ent.locale = :locale
            ORDER BY ent.template_key ASC, ent.service_center_id ASC
        ");
        $stmt->execute([':locale' => $normalizedLocale]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $hydrated = $this->hydrate($row);
            if ($hydrated !== null) {
                $items[] = $hydrated;
            }
        }

        return $items;
    }

    public function save(
        SaveEmailNotificationTemplateDto $dto,
        ?int $updatedByUserId,
        DateTimeImmutable $nowUtc,
    ): EmailNotificationTemplate {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $locale    = trim($dto->locale) !== '' ? trim($dto->locale) : 'de';
        $scopeKey  = self::buildScopeKey($dto->templateKey, $dto->serviceCenterId, $locale);

        $existing = $this->findByKeyScopeAndLocale($dto->templateKey, $dto->serviceCenterId, $locale);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE `email_notification_templates`
                SET `locale`             = :locale,
                    `subject_template`   = :subject_template,
                    `body_template`      = :body_template,
                    `is_active`          = :is_active,
                    `updated_by_user_id` = :updated_by_user_id,
                    `updated_at`         = :updated_at
                WHERE `scope_key` = :scope_key
            ");
            $stmt->execute([
                ':locale'             => $locale,
                ':subject_template'   => $dto->subjectTemplate,
                ':body_template'      => $dto->bodyTemplate,
                ':is_active'          => $dto->isActive ? 1 : 0,
                ':updated_by_user_id' => $updatedByUserId,
                ':updated_at'         => $timestamp,
                ':scope_key'          => $scopeKey,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `email_notification_templates` (
                    `template_key`,
                    `service_center_id`,
                    `locale`,
                    `scope_key`,
                    `subject_template`,
                    `body_template`,
                    `is_active`,
                    `updated_by_user_id`,
                    `created_at`,
                    `updated_at`
                ) VALUES (
                    :template_key,
                    :service_center_id,
                    :locale,
                    :scope_key,
                    :subject_template,
                    :body_template,
                    :is_active,
                    :updated_by_user_id,
                    :created_at,
                    :updated_at
                )
            ");
            $stmt->execute([
                ':template_key'       => $dto->templateKey->value,
                ':service_center_id'  => $dto->serviceCenterId,
                ':locale'             => $locale,
                ':scope_key'          => $scopeKey,
                ':subject_template'   => $dto->subjectTemplate,
                ':body_template'      => $dto->bodyTemplate,
                ':is_active'          => $dto->isActive ? 1 : 0,
                ':updated_by_user_id' => $updatedByUserId,
                ':created_at'         => $timestamp,
                ':updated_at'         => $timestamp,
            ]);
        }

        $saved = $this->findByKeyScopeAndLocale($dto->templateKey, $dto->serviceCenterId, $locale);
        if ($saved === null) {
            throw new \RuntimeException("E-Mail-Vorlage '{$scopeKey}' konnte nach dem Speichern nicht geladen werden.");
        }

        return $saved;
    }

    public function deleteByKeyAndScope(SystemEmailTemplate $templateKey, ?int $serviceCenterId): bool
    {
        return $this->deleteByKeyScopeAndLocale($templateKey, $serviceCenterId, 'de');
    }

    public function deleteByKeyScopeAndLocale(
        SystemEmailTemplate $templateKey,
        ?int $serviceCenterId,
        string $locale = 'de',
    ): bool {
        $scopeKey = self::buildScopeKey($templateKey, $serviceCenterId, $locale);
        $stmt = $this->pdo->prepare("
            DELETE FROM `email_notification_templates`
            WHERE `scope_key` = :scope_key
        ");
        $stmt->execute([':scope_key' => $scopeKey]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ?EmailNotificationTemplate
    {
        $enum = SystemEmailTemplate::tryFrom((string) $row['template_key']);
        if ($enum === null) {
            return null;
        }

        $updatedByName = null;
        $first = trim((string) ($row['updated_by_first_name'] ?? ''));
        $last  = trim((string) ($row['updated_by_last_name'] ?? ''));
        if ($first !== '' || $last !== '') {
            $updatedByName = trim($first . ' ' . $last);
        }

        return new EmailNotificationTemplate(
            id:                (int) $row['id'],
            templateKey:       $enum,
            serviceCenterId:   $row['service_center_id'] !== null ? (int) $row['service_center_id'] : null,
            scopeKey:          (string) $row['scope_key'],
            subjectTemplate:   (string) $row['subject_template'],
            bodyTemplate:      (string) $row['body_template'],
            isActive:          (bool) $row['is_active'],
            updatedByUserId:   $row['updated_by_user_id'] !== null ? (int) $row['updated_by_user_id'] : null,
            createdAt:         new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:         new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            updatedByUserName: $updatedByName,
            locale:            isset($row['locale']) && trim((string) $row['locale']) !== '' ? trim((string) $row['locale']) : 'de',
        );
    }
}
