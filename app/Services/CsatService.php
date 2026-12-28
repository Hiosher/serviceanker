<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatMetricsDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\DTOs\Csat\SubmitFeedbackDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\UserRole;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Enums\SystemEmailTemplate;
use App\Repositories\CsatRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Kernservice für Customer Satisfaction (CSAT) & Service-Feedback-Loop (F-008).
 * Kapselt die 4-stufige Kaskaden-Prüfung, Token-Generierung, Mail-Queueing,
 * Einmal-Validierung, Mandantentrennung für Teamleads und KPI-Berechnung.
 */
final readonly class CsatService
{
    public function __construct(
        private PDO $pdo,
        private CsatRepository $csatRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private ServiceCatalogRepository $serviceCatalogRepository,
        private UserRepository $userRepository,
        private SlaRepository $slaRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?LocaleService $localeService = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    public function getSettings(): CsatConfigurationDto
    {
        return $this->csatRepository->getCsatSettings();
    }

    /**
     * Speichert die globalen CSAT-Einstellungen revisionssicher in einer DB-Transaktion.
     *
     * @throws ValidationException
     */
    public function saveSettings(
        CsatConfigurationDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        if ($dto->tokenValidityDays < 1 || $dto->tokenValidityDays > 90) {
            throw new ValidationException('Die Gültigkeitsdauer des Einmal-Links muss zwischen 1 und 90 Tagen liegen.');
        }

        if ($dto->cooldownDays < 0 || $dto->cooldownDays > 365) {
            throw new ValidationException('Die Cooldown-Frist muss zwischen 0 und 365 Tagen liegen.');
        }

        if ($dto->defaultSampleRate < 1 || $dto->defaultSampleRate > 100) {
            throw new ValidationException('Die Stichprobenquote muss zwischen 1 und 100 % liegen.');
        }

        $oldSettings = $this->csatRepository->getCsatSettings();

        $this->pdo->beginTransaction();
        try {
            $this->csatRepository->saveCsatSettings($dto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'csat_settings_updated',
                oldValues:   [
                    'enabled'             => $oldSettings->enabled,
                    'token_validity_days' => $oldSettings->tokenValidityDays,
                    'cooldown_days'       => $oldSettings->cooldownDays,
                    'default_sample_rate' => $oldSettings->defaultSampleRate,
                ],
                newValues:   [
                    'enabled'             => $dto->enabled,
                    'token_validity_days' => $dto->tokenValidityDays,
                    'cooldown_days'       => $dto->cooldownDays,
                    'default_sample_rate' => $dto->defaultSampleRate,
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
    }

    /**
     * Führt die 4-stufige Kaskaden-Prüfung durch.
     * Wenn alle Kriterien erfüllt sind, wird atomar ein Einmal-Token generiert,
     * in `ticket_feedback` persistiert und eine Feedback-Einladung in die Mail-Queue eingereiht.
     *
     * @param int|null $forcedSampleRoll Ermöglicht deterministische Unit-Tests für Stichprobenquoten (1-100)
     */
    public function evaluateAndTriggerFeedback(
        Ticket $ticket,
        DateTimeImmutable $now,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?int $forcedSampleRoll = null,
    ): ?TicketFeedback {
        // 1. Kaskaden-Stufe: Globaler Hauptschalter
        $config = $this->csatRepository->getCsatSettings();
        if (!$config->enabled) {
            return null;
        }

        // 2. Kaskaden-Stufe: Service-Center-Freigabe
        $serviceCenter = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($serviceCenter === null || !$serviceCenter->isCsatEnabled) {
            return null;
        }

        // 3. Kaskaden-Stufe: Leistungs-Freigabe (Service-Katalog-Vorlage)
        if ($ticket->catalogItemId !== null) {
            $catalogItem = $this->serviceCatalogRepository->findById($ticket->catalogItemId);
            if ($catalogItem === null || !$catalogItem->isCsatEnabled) {
                return null;
            }
        }

        // 4. Kaskaden-Stufe: Duplicate-Schutz, Cooldown & Stichprobe
        if ($this->csatRepository->hasFeedbackForTicket($ticket->id)) {
            return null;
        }

        if ($config->cooldownDays > 0) {
            if ($this->csatRepository->hasRecentFeedbackForRequester($ticket->requesterId, $config->cooldownDays, $now)) {
                return null;
            }
        }

        $sampleRoll = $forcedSampleRoll ?? mt_rand(1, 100);
        if ($sampleRoll > $config->defaultSampleRate) {
            return null;
        }

        // Token generieren & atomar anlegen
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash  = hash('sha256', $plainToken);
        $expiresAt  = $now->modify("+{$config->tokenValidityDays} days");

        $this->pdo->beginTransaction();
        try {
            $feedbackId = $this->csatRepository->createInvitation(
                ticketId:        $ticket->id,
                serviceCenterId: $ticket->serviceCenterId,
                catalogItemId:   $ticket->catalogItemId,
                agentId:         $ticket->assignedAgentId,
                tokenHash:       $tokenHash,
                expiresAt:       $expiresAt,
                createdAt:       $now,
            );

            // Revisionssicheres Audit-Log
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $ticket->requesterId,
                entityType:  'ticket_feedback',
                entityId:    $feedbackId,
                action:      'csat_invitation_created',
                oldValues:   null,
                newValues:   [
                    'ticket_id'         => $ticket->id,
                    'service_center_id' => $ticket->serviceCenterId,
                    'catalog_item_id'   => $ticket->catalogItemId,
                    'expires_at'        => $expiresAt->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            // Feedback-Einladung in die Mail-Queue einreihen
            $this->queueFeedbackInvitationMail($ticket, $plainToken, $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->csatRepository->findFeedbackByTicketId($ticket->id);
    }

    /**
     * Sucht einen Feedback-Datensatz anhand des unverschlüsselten Einmal-Tokens.
     */
    public function getFeedbackByToken(string $token): ?TicketFeedback
    {
        $hash = hash('sha256', $token);
        return $this->csatRepository->findFeedbackByTokenHash($hash);
    }

    /**
     * Verarbeitet die Einreichung einer Bewertung durch den Melder.
     *
     * @throws ValidationException
     * @throws NotFoundException
     * @throws ConflictException
     */
    public function submitFeedback(SubmitFeedbackDto $dto, DateTimeImmutable $now): void
    {
        if ($dto->rating < 1 || $dto->rating > 5) {
            throw new ValidationException('Bitte wähle eine Bewertung zwischen 1 und 5 Sternen aus.');
        }

        $feedback = $this->getFeedbackByToken($dto->token);
        if ($feedback === null) {
            throw new NotFoundException('Ungültiger oder nicht gefundener Feedback-Link.');
        }

        if ($feedback->isSubmitted()) {
            throw new ConflictException('Diese Bewertung wurde bereits übermittelt. Vielen Dank für deine Rückmeldung!');
        }

        if ($feedback->isExpired($now)) {
            throw new ValidationException('Dieser Feedback-Link ist leider abgelaufen.');
        }

        $cleanComment = $dto->comment !== null ? trim($dto->comment) : null;
        if ($cleanComment !== null) {
            $len = function_exists('mb_strlen') ? mb_strlen($cleanComment) : strlen($cleanComment);
            if ($len > 2000) {
                $cleanComment = function_exists('mb_substr') ? mb_substr($cleanComment, 0, 2000) : substr($cleanComment, 0, 2000);
            }
            if ($cleanComment === '') {
                $cleanComment = null;
            }
        }

        $pseudoIp = self::pseudonymizeIp($dto->ipAddress);

        $this->pdo->beginTransaction();
        try {
            $updated = $this->csatRepository->submitFeedback(
                feedbackId:      $feedback->id,
                rating:          $dto->rating,
                comment:         $cleanComment,
                pseudonymizedIp: $pseudoIp,
                submittedAt:     $now,
            );
            if (!$updated) {
                throw new ConflictException('Diese Bewertung wurde bereits übermittelt. Vielen Dank für deine Rückmeldung!');
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'ticket_feedback',
                entityId:    $feedback->id,
                action:      'csat_feedback_submitted',
                oldValues:   null,
                newValues:   [
                    'rating'          => $dto->rating,
                    'comment_present' => $cleanComment !== null,
                    'ticket_id'       => $feedback->ticketId,
                ],
                ipAddress:   $pseudoIp,
                userAgent:   $dto->userAgent,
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
     * Ermittelt die aggregierten CSAT-Metriken unter Berücksichtigung von Mandantentrennung (Teamlead).
     */
    public function getMetrics(
        CsatReportFilterDto $filter,
        ?int $userId = null,
        ?UserRole $userRole = null,
    ): CsatMetricsDto {
        $allowedCenterIds = $this->resolveAllowedCenterIds($userId, $userRole);

        return $this->csatRepository->getMetrics($filter, $allowedCenterIds);
    }

    /**
     * Gibt gefilterte Feedback-Datensätze unter Berücksichtigung von Mandantentrennung zurück.
     *
     * @return list<TicketFeedback>
     */
    public function getFeedbacks(
        CsatReportFilterDto $filter,
        int $limit = 50,
        int $offset = 0,
        ?int $userId = null,
        ?UserRole $userRole = null,
    ): array {
        $allowedCenterIds = $this->resolveAllowedCenterIds($userId, $userRole);

        return $this->csatRepository->findFeedbacks($filter, $limit, $offset, $allowedCenterIds);
    }

    public function getFeedbackCount(
        CsatReportFilterDto $filter,
        ?int $userId = null,
        ?UserRole $userRole = null,
    ): int {
        $allowedCenterIds = $this->resolveAllowedCenterIds($userId, $userRole);

        return $this->csatRepository->countFeedbacks($filter, $allowedCenterIds);
    }

    /**
     * DSGVO-konforme Pseudonymisierung der Client-IP-Adresse.
     */
    public static function pseudonymizeIp(?string $ip): ?string
    {
        if ($ip === null || trim($ip) === '') {
            return null;
        }

        $ip = trim($ip);

        // IPv4: Letztes Oktett auf 0 maskieren (/24)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = '0';
            return implode('.', $parts);
        }

        // IPv6: Letzte 64 Bit maskieren (/64)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if ($packed !== false) {
                $mask = inet_pton('ffff:ffff:ffff:ffff::');
                if ($mask !== false) {
                    $masked = inet_ntop($packed & $mask);
                    return $masked !== false ? $masked : '::0';
                }
            }
        }

        return '0.0.0.0';
    }

    /**
     * Ermittelt die für den aktuellen Benutzer sichtbaren Service-Center-IDs (Mandantentrennung, F-095).
     * Für Nicht-Admins/Nicht-Revisoren ohne `service_center.view_all` strikt auf SC-Lead-Mandate begrenzt.
     *
     * @return list<int>|null null = alle sichtbar (System-Admin, Revisor, service_center.view_all)
     */
    private function resolveAllowedCenterIds(?int $userId, ?UserRole $userRole): ?array
    {
        if ($userRole === null || $userRole === UserRole::REVISOR) {
            return null;
        }

        if ($userId !== null && $userId > 0) {
            $user = $this->userRepository->findById($userId);
            if ($user === null) {
                // Fail-Closed: unbekannter Akteur erhält keinen impliziten Admin-Wildcard
                return [];
            }
            if ($user->isSystemAdmin() || $user->role->isReadOnly()) {
                return null;
            }
            $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
            if (in_array('service_center.view_all', $perms, true)) {
                return null;
            }
            if ($this->scopeService !== null) {
                return $this->scopeService->resolveLeadCenterIds($userId, $user->roleSlug, false) ?? [];
            }
            $centers = $this->serviceCenterRepository->findLeadCentersForUser($userId);
            return array_map(fn($c) => $c->id, $centers);
        }

        if ($userRole === UserRole::ADMIN) {
            return null;
        }

        if ($userRole === UserRole::TEAMLEAD && $userId !== null) {
            if ($this->scopeService !== null) {
                return $this->scopeService->resolveLeadCenterIds($userId, $userRole->value, false) ?? [];
            }
            $centers = $this->serviceCenterRepository->findLeadCentersForUser($userId);
            return array_map(fn($c) => $c->id, $centers);
        }

        return [];
    }

    private function queueFeedbackInvitationMail(Ticket $ticket, string $token, DateTimeImmutable $now): void
    {
        $requester = $this->userRepository->findById($ticket->requesterId);
        if ($requester === null || !$requester->isActive) {
            return;
        }

        $baseUrl      = rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/');
        $feedbackUrl  = "{$baseUrl}/feedback/{$token}";
        $targetLocale = $this->resolveRecipientLocale($requester->locale);

        $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($requester, $ticket, $feedbackUrl, $targetLocale): array {
            $vars = [
                'recipient_name' => $requester->fullName(),
                'ticket_number'  => $ticket->ticketNumber,
                'ticket_title'   => $ticket->title,
                'feedback_url'   => $feedbackUrl,
            ];

            if ($this->emailTemplateService !== null) {
                $dto = $this->emailTemplateService->renderTemplate(
                    SystemEmailTemplate::TICKET_CSAT_SURVEY,
                    $vars,
                    $ticket->serviceCenterId,
                    $targetLocale
                );
                return [
                    'shouldSend' => $dto->shouldSend,
                    'subject'    => $dto->subject,
                    'body'       => $dto->bodyText,
                ];
            }

            $vars['signature'] = SystemEmailTemplate::TICKET_CSAT_SURVEY->defaultSignatureFallback($targetLocale);
            return [
                'shouldSend' => true,
                'subject'    => trim(EmailTemplateService::interpolate(SystemEmailTemplate::TICKET_CSAT_SURVEY->defaultSubject($targetLocale), $vars)),
                'body'       => trim(EmailTemplateService::interpolate(SystemEmailTemplate::TICKET_CSAT_SURVEY->defaultBody($targetLocale), $vars)),
            ];
        });

        if (!$rendered['shouldSend']) {
            return;
        }

        $subject   = $rendered['subject'];
        $body      = $rendered['body'];
        $messageId = sprintf('<ticket-%d-csat-%s@serviceanker.local>', $ticket->id, $now->format('U'));
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $subject,
            bodyText:        $body,
            eventName:       'ticket.csat_survey',
            messageIdHeader: $messageId,
            inReplyToHeader: $inReplyTo,
            serviceCenterId: $ticket->serviceCenterId,
        ), $now);
    }

    private function resolveRecipientLocale(?string $userLocale): string
    {
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        if ($this->localeService !== null) {
            try {
                return $this->localeService->getSettings()->defaultLocale;
            } catch (Throwable) {
                // Fallback auf APP_LOCALE / de
            }
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }
}
