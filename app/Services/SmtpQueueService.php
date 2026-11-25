<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Env;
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
        $host        = $this->sanitizeHeader($account->smtpHost ?? '127.0.0.1');
        $port        = $account->smtpPort ?? 587;
        $fromAddress = $this->sanitizeEmailAddress($account->emailAddress, 'Absender-Adresse');
        $fromName    = $this->sanitizeHeader($account->fromName);
        $toEmail     = $this->sanitizeEmailAddress($item->recipientEmail, 'Empfänger-Adresse');
        $toName      = $this->sanitizeHeader($item->recipientName ?? $toEmail);

        $secrets = $this->mailAccountRepository?->findRawSecretsById($account->id);
        $password = null;
        if (!empty($secrets['smtp_password_encrypted'])) {
            $password = Crypto::decrypt($secrets['smtp_password_encrypted']);
            if ($password === null) {
                throw new RuntimeException('SMTP-Passwort konnte nicht entschlüsselt werden.');
            }
        }

        $errno  = 0;
        $errstr = '';
        $prefix = ($account->smtpEncryption === 'ssl') ? 'ssl://' : '';
        $socket = @fsockopen($prefix . $host, $port, $errno, $errstr, 5.0);
        if (!is_resource($socket)) {
            throw new RuntimeException("SMTP-Verbindung zu {$host}:{$port} fehlgeschlagen: [{$errno}] {$errstr}");
        }

        stream_set_timeout($socket, 5);

        try {
            $this->expectSmtpCode($socket, [220]);
            $this->sendSmtpCommand($socket, 'EHLO serviceanker.local', [250]);

            if ($account->smtpEncryption === 'starttls') {
                $this->sendSmtpCommand($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS-Aushandlung fehlgeschlagen.');
                }
                $this->sendSmtpCommand($socket, 'EHLO serviceanker.local', [250]);
            }

            if (!empty($account->smtpUsername) && $password !== null) {
                $this->sendSmtpCommand($socket, 'AUTH LOGIN', [334]);
                $this->sendSmtpCommand($socket, base64_encode($account->smtpUsername), [334]);
                $this->sendSmtpCommand($socket, base64_encode($password), [235]);
            }

            $this->sendSmtpCommand($socket, "MAIL FROM:<{$fromAddress}>", [250]);
            $this->sendSmtpCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);
            $this->sendSmtpCommand($socket, 'DATA', [354]);

            $headers = [
                'Date: ' . $this->clock->now()->format(DATE_RFC2822),
                'From: ' . $this->formatEncodedAddressHeader($fromName, $fromAddress),
                'To: ' . $this->formatEncodedAddressHeader($toName, $toEmail),
                'Subject: =?UTF-8?B?' . base64_encode($this->sanitizeHeader($item->subject)) . '?=',
                'Message-ID: ' . $this->sanitizeHeader($item->messageIdHeader),
            ];

            if ($item->inReplyToHeader !== null && trim($item->inReplyToHeader) !== '') {
                $cleanReplyTo = $this->sanitizeHeader($item->inReplyToHeader);
                $headers[] = 'In-Reply-To: ' . $cleanReplyTo;
                $headers[] = 'References: ' . $cleanReplyTo;
            }

            $headers[] = 'Auto-Submitted: auto-generated';
            $headers[] = 'X-Auto-Response-Suppress: All';
            $headers[] = 'Precedence: bulk';
            $headers[] = 'MIME-Version: 1.0';
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: 8bit';

            $normalizedBody = str_replace(["\r\n", "\r"], "\n", $item->bodyText);
            $stuffedLines   = [];
            foreach (explode("\n", $normalizedBody) as $line) {
                $stuffedLines[] = str_starts_with($line, '.') ? '.' . $line : $line;
            }

            $payload = implode("\r\n", $headers)
                . "\r\n\r\n"
                . implode("\r\n", $stuffedLines)
                . "\r\n.";

            $this->sendSmtpCommand($socket, $payload, [250]);
            $this->sendSmtpCommand($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    /**
     * Leichtgewichtiger RFC-5321 SMTP-Socket-Client (kompatibel mit Mailpit & Standard-SMTP-Relays).
     */
    private function sendViaSmtpSocket(MailQueueItem $item): void
    {
        $host        = $this->sanitizeHeader((string) Env::get('SMTP_HOST', 'mailpit'));
        $port        = (int) Env::get('SMTP_PORT', '1025');
        $encryption  = strtolower(trim((string) Env::get('SMTP_ENCRYPTION', '')));
        $username    = trim((string) Env::get('SMTP_USERNAME', ''));
        $password    = (string) Env::get('SMTP_PASSWORD', '');
        $fromAddress = $this->sanitizeEmailAddress((string) Env::get('SMTP_FROM_ADDRESS', 'servicedesk@serviceanker.local'), 'Absender-Adresse');
        $fromName    = $this->sanitizeHeader((string) Env::get('SMTP_FROM_NAME', 'ServiceAnker IT Service Desk'));
        $toEmail     = $this->sanitizeEmailAddress($item->recipientEmail, 'Empfänger-Adresse');
        $toName      = $this->sanitizeHeader($item->recipientName ?? $toEmail);

        $errno  = 0;
        $errstr = '';
        $prefix = ($encryption === 'ssl') ? 'ssl://' : '';
        $socket = @fsockopen($prefix . $host, $port, $errno, $errstr, 5.0);
        if (!is_resource($socket)) {
            throw new RuntimeException("SMTP-Verbindung zu {$host}:{$port} fehlgeschlagen: [{$errno}] {$errstr}");
        }

        stream_set_timeout($socket, 5);

        try {
            $this->expectSmtpCode($socket, [220]);
            $this->sendSmtpCommand($socket, 'EHLO serviceanker.local', [250]);

            if ($encryption === 'starttls') {
                $this->sendSmtpCommand($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS-Aushandlung fehlgeschlagen.');
                }
                $this->sendSmtpCommand($socket, 'EHLO serviceanker.local', [250]);
            }

            if ($username !== '' && $password !== '') {
                $this->sendSmtpCommand($socket, 'AUTH LOGIN', [334]);
                $this->sendSmtpCommand($socket, base64_encode($username), [334]);
                $this->sendSmtpCommand($socket, base64_encode($password), [235]);
            }

            $this->sendSmtpCommand($socket, "MAIL FROM:<{$fromAddress}>", [250]);
            $this->sendSmtpCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);
            $this->sendSmtpCommand($socket, 'DATA', [354]);

            $headers = [
                'Date: ' . $this->clock->now()->format(DATE_RFC2822),
                'From: ' . $this->formatEncodedAddressHeader($fromName, $fromAddress),
                'To: ' . $this->formatEncodedAddressHeader($toName, $toEmail),
                'Subject: =?UTF-8?B?' . base64_encode($this->sanitizeHeader($item->subject)) . '?=',
                'Message-ID: ' . $this->sanitizeHeader($item->messageIdHeader),
            ];

            if ($item->inReplyToHeader !== null && trim($item->inReplyToHeader) !== '') {
                $cleanReplyTo = $this->sanitizeHeader($item->inReplyToHeader);
                $headers[] = 'In-Reply-To: ' . $cleanReplyTo;
                $headers[] = 'References: ' . $cleanReplyTo;
            }

            // Ausgehende Loop-Protection-Header gemäß RFC 3834
            $headers[] = 'Auto-Submitted: auto-generated';
            $headers[] = 'X-Auto-Response-Suppress: All';
            $headers[] = 'Precedence: bulk';
            $headers[] = 'MIME-Version: 1.0';
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: 8bit';

            // Dot-Stuffing nach RFC 5321 (Zeilen, die mit '.' beginnen, verdoppeln)
            $normalizedBody = str_replace(["\r\n", "\r"], "\n", $item->bodyText);
            $stuffedLines   = [];
            foreach (explode("\n", $normalizedBody) as $line) {
                $stuffedLines[] = str_starts_with($line, '.') ? '.' . $line : $line;
            }

            $payload = implode("\r\n", $headers)
                . "\r\n\r\n"
                . implode("\r\n", $stuffedLines)
                . "\r\n.";

            $this->sendSmtpCommand($socket, $payload, [250]);
            $this->sendSmtpCommand($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    private function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private function sanitizeEmailAddress(string $email, string $label): string
    {
        $clean = $this->sanitizeHeader($email);
        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException("Ungültige {$label} im E-Mail-Versand: {$clean}");
        }
        return $clean;
    }

    private function formatEncodedAddressHeader(string $name, string $email): string
    {
        $cleanName = $this->sanitizeHeader($name);
        if ($cleanName === '' || $cleanName === $email) {
            return "<{$email}>";
        }
        return '=?UTF-8?B?' . base64_encode($cleanName) . "?= <{$email}>";
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function sendSmtpCommand($socket, string $command, array $expectedCodes): void
    {
        fwrite($socket, $command . "\r\n");
        $this->expectSmtpCode($socket, $expectedCodes);
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expectSmtpCode($socket, array $expectedCodes): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException('Unerwartete SMTP-Serverantwort: ' . trim($response));
        }
    }
}
