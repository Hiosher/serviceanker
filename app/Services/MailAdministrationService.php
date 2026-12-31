<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveGlobalMailSettingsDto;
use App\DTOs\SaveMailCenterProfileDto;
use App\DTOs\SenderMailboxCheckResultDto;
use App\Enums\MailProviderType;
use App\Enums\SenderMailboxCheckStatus;
use App\Enums\TransferNotificationMode;
use App\Exceptions\ValidationException;
use App\Models\MailAccount;
use App\Models\MailCenterProfile;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\MailSettingsRepository;
use App\Repositories\ServiceCenterRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für globale E-Mail-Systemeinstellungen und mandantenspezifische Service-Center-Mailprofile (F-005 / F-035).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verwaltet globale Ratenbegrenzungen, Anhangsgrößen und Blacklists sowie Service-Center-spezifische
 *   Absender- und Signaturprofile.
 * - Transaktionshoheit (Architekturregel 5) und lückenloser Append-Only Audit-Trail (Architekturregel 7).
 */
final readonly class MailAdministrationService
{
    public function __construct(
        private MailCenterProfileRepository $profileRepository,
        private MailSettingsRepository $settingsRepository,
        private MailAccountRepository $mailAccountRepository,
        private ?ServiceCenterRepository $serviceCenterRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private PDO $pdo,
    ) {}

    /**
     * @return list<MailCenterProfile>
     */
    public function getAllCenterProfiles(): array
    {
        return $this->profileRepository->findAll();
    }

    public function getCenterProfile(int $serviceCenterId): ?MailCenterProfile
    {
        return $this->profileRepository->findByServiceCenterId($serviceCenterId);
    }

    public function saveCenterProfile(
        SaveMailCenterProfileDto $dto,
        int $userId = 1,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
    ): MailCenterProfile {
        if ($this->serviceCenterRepository !== null && $this->serviceCenterRepository->findById($dto->serviceCenterId) === null) {
            throw new ValidationException("Das angegebene Service-Center (ID {$dto->serviceCenterId}) existiert nicht.");
        }

        if ($dto->inboundAccountId !== null) {
            $inAcc = $this->mailAccountRepository->findById($dto->inboundAccountId);
            if ($inAcc === null) {
                throw new ValidationException("Das angegebene Inbound-Postfach (ID {$dto->inboundAccountId}) existiert nicht.");
            }
            if (!$inAcc->isIngestEnabled) {
                throw new ValidationException("Das Postfach '{$inAcc->name}' ist nicht für den E-Mail-Empfang aktiviert.");
            }
        }

        if ($dto->outboundAccountId !== null) {
            $outAcc = $this->mailAccountRepository->findById($dto->outboundAccountId);
            if ($outAcc === null) {
                throw new ValidationException("Das angegebene Outbound-Postfach (ID {$dto->outboundAccountId}) existiert nicht.");
            }
            if (!$outAcc->isOutboundEnabled) {
                throw new ValidationException("Das Postfach '{$outAcc->name}' ist nicht für den Versand aktiviert.");
            }
        }

        $transferEmail = $dto->transferNotificationEmail !== null ? trim($dto->transferNotificationEmail) : '';
        if ($dto->transferNotificationMode === TransferNotificationMode::DISTRIBUTION_EMAIL) {
            if ($transferEmail === '' || preg_match('/[\r\n\0]/', $transferEmail) === 1 || !filter_var($transferEmail, FILTER_VALIDATE_EMAIL)) {
                throw new ValidationException(Translator::trans('emails.admin.messages.transfer_email_required'));
            }
        } elseif ($transferEmail !== '' && (preg_match('/[\r\n\0]/', $transferEmail) === 1 || !filter_var($transferEmail, FILTER_VALIDATE_EMAIL))) {
            throw new ValidationException(Translator::trans('emails.admin.messages.transfer_email_invalid'));
        }

        $existing = $this->profileRepository->findByServiceCenterId($dto->serviceCenterId);
        $oldValues = $existing?->toArray();

        $this->pdo->beginTransaction();
        try {
            $nowUtc = $this->clock->now();
            $savedProfile = $this->profileRepository->save($dto, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'mail_center_profile',
                entityId:    $savedProfile->id,
                action:      $existing !== null ? 'updated' : 'created',
                oldValues:   $oldValues,
                newValues:   $savedProfile->toArray(),
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $savedProfile;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getGlobalSettings(): SaveGlobalMailSettingsDto
    {
        return $this->settingsRepository->loadGlobalMailSettings();
    }

    public function saveGlobalSettings(
        SaveGlobalMailSettingsDto $dto,
        int $userId = 1,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
    ): void {
        if ($dto->rateLimitWindowMinutes < 1 || $dto->rateLimitWindowMinutes > 1440) {
            throw new ValidationException('Das Rate-Limit-Zeitfenster muss zwischen 1 und 1440 Minuten liegen.');
        }

        if ($dto->rateLimitMaxEmails < 1 || $dto->rateLimitMaxEmails > 1000) {
            throw new ValidationException('Die maximale Anzahl an E-Mails pro Zeitfenster muss zwischen 1 und 1000 liegen.');
        }

        if ($dto->maxAttachmentSizeMb < 1 || $dto->maxAttachmentSizeMb > 100) {
            throw new ValidationException('Das globale Dateianhangs-Größenlimit muss zwischen 1 und 100 MB liegen.');
        }

        if ($dto->quarantineRetentionDays < 1 || $dto->quarantineRetentionDays > 3650) {
            throw new ValidationException('Die Aufbewahrungsfrist für Quarantäne-E-Mails muss zwischen 1 und 3650 Tagen liegen.');
        }

        $cleanEmail = trim($dto->fallbackSenderEmail);
        if ($cleanEmail === '' || preg_match('/[\r\n\0]/', $cleanEmail) === 1 || !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Die Fallback-Absender-E-Mail-Adresse ist ungültig.');
        }

        if (trim($dto->fallbackSenderName) === '') {
            throw new ValidationException('Der Fallback-Absendername darf nicht leer sein.');
        }

        $existing = $this->settingsRepository->loadGlobalMailSettings();
        $oldValues = $existing->toArray();

        $this->pdo->beginTransaction();
        try {
            $nowUtc = $this->clock->now();
            $this->settingsRepository->persistGlobalMailSettings($dto, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'system_settings',
                entityId:    0,
                action:      'mail_settings_updated',
                oldValues:   $oldValues,
                newValues:   $dto->toArray(),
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
     * Prüft, ob für eine Absender-E-Mail-Adresse ein Postfach für den eingehenden
     * E-Mail-Abruf (`is_ingest_enabled = 1`) eingerichtet und aktiv ist.
     *
     * Berücksichtigt sowohl die primäre `email_address` als auch bei Microsoft-Graph-Konten
     * eine optional abweichende Shared-Mailbox-Adresse (`graph_mailbox_upn`).
     *
     * @param list<MailAccount>|null $preloadedAccounts Optional bereits geladene Konten zur Vermeidung doppelter Abfragen
     */
    public function checkSenderInboundMailbox(string $email, ?array $preloadedAccounts = null): SenderMailboxCheckResultDto
    {
        $cleanEmail = trim($email);
        if ($cleanEmail === '' || preg_match('/[\r\n\0]/', $cleanEmail) === 1 || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            return new SenderMailboxCheckResultDto(
                email:  $cleanEmail,
                status: SenderMailboxCheckStatus::INVALID,
            );
        }

        $needle   = strtolower($cleanEmail);
        $accounts = $preloadedAccounts ?? $this->mailAccountRepository->findAll();

        $bestAccount        = null;
        $bestScore          = -1;
        $bestMatchedViaUpn  = false;

        foreach ($accounts as $account) {
            $directMatch = strtolower(trim($account->emailAddress)) === $needle;
            $upnMatch    = !$directMatch
                && $account->providerType === MailProviderType::MS_GRAPH
                && $account->graphMailboxUpn !== null
                && trim($account->graphMailboxUpn) !== ''
                && strtolower(trim($account->graphMailboxUpn)) === $needle;

            if (!$directMatch && !$upnMatch) {
                continue;
            }

            // Aktive Ingest-Postfächer vor inaktiven und direkte Treffer vor Shared-Mailbox-UPN priorisieren
            $score = ($account->isIngestEnabled ? 2 : 0) + ($directMatch ? 1 : 0);
            if ($score > $bestScore) {
                $bestScore         = $score;
                $bestAccount       = $account;
                $bestMatchedViaUpn = $upnMatch;
            }
        }

        if ($bestAccount === null) {
            return new SenderMailboxCheckResultDto(
                email:  $needle,
                status: SenderMailboxCheckStatus::MISSING,
            );
        }

        return new SenderMailboxCheckResultDto(
            email:              $needle,
            status:             $bestAccount->isIngestEnabled ? SenderMailboxCheckStatus::ACTIVE : SenderMailboxCheckStatus::INACTIVE,
            accountId:          $bestAccount->id,
            accountName:        $bestAccount->name,
            accountEmail:       $bestAccount->emailAddress,
            providerType:       $bestAccount->providerType->value,
            providerLabel:      $bestAccount->providerType->label(),
            isIngestEnabled:    $bestAccount->isIngestEnabled,
            isOutboundEnabled:  $bestAccount->isOutboundEnabled,
            matchedViaGraphUpn: $bestMatchedViaUpn,
            lastPollStatus:     $bestAccount->lastPollStatus?->value,
        );
    }

    /**
     * Ermittelt die effektiven Mailing-Parameter (Absenderadresse, Name, Signaturen, Auto-Reply)
     * für ein gegebenes Service-Center unter Berücksichtigung von Center-Profilen und System-Defaults.
     *
     * @return array{
     *     fromEmail: string,
     *     fromName: string,
     *     outboundAccountId: ?int,
     *     signatureHtml: string,
     *     signatureText: string,
     *     autoReplyEnabled: bool,
     *     autoReplySubjectTemplate: string,
     *     autoReplyBodyTemplate: ?string
     * }
     */
    public function resolveEffectiveSender(int $serviceCenterId): array
    {
        $global = $this->getGlobalSettings();
        $profile = $this->getCenterProfile($serviceCenterId);

        $fromEmail = $global->fallbackSenderEmail;
        $fromName  = $global->fallbackSenderName;
        $outboundAccountId = null;
        $signatureHtml = $global->globalDisclaimerHtml ?? '';
        $signatureText = $global->globalDisclaimerText ?? '';
        $autoReplyEnabled = $global->autoReplyEnabled;
        $autoReplySubject = 'Eingangsbestätigung: [{ticket_number}] {subject}';
        $autoReplyBody = null;

        if ($profile !== null) {
            if ($profile->outboundAccountId !== null) {
                $outboundAccount = $this->mailAccountRepository->findById($profile->outboundAccountId);
                if ($outboundAccount !== null && $outboundAccount->isOutboundEnabled) {
                    $fromEmail = $outboundAccount->emailAddress;
                    $fromName  = $profile->senderDisplayName ?: $outboundAccount->fromName;
                    $outboundAccountId = $outboundAccount->id;
                }
            }

            if (!empty($profile->senderDisplayName)) {
                $fromName = $profile->senderDisplayName;
            }

            if (!empty($profile->emailSignatureHtml)) {
                $signatureHtml = $profile->emailSignatureHtml . ($signatureHtml !== '' ? '<br>' . $signatureHtml : '');
            }

            if (!empty($profile->emailSignatureText)) {
                $signatureText = $profile->emailSignatureText . ($signatureText !== '' ? "\n" . $signatureText : '');
            }

            $autoReplyEnabled = $profile->autoReplyEnabled && $global->autoReplyEnabled;

            if (!empty($profile->autoReplySubjectTemplate)) {
                $autoReplySubject = $profile->autoReplySubjectTemplate;
            }

            if (!empty($profile->autoReplyBodyTemplate)) {
                $autoReplyBody = $profile->autoReplyBodyTemplate;
            }
        }

        // Falls noch kein outboundAccountId ermittelt wurde: Standard-Outbound-Konto suchen
        if ($outboundAccountId === null) {
            $defaultAcc = $this->mailAccountRepository->findDefaultOutboundAccount();
            if ($defaultAcc !== null && $defaultAcc->isOutboundEnabled) {
                $outboundAccountId = $defaultAcc->id;
                if ($fromEmail === $global->fallbackSenderEmail) {
                    $fromEmail = $defaultAcc->emailAddress;
                    $fromName  = $fromName ?: $defaultAcc->fromName;
                }
            }
        }

        return [
            'fromEmail'                => $fromEmail,
            'fromName'                 => $fromName,
            'outboundAccountId'        => $outboundAccountId,
            'signatureHtml'            => $signatureHtml,
            'signatureText'            => $signatureText,
            'autoReplyEnabled'         => $autoReplyEnabled,
            'autoReplySubjectTemplate' => $autoReplySubject,
            'autoReplyBodyTemplate'    => $autoReplyBody,
        ];
    }
}
