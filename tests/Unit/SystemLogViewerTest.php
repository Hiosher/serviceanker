<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\DemoMode;
use App\Core\SystemClock;
use App\DTOs\LogReadRequestDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\LogSeverity;
use App\Enums\SystemModule;
use App\Middleware\AuthMiddleware;
use App\Repositories\AuditLogRepository;
use App\Services\AuditLoggerService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\SystemHealthService;
use App\Services\SystemLogService;
use DateTimeImmutable;
use PDO;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Testsuite für F-128: Web-GUI-Einsicht in System-Logs,
 * Fehler-Referenz-ID & Docker-Worker-Protokoll.
 */
final class SystemLogViewerTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testAllowlistPathContainmentAndSymlinkRejection();
        $this->testSecretRedactionPreservesIpsAndBlocksSearchOracle();
        $this->testStructuredParsingStacktracesSeverityAndErrorRef();
        $this->testBackwardPaginationLoadOlderAndScanLimits();
        $this->testCompressedGzipArchiveStreamingAndPagination();
        $this->testStreamingDownloadsFullFilteredAndGzipWithAuditTrail();
        $this->testManualRotationWithAuditTrail();
        $this->testPhpIniDiagnosticAndDemoModeMasking();
        $this->testErrorReferenceIdDemoModePollingNavigationHealthAndInfra();

        echo "[OK] SystemLogViewerTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Assertion fehlgeschlagen: ' . $message
                . ' | Erwartet: ' . var_export($expected, true)
                . ' | Tatsächlich: ' . var_export($actual, true)
            );
        }
    }

    private function assertContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(
                'Assertion fehlgeschlagen: ' . $message . ' | Gesucht: ' . $needle
            );
        }
    }

    private function assertNotContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new RuntimeException(
                'Assertion fehlgeschlagen: ' . $message . ' | Unerwünscht gefunden: ' . $needle
            );
        }
    }

    private function createTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/sa_syslog_test_' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Konnte temporäres Testverzeichnis nicht erstellen: ' . $dir);
        }
        return $dir;
    }

    private function removeDirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = @scandir($dir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirRecursive($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * @return array{logger: AuditLoggerService, records: \ArrayObject<int, RecordAuditLogDto>}
     */
    private function createCapturingAuditLogger(): array
    {
        $records = new \ArrayObject();
        $dummyPdo = new class extends PDO {
            public function __construct() {}
        };
        $repo = new class($dummyPdo, $records) extends AuditLogRepository {
            /**
             * @param \ArrayObject<int, RecordAuditLogDto> $records
             */
            public function __construct(PDO $pdo, private \ArrayObject $records)
            {
                parent::__construct($pdo);
            }

            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->records->append($dto);
                return $this->records->count();
            }
        };

        return [
            'logger'  => new AuditLoggerService($repo, new SystemClock()),
            'records' => $records,
        ];
    }

    private function testAllowlistPathContainmentAndSymlinkRejection(): void
    {
        $dir = $this->createTempDir();
        $outsideFile = sys_get_temp_dir() . '/sa_syslog_outside_' . bin2hex(random_bytes(4)) . '.log';
        file_put_contents($outsideFile, "SECRET_OUTSIDE_DATA\n");

        try {
            file_put_contents($dir . '/worker.log', "[2026-12-30 10:00:00 UTC] Worker gestartet\n");
            file_put_contents($dir . '/php_error.log', "[30-Dec-2026 10:01:00 UTC] PHP Warning: test\n");
            file_put_contents($dir . '/apache_error.log', "apache line\n");
            file_put_contents($dir . '/php_error.log.2', "gen2\n");
            file_put_contents($dir . '/php_error.log.1.gz', gzencode("gen1\n"));
            file_put_contents($dir . '/.gitkeep', '');
            file_put_contents($dir . '/.hidden.log', "hidden\n");
            file_put_contents($dir . '/cron_sla.lock', "1234\n");
            file_put_contents($dir . '/install_report_20261230_120000.md', "# report\n");
            file_put_contents($dir . '/install_report_20261230_120000.json', "{}\n");
            mkdir($dir . '/nested.log', 0750);
            @symlink($outsideFile, $dir . '/symlink_escape.log');

            $service = new SystemLogService($dir);
            $files = $service->listFiles();
            $names = array_map(static fn($f): string => $f->name, $files);

            $this->assertSame(
                ['php_error.log', 'worker.log', 'apache_error.log', 'php_error.log.1.gz', 'php_error.log.2'],
                $names,
                'Nur erlaubte *.log & *.log.<N>[.gz] Dateien in priorisierter Sortierung auflisten'
            );

            $this->assertSame(null, $service->resolveSafeFile('../.env'), 'Pfad-Traversal abweisen');
            $this->assertSame(null, $service->resolveSafeFile('sub/php_error.log'), 'Slashes abweisen');
            $this->assertSame(null, $service->resolveSafeFile("php_error.log\0.txt"), 'NUL-Bytes abweisen');
            $this->assertSame(null, $service->resolveSafeFile('symlink_escape.log'), 'Symlinks abweisen');
            $this->assertSame(null, $service->resolveSafeFile('.gitkeep'), '.gitkeep abweisen');
            $this->assertSame(null, $service->resolveSafeFile('.hidden.log'), 'Dotfiles abweisen');
            $this->assertSame(null, $service->resolveSafeFile('cron_sla.lock'), '.lock abweisen');
            $this->assertSame(null, $service->resolveSafeFile('install_report_20261230_120000.md'), 'Installationsberichte abweisen');
            $this->assertSame(null, $service->resolveSafeFile('nested.log'), 'Verzeichnisse abweisen');
            $this->assertTrue($service->resolveSafeFile('php_error.log') !== null, 'Gültige aktive Logdatei auflösen');
            $this->assertTrue($service->resolveSafeFile('php_error.log.1.gz') !== null, 'Gültiges .gz-Archiv auflösen');
        } finally {
            @unlink($outsideFile);
            $this->removeDirRecursive($dir);
        }
    }

    private function testSecretRedactionPreservesIpsAndBlocksSearchOracle(): void
    {
        $dir = $this->createTempDir();
        try {
            $service = new SystemLogService($dir);

            $inPem = false;
            $r1 = $service->redactLine('Request from 192.168.178.42 failed: Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.abc123def456', $inPem);
            $this->assertContains('192.168.178.42', $r1['text'], 'IPv4-Adresse muss für Diagnose lesbar bleiben');
            $this->assertNotContains('eyJhbGciOiJIUzI1NiJ9', $r1['text'], 'Bearer/JWT muss maskiert werden');
            $this->assertContains('[REDACTED]', $r1['text'], 'Platzhalter [REDACTED] muss erscheinen');

            $r2 = $service->redactLine('DSN mysql://sa_user:SuperSecretDsn99!@10.20.30.40:3306/serviceanker?charset=utf8mb4', $inPem);
            $this->assertContains('mysql://sa_user:[REDACTED]@10.20.30.40:3306/serviceanker', $r2['text'], 'DSN-Passwort maskieren, Host/IP behalten');

            $r3 = $service->redactLine('Cookie: SERVICEANKER_SID=deadbeef1234567890; theme=dark', $inPem);
            $this->assertNotContains('deadbeef1234567890', $r3['text'], 'Cookie-Header muss maskiert werden');

            $r4 = $service->redactLine('{"api_key": "sk-live-secret-999", "password": "MyPassword!", "client_ip": "2001:db8::1"}', $inPem);
            $this->assertNotContains('sk-live-secret-999', $r4['text'], 'JSON api_key maskieren');
            $this->assertNotContains('MyPassword!', $r4['text'], 'JSON password maskieren');
            $this->assertContains('2001:db8::1', $r4['text'], 'IPv6-Adresse erhalten');

            $r5 = $service->redactLine('Validation failed: password is too short for user alice', $inPem);
            $this->assertSame('Validation failed: password is too short for user alice', $r5['text'], 'Normale Fehlermeldung ohne Secret-Zuweisung unverändert lassen');
            $this->assertSame(0, $r5['count'], 'Kein False-Positive-Redaction-Treffer');

            // Mehrzeiliger PEM-Private-Key
            $pemState = false;
            $p1 = $service->redactLine('-----BEGIN PRIVATE KEY-----', $pemState);
            $this->assertTrue($pemState, 'PEM-Block-Zustand muss aktiv sein');
            $this->assertSame('[REDACTED_PRIVATE_KEY]', $p1['text'], 'PEM-Startzeile maskieren');
            $p2 = $service->redactLine('MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQ==', $pemState);
            $this->assertSame('[REDACTED_PRIVATE_KEY]', $p2['text'], 'PEM-Inhaltszeile maskieren');
            $p3 = $service->redactLine('-----END PRIVATE KEY-----', $pemState);
            $this->assertSame(false, $pemState, 'PEM-Block-Zustand nach END schließen');
            $this->assertSame('[REDACTED_PRIVATE_KEY]', $p3['text'], 'PEM-Endzeile maskieren');

            // Such-Orakel-Schutz: Suche nach maskiertem Secret liefert 0 Treffer
            file_put_contents(
                $dir . '/php_error.log',
                "[30-Dec-2026 11:00:00 UTC] DB connect failed: mysql://root:UltraSecretOracle42@10.0.0.5:3306/app\n"
            );
            $oracleRes = $service->readLog(new LogReadRequestDto(
                fileName:    'php_error.log',
                searchQuery: 'UltraSecretOracle42',
            ));
            $this->assertSame(0, count($oracleRes->entries), 'Such-Orakel darf maskierte Secrets nicht finden');
            $this->assertTrue($oracleRes->redactedMatches > 0, 'Redaction-Zähler muss Treffer melden');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testStructuredParsingStacktracesSeverityAndErrorRef(): void
    {
        $dir = $this->createTempDir();
        try {
            $logContent = implode("\n", [
                '[30-Dec-2026 12:00:01 UTC] [ServiceAnker Worker] Zyklus gestartet',
                '[30-Dec-2026 12:01:02 UTC] PHP Deprecated: Creation of dynamic property in /var/www/html/test.php on line 10',
                '[30-Dec-2026 12:02:03 UTC] PHP Warning: Undefined array key "foo" in /var/www/html/test.php on line 22',
                '[30-Dec-2026 12:03:04 UTC] [500 Internal Error][Ref: ERR-20261230-A1B2C3] SQLSTATE[42S02]: Table missing in /var/www/html/app/Core/Database.php:30',
                '#0 /var/www/html/app/Services/TicketService.php(88): PDO->prepare()',
                '#1 /var/www/html/app/Controllers/TicketController.php(45): TicketService->get()',
                'thrown in /var/www/html/app/Core/Database.php on line 30',
            ]) . "\n";

            file_put_contents($dir . '/php_error.log', $logContent);

            $service = new SystemLogService($dir);
            $result = $service->readLog(new LogReadRequestDto(fileName: 'php_error.log', sortOrder: 'desc'));

            $this->assertSame(4, count($result->entries), '4 strukturierte Log-Einträge gruppieren (Stacktrace gebündelt)');
            $this->assertSame(7, $result->totalReturnedLines, 'Alle 7 Rohzeilen vollständig erhalten');

            $newest = $result->entries[0];
            $this->assertSame(LogSeverity::ERROR, $newest->severity, '500 Internal Error als ERROR klassifizieren');
            $this->assertSame('ERR-20261230-A1B2C3', $newest->errorReference, 'Fehler-Referenz-ID korrekt extrahieren');
            $this->assertSame(3, count($newest->stackTrace), 'Alle 3 Stacktrace-Zeilen dem Fehlerkopf zuordnen');
            $this->assertSame(4, $newest->startLine, 'Exakte Startzeile 4');
            $this->assertSame(7, $newest->endLine, 'Exakte Endzeile 7');

            $this->assertSame(LogSeverity::WARNING, $result->entries[1]->severity, 'PHP Warning als WARNING klassifizieren');
            $this->assertSame(LogSeverity::NOTICE, $result->entries[2]->severity, 'PHP Deprecated als NOTICE klassifizieren');
            $this->assertSame(LogSeverity::INFO, $result->entries[3]->severity, 'Worker-Meldung als INFO klassifizieren');

            // Filterung nach Fehler-Referenz-ID
            $byRef = $service->readLog(new LogReadRequestDto(
                fileName:    'php_error.log',
                searchQuery: 'ERR-20261230-A1B2C3',
            ));
            $this->assertSame(1, count($byRef->entries), 'Suche nach Fehler-ID findet exakt 1 Eintrag inkl. Stacktrace');
            $this->assertSame(3, count($byRef->entries[0]->stackTrace), 'Gefundener Eintrag behält vollständigen Stacktrace');

            // Filterung nach Schweregrad
            $onlyWarn = $service->readLog(new LogReadRequestDto(
                fileName: 'php_error.log',
                severity: LogSeverity::WARNING,
            ));
            $this->assertSame(1, count($onlyWarn->entries), 'Schweregrad-Filter WARNING liefert exakt 1 Eintrag');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testBackwardPaginationLoadOlderAndScanLimits(): void
    {
        $dir = $this->createTempDir();
        try {
            $lines = [];
            for ($i = 1; $i <= 450; $i++) {
                $lines[] = sprintf('[30-Dec-2026 12:00:%02d UTC] Log-Eintrag Nummer #%04d - Payload %s', $i % 60, $i, str_repeat('x', 90));
            }
            file_put_contents($dir . '/worker.log', implode("\n", $lines) . "\n");

            $service = new SystemLogService($dir);
            $page1 = $service->readLog(new LogReadRequestDto(fileName: 'worker.log', limitLines: 100, sortOrder: 'desc'));

            $this->assertSame(100, count($page1->entries), 'Erste Seite liefert 100 neueste Einträge');
            $this->assertSame(450, $page1->entries[0]->startLine, 'Neuester Eintrag ist Zeile 450');
            $this->assertSame(351, $page1->entries[99]->startLine, 'Ältester Eintrag der Seite 1 ist Zeile 351');
            $this->assertTrue($page1->hasOlder, 'Seite 1 meldet ältere Zeilen');
            $this->assertTrue($page1->nextBeforeOffset !== null && $page1->nextBeforeOffset > 0, 'Gültiger Byte-Offset für nächste Seite');

            $page2 = $service->readLog(new LogReadRequestDto(
                fileName:          'worker.log',
                limitLines:        100,
                beforeOffsetBytes: $page1->nextBeforeOffset,
                sortOrder:         'desc',
            ));
            $this->assertSame(100, count($page2->entries), 'Zweite Seite liefert nächste 100 Einträge');
            $this->assertSame(350, $page2->entries[0]->startLine, 'Nahtloser Übergang ohne Duplikate/Lücken auf Zeile 350');
            $this->assertSame(251, $page2->entries[99]->startLine, 'Seite 2 endet auf Zeile 251');

            // Scan-Limit-Warnung bei gezielter Suche in größerer Datei mit kleinem Scan-Budget (64 KiB)
            $bigLines = [];
            for ($i = 1; $i <= 1200; $i++) {
                $bigLines[] = sprintf('[30-Dec-2026 12:00:00 UTC] BigLine #%04d %s', $i, str_repeat('a', 120));
            }
            file_put_contents($dir . '/big.log', implode("\n", $bigLines) . "\n");
            $scanLimited = $service->readLog(new LogReadRequestDto(
                fileName:     'big.log',
                limitLines:   100,
                searchQuery:  'NICHT_VORHANDEN',
                maxScanBytes: 65536,
            ));
            $this->assertTrue($scanLimited->scanLimitReached, 'Scan-Limit muss bei Überschreitung gemeldet werden');
            $this->assertTrue($scanLimited->hasOlder, 'Weiter-zurücksuchen über Offset bleibt verfügbar');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testCompressedGzipArchiveStreamingAndPagination(): void
    {
        if (!function_exists('gzencode')) {
            return;
        }

        $dir = $this->createTempDir();
        try {
            $lines = [];
            for ($i = 1; $i <= 180; $i++) {
                $secret = $i === 175 ? ' api_key=gz_secret_token_999' : '';
                $lines[] = sprintf('[29-Dec-2026 09:00:00 UTC] Archive Zeile #%03d%s', $i, $secret);
            }
            file_put_contents($dir . '/php_error.log.1.gz', gzencode(implode("\n", $lines) . "\n"));

            $service = new SystemLogService($dir);
            $page1 = $service->readLog(new LogReadRequestDto(fileName: 'php_error.log.1.gz', limitLines: 50, sortOrder: 'desc'));

            $this->assertSame(50, count($page1->entries), '.gz-Archiv liefert 50 neueste Zeilen');
            $this->assertSame(180, $page1->entries[0]->startLine, '.gz-Tail beginnt bei Zeile 180');
            $this->assertSame(131, $page1->entries[49]->startLine, '.gz-Tail endet bei Zeile 131');
            $this->assertTrue($page1->hasOlder, '.gz meldet ältere Zeilen');
            $this->assertSame(131, $page1->nextBeforeLine, 'nextBeforeLine zeigt auf Zeile 131');
            $this->assertTrue($page1->redactedMatches > 0, 'Secret im .gz-Archiv wird maskiert');

            $joined = implode("\n", array_map(static fn($r): string => $r['text'], $page1->rawLines));
            $this->assertNotContains('gz_secret_token_999', $joined, 'Klartext-Secret darf nicht in .gz-Ausgabe erscheinen');
            $this->assertContains('[REDACTED]', $joined, 'Redaction-Marker im .gz-Archiv vorhanden');

            $page2 = $service->readLog(new LogReadRequestDto(
                fileName:   'php_error.log.1.gz',
                limitLines: 50,
                beforeLine: $page1->nextBeforeLine,
                sortOrder:  'desc',
            ));
            $this->assertSame(50, count($page2->entries), '.gz-Seite 2 liefert 50 ältere Zeilen');
            $this->assertSame(130, $page2->entries[0]->startLine, 'Nahtloser Übergang auf Zeile 130');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testStreamingDownloadsFullFilteredAndGzipWithAuditTrail(): void
    {
        $dir = $this->createTempDir();
        $audit = $this->createCapturingAuditLogger();
        $auditLogger = $audit['logger'];
        $records = $audit['records'];

        try {
            $content = implode("\n", [
                '[30-Dec-2026 10:00:00 UTC] Info-Zeile 10.1.2.3',
                '[30-Dec-2026 10:01:00 UTC] [500 Internal Error][Ref: ERR-20261230-BEEF01] Auth failed Authorization: Bearer secret_download_token_123',
            ]) . "\n";

            file_put_contents($dir . '/php_error.log', $content);
            if (function_exists('gzencode')) {
                file_put_contents($dir . '/php_error.log.1.gz', gzencode($content));
            }

            $service = new SystemLogService($dir, $auditLogger);

            // Reines Lesen erzeugt KEINEN Audit-Eintrag
            $service->readLog(new LogReadRequestDto(fileName: 'php_error.log'));
            $this->assertSame(0, $records->count(), 'Reines Lesen darf keinen Audit-Log-Eintrag erzeugen');

            // Vollständiger Download (unkomprimiert)
            $outFull = fopen('php://temp', 'w+b');
            $metaFull = $service->streamDownload(
                fileName:      'php_error.log',
                filtered:      false,
                filterRequest: new LogReadRequestDto(fileName: 'php_error.log'),
                outputStream:  $outFull,
                actorUserId:   7,
                ipAddress:     '192.168.10.20',
                userAgent:     'PHPUnit-Agent',
            );
            rewind($outFull);
            $fullText = (string) stream_get_contents($outFull);
            fclose($outFull);

            $this->assertSame('php_error.log', $metaFull['download_filename'], 'Dateiname für Voll-Download');
            $this->assertNotContains('secret_download_token_123', $fullText, 'Secret im Voll-Download maskiert');
            $this->assertContains('10.1.2.3', $fullText, 'IP-Adresse im Voll-Download erhalten');

            // Gefilterter Download
            $outFiltered = fopen('php://temp', 'w+b');
            $metaFiltered = $service->streamDownload(
                fileName:      'php_error.log',
                filtered:      true,
                filterRequest: new LogReadRequestDto(fileName: 'php_error.log', severity: LogSeverity::ERROR),
                outputStream:  $outFiltered,
                actorUserId:   7,
                ipAddress:     '192.168.10.20',
                userAgent:     'PHPUnit-Agent',
            );
            rewind($outFiltered);
            $filteredText = (string) stream_get_contents($outFiltered);
            fclose($outFiltered);

            $this->assertSame('php_error.log.filtered.log', $metaFiltered['download_filename'], 'Dateiname für gefilterten Download');
            $this->assertNotContains('Info-Zeile', $filteredText, 'Gefilterter Download enthält nur passende Einträge');
            $this->assertContains('ERR-20261230-BEEF01', $filteredText, 'Gefilterter Download enthält gesuchten Fehler');
            $this->assertNotContains('secret_download_token_123', $filteredText, 'Gefilterter Download ist ebenfalls redaktiert');

            // Gzip-Archiv Download (on-the-fly dekomprimiert & redaktiert als .log)
            if (function_exists('gzencode')) {
                $outGz = fopen('php://temp', 'w+b');
                $metaGz = $service->streamDownload(
                    fileName:      'php_error.log.1.gz',
                    filtered:      false,
                    filterRequest: new LogReadRequestDto(fileName: 'php_error.log.1.gz'),
                    outputStream:  $outGz,
                    actorUserId:   7,
                    ipAddress:     '192.168.10.20',
                    userAgent:     'PHPUnit-Agent',
                );
                rewind($outGz);
                $gzText = (string) stream_get_contents($outGz);
                fclose($outGz);

                $this->assertSame('php_error.log.1.log', $metaGz['download_filename'], '.gz-Download wird als .log-Klartext ausgeliefert');
                $this->assertNotContains('secret_download_token_123', $gzText, 'Secret im .gz-Download maskiert');
                $this->assertContains('[REDACTED]', $gzText, 'Redaction im .gz-Download aktiv');
            }

            $expectedAuditCount = function_exists('gzencode') ? 3 : 2;
            $this->assertSame($expectedAuditCount, $records->count(), 'Jeder Download erzeugt exakt einen Audit-Log-Eintrag');
            $firstAudit = $records[0];
            $this->assertSame('system_log', $firstAudit->entityType, 'Audit-Entity-Typ ist system_log');
            $this->assertSame('log_downloaded', $firstAudit->action, 'Audit-Action ist log_downloaded');
            $this->assertSame(7, $firstAudit->actorUserId, 'Akteur-ID im Audit-Log erfasst');
            $this->assertSame('full', $firstAudit->newValues['mode'] ?? null, 'Download-Modus full im Audit-Log');
            $this->assertSame('filtered', $records[1]->newValues['mode'] ?? null, 'Download-Modus filtered im Audit-Log');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testManualRotationWithAuditTrail(): void
    {
        $dir = $this->createTempDir();
        $audit = $this->createCapturingAuditLogger();
        $auditLogger = $audit['logger'];
        $records = $audit['records'];

        try {
            file_put_contents($dir . '/php_error.log', str_repeat("[30-Dec-2026 10:00:00 UTC] Rotate test line\n", 20));
            $service = new SystemLogService($dir, $auditLogger);

            $rot = $service->rotateLogsNow(actorUserId: 3, ipAddress: '127.0.0.1', userAgent: 'AdminBrowser');
            $this->assertSame(1, $rot->rotatedFiles, 'Aktive Logdatei wurde rotiert');
            $this->assertSame(0, (int) filesize($dir . '/php_error.log'), 'Aktive Logdatei wurde per copytruncate geleert');
            $this->assertTrue(
                is_file($dir . '/php_error.log.1.gz') || is_file($dir . '/php_error.log.1'),
                'Rotiertes Generation-1-Archiv existiert'
            );

            $this->assertSame(1, $records->count(), 'Manuelle Rotation erzeugt exakt einen Audit-Log-Eintrag');
            $auditDto = $records[0];
            $this->assertSame('system_log', $auditDto->entityType, 'Entity-Typ system_log');
            $this->assertSame('log_rotated', $auditDto->action, 'Audit-Action log_rotated');
            $this->assertSame(3, $auditDto->actorUserId, 'Akteur-ID im Rotations-Audit');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testPhpIniDiagnosticAndDemoModeMasking(): void
    {
        $dir = $this->createTempDir();
        try {
            $outsideDiag = (new SystemLogService($dir, phpErrorLogOverride: '/var/log/php-fpm/error.log', demoModeOverride: false))
                ->getPhpErrorLogDiagnostic();
            $this->assertTrue($outsideDiag->showWarning, 'Externes php.ini error_log löst Diagnose-Hinweis aus');
            $this->assertSame(false, $outsideDiag->pointsInsideStorageLogs, 'Externes error_log liegt außerhalb storage/logs/');
            $this->assertContains('php_error.log', $outsideDiag->recommendedDirective, 'Empfohlene php.ini-Direktive enthält php_error.log');

            $insidePath = realpath($dir) . DIRECTORY_SEPARATOR . 'php_error.log';
            $insideDiag = (new SystemLogService($dir, phpErrorLogOverride: $insidePath, demoModeOverride: false))
                ->getPhpErrorLogDiagnostic();
            $this->assertSame(false, $insideDiag->showWarning, 'Internes error_log unter storage/logs/ löst keine Warnung aus');
            $this->assertTrue($insideDiag->pointsInsideStorageLogs, 'Internes error_log korrekt erkannt');

            $demoDiag = (new SystemLogService($dir, phpErrorLogOverride: '/var/log/secret-host-path.log', demoModeOverride: true))
                ->getPhpErrorLogDiagnostic();
            $this->assertSame(false, $demoDiag->showWarning, 'Demo-Modus unterdrückt php.ini-Diagnosehinweis');
            $this->assertTrue($demoDiag->hiddenInDemo, 'Demo-Modus setzt hiddenInDemo=true');
            $this->assertSame('', $demoDiag->errorLogSetting, 'Demo-Modus gibt keine Serverpfade preis');
        } finally {
            $this->removeDirRecursive($dir);
        }
    }

    private function testErrorReferenceIdDemoModePollingNavigationHealthAndInfra(): void
    {
        // 1. Fehler-Referenz-ID Format & Eindeutigkeit
        $ref1 = SystemLogService::generateErrorReferenceId();
        $ref2 = SystemLogService::generateErrorReferenceId();
        $this->assertTrue(preg_match('/^ERR-\d{8}-[A-F0-9]{6}$/', $ref1) === 1, 'Fehler-Referenz-ID entspricht ERR-YYYYMMDD-XXXXXX');
        $this->assertTrue($ref1 !== $ref2, 'Aufeinanderfolgende Referenz-IDs sind verschieden');

        // 2. DemoMode sperrt system.logs.view
        $this->assertTrue(in_array('system.logs.view', DemoMode::forbiddenPermissions(), true), 'system.logs.view ist in DemoMode::FORBIDDEN_DEMO_PERMISSIONS');

        // 3. AuthMiddleware::isBackgroundPollPath nimmt /api/admin/logs/tail aus, nicht aber /api/admin/logs/entries
        $pollMethod = new ReflectionMethod(AuthMiddleware::class, 'isBackgroundPollPath');
        $this->assertTrue((bool) $pollMethod->invoke(null, '/api/admin/logs/tail'), '/api/admin/logs/tail verlängert Idle-Timeout nicht');
        $this->assertSame(false, (bool) $pollMethod->invoke(null, '/api/admin/logs/entries'), '/api/admin/logs/entries zählt als normale Benutzeraktion');

        // 4. NavigationService blendet Systembetrieb & Technik auch bei alleinigem system.logs.view ein
        $moduleServiceStub = new class extends ModuleManagementService {
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool
            {
                return true;
            }
        };
        $navDelegated = new NavigationService(
            moduleService:                 $moduleServiceStub,
            permissionChecker:             static fn(string $perm): bool => $perm === 'system.logs.view',
            mimResponderChecker:           static fn(int $uid): bool => false,
            pendingDualControlCounter:     static fn(): int => 0,
            openContractViolationsCounter: static fn(): int => 0,
            dueFollowUpsCounter:           static fn(int $uid, string $role): int => 0,
        );
        $groups = $navDelegated->buildForContext(new NavigationContextDto(
            currentPath: '/admin/settings/system',
            currentTab:  'logs',
            roleSlug:    'custom_ops',
            userId:      42,
        ));
        $foundLogsNavUrl = null;
        foreach ($groups as $g) {
            foreach ($g->items as $item) {
                if (str_starts_with($item->href, '/admin/settings/system')) {
                    $foundLogsNavUrl = $item->href;
                }
            }
        }
        $this->assertSame('/admin/settings/system?tab=logs', $foundLogsNavUrl, 'Delegierte Log-Rolle ohne system.settings landet direkt auf ?tab=logs');

        // 5. SystemHealthService verlinkt bei Log-Warnung auf Web-GUI (im Demo-Modus unterdrückt)
        $healthNormal = new SystemHealthService(basePath: $this->rootDir, demoModeOverride: false);
        $itemsNormal = $healthNormal->buildActionItems(
            ['status' => 'ok'],
            ['items' => []],
            ['connected' => true, 'pending_migrations' => 0],
            [
                'unwritable_paths'   => [],
                'hardening_status'   => 'ok',
                'disk_status'        => 'ok',
                'logs_status'        => 'warning',
                'logs_total_human'   => '300 MB',
                'logs_largest_file'  => 'php_error.log',
                'logs_largest_human' => '55 MB',
            ]
        );
        $foundHealthLink = false;
        foreach ($itemsNormal as $item) {
            foreach ($item['steps'] ?? [] as $step) {
                if (($step['action_url'] ?? '') === '/admin/settings/system?tab=logs&file=php_error.log') {
                    $foundHealthLink = true;
                }
            }
        }
        $this->assertTrue($foundHealthLink, 'SystemHealthService verlinkt Log-Warnung direkt in den Web-GUI-Tab');

        $healthDemo = new SystemHealthService(basePath: $this->rootDir, demoModeOverride: true);
        $itemsDemo = $healthDemo->buildActionItems(
            ['status' => 'ok'],
            ['items' => []],
            ['connected' => true, 'pending_migrations' => 0],
            ['logs_status' => 'warning', 'logs_total_human' => '300 MB', 'logs_largest_file' => 'php_error.log', 'logs_largest_human' => '55 MB']
        );
        $demoHasLink = false;
        foreach ($itemsDemo as $item) {
            foreach ($item['steps'] ?? [] as $step) {
                if (!empty($step['action_url'])) {
                    $demoHasLink = true;
                }
            }
        }
        $this->assertSame(false, $demoHasLink, 'Im Demo-Modus zeigt SystemHealthService keinen Log-Viewer-Link');

        // 6. Dockerfile protokolliert Docker-Worker nach storage/logs/worker.log (mit Symlink-Prüfung)
        $dockerfile = (string) file_get_contents($this->rootDir . '/Dockerfile');
        $this->assertContains('WORKER_LOG_FILE="/var/www/html/storage/logs/worker.log"', $dockerfile, 'Dockerfile definiert worker.log');
        $this->assertContains('[ ! -L "$WORKER_LOG_FILE" ]', $dockerfile, 'Dockerfile prüft Symlink-Schutz vor Append');

        // 7. Alle 4 Multi-DBMS-Migrationen 109 existieren und legen system.logs.view mit 4AP an
        $migrationPaths = [
            'database/migrations/109_add_system_logs_permission.sql',
            'database/migrations/mysql/109_add_system_logs_permission.sql',
            'database/migrations/pgsql/109_add_system_logs_permission.sql',
            'database/migrations/sqlsrv/109_add_system_logs_permission.sql',
        ];
        foreach ($migrationPaths as $relPath) {
            $full = $this->rootDir . '/' . $relPath;
            $this->assertTrue(is_file($full), 'Migration existiert: ' . $relPath);
            $sql = (string) file_get_contents($full);
            $this->assertContains('system.logs.view', $sql, 'Migration enthält system.logs.view: ' . $relPath);
        }
    }
}
