<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Env;
use App\Core\SmtpClient;
use App\DTOs\EnqueueMailDto;
use App\Enums\MailProviderType;
use App\Models\MailAccount;
use App\Models\MailQueueItem;
use App\Repositories\MailAccountRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Services\Contracts\MsGraphClientInterface;
use Closure;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Asynchroner SMTP- & MS-Graph-Queue-Service (Meilenstein 3 & F-005).
 *
 * Verarbeitet ausgehende E-Mails aus der Datenbank-Warteschlange (`mail_queue`)
 * im Hintergrund über den CLI-Worker (`cli/cron_mail_queue.php`), ohne HTTP-Requests
 * durch Netzwerk-I/O zu blockieren.
 * Unterstützt dynamisches Postfach-Routing über Microsoft Graph (OAuth 2.0)
 * und service-center-spezifische SMTP-Postfächer mit RFC-3834 Loop-Protection.
 */
final readonly class SmtpQueueService
{
    public function __construct(
        private SlaRepository $slaRepository,
        private ClockInterface $clock,
        private ?MailAccountRepository $mailAccountRepository = null,
        private ?MailAccountService $mailAccountService = null,
        private ?MsGraphClientInterface $msGraphClient = null,
        private ?TicketRepository $ticketRepository = null,
        private ?SmtpClient $smtpClient = null,
    ) {}

    public function enqueue(EnqueueMailDto $dto): int
    {
        return $this->slaRepository->enqueueMail($dto, $this->clock->now());
    }

    /**
     * Verarbeitet ein Batch fälliger E-Mails aus der Warteschlange.
     *
     * @param Closure(MailQueueItem):void|null $customTransport Optionaler Transport-Callback für Tests
     * @return array{processed: int, sent: int, failed: int}
     */
    public function processBatch(int $limit = 25, ?Closure $customTransport = null): array
    {
        $nowUtc  = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $pending = $this->slaRepository->findPendingMailQueueBatch($nowUtc, $limit);

        $processed = 0;
        $sent      = 0;
        $failed    = 0;

        foreach ($pending as $item) {
            if (!$this->slaRepository->markMailSending($item->id)) {
                continue;
            }

            $processed++;
            try {
                if ($customTransport !== null) {
                    $customTransport($item);
                } else {
                    $this->sendQueueItem($item);
                }

                $this->slaRepository->markMailSent($item->id, $this->clock->now());
                $sent++;
            } catch (Throwable $e) {
                $attemptNumber = $item->attempts + 1;
                $isFinal       = $attemptNumber >= $item->maxAttempts;
                $backoffMins   = $attemptNumber * 5;
                $nextRetryUtc  = $nowUtc->modify("+{$backoffMins} minutes");

                $this->slaRepository->markMailFailed(
                    id:             $item->id,
                    error:          $e->getMessage(),
                    finalFailure:   $isFinal,
                    nextRetryAtUtc: $nextRetryUtc,
                );
                $failed++;
            }
        }

        return [
            'processed' => $processed,
            'sent'      => $sent,
            'failed'    => $failed,
        ];
    }

    /**
     * Versendet eine Queue-Nachricht über das passende Postfach (MS Graph oder SMTP) oder Fallback.
     */
    public function sendQueueItem(MailQueueItem $item): void
    {
        \App\Core\DemoMode::assertOutboundAllowed('E-Mail-Versand (SMTP/MS Graph)');

        $account = $this->resolveOutboundAccount($item);

        if ($account !== null) {
            $hasGraphServices = isset($this->mailAccountService) && $this->mailAccountService !== null
                && isset($this->msGraphClient) && $this->msGraphClient !== null;

            if ($account->providerType === MailProviderType::MS_GRAPH && $hasGraphServices) {
                $accessToken = $this->mailAccountService->getValidAccessToken($account);
                $this->msGraphClient->sendMail(
                    accessToken: $accessToken,
                    mailboxUpn:  $account->getEffectiveMailboxUpn(),
                    item:        $item,
                    fromAddress: $account->emailAddress,
                    fromName:    $account->fromName,
                );
                return;
            }

            if ($account->providerType === MailProviderType::IMAP_SMTP && !empty($account->smtpHost)) {
                $this->sendViaAccountSmtpSocket($item, $account);
                return;
            }
        }

        // Globaler Fallback auf .env SMTP-Konfiguration
        $this->sendViaSmtpSocket($item);
    }

    private function resolveOutboundAccount(MailQueueItem $item): ?MailAccount
    {
        if (!isset($this->mailAccountRepository) || $this->mailAccountRepository === null) {
            return null;
        }

        // 1. Direkt auf dem Queue-Item hinterlegtes Postfach
        if ($item->mailAccountId !== null) {
            $account = $this->mailAccountRepository->findById($item->mailAccountId);
            if ($account !== null && $account->isOutboundEnabled) {
                return $account;
            }
        }

        // 2. Postfach des Ziel-Service-Centers des zugehörigen Tickets (F-002 / F-005)
        if ($item->ticketId !== null && isset($this->ticketRepository) && $this->ticketRepository !== null) {
            $ticket = $this->ticketRepository->findById($item->ticketId);
            if ($ticket !== null && $ticket->serviceCenterId !== null) {
                $account = $this->mailAccountRepository->findOutboundAccountForServiceCenter($ticket->serviceCenterId);
                if ($account !== null && $account->isOutboundEnabled) {
                    return $account;
                }
            }
        }

        // 3. Systemweiter Standard-Fallback-Account
        return $this->mailAccountRepository->findDefaultOutboundAccount();
    }

    /**
     * Leichtgewichtiger RFC-5321 SMTP-Socket-Client für kontospezifische SMTP-Server.
     */
    private function sendViaAccountSmtpSocket(MailQueueItem $item, MailAccount $account): void
    {
        $secrets  = $this->mailAccountRepository?->findRawSecretsById($account->id);
        $password = null;
        if (!empty($secrets['smtp_password_encrypted'])) {
            $password = Crypto::decrypt($secrets['smtp_password_encrypted']);
            if ($password === null) {
                throw new RuntimeException('SMTP-Passwort konnte nicht entschlüsselt werden.');
            }
        }

        $client = $this->smtpClient ?? new SmtpClient();
        $client->send(
            host:        $account->smtpHost ?? '127.0.0.1',
            port:        $account->smtpPort ?? 587,
            encryption:  (string) ($account->smtpEncryption ?? 'starttls'),
            username:    $account->smtpUsername,
            password:    $password,
            fromAddress: $account->emailAddress,
            fromName:    $account->fromName,
            toEmail:     $item->recipientEmail,
            toName:      $item->recipientName ?? $item->recipientEmail,
            subject:     $item->subject,
            bodyText:    $item->bodyText,
            date:        $this->clock->now(),
            messageId:   $item->messageIdHeader,
            inReplyTo:   $item->inReplyToHeader,
        );
    }

    /**
     * Ermittelt Absenderadresse und -namen aus der .env-Konfiguration (SMTP_FROM_* mit Fallback auf MAIL_FROM_*).
     *
     * @return array{address: string, name: string}
     */
    public static function resolveEnvFromSender(): array
    {
        // SA-AUD-L09: Kompatibilität zwischen SMTP_FROM_* und dokumentiertem MAIL_FROM_* (.env.example)
        $envFromName = trim((string) Env::get('SMTP_FROM_NAME', ''));
        if ($envFromName === '') {
            $envFromName = trim((string) Env::get('MAIL_FROM_NAME', ''));
        }
        $resolvedFromName = $envFromName !== ''
            ? $envFromName
            : BrandingService::resolveCurrentAppName() . ' IT Service Desk';

        $envFromAddress = trim((string) Env::get('SMTP_FROM_ADDRESS', ''));
        if ($envFromAddress === '') {
            $envFromAddress = trim((string) Env::get('MAIL_FROM_ADDRESS', ''));
        }
        $resolvedFromAddress = $envFromAddress !== '' ? $envFromAddress : 'servicedesk@serviceanker.local';

        return [
            'address' => $resolvedFromAddress,
            'name'    => $resolvedFromName,
        ];
    }

    /**
     * Leichtgewichtiger RFC-5321 SMTP-Socket-Client (kompatibel mit Mailpit & Standard-SMTP-Relays).
     */
    private function sendViaSmtpSocket(MailQueueItem $item): void
    {
        $client = $this->smtpClient ?? new SmtpClient();
        $sender = self::resolveEnvFromSender();

        $client->send(
            host:        (string) Env::get('SMTP_HOST', 'mailpit'),
            port:        (int) Env::get('SMTP_PORT', '1025'),
            encryption:  (string) Env::get('SMTP_ENCRYPTION', ''),
            username:    (string) Env::get('SMTP_USERNAME', ''),
            password:    (string) Env::get('SMTP_PASSWORD', ''),
            fromAddress: $sender['address'],
            fromName:    $sender['name'],
            toEmail:     $item->recipientEmail,
            toName:      $item->recipientName ?? $item->recipientEmail,
            subject:     $item->subject,
            bodyText:    $item->bodyText,
            date:        $this->clock->now(),
            messageId:   $item->messageIdHeader,
            inReplyTo:   $item->inReplyToHeader,
        );
    }
}
