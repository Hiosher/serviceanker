<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RenderedEmailTemplateDto;
use App\DTOs\SaveEmailNotificationTemplateDto;
use App\Enums\SystemEmailTemplate;
use App\Exceptions\ValidationException;
use App\Models\EmailNotificationTemplate;
use App\Repositories\EmailNotificationTemplateRepository;
use App\Repositories\ServiceCenterRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für bearbeitbare System-E-Mail-Vorlagen (F-068).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Löst Vorlagen mehrstufig auf: Service-Center-Override -> Globale Vorlage -> Systemstandard.
 * - Unterstützt `{platzhalter}`, optionale Bedingungsblöcke `{#key}...{/key}` sowie den
 *   dynamischen `{signature}`-Platzhalter (Service-Center-Signatur + globaler Disclaimer).
 * - Pflicht-Benachrichtigungen (`isMandatory()`, z. B. `auth.password_reset`) können niemals
 *   deaktiviert werden (weder über die UI noch über direkte Service-Aufrufe).
 * - Transaktionshoheit (Architekturregel 5) und lückenloser Append-Only Audit-Trail (Architekturregel 7).
 */
final readonly class EmailTemplateService
{
    public function __construct(
        private EmailNotificationTemplateRepository $repository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private PDO $pdo,
        private ?MailAdministrationService $mailAdminService = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?SystemModuleService $moduleService = null,
    ) {}

    /**
     * Rendert eine System-E-Mail-Vorlage für das angegebene Ereignis und optionale Service-Center.
     *
     * @param array<string, string|int|float|bool|null> $variables
     */
    public function renderTemplate(
        SystemEmailTemplate $template,
        array $variables,
        ?int $serviceCenterId = null,
    ): RenderedEmailTemplateDto {
        $resolved = $this->resolveEffectiveTemplate($template, $serviceCenterId);

        if (!$resolved['isActive'] && !$template->isMandatory()) {
            return new RenderedEmailTemplateDto(
                shouldSend:              false,
                subject:                 '',
                bodyText:                '',
                isCustomized:            $resolved['isCustomized'],
                resolvedServiceCenterId: $resolved['resolvedServiceCenterId'],
            );
        }

        $vars = $variables;
        if (!array_key_exists('signature', $vars)) {
            $vars['signature'] = $this->resolveSignatureText($template, $serviceCenterId);
        }

        $subject = trim(self::interpolate($resolved['subjectTemplate'], $vars));
        $body    = trim(self::interpolate($resolved['bodyTemplate'], $vars));

        return new RenderedEmailTemplateDto(
            shouldSend:              true,
            subject:                 $subject,
            bodyText:                $body,
            isCustomized:            $resolved['isCustomized'],
            resolvedServiceCenterId: $resolved['resolvedServiceCenterId'],
        );
    }

    /**
     * Ermittelt die effektive Vorlage inkl. Herkunftsmetadaten für die Übersicht und den Editor.
     *
     * @return array{
     *     template: SystemEmailTemplate,
     *     subjectTemplate: string,
     *     bodyTemplate: string,
     *     isActive: bool,
     *     isCustomized: bool,
     *     hasDirectRecord: bool,
     *     source: 'center_override'|'global_custom'|'system_default',
     *     resolvedServiceCenterId: ?int,
     *     record: ?EmailNotificationTemplate
     * }
     */
    public function resolveEffectiveTemplate(
        SystemEmailTemplate $template,
        ?int $serviceCenterId = null,
    ): array {
        $effectiveScId = ($serviceCenterId !== null && $serviceCenterId > 0 && $template->supportsServiceCenterOverride())
            ? $serviceCenterId
            : null;

        try {
            if ($effectiveScId !== null) {
                $centerRecord = $this->repository->findByKeyAndScope($template, $effectiveScId);
                if ($centerRecord !== null) {
                    return [
                        'template'                => $template,
                        'subjectTemplate'         => $centerRecord->subjectTemplate,
                        'bodyTemplate'            => $centerRecord->bodyTemplate,
                        'isActive'                => $template->isMandatory() ? true : $centerRecord->isActive,
                        'isCustomized'            => true,
                        'hasDirectRecord'         => true,
                        'source'                  => 'center_override',
                        'resolvedServiceCenterId' => $effectiveScId,
                        'record'                  => $centerRecord,
                    ];
                }
            }

            $globalRecord = $this->repository->findByKeyAndScope($template, null);
            if ($globalRecord !== null) {
                return [
                    'template'                => $template,
                    'subjectTemplate'         => $globalRecord->subjectTemplate,
                    'bodyTemplate'            => $globalRecord->bodyTemplate,
                    'isActive'                => $template->isMandatory() ? true : $globalRecord->isActive,
                    'isCustomized'            => true,
                    'hasDirectRecord'         => $effectiveScId === null,
                    'source'                  => 'global_custom',
                    'resolvedServiceCenterId' => null,
                    'record'                  => $globalRecord,
                ];
            }
        } catch (Throwable) {
            // Bei isolierten Unit-Tests oder noch nicht migrierter Tabelle auf Systemstandard zurückfallen
        }

        return [
            'template'                => $template,
            'subjectTemplate'         => $template->defaultSubject(),
            'bodyTemplate'            => $template->defaultBody(),
            'isActive'                => true,
            'isCustomized'            => false,
            'hasDirectRecord'         => false,
            'source'                  => 'system_default',
            'resolvedServiceCenterId' => null,
            'record'                  => null,
        ];
    }

    /**
     * Liefert die nach Kategorien gruppierte Vorlagenübersicht für einen Scope (Global oder Service-Center).
     *
     * @return array<string, array{
     *     categoryKey: string,
     *     categoryLabel: string,
     *     items: list<array<string, mixed>>
     * }>
     */
    public function getTemplatesOverview(?int $serviceCenterId = null, bool $onlyEnabledModules = true): array
    {
        $allRecords = [];
        try {
            foreach ($this->repository->findAll() as $rec) {
                $allRecords[$rec->scopeKey] = $rec;
            }
        } catch (Throwable) {
            // Fallback auf leere Map bei fehlender Tabelle
        }

        $grouped = [];
        foreach (SystemEmailTemplate::cases() as $case) {
            if ($onlyEnabledModules && !$this->isModuleEnabledForTemplate($case)) {
                continue;
            }

            if ($serviceCenterId !== null && !$case->supportsServiceCenterOverride()) {
                continue;
            }

            $centerKey    = $serviceCenterId !== null
                ? EmailNotificationTemplateRepository::buildScopeKey($case, $serviceCenterId)
                : null;
            $globalKey    = EmailNotificationTemplateRepository::buildScopeKey($case, null);
            $centerRecord = $centerKey !== null ? ($allRecords[$centerKey] ?? null) : null;
            $globalRecord = $allRecords[$globalKey] ?? null;

            if ($centerRecord !== null) {
                $effective = [
                    'subjectTemplate' => $centerRecord->subjectTemplate,
                    'bodyTemplate'    => $centerRecord->bodyTemplate,
                    'isActive'        => $case->isMandatory() ? true : $centerRecord->isActive,
                    'source'          => 'center_override',
                    'hasDirectRecord' => true,
                    'record'          => $centerRecord,
                ];
            } elseif ($globalRecord !== null) {
                $effective = [
                    'subjectTemplate' => $globalRecord->subjectTemplate,
                    'bodyTemplate'    => $globalRecord->bodyTemplate,
                    'isActive'        => $case->isMandatory() ? true : $globalRecord->isActive,
                    'source'          => 'global_custom',
                    'hasDirectRecord' => $serviceCenterId === null,
                    'record'          => $globalRecord,
                ];
            } else {
                $effective = [
                    'subjectTemplate' => $case->defaultSubject(),
                    'bodyTemplate'    => $case->defaultBody(),
                    'isActive'        => true,
                    'source'          => 'system_default',
                    'hasDirectRecord' => false,
                    'record'          => null,
                ];
            }

            $catKey = $case->categoryKey();
            if (!isset($grouped[$catKey])) {
                $grouped[$catKey] = [
                    'categoryKey'   => $catKey,
                    'categoryLabel' => $case->categoryLabel(),
                    'items'         => [],
                ];
            }

            $grouped[$catKey]['items'][] = [
                'template'        => $case,
                'subjectTemplate' => $effective['subjectTemplate'],
                'bodyTemplate'    => $effective['bodyTemplate'],
                'isActive'        => $effective['isActive'],
                'source'          => $effective['source'],
                'hasDirectRecord' => $effective['hasDirectRecord'],
                'record'          => $effective['record'],
            ];
        }

        return $grouped;
    }

    public function saveTemplate(
        SaveEmailNotificationTemplateDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): EmailNotificationTemplate {
        $subject = trim($dto->subjectTemplate);
        $body    = trim($dto->bodyTemplate);

        if ($subject === '') {
            throw new ValidationException('Der Betreff der E-Mail-Vorlage darf nicht leer sein.');
        }

        $subjectLength = function_exists('mb_strlen') ? mb_strlen($subject) : strlen($subject);
        if ($subjectLength > 255) {
            throw new ValidationException('Der Betreff der E-Mail-Vorlage darf maximal 255 Zeichen lang sein.');
        }

        if ($body === '') {
            throw new ValidationException('Der Textkörper der E-Mail-Vorlage darf nicht leer sein.');
        }

        if ($dto->serviceCenterId !== null) {
            if (!$dto->templateKey->supportsServiceCenterOverride()) {
                throw new ValidationException("Für die Vorlage '{$dto->templateKey->label()}' sind keine Service-Center-Überschreibungen zulässig.");
            }
            if ($this->serviceCenterRepository !== null && $this->serviceCenterRepository->findById($dto->serviceCenterId) === null) {
                throw new ValidationException("Das angegebene Service-Center (ID {$dto->serviceCenterId}) existiert nicht.");
            }
        }

        // Pflicht-Benachrichtigungen (z. B. Kennwort-Reset) bleiben immer aktiv
        $effectiveIsActive = $dto->templateKey->isMandatory() ? true : $dto->isActive;

        $normalizedDto = new SaveEmailNotificationTemplateDto(
            templateKey:     $dto->templateKey,
            serviceCenterId: $dto->serviceCenterId,
            subjectTemplate: $subject,
            bodyTemplate:    $body,
            isActive:        $effectiveIsActive,
        );

        $existing  = $this->repository->findByKeyAndScope($dto->templateKey, $dto->serviceCenterId);
        $oldValues = $existing?->toArray();

        $this->pdo->beginTransaction();
        try {
            $nowUtc = $this->clock->now();
            $saved  = $this->repository->save($normalizedDto, $actorUserId, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'email_notification_template',
                entityId:    $saved->id,
                action:      $existing !== null ? 'updated' : 'created',
                oldValues:   $oldValues,
                newValues:   $saved->toArray(),
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $saved;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function resetTemplate(
        SystemEmailTemplate $templateKey,
        ?int $serviceCenterId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): bool {
        $existing = $this->repository->findByKeyAndScope($templateKey, $serviceCenterId);
        if ($existing === null) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $deleted = $this->repository->deleteByKeyAndScope($templateKey, $serviceCenterId);

            if ($deleted) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'email_notification_template',
                    entityId:    $existing->id,
                    action:      'reset',
                    oldValues:   $existing->toArray(),
                    newValues:   [
                        'template_key'      => $templateKey->value,
                        'service_center_id' => $serviceCenterId,
                        'fallback'          => $serviceCenterId !== null ? 'global' : 'system_default',
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
            }

            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ersetzt Bedingungsblöcke `{#key}...{/key}` sowie Platzhalter `{key}`.
     *
     * @param array<string, string|int|float|bool|null> $variables
     */
    public static function interpolate(string $template, array $variables): string
    {
        // Zeilenumbrüche normalisieren, damit Block-Entfernung keine Doppel-Leerzeilen hinterlässt
        $result = str_replace(["\r\n", "\r"], "\n", $template);

        // 1. Optionale Bedingungsblöcke {#key}...{/key} auswerten
        $result = (string) preg_replace_callback(
            '/^[ \t]*\{#([a-zA-Z0-9_]+)\}[ \t]*\n?(.*?)\n?[ \t]*\{\/\1\}[ \t]*(?:\n|$)/ms',
            static function (array $matches) use ($variables): string {
                $key   = $matches[1];
                $inner = $matches[2];
                $val   = $variables[$key] ?? null;

                $isTruthy = is_bool($val)
                    ? $val
                    : ($val !== null && trim((string) $val) !== '');

                if (!$isTruthy) {
                    return '';
                }

                return $inner . "\n";
            },
            $result
        );

        // Inline-Bedingungsblöcke {#key}...{/key} (falls nicht zeilenbasiert geschrieben)
        $result = (string) preg_replace_callback(
            '/\{#([a-zA-Z0-9_]+)\}(.*?)\{\/\1\}/s',
            static function (array $matches) use ($variables): string {
                $key   = $matches[1];
                $inner = $matches[2];
                $val   = $variables[$key] ?? null;

                $isTruthy = is_bool($val)
                    ? $val
                    : ($val !== null && trim((string) $val) !== '');

                return $isTruthy ? $inner : '';
            },
            $result
        );

        // 2. Einfache Platzhalter {key} ersetzen
        $replacements = [];
        foreach ($variables as $key => $value) {
            if (is_bool($value)) {
                $replacements['{' . $key . '}'] = $value ? '1' : '';
            } else {
                $replacements['{' . $key . '}'] = (string) ($value ?? '');
            }
        }

        if ($replacements !== []) {
            $result = strtr($result, $replacements);
        }

        // Übermäßige Leerzeilen (3+ in Folge) nach entfernten Blöcken bereinigen
        $result = (string) preg_replace("/\n{3,}/", "\n\n", $result);

        return $result;
    }

    private function resolveSignatureText(SystemEmailTemplate $template, ?int $serviceCenterId): string
    {
        if ($this->mailAdminService !== null) {
            try {
                if ($serviceCenterId !== null && $serviceCenterId > 0) {
                    $effective = $this->mailAdminService->resolveEffectiveSender($serviceCenterId);
                    $sig       = trim((string) ($effective['signatureText'] ?? ''));
                    if ($sig !== '') {
                        return $sig;
                    }
                } else {
                    $global = $this->mailAdminService->getGlobalSettings();
                    $sig    = trim((string) ($global->globalDisclaimerText ?? ''));
                    if ($sig !== '') {
                        return $sig;
                    }
                }
            } catch (Throwable) {
                // Fallback auf Standard-Fußzeile
            }
        }

        return $template->defaultSignatureFallback();
    }

    private function isModuleEnabledForTemplate(SystemEmailTemplate $template): bool
    {
        $requiredModule = $template->requiredModule();
        if ($requiredModule === null) {
            return true;
        }

        if ($this->moduleService !== null) {
            return $this->moduleService->isEnabled($requiredModule);
        }

        if (function_exists('is_module_enabled')) {
            return is_module_enabled($requiredModule);
        }

        return true;
    }
}
