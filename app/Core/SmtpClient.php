<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use RuntimeException;

/**
 * Leichtgewichtiger, RFC-5321/5322-konformer SMTP-Socket-Client (Zero-Dependency Core).
 *
 * Kapselt Verbindungsaufbau (Plain, STARTTLS, SSL/TLS), EHLO-Capability-Auswertung
 * (AUTH LOGIN & AUTH PLAIN), CRLF-Normalisierung, Dot-Stuffing sowie strukturierte
 * Fehlerdiagnose (Timeout, Verbindungsabbruch, TLS-Fehler, Port-/Verschlüsselungs-Mismatch)
 * für MailAccountService (Testversand) und SmtpQueueService (Queue-Versand).
 */
final class SmtpClient
{
    private const DEFAULT_CONNECT_TIMEOUT_SECONDS = 10;
    private const DEFAULT_IO_TIMEOUT_SECONDS      = 15;

    /**
     * Versendet eine E-Mail über eine neue TCP/TLS-Socket-Verbindung.
     */
    public function send(
        string $host,
        int $port,
        string $encryption,
        ?string $username,
        ?string $password,
        string $fromAddress,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $bodyText,
        DateTimeImmutable $date,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        int $connectTimeoutSeconds = self::DEFAULT_CONNECT_TIMEOUT_SECONDS,
        int $ioTimeoutSeconds = self::DEFAULT_IO_TIMEOUT_SECONDS,
    ): void {
        // SA-AUD-L01: DNS-Auflösung und IP-Pinning vor Socket-Connect gegen DNS-Rebinding (TLS peer_name bleibt Hostname)
        $resolved        = UrlSafetyValidator::resolveSafeHostIp($this->sanitizeHeader($host), allowPrivate: true, contextLabel: 'SMTP-Host', requireDnsResolution: true);
        $cleanHost       = $resolved['host'];
        $connectIp       = $resolved['connect_ip'];
        $cleanEncryption = $this->normalizeEncryption($encryption);
        $cleanFrom       = $this->sanitizeEmailAddress($fromAddress, 'Absender-Adresse');
        $cleanTo         = $this->sanitizeEmailAddress($toEmail, 'Empfänger-Adresse');

        if ($cleanHost === '') {
            throw new RuntimeException('SMTP-Host darf nicht leer sein.');
        }

        if ($port <= 0 || $port > 65535) {
            throw new RuntimeException("Ungültiger SMTP-Port: {$port}.");
        }

        $scheme        = ($cleanEncryption === 'ssl') ? 'ssl://' : 'tcp://';
        $formattedAddr = str_contains($connectIp, ':') ? '[' . trim($connectIp, '[]') . ']' : $connectIp;
        $target        = sprintf('%s%s:%d', $scheme, $formattedAddr, $port);
        $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }
        $context = stream_context_create([
            'ssl' => [
                'peer_name'           => $cleanHost,
                'SNI_enabled'         => true,
                'verify_peer'         => true,
                'verify_peer_name'    => true,
                'allow_self_signed'   => false,
                'disable_compression' => true,
                'crypto_method'       => $cryptoMethod,
            ],
        ]);

        $errno       = 0;
        $errstr      = '';
        $lastWarning = null;

        set_error_handler(static function (int $severity, string $message) use (&$lastWarning): bool {
            $lastWarning = $message;
            return true;
        });

        try {
            $socket = stream_socket_client(
                $target,
                $errno,
                $errstr,
                (float) $connectTimeoutSeconds,
                STREAM_CLIENT_CONNECT,
                $context
            );
        } finally {
            restore_error_handler();
        }

        if (!is_resource($socket)) {
            $detail = trim($errstr !== '' ? "[{$errno}] {$errstr}" : (string) ($lastWarning ?? "Fehlercode {$errno}"));
            $hint   = $this->buildEncryptionHint($port, $cleanEncryption);
            throw new RuntimeException(
                "SMTP-Verbindung zu {$cleanHost}:{$port} ({$cleanEncryption}) fehlgeschlagen: {$detail}{$hint}"
            );
        }

        stream_set_timeout($socket, $ioTimeoutSeconds);

        try {
            $this->sendOverStream(
                socket:           $socket,
                host:             $cleanHost,
                port:             $port,
                encryption:       $cleanEncryption,
                username:         $username,
                password:         $password,
                fromAddress:      $cleanFrom,
                fromName:         $fromName,
                toEmail:          $cleanTo,
                toName:           $toName,
                subject:          $subject,
                bodyText:         $bodyText,
                date:             $date,
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                ioTimeoutSeconds: $ioTimeoutSeconds,
            );
        } finally {
            fclose($socket);
        }
    }

    /**
     * Führt den RFC-5321-Dialog über einen bestehenden Stream durch (auch für Unit-Tests via stream_socket_pair).
     *
     * @param resource $socket
     */
    public function sendOverStream(
        $socket,
        string $host,
        int $port,
        string $encryption,
        ?string $username,
        ?string $password,
        string $fromAddress,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $bodyText,
        DateTimeImmutable $date,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        int $ioTimeoutSeconds = self::DEFAULT_IO_TIMEOUT_SECONDS,
    ): void {
        $cleanEncryption = $this->normalizeEncryption($encryption);
        $cleanFrom       = $this->sanitizeEmailAddress($fromAddress, 'Absender-Adresse');
        $cleanTo         = $this->sanitizeEmailAddress($toEmail, 'Empfänger-Adresse');
        $ehloHost        = $this->resolveEhloHostname($cleanFrom);

        $this->expectResponse($socket, [220], 'Server-Begrüßung (Banner)', $host, $port, $cleanEncryption, $ioTimeoutSeconds);
        $ehloResponse = $this->sendCommand($socket, "EHLO {$ehloHost}", [250], 'EHLO', $host, $port, $cleanEncryption, $ioTimeoutSeconds);

        if ($cleanEncryption === 'starttls') {
            $this->sendCommand($socket, 'STARTTLS', [220], 'STARTTLS', $host, $port, $cleanEncryption, $ioTimeoutSeconds);
            $this->enableStartTls($socket, $host, $port);
            $ehloResponse = $this->sendCommand($socket, "EHLO {$ehloHost}", [250], 'EHLO nach STARTTLS', $host, $port, $cleanEncryption, $ioTimeoutSeconds);
        }

        $cleanUsername = $username !== null ? trim($username) : '';
        if ($cleanUsername !== '' && $password !== null && $password !== '') {
            $this->authenticate($socket, $ehloResponse, $cleanUsername, $password, $host, $port, $cleanEncryption, $ioTimeoutSeconds);
        }

        $this->sendCommand($socket, "MAIL FROM:<{$cleanFrom}>", [250], 'MAIL FROM', $host, $port, $cleanEncryption, $ioTimeoutSeconds);
        $this->sendCommand($socket, "RCPT TO:<{$cleanTo}>", [250, 251], 'RCPT TO', $host, $port, $cleanEncryption, $ioTimeoutSeconds);
        $this->sendCommand($socket, 'DATA', [354], 'DATA', $host, $port, $cleanEncryption, $ioTimeoutSeconds);

        $payload = $this->buildDataPayload(
            fromAddress: $cleanFrom,
            fromName:    $fromName,
            toEmail:     $cleanTo,
            toName:      $toName,
            subject:     $subject,
            bodyText:    $bodyText,
            date:        $date,
            messageId:   $messageId,
            inReplyTo:   $inReplyTo,
        );

        $this->sendCommand($socket, $payload, [250], 'Nachrichtenübertragung (DATA-Ende)', $host, $port, $cleanEncryption, $ioTimeoutSeconds);

        // Nach erfolgreichem 250 auf DATA wurde die Mail angenommen; ein vorzeitiges Schließen bei QUIT ist kein Versandfehler.
        try {
            $this->sendCommand($socket, 'QUIT', [221], 'QUIT', $host, $port, $cleanEncryption, $ioTimeoutSeconds);
        } catch (RuntimeException) {
            // bewusst ignoriert nach erfolgreicher Übergabe
        }
    }

    /**
     * @param resource $socket
     */
    private function enableStartTls($socket, string $host, int $port): void
    {
        $tlsError = null;
        set_error_handler(static function (int $severity, string $message) use (&$tlsError): bool {
            $tlsError = $message;
            return true;
        });

        $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }

        try {
            $enabled = stream_socket_enable_crypto($socket, true, $cryptoMethod);
        } finally {
            restore_error_handler();
        }

        if ($enabled !== true) {
            $detail = $tlsError !== null ? ": {$tlsError}" : '.';
            throw new RuntimeException("STARTTLS-Aushandlung mit {$host}:{$port} fehlgeschlagen{$detail}");
        }
    }

    /**
     * @param resource $socket
     */
    private function authenticate(
        $socket,
        string $ehloResponse,
        string $username,
        string $password,
        string $host,
        int $port,
        string $encryption,
        int $ioTimeoutSeconds,
    ): void {
        $mechanisms = $this->parseAuthMechanisms($ehloResponse);

        // Bevorzugt AUTH PLAIN wenn der Server nur PLAIN und kein LOGIN bewirbt
        if (in_array('PLAIN', $mechanisms, true) && !in_array('LOGIN', $mechanisms, true)) {
            $token = base64_encode("\0{$username}\0{$password}");
            $this->sendCommand($socket, "AUTH PLAIN {$token}", [235], 'AUTH PLAIN', $host, $port, $encryption, $ioTimeoutSeconds);
            return;
        }

        $this->sendCommand($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN', $host, $port, $encryption, $ioTimeoutSeconds);
        $this->sendCommand($socket, base64_encode($username), [334], 'AUTH Benutzername', $host, $port, $encryption, $ioTimeoutSeconds);
        $this->sendCommand($socket, base64_encode($password), [235], 'AUTH Passwort', $host, $port, $encryption, $ioTimeoutSeconds);
    }

    /**
     * @return list<string>
     */
    private function parseAuthMechanisms(string $ehloResponse): array
    {
        $mechanisms = [];
        foreach (preg_split('/\r?\n/', $ehloResponse) ?: [] as $line) {
            if (preg_match('/^250[- ]AUTH(?:[ =])(.+)$/i', trim($line), $matches) === 1) {
                foreach (preg_split('/\s+/', strtoupper(trim($matches[1]))) ?: [] as $mech) {
                    if ($mech !== '' && !in_array($mech, $mechanisms, true)) {
                        $mechanisms[] = $mech;
                    }
                }
            }
        }
        return $mechanisms;
    }

    private function buildDataPayload(
        string $fromAddress,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $bodyText,
        DateTimeImmutable $date,
        ?string $messageId,
        ?string $inReplyTo,
    ): string {
        $effectiveMessageId = $messageId !== null && trim($messageId) !== ''
            ? $this->sanitizeHeader($messageId)
            : $this->generateMessageId($fromAddress);

        $headers = [
            'Date: ' . $date->format(DATE_RFC2822),
            'From: ' . $this->formatEncodedAddressHeader($fromName, $fromAddress),
            'To: ' . $this->formatEncodedAddressHeader($toName, $toEmail),
            'Subject: =?UTF-8?B?' . base64_encode($this->sanitizeHeader($subject)) . '?=',
            'Message-ID: ' . $effectiveMessageId,
        ];

        if ($inReplyTo !== null && trim($inReplyTo) !== '') {
            $cleanReplyTo = $this->sanitizeHeader($inReplyTo);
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

        // Strikte CRLF-Normalisierung & Dot-Stuffing nach RFC 5321 (verhindert Bare-LF-Ablehnung)
        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $bodyText);
        $stuffedLines   = [];
        foreach (explode("\n", $normalizedBody) as $line) {
            $stuffedLines[] = str_starts_with($line, '.') ? '.' . $line : $line;
        }

        return implode("\r\n", $headers)
            . "\r\n\r\n"
            . implode("\r\n", $stuffedLines)
            . "\r\n.";
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function sendCommand(
        $socket,
        string $command,
        array $expectedCodes,
        string $step,
        string $host,
        int $port,
        string $encryption,
        int $ioTimeoutSeconds,
    ): string {
        $data   = $command . "\r\n";
        $length = strlen($data);
        $offset = 0;

        while ($offset < $length) {
            $written = @fwrite($socket, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException(
                    "SMTP-Schreibfehler bei Schritt '{$step}': Verbindung zu {$host}:{$port} wurde unterbrochen."
                );
            }
            $offset += $written;
        }

        return $this->expectResponse($socket, $expectedCodes, $step, $host, $port, $encryption, $ioTimeoutSeconds);
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expectResponse(
        $socket,
        array $expectedCodes,
        string $step,
        string $host,
        int $port,
        string $encryption,
        int $ioTimeoutSeconds,
    ): string {
        $response = '';
        while (($line = @fgets($socket, 1024)) !== false) {
            $response .= $line;
            // RFC 5321 §4.2.1: Nur Zeilen mit '-' an Index 3 sind Fortsetzungszeilen (z. B. '250-PIPELINING').
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        $trimmed = trim($response);
        if ($trimmed === '') {
            $meta = stream_get_meta_data($socket);
            $hint = ($step === 'Server-Begrüßung (Banner)')
                ? $this->buildEncryptionHint($port, $encryption)
                : '';

            if (!empty($meta['timed_out'])) {
                throw new RuntimeException(
                    "SMTP-Timeout bei Schritt '{$step}' ({$host}:{$port}, Verschlüsselung: {$encryption}): "
                    . "Der Server hat innerhalb von {$ioTimeoutSeconds}s nicht geantwortet.{$hint}"
                );
            }

            throw new RuntimeException(
                "SMTP-Verbindung zu {$host}:{$port} wurde vom Server bei Schritt '{$step}' unerwartet geschlossen (keine Antwort).{$hint}"
            );
        }

        $code = (int) substr($trimmed, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            $expectedList = implode('/', $expectedCodes);
            throw new RuntimeException(
                "Unerwartete SMTP-Serverantwort bei Schritt '{$step}' (erwartet: {$expectedList}, erhalten: {$code}): {$trimmed}"
            );
        }

        return $response;
    }

    private function normalizeEncryption(string $encryption): string
    {
        $normalized = strtolower(trim($encryption));
        return match ($normalized) {
            'ssl', 'smtps'    => 'ssl',
            'starttls', 'tls' => 'starttls',
            default           => 'none',
        };
    }

    private function buildEncryptionHint(int $port, string $encryption): string
    {
        if ($port === 465 && $encryption !== 'ssl') {
            return " Hinweis: Port 465 erfordert in der Regel 'SSL / TLS' (statt '{$encryption}').";
        }
        if ($port === 587 && $encryption === 'ssl') {
            return " Hinweis: Port 587 verwendet in der Regel 'STARTTLS' statt 'SSL / TLS'.";
        }
        return '';
    }

    private function resolveEhloHostname(string $fromAddress): string
    {
        $appUrl = (string) Env::get('APP_URL', '');
        if ($appUrl !== '') {
            $parsedHost = parse_url($appUrl, PHP_URL_HOST);
            if (is_string($parsedHost) && $parsedHost !== '' && filter_var($parsedHost, FILTER_VALIDATE_IP) === false && str_contains($parsedHost, '.')) {
                return $this->sanitizeHeader($parsedHost);
            }
        }

        $atPos = strrpos($fromAddress, '@');
        if ($atPos !== false) {
            $domain = substr($fromAddress, $atPos + 1);
            if ($domain !== '' && str_contains($domain, '.')) {
                return $this->sanitizeHeader($domain);
            }
        }

        return 'serviceanker.local';
    }

    private function generateMessageId(string $fromAddress): string
    {
        $atPos  = strrpos($fromAddress, '@');
        $domain = ($atPos !== false && substr($fromAddress, $atPos + 1) !== '')
            ? substr($fromAddress, $atPos + 1)
            : 'serviceanker.local';

        return sprintf('<%s@%s>', bin2hex(random_bytes(12)), $this->sanitizeHeader($domain));
    }

    private function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private function sanitizeEmailAddress(string $email, string $label): string
    {
        $clean = $this->sanitizeHeader($email);
        // Ablehnung von RFC-5322-gequoteten Sonderzeichen, Leerzeichen und spitzen Klammern (LOW-07)
        if (
            $clean === ''
            || preg_match('/[\s<>"\'\\\\]/', $clean) === 1
            || filter_var($clean, FILTER_VALIDATE_EMAIL) === false
        ) {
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
}
