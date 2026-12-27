<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Translator;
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
 * Domänen-Service für mehrsprachige, bearbeitbare System-E-Mail-Vorlagen (F-068 / F-074).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - 4-stufige Auflösungskaskade (F-074 §5.2):
 *   1. Service-Center-Override + Ziel-Locale (`email_notification_templates`)
 *   2. Globaler Admin-Override + Ziel-Locale (`email_notification_templates`)
 *   3. Systemstandard aus `lang/{locale}/emails.php` via `SystemEmailTemplate::default*($locale)`
 *   4. Deterministischer Fallback entlang `LocaleRegistry::resolveFallbackChain($locale)` → `de`.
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
     * Rendert eine System-E-Mail-Vorlage für das angegebene Ereignis, Service-Center und die Zielsprache.
     *
     * @param array<string, string|int|float|bool|null> $variables
     */
    public function renderTemplate(
        SystemEmailTemplate $template,
        array $variables,
        ?int $serviceCenterId = null,
        ?string $locale = null,
    ): RenderedEmailTemplateDto {
        $resolved = $this->resolveEffectiveTemplate($template, $serviceCenterId, $locale);

        if (!$resolved['isActive'] && !$template->isMandatory()) {
            return new RenderedEmailTemplateDto(
                shouldSend:              false,
                subject:                 '',
                bodyText:                '',
                isCustomized:            $resolved['isCustomized'],
                resolvedServiceCenterId: $resolved['resolvedServiceCenterId'],
            );
        }

        $appName = BrandingService::resolveCurrentAppName();

        $vars = $variables;
        if (!array_key_exists('app_name', $vars)) {
            $vars['app_name'] = $appName;
        }
        if (!array_key_exists('signature', $vars)) {
            $vars['signature'] = $this->resolveSignatureText($template, $serviceCenterId, $resolved['resolvedLocale']);
        }

        $subjectTemplate = $resolved['subjectTemplate'];
        $bodyTemplate    = $resolved['bodyTemplate'];

        // Unmodifizierte System-Standardvorlagen übernehmen automatisch den White-Labeling-Portalnamen (F-116),
        // während manuell angepasste Datenbank-Vorlagen unangetastet bleiben.
        if (!$resolved['isCustomized'] && $appName !== BrandingService::DEFAULT_APP_NAME) {
            $subjectTemplate = str_replace(BrandingService::DEFAULT_APP_NAME, $appName, $subjectTemplate);
            $bodyTemplate    = str_replace(BrandingService::DEFAULT_APP_NAME, $appName, $bodyTemplate);
            if (is_string($vars['signature'] ?? null)) {
                $vars['signature'] = str_replace(BrandingService::DEFAULT_APP_NAME, $appName, $vars['signature']);
            }
        }

        $subject = trim(self::interpolate($subjectTemplate, $vars));
        $body    = trim(self::interpolate($bodyTemplate, $vars));

        return new RenderedEmailTemplateDto(
            shouldSend:              true,
            subject:                 $subject,
            bodyText:                $body,
            isCustomized:            $resolved['isCustomized'],
            resolvedServiceCenterId: $resolved['resolvedServiceCenterId'],
        );
    }

    /**
     * Ermittelt die effektive Vorlage inkl. Herkunfts- & Sprachmetadaten für Übersicht, Editor und Versand.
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
     *     requestedLocale: string,
     *     resolvedLocale: string,
     *     record: ?EmailNotificationTemplate
     * }
     */
    public function resolveEffectiveTemplate(
        SystemEmailTemplate $template,
        ?int $serviceCenterId = null,
        ?string $locale = null,
    ): array {
        $targetLocale  = $this->normalizeLocale($locale);
        $effectiveScId = ($serviceCenterId !== null && $serviceCenterId > 0 && $template->supportsServiceCenterOverride())
            ? $serviceCenterId
            : null;

        $fallbackChain = LocaleRegistry::resolveFallbackChain($targetLocale);
        if ($fallbackChain === []) {
            $fallbackChain = [$targetLocale];
        }

        foreach ($fallbackChain as $index => $candidateLocale) {
            $isPrimaryLocale = ($index === 0 && $candidateLocale === $targetLocale);

            try {
                // Stufe 1: Service-Center-Override + Ziel-Locale (bzw. Fallback-Locale)
                if ($effectiveScId !== null) {
                    $centerRecord = $this->findRepoRecord($template, $effectiveScId, $candidateLocale);
                    if ($centerRecord !== null) {
                        return [
                            'template'                => $template,
                            'subjectTemplate'         => $centerRecord->subjectTemplate,
                            'bodyTemplate'            => $centerRecord->bodyTemplate,
                            'isActive'                => $template->isMandatory() ? true : $centerRecord->isActive,
                            'isCustomized'            => true,
                            'hasDirectRecord'         => $isPrimaryLocale,
                            'source'                  => 'center_override',
                            'resolvedServiceCenterId' => $effectiveScId,
                            'requestedLocale'         => $targetLocale,
                            'resolvedLocale'          => $candidateLocale,
                            'record'                  => $centerRecord,
                        ];
                    }
                }

                // Stufe 2: Globaler Admin-Override + Ziel-Locale (bzw. Fallback-Locale)
                $globalRecord = $this->findRepoRecord($template, null, $candidateLocale);
                if ($globalRecord !== null) {
                    return [
                        'template'                => $template,
                        'subjectTemplate'         => $globalRecord->subjectTemplate,
                        'bodyTemplate'            => $globalRecord->bodyTemplate,
                        'isActive'                => $template->isMandatory() ? true : $globalRecord->isActive,
                        'isCustomized'            => true,
                        'hasDirectRecord'         => $isPrimaryLocale && $effectiveScId === null,
                        'source'                  => 'global_custom',
                        'resolvedServiceCenterId' => null,
                        'requestedLocale'         => $targetLocale,
                        'resolvedLocale'          => $candidateLocale,
                        'record'                  => $globalRecord,
                    ];
                }
            } catch (Throwable) {
                // Bei isolierten Unit-Tests oder noch nicht migrierter Tabelle auf Systemstandard zurückfallen
            }

            // Stufe 3 (Zielsprache) bzw. Stufe 4 (Fallback-Kette): Systemstandard aus lang/{locale}/emails.php
            if ($this->hasSystemDefaultForLocale($template, $candidateLocale)) {
                return [
                    'template'                => $template,
                    'subjectTemplate'         => $template->defaultSubject($candidateLocale),
                    'bodyTemplate'            => $template->defaultBody($candidateLocale),
                    'isActive'                => true,
                    'isCustomized'            => false,
                    'hasDirectRecord'         => false,
                    'source'                  => 'system_default',
                    'resolvedServiceCenterId' => null,
                    'requestedLocale'         => $targetLocale,
                    'resolvedLocale'          => $candidateLocale,
                    'record'                  => null,
                ];
            }
        }

        return [
            'template'                => $template,
            'subjectTemplate'         => $template->defaultSubject($targetLocale),
            'bodyTemplate'            => $template->defaultBody($targetLocale),
            'isActive'                => true,
            'isCustomized'            => false,
            'hasDirectRecord'         => false,
            'source'                  => 'system_default',
            'resolvedServiceCenterId' => null,
            'requestedLocale'         => $targetLocale,
            'resolvedLocale'          => LocaleRegistry::DEFAULT_FALLBACK_LOCALE,
            'record'                  => null,
        ];
    }

    /**
     * Liefert die nach Kategorien gruppierte Vorlagenübersicht für einen Scope (Global oder Service-Center)
     * und die gewählte Vorlagensprache.
     *
     * @return array<string, array{
     *     categoryKey: string,
     *     categoryLabel: string,
     *     items: list<array<string, mixed>>
     * }>
     */
    public function getTemplatesOverview(
        ?int $serviceCenterId = null,
        bool $onlyEnabledModules = true,
        ?string $locale = null,
    ): array {
        $targetLocale  = $this->normalizeLocale($locale);
        $fallbackChain = LocaleRegistry::resolveFallbackChain($targetLocale);
        if ($fallbackChain === []) {
            $fallbackChain = [$targetLocale];
        }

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

            $effective = null;
            foreach ($fallbackChain as $index => $candidateLocale) {
                $isPrimaryLocale = ($index === 0 && $candidateLocale === $targetLocale);
                $centerKey       = $serviceCenterId !== null
                    ? EmailNotificationTemplateRepository::buildScopeKey($case, $serviceCenterId, $candidateLocale)
                    : null;
                $globalKey       = EmailNotificationTemplateRepository::buildScopeKey($case, null, $candidateLocale);
                $centerRecord    = $centerKey !== null ? ($allRecords[$centerKey] ?? null) : null;
                $globalRecord    = $allRecords[$globalKey] ?? null;

                if ($centerRecord !== null) {
                    $effective = [
                        'subjectTemplate' => $centerRecord->subjectTemplate,
                        'bodyTemplate'    => $centerRecord->bodyTemplate,
                        'isActive'        => $case->isMandatory() ? true : $centerRecord->isActive,
                        'source'          => 'center_override',
                        'hasDirectRecord' => $isPrimaryLocale,
                        'requestedLocale' => $targetLocale,
                        'resolvedLocale'  => $candidateLocale,
                        'record'          => $centerRecord,
                    ];
                    break;
                }

                if ($globalRecord !== null) {
                    $effective = [
                        'subjectTemplate' => $globalRecord->subjectTemplate,
                        'bodyTemplate'    => $globalRecord->bodyTemplate,
                        'isActive'        => $case->isMandatory() ? true : $globalRecord->isActive,
                        'source'          => 'global_custom',
                        'hasDirectRecord' => $isPrimaryLocale && $serviceCenterId === null,
                        'requestedLocale' => $targetLocale,
                        'resolvedLocale'  => $candidateLocale,
                        'record'          => $globalRecord,
                    ];
                    break;
                }

                if ($this->hasSystemDefaultForLocale($case, $candidateLocale)) {
                    $effective = [
                        'subjectTemplate' => $case->defaultSubject($candidateLocale),
                        'bodyTemplate'    => $case->defaultBody($candidateLocale),
                        'isActive'        => true,
                        'source'          => 'system_default',
                        'hasDirectRecord' => false,
                        'requestedLocale' => $targetLocale,
                        'resolvedLocale'  => $candidateLocale,
                        'record'          => null,
                    ];
                    break;
                }
            }

            $effective ??= [
                'subjectTemplate' => $case->defaultSubject($targetLocale),
                'bodyTemplate'    => $case->defaultBody($targetLocale),
                'isActive'        => true,
                'source'          => 'system_default',
                'hasDirectRecord' => false,
                'requestedLocale' => $targetLocale,
                'resolvedLocale'  => LocaleRegistry::DEFAULT_FALLBACK_LOCALE,
                'record'          => null,
            ];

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
                'requestedLocale' => $effective['requestedLocale'],
                'resolvedLocale'  => $effective['resolvedLocale'],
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
        $locale  = trim($dto->locale) !== '' ? trim($dto->locale) : LocaleRegistry::DEFAULT_FALLBACK_LOCALE;

        if (!LocaleRegistry::isValidCode($locale) || !LocaleRegistry::has($locale)) {
            throw new ValidationException(Translator::trans('emails.admin.messages.validation_invalid_locale', [
                'locale' => $locale,
            ]));
        }

        if ($subject === '') {
            throw new ValidationException(Translator::trans('emails.admin.messages.validation_subject_empty'));
        }

        $subjectLength = function_exists('mb_strlen') ? mb_strlen($subject) : strlen($subject);
        if ($subjectLength > 255) {
            throw new ValidationException(Translator::trans('emails.admin.messages.validation_subject_too_long'));
        }

        if ($body === '') {
            throw new ValidationException(Translator::trans('emails.admin.messages.validation_body_empty'));
        }

        if ($dto->serviceCenterId !== null) {
            if (!$dto->templateKey->supportsServiceCenterOverride()) {
                throw new ValidationException(Translator::trans('emails.admin.messages.validation_sc_override_not_allowed', [
                    'template' => $dto->templateKey->label(),
                ]));
            }
            if ($this->serviceCenterRepository !== null && $this->serviceCenterRepository->findById($dto->serviceCenterId) === null) {
                throw new ValidationException(Translator::trans('emails.admin.messages.validation_sc_not_found', [
                    'id' => $dto->serviceCenterId,
                ]));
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
            locale:          $locale,
        );

        $existing  = $this->findRepoRecord($dto->templateKey, $dto->serviceCenterId, $locale);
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
        string $locale = LocaleRegistry::DEFAULT_FALLBACK_LOCALE,
    ): bool {
        $normalizedLocale = trim($locale) !== '' ? trim($locale) : LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
        $existing         = $this->findRepoRecord($templateKey, $serviceCenterId, $normalizedLocale);
        if ($existing === null) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $deleted = $this->deleteRepoRecord($templateKey, $serviceCenterId, $normalizedLocale);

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
                        'locale'            => $normalizedLocale,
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

    private function normalizeLocale(?string $locale): string
    {
        if ($locale !== null) {
            $clean = trim($locale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        return LocaleContext::current();
    }

    /**
     * Warum getrennte Delegation für `de`: Wahrung voller Rückwärtskompatibilität mit
     * bestehenden Mock-Repositories in Unit-Tests, die `findByKeyAndScope()` überschreiben.
     */
    private function findRepoRecord(
        SystemEmailTemplate $template,
        ?int $serviceCenterId,
        string $locale,
    ): ?EmailNotificationTemplate {
        if ($locale === LocaleRegistry::DEFAULT_FALLBACK_LOCALE) {
            return $this->repository->findByKeyAndScope($template, $serviceCenterId);
        }

        return $this->repository->findByKeyScopeAndLocale($template, $serviceCenterId, $locale);
    }

    private function deleteRepoRecord(
        SystemEmailTemplate $template,
        ?int $serviceCenterId,
        string $locale,
    ): bool {
        if ($locale === LocaleRegistry::DEFAULT_FALLBACK_LOCALE) {
            return $this->repository->deleteByKeyAndScope($template, $serviceCenterId);
        }

        return $this->repository->deleteByKeyScopeAndLocale($template, $serviceCenterId, $locale);
    }

    private function hasSystemDefaultForLocale(SystemEmailTemplate $template, string $locale): bool
    {
        $catalog = LocaleRegistry::loadDomain($locale, 'emails');
        $key     = str_replace('.', '_', $template->value);
        $entry   = $catalog['templates'][$key] ?? null;

        return is_array($entry)
            && is_string($entry['subject'] ?? null) && trim($entry['subject']) !== ''
            && is_string($entry['body'] ?? null) && trim($entry['body']) !== '';
    }

    private function resolveSignatureText(
        SystemEmailTemplate $template,
        ?int $serviceCenterId,
        ?string $locale = null,
    ): string {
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

        return $template->defaultSignatureFallback($locale);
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
