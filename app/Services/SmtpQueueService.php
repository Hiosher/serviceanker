<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\DTOs\EnqueueMailDto;
use App\Models\MailQueueItem;
use App\Repositories\SlaRepository;
use Closure;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Asynchroner SMTP-Queue-Service (Meilenstein 3 / Architekturregel 7).
 *
 * Verarbeitet ausgehende E-Mails aus der Datenbank-Warteschlange (`mail_queue`)
 * im Hintergrund über den CLI-Worker (`cli/cron_mail_queue.php`), ohne HTTP-Requests
 * durch Netzwerk-I/O zu blockieren.
 * Setzt standardmäßig RFC-3834 Loop-Protection-Header (`Auto-Submitted: auto-generated`,
 * `X-Auto-Response-Suppress: All`), damit externe Systeme keine Auto-Replies zurücksenden.
 */
final readonly class SmtpQueueService
{
    public function __construct(
        private SlaRepository $slaRepository,
        private ClockInterface $clock,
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
                    $this->sendViaSmtpSocket($item);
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
     * Leichtgewichtiger RFC-5321 SMTP-Socket-Client (kompatibel mit Mailpit & Standard-SMTP-Relays).
     */
    private function sendViaSmtpSocket(MailQueueItem $item): void
    {
        $host        = (string) Env::get('SMTP_HOST', 'mailpit');
        $port        = (int) Env::get('SMTP_PORT', '1025');
        $fromAddress = (string) Env::get('SMTP_FROM_ADDRESS', 'servicedesk@serviceanker.local');
        $fromName    = (string) Env::get('SMTP_FROM_NAME', 'ServiceAnker IT Service Desk');

        $errno  = 0;
        $errstr = '';
        $socket = @fsockopen($host, $port, $errno, $errstr, 5.0);
        if (!is_resource($socket)) {
            throw new RuntimeException("SMTP-Verbindung zu {$host}:{$port} fehlgeschlagen: [{$errno}] {$errstr}");
        }

        stream_set_timeout($socket, 5);

        try {
            $this->expectSmtpCode($socket, [220]);
            $this->sendSmtpCommand($socket, 'EHLO serviceanker.local', [250]);
            $this->sendSmtpCommand($socket, "MAIL FROM:<{$fromAddress}>", [250]);
            $this->sendSmtpCommand($socket, "RCPT TO:<{$item->recipientEmail}>", [250, 251]);
            $this->sendSmtpCommand($socket, 'DATA', [354]);

            $headers = [
                'Date: ' . $this->clock->now()->format( DATE_RFC2822),
                sprintf('From: "%s" <%s>', addslashes($fromName), $fromAddress),
                sprintf('To: "%s" <%s>', addslashes($item->recipientName ?? $item->recipientEmail), $item->recipientEmail),
                'Subject: =?UTF-8?B?' . base64_encode($item->subject) . '?=',
                'Message-ID: ' . $item->messageIdHeader,
            ];

            if ($item->inReplyToHeader !== null && $item->inReplyToHeader !== '') {
                $headers[] = 'In-Reply-To: ' . $item->inReplyToHeader;
                $headers[] = 'References: ' . $item->inReplyToHeader;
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
