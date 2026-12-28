<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\SmtpClient;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveMailAccountDto;
use App\DTOs\TestMsGraphConnectionDto;
use App\Enums\MailProviderType;
use App\Enums\MailSyncStatus;
use App\Exceptions\ValidationException;
use App\Models\MailAccount;
use App\Repositories\MailAccountRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\Contracts\MsGraphClientInterface;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für die Verwaltung von E-Mail-Postfächern (IMAP/SMTP & Microsoft Graph) (F-005 / F-035).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verschlüsselt Passwörter, OAuth2-Client-Secrets und gecachte Access-Tokens vor der Datenbankpersistenz
 *   symmetrisch via `App\Core\Crypto` (AES-256-GCM) und entfernt Secrets vollständig aus Audit-Log-Payloads.
 * - Stellt sicher, dass systemweit maximal ein Postfach als `is_default_outbound` markiert ist.
 */
final class MailAccountService
{
    private DateTimeZone $utc;

    public function __construct(
        private MailAccountRepository $mailAccountRepository,
        private ?ServiceCenterRepository $serviceCenterRepository,
        private AuditLoggerService $auditLogger,
        private MsGraphClientInterface $msGraphClient,
        private ClockInterface $clock,
        private PDO $pdo,
        private ?SmtpClient $smtpClient = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. POSTFACH-VERWALTUNG (CRUD & STATUS)
    // =========================================================================

    public function getAccountById(int $id): ?MailAccount
    {
        return $this->mailAccountRepository->findById($id);
    }

    /**
     * @return list<MailAccount>
     */
    public function getAllAccounts(): array
    {
        return $this->mailAccountRepository->findAll();
    }

    public function saveAccount(
        SaveMailAccountDto $dto,
        ?int $existingId = null,
        ?int $userId = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): int {
        $this->validateDto($dto, $existingId !== null);

        $existing = $existingId !== null ? $this->mailAccountRepository->findById($existingId) : null;
        if ($existingId !== null && $existing === null) {
            throw new ValidationException("E-Mail-Konto mit ID {$existingId} nicht gefunden.");
        }

        $existingSecrets = $existingId !== null ? $this->mailAccountRepository->findRawSecretsById($existingId) : null;

        // 1. Secrets verschlüsseln oder bestehende beibehalten (nur wenn Endpunkt/TLS unverändert, Anti-Credential-Rebinding)
        $oauthEndpointChanged = $existing !== null && (
            ($existing->tenantId ?? '') !== ($dto->tenantId ?? '')
            || ($existing->clientId ?? '') !== ($dto->clientId ?? '')
        );
        $oldImapEnc = strtolower(trim((string) ($existing->imapEncryption ?? '')));
        $newImapEnc = strtolower(trim((string) ($dto->imapEncryption ?? '')));
        $imapEndpointChanged = $existing !== null && (
            strtolower((string) ($existing->imapHost ?? '')) !== strtolower((string) ($dto->imapHost ?? ''))
            || (int) ($existing->imapPort ?? 0) !== (int) ($dto->imapPort ?? 0)
            || (in_array($oldImapEnc, ['ssl', 'starttls'], true) && !in_array($newImapEnc, ['ssl', 'starttls'], true))
        );
        $oldSmtpEnc = strtolower(trim((string) ($existing->smtpEncryption ?? '')));
        $newSmtpEnc = strtolower(trim((string) ($dto->smtpEncryption ?? '')));
        $smtpEndpointChanged = $existing !== null && (
            strtolower((string) ($existing->smtpHost ?? '')) !== strtolower((string) ($dto->smtpHost ?? ''))
            || (int) ($existing->smtpPort ?? 0) !== (int) ($dto->smtpPort ?? 0)
            || (in_array($oldSmtpEnc, ['ssl', 'starttls'], true) && !in_array($newSmtpEnc, ['ssl', 'starttls'], true))
        );
        $clearCachedOAuthToken = $oauthEndpointChanged || !empty($dto->clientSecret);

        $encryptedClientSecret = $oauthEndpointChanged ? null : ($existingSecrets['client_secret_encrypted'] ?? null);
        if (!empty($dto->clientSecret)) {
            $encryptedClientSecret = Crypto::encrypt($dto->clientSecret);
        }

        $encryptedImapPass = $imapEndpointChanged ? null : ($existingSecrets['imap_password_encrypted'] ?? null);
        if (!empty($dto->imapPassword)) {
            $encryptedImapPass = Crypto::encrypt($dto->imapPassword);
        }

        $encryptedSmtpPass = $smtpEndpointChanged ? null : ($existingSecrets['smtp_password_encrypted'] ?? null);
        if (!empty($dto->smtpPassword)) {
            $encryptedSmtpPass = Crypto::encrypt($dto->smtpPassword);
        }

        $oldValues = $existing?->toArrayWithoutSecrets();

        // 2. Transaktion & Revisionssicheres Logging gemäß Architekturregel 5
        $this->pdo->beginTransaction();
        try {
            if ($existing !== null) {
                $this->mailAccountRepository->update(
                    id:                    $existing->id,
                    dto:                   $dto,
                    encryptedClientSecret: $encryptedClientSecret,
                    encryptedImapPass:     $encryptedImapPass,
                    encryptedSmtpPass:     $encryptedSmtpPass,
                );
                if ($clearCachedOAuthToken) {
                    $this->mailAccountRepository->clearCachedToken($existing->id);
                }
                $accountId = $existing->id;
            } else {
                $accountId = $this->mailAccountRepository->insert(
                    dto:                   $dto,
                    encryptedClientSecret: $encryptedClientSecret,
                    encryptedImapPass:     $encryptedImapPass,
                    encryptedSmtpPass:     $encryptedSmtpPass,
                );
            }

            if ($dto->isDefaultOutbound) {
                $this->mailAccountRepository->resetDefaultOutboundExcept($accountId);
            }

            $savedAccount = $this->mailAccountRepository->findById($accountId);
            $newValues = $savedAccount?->toArrayWithoutSecrets() ?? [];

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'mail_account',
                entityId:    $accountId,
                action:      $existing !== null ? 'updated' : 'created',
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $accountId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteAccount(
        int $id,
        ?int $userId = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): void {
        $account = $this->mailAccountRepository->findById($id);
        if ($account === null) {
            throw new ValidationException('Das E-Mail-Konto existiert nicht mehr.');
        }

        $oldValues = $account->toArrayWithoutSecrets();

        $this->pdo->beginTransaction();
        try {
            $this->mailAccountRepository->delete($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'mail_account',
                entityId:    $id,
                action:      'deleted',
                oldValues:   $oldValues,
                newValues:   null,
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

    public function toggleStatus(
        int $id,
        string $field,
        ?int $userId = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): void {
        $account = $this->mailAccountRepository->findById($id);
        if ($account === null) {
            throw new ValidationException('Das E-Mail-Konto existiert nicht mehr.');
        }

        $oldValues = $account->toArrayWithoutSecrets();

        $this->pdo->beginTransaction();
        try {
            $this->mailAccountRepository->toggleActive($id, $field);

            $updatedAccount = $this->mailAccountRepository->findById($id);
            $newValues = $updatedAccount?->toArrayWithoutSecrets();

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'mail_account',
                entityId:    $id,
                action:      'status_toggled',
                oldValues:   $oldValues,
                newValues:   $newValues,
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

    // =========================================================================
    // 2. LIVE-DIAGNOSE, OAUTH2-TOKEN-CACHE & TESTVERSAND
    // =========================================================================

    /**
     * Führt einen Live-Diagnosetest für ein Microsoft-Graph-Konto durch.
     *
     * @return array{success: bool, message: string, folder?: string, unreadCount?: int, totalCount?: int}
     */
    public function testMsGraphConnection(TestMsGraphConnectionDto $dto): array
    {
        $tenantId     = trim($dto->tenantId);
        $clientId     = trim($dto->clientId);
        $clientSecret = $dto->clientSecret;
        $mailboxUpn   = trim((string) $dto->mailboxUpn);
        $folder       = trim($dto->folder !== '' ? $dto->folder : 'Inbox');

        if ($dto->accountId !== null) {
            $account = $this->mailAccountRepository->findById($dto->accountId);
            if ($account !== null) {
                if ($tenantId === '' && $account->tenantId !== null) {
                    $tenantId = $account->tenantId;
                }
                if ($clientId === '' && $account->clientId !== null) {
                    $clientId = $account->clientId;
                }
                if ($mailboxUpn === '') {
                    $mailboxUpn = $account->getEffectiveMailboxUpn();
                }
                if (empty($clientSecret)) {
                    $sameOauthTarget = ($tenantId === (string) ($account->tenantId ?? '') && $clientId === (string) ($account->clientId ?? ''));
                    if (!$sameOauthTarget) {
                        throw new ValidationException('Bei geänderter Tenant- oder Client-ID muss das Client-Secret aus Sicherheitsgründen neu eingegeben werden.');
                    }
                    $secrets = $this->mailAccountRepository->findRawSecretsById($dto->accountId);
                    if (!empty($secrets['client_secret_encrypted'])) {
                        $clientSecret = Crypto::decrypt($secrets['client_secret_encrypted']);
                    }
                }
            }
        }

        if ($tenantId === '' || $clientId === '' || empty($clientSecret)) {
            throw new ValidationException('Tenant-ID, Client-ID und Client-Secret müssen angegeben sein.');
        }

        if ($mailboxUpn === '') {
            throw new ValidationException('Bitte eine Postfach-Adresse (UPN) angeben.');
        }

        // 1. Token abrufen
        $tokenDto = $this->msGraphClient->acquireToken($tenantId, $clientId, $clientSecret);

        // 2. Ordner abrufen
        $folderInfo = $this->msGraphClient->fetchFolderInfo($tokenDto->accessToken, $mailboxUpn, $folder);

        return [
            'success'     => true,
            'message'     => sprintf(
                "OAuth2-Token erfolgreich bezogen und Ordner '%s' gelesen (%d ungelesen, %d gesamt).",
                $folderInfo['displayName'],
                $folderInfo['unreadItemCount'],
                $folderInfo['totalItemCount']
            ),
            'folder'      => $folderInfo['displayName'],
            'unreadCount' => $folderInfo['unreadItemCount'],
            'totalCount'  => $folderInfo['totalItemCount'],
        ];
    }

    /**
     * Versendet eine Test-E-Mail über das konfigurierte Postfach.
     *
     * @return array{success: bool, message: string}
     */
    public function sendTestEmail(int $accountId, string $recipientEmail, ?int $userId = null): array
    {
        $account = $this->mailAccountRepository->findById($accountId);
        if ($account === null) {
            throw new ValidationException('Das E-Mail-Konto existiert nicht.');
        }

        $recipientEmail = trim($recipientEmail);
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Ungültige Empfänger-E-Mail-Adresse.');
        }

        $nowUtc   = $this->clock->now()->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $subject  = '[ServiceAnker Test-E-Mail] Postfach-Diagnose ' . $nowUtc . ' UTC';
        $bodyText = "Hallo,\n\ndies ist eine automatische Diagnose-Nachricht von ServiceAnker.\n"
            . "Postfach: {$account->name} ({$account->emailAddress})\n"
            . "Provider: {$account->providerType->label()}\n"
            . "Zeitpunkt: " . $nowUtc . " UTC\n\n"
            . "Wenn du diese E-Mail erhältst, ist der ausgehende Versand über dieses Postfach betriebsbereit.";

        if ($account->providerType === MailProviderType::MS_GRAPH) {
            $accessToken = $this->getValidAccessToken($account);
            $mailboxUpn  = $account->getEffectiveMailboxUpn();

            $this->msGraphClient->sendRawMail(
                accessToken:  $accessToken,
                mailboxUpn:   $mailboxUpn,
                toEmail:      $recipientEmail,
                toName:       $recipientEmail,
                subject:      $subject,
                bodyText:     $bodyText,
                fromAddress:  $account->emailAddress,
                fromName:     $account->fromName,
            );
        } else {
            $this->sendViaAccountSmtp($account, $recipientEmail, $subject, $bodyText);
        }

        return [
            'success' => true,
            'message' => "Test-E-Mail erfolgreich an '{$recipientEmail}' versendet.",
        ];
    }

    /**
     * Liefert ein gültiges Bearer-Token (unter Nutzung des AES-verschlüsselten Caches in mail_accounts).
     */
    public function getValidAccessToken(MailAccount $account): string
    {
        $nowUtc = $this->clock->now()->setTimezone($this->utc);

        // 1. Aus Cache prüfen
        if (!$account->isTokenExpired($nowUtc)) {
            $cached = Crypto::decrypt($account->cachedAccessTokenEncrypted);
            if (!empty($cached)) {
                return $cached;
            }
        }

        // 2. Frisch von Entra ID abholen
        $secrets = $this->mailAccountRepository->findRawSecretsById($account->id);
        $clientSecret = !empty($secrets['client_secret_encrypted'])
            ? Crypto::decrypt($secrets['client_secret_encrypted'])
            : null;

        if (empty($account->tenantId) || empty($account->clientId) || empty($clientSecret)) {
            throw new RuntimeException("Unvollständige Zugangsdaten für Microsoft-Graph-Konto '{$account->name}'.");
        }

        $tokenResponse = $this->msGraphClient->acquireToken($account->tenantId, $account->clientId, $clientSecret);

        // 3. Verschlüsselt cachen
        $encryptedToken = Crypto::encrypt($tokenResponse->accessToken);
        if ($encryptedToken !== null) {
            $this->mailAccountRepository->updateCachedToken(
                id:             $account->id,
                encryptedToken: $encryptedToken,
                expiresAtUtc:   $tokenResponse->expiresAtUtc,
            );
        }

        return $tokenResponse->accessToken;
    }

    private function validateDto(SaveMailAccountDto $dto, bool $isUpdate): void
    {
        if (trim($dto->name) === '') {
            throw new ValidationException('Bitte einen Anzeigenamen für das Postfach angeben.');
        }

        if (!filter_var($dto->emailAddress, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Bitte eine gültige primäre E-Mail-Adresse angeben.');
        }

        if ($this->serviceCenterRepository !== null && $this->serviceCenterRepository->findById($dto->targetServiceCenterId) === null) {
            throw new ValidationException('Das ausgewählte Ziel-Service-Center existiert nicht.');
        }

        if ($dto->trustedAuthservId !== null && trim($dto->trustedAuthservId) !== '') {
            foreach (preg_split('/[\s,;]+/', trim($dto->trustedAuthservId)) ?: [] as $servToken) {
                $cleanToken = trim($servToken);
                if ($cleanToken === '') {
                    continue;
                }
                if (preg_match('/^[a-zA-Z0-9._-]{1,191}$/', $cleanToken) !== 1) {
                    throw new ValidationException('Die vertrauenswürdige Authserv-ID darf nur gültige Hostnamen (kommagetrennt) enthalten.');
                }
            }
        }

        if ($dto->providerType === MailProviderType::MS_GRAPH) {
            if (empty($dto->tenantId)) {
                throw new ValidationException('Für Microsoft Graph muss eine Tenant-ID hinterlegt werden.');
            }
            if (empty($dto->clientId)) {
                throw new ValidationException('Für Microsoft Graph muss eine Client-ID hinterlegt werden.');
            }
            if (!$isUpdate && empty($dto->clientSecret)) {
                throw new ValidationException('Für ein neues Microsoft-Graph-Postfach muss ein Client-Secret eingegeben werden.');
            }
        } elseif ($dto->providerType === MailProviderType::IMAP_SMTP) {
            if (empty($dto->imapHost)) {
                throw new ValidationException('Bitte einen IMAP-Server angeben.');
            }
            if (empty($dto->smtpHost)) {
                throw new ValidationException('Bitte einen SMTP-Server angeben.');
            }
            \App\Core\UrlSafetyValidator::assertSafeHost($dto->imapHost, allowPrivate: true, contextLabel: 'IMAP-Host', resolveDns: false);
            \App\Core\UrlSafetyValidator::assertSafeHost($dto->smtpHost, allowPrivate: true, contextLabel: 'SMTP-Host', resolveDns: false);

            $allowedEnc = ['ssl', 'starttls', 'none'];
            $imapEnc = strtolower(trim((string) ($dto->imapEncryption ?? 'ssl')));
            $smtpEnc = strtolower(trim((string) ($dto->smtpEncryption ?? 'starttls')));
            if (!in_array($imapEnc, $allowedEnc, true)) {
                throw new ValidationException('Ungültige IMAP-Verschlüsselung. Erlaubt sind: ssl, starttls oder none.');
            }
            if (!in_array($smtpEnc, $allowedEnc, true)) {
                throw new ValidationException('Ungültige SMTP-Verschlüsselung. Erlaubt sind: ssl, starttls oder none.');
            }
            if (!$isUpdate && empty($dto->imapPassword)) {
                throw new ValidationException('Bitte ein IMAP-Passwort angeben.');
            }
            if (!$isUpdate && empty($dto->smtpPassword)) {
                throw new ValidationException('Bitte ein SMTP-Passwort angeben.');
            }
        }
    }

    private function sendViaAccountSmtp(MailAccount $account, string $toEmail, string $subject, string $bodyText): void
    {
        $host = $account->smtpHost ?? '127.0.0.1';
        $port = $account->smtpPort ?? 587;

        $secrets  = $this->mailAccountRepository->findRawSecretsById($account->id);
        $password = null;
        if (!empty($secrets['smtp_password_encrypted'])) {
            $password = Crypto::decrypt($secrets['smtp_password_encrypted']);
            if ($password === null) {
                throw new RuntimeException('SMTP-Passwort konnte nicht entschlüsselt werden.');
            }
        }

        $client = $this->smtpClient ?? new SmtpClient();
        $client->send(
            host:        $host,
            port:        $port,
            encryption:  (string) ($account->smtpEncryption ?? 'starttls'),
            username:    $account->smtpUsername,
            password:    $password,
            fromAddress: $account->emailAddress,
            fromName:    $account->fromName,
            toEmail:     $toEmail,
            toName:      $toEmail,
            subject:     $subject,
            bodyText:    $bodyText,
            date:        $this->clock->now(),
        );
    }
}
