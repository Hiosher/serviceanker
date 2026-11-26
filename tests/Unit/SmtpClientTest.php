<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\SmtpClient;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class SmtpClientTest
{
    private int $assertions = 0;
    private DateTimeImmutable $fixedDate;

    public function __construct()
    {
        $this->fixedDate = new DateTimeImmutable('2026-11-26 10:00:00 +0000');
    }

    public function runAll(): void
    {
        $this->testFullAuthLoginDialogNormalizesCrlfAndDotStuffing();
        $this->testAuthPlainSelectedWhenServerAdvertisesOnlyPlain();
        $this->testShortStatusCodeLineWithoutTrailingSpaceDoesNotHang();
        $this->testUnexpectedEofOnPort465WithStarttlsIncludesDiagnosticHint();
        $this->testSocketTimeoutReportsStepAndDuration();
        $this->testUnexpectedServerCodeIncludesStepAndResponseText();
        $this->testConnectionClosedBeforeQuitAfterDataAcceptedStillSucceeds();

        echo "[OK] SmtpClientTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testFullAuthLoginDialogNormalizesCrlfAndDotStuffing(): void
    {
        $transcript = $this->runWithScriptedServer(
            serverResponses: [
                "220 mail.firma.de ESMTP Postfix\r\n",
                "250-mail.firma.de\r\n250-SIZE 35882577\r\n250 AUTH LOGIN PLAIN\r\n",
                "334 VXNlcm5hbWU6\r\n",
                "334 UGFzc3dvcmQ6\r\n",
                "235 2.7.0 Authentication successful\r\n",
                "250 2.1.0 Ok\r\n",
                "250 2.1.5 Ok\r\n",
                "354 End data with <CR><LF>.<CR><LF>\r\n",
                "250 2.0.0 Ok: queued as ABC123\r\n",
                "221 2.0.0 Bye\r\n",
            ],
            encryption: 'none',
            username:   'support@firma.de',
            password:   'geheim123',
            bodyText:   "Hallo,\n\nZeile mit Punkt:\n.alleine\nEnde",
        );

        $this->assertTrue(str_contains($transcript, "AUTH LOGIN\r\n"), 'AUTH LOGIN muss gesendet werden');
        $this->assertTrue(str_contains($transcript, base64_encode('support@firma.de') . "\r\n"), 'Benutzername Base64 gesendet');
        $this->assertTrue(str_contains($transcript, base64_encode('geheim123') . "\r\n"), 'Passwort Base64 gesendet');
        $this->assertTrue(str_contains($transcript, "Message-ID: <"), 'Automatische Message-ID muss gesetzt sein');
        $this->assertTrue(str_contains($transcript, "Hallo,\r\n\r\nZeile mit Punkt:\r\n..alleine\r\nEnde\r\n.\r\n"), 'Body muss CRLF-normalisiert und dot-stuffed sein');
    }

    private function testAuthPlainSelectedWhenServerAdvertisesOnlyPlain(): void
    {
        $transcript = $this->runWithScriptedServer(
            serverResponses: [
                "220 smtp.example.org ESMTP\r\n",
                "250-smtp.example.org\r\n250 AUTH PLAIN\r\n",
                "235 Authentication succeeded\r\n",
                "250 Ok\r\n",
                "250 Ok\r\n",
                "354 Go ahead\r\n",
                "250 Queued\r\n",
                "221 Bye\r\n",
            ],
            encryption: 'none',
            username:   'user@example.org',
            password:   'secret!',
            bodyText:   'Testmail',
        );

        $expectedToken = base64_encode("\0user@example.org\0secret!");
        $this->assertTrue(str_contains($transcript, "AUTH PLAIN {$expectedToken}\r\n"), 'AUTH PLAIN muss bei reinem PLAIN-Server genutzt werden');
        $this->assertFalse(str_contains($transcript, "AUTH LOGIN\r\n"), 'AUTH LOGIN darf nicht gesendet werden, wenn nur PLAIN angeboten wird');
    }

    private function testShortStatusCodeLineWithoutTrailingSpaceDoesNotHang(): void
    {
        $transcript = $this->runWithScriptedServer(
            serverResponses: [
                "220\r\n",
                "250\r\n",
                "250\r\n",
                "250\r\n",
                "354\r\n",
                "250\r\n",
                "221\r\n",
            ],
            encryption: 'none',
            username:   null,
            password:   null,
            bodyText:   'Minimaler Server ohne Text nach Code',
        );

        $this->assertTrue(str_contains($transcript, "MAIL FROM:<sender@firma.de>\r\n"), 'Dialog muss auch bei kurzen 3-stelligen Antworten ohne Leerzeichen durchlaufen');
    }

    private function testUnexpectedEofOnPort465WithStarttlsIncludesDiagnosticHint(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($pair === false) {
            throw new RuntimeException('stream_socket_pair fehlgeschlagen');
        }
        [$clientSocket, $serverSocket] = $pair;
        fclose($serverSocket); // Sofortiges EOF simulieren

        $client = new SmtpClient();
        $caught = null;
        try {
            $client->sendOverStream(
                socket:           $clientSocket,
                host:             'smtp.firma.de',
                port:             465,
                encryption:       'starttls',
                username:         null,
                password:         null,
                fromAddress:      'sender@firma.de',
                fromName:         'Service Desk',
                toEmail:          'empfaenger@firma.de',
                toName:           'Empfaenger',
                subject:          'Test',
                bodyText:         'Hallo',
                date:             $this->fixedDate,
                ioTimeoutSeconds: 1,
            );
        } catch (RuntimeException $e) {
            $caught = $e->getMessage();
        } finally {
            fclose($clientSocket);
        }

        $this->assertTrue($caught !== null, 'EOF muss eine RuntimeException auslösen');
        $this->assertTrue(str_contains((string) $caught, 'Server-Begrüßung (Banner)'), 'Fehlermeldung muss den fehlgeschlagenen Schritt nennen');
        $this->assertTrue(str_contains((string) $caught, 'Port 465'), 'Fehlermeldung muss Hinweis auf Port 465 / SSL enthalten');
    }

    private function testSocketTimeoutReportsStepAndDuration(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($pair === false) {
            throw new RuntimeException('stream_socket_pair fehlgeschlagen');
        }
        [$clientSocket, $serverSocket] = $pair;
        stream_set_timeout($clientSocket, 1);

        $client = new SmtpClient();
        $caught = null;
        try {
            $client->sendOverStream(
                socket:           $clientSocket,
                host:             'smtp.slow.test',
                port:             587,
                encryption:       'starttls',
                username:         null,
                password:         null,
                fromAddress:      'sender@firma.de',
                fromName:         'Service Desk',
                toEmail:          'empfaenger@firma.de',
                toName:           'Empfaenger',
                subject:          'Test',
                bodyText:         'Hallo',
                date:             $this->fixedDate,
                ioTimeoutSeconds: 1,
            );
        } catch (RuntimeException $e) {
            $caught = $e->getMessage();
        } finally {
            fclose($clientSocket);
            fclose($serverSocket);
        }

        $this->assertTrue($caught !== null, 'Timeout muss eine RuntimeException auslösen');
        $this->assertTrue(str_contains((string) $caught, 'SMTP-Timeout'), 'Fehlermeldung muss Timeout benennen');
        $this->assertTrue(str_contains((string) $caught, 'Server-Begrüßung (Banner)'), 'Fehlermeldung muss den Schritt benennen');
    }

    private function testUnexpectedServerCodeIncludesStepAndResponseText(): void
    {
        $caught = null;
        try {
            $this->runWithScriptedServer(
                serverResponses: [
                    "220 mail.firma.de ESMTP\r\n",
                    "250-mail.firma.de\r\n250 AUTH LOGIN\r\n",
                    "334 VXNlcm5hbWU6\r\n",
                    "334 UGFzc3dvcmQ6\r\n",
                    "535 5.7.8 Authentication credentials invalid\r\n",
                ],
                encryption: 'none',
                username:   'user@firma.de',
                password:   'falsch',
                bodyText:   'Test',
            );
        } catch (RuntimeException $e) {
            $caught = $e->getMessage();
        }

        $this->assertTrue($caught !== null, '535 muss eine RuntimeException auslösen');
        $this->assertTrue(str_contains((string) $caught, "AUTH Passwort"), 'Fehlermeldung muss den Schritt AUTH Passwort nennen');
        $this->assertTrue(str_contains((string) $caught, "erwartet: 235, erhalten: 535"), 'Fehlermeldung muss erwarteten und erhaltenen Code nennen');
        $this->assertTrue(str_contains((string) $caught, "Authentication credentials invalid"), 'Fehlermeldung muss den Servertext enthalten');
    }

    private function testConnectionClosedBeforeQuitAfterDataAcceptedStillSucceeds(): void
    {
        $transcript = $this->runWithScriptedServer(
            serverResponses: [
                "220 mail.firma.de ESMTP\r\n",
                "250 mail.firma.de\r\n",
                "250 Ok\r\n",
                "250 Ok\r\n",
                "354 Go ahead\r\n",
                "250 Queued\r\n",
                // Kein 221 nach QUIT (Server schließt Verbindung direkt)
            ],
            encryption: 'none',
            username:   null,
            password:   null,
            bodyText:   'Test ohne 221',
        );

        $this->assertTrue(str_contains($transcript, "QUIT\r\n"), 'QUIT wurde gesendet und fehlendes 221 nach 250 DATA darf keinen Fehler werfen');
    }

    /**
     * Führt SmtpClient::sendOverStream gegen ein vorgefülltes Server-Antwort-Skript aus.
     * Da das lokale Unix-Socket-Pufferfenster alle Antworten aufnehmen kann, wird ohne Fork/Threads deterministisch getestet.
     *
     * @param list<string> $serverResponses
     */
    private function runWithScriptedServer(
        array $serverResponses,
        string $encryption,
        ?string $username,
        ?string $password,
        string $bodyText,
    ): string {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($pair === false) {
            throw new RuntimeException('stream_socket_pair fehlgeschlagen');
        }
        [$clientSocket, $serverSocket] = $pair;
        stream_set_timeout($clientSocket, 2);

        foreach ($serverResponses as $resp) {
            fwrite($serverSocket, $resp);
        }
        // Schreibrichtung des Servers schließen, damit nach der letzten Antwort sauber EOF anliegt
        stream_socket_shutdown($serverSocket, STREAM_SHUT_WR);

        $client = new SmtpClient();
        try {
            $client->sendOverStream(
                socket:           $clientSocket,
                host:             'mail.firma.de',
                port:             587,
                encryption:       $encryption,
                username:         $username,
                password:         $password,
                fromAddress:      'sender@firma.de',
                fromName:         'Service Desk IT',
                toEmail:          'empfaenger@firma.de',
                toName:           'Max Mustermann',
                subject:          'Testmail Ümlaute',
                bodyText:         $bodyText,
                date:             $this->fixedDate,
                ioTimeoutSeconds: 2,
            );
        } finally {
            fclose($clientSocket);
            $transcript = stream_get_contents($serverSocket);
            fclose($serverSocket);
        }

        return is_string($transcript) ? $transcript : '';
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
        $this->assertions++;
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }
}
