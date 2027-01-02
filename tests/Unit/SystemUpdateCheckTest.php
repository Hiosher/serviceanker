<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\LocaleContext;
use App\Enums\SystemUpdateStatus;
use App\Services\SystemHealthService;
use App\Services\SystemUpdateCheckService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class SystemUpdateCheckTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        LocaleContext::set('de');

        $this->testParseRealRepositoryDockerPins();
        $this->testOfflineDockerDriftAndBareMetalNoFalsePositives();
        $this->testMysqlFourSegmentNormalizationPreventsFalsePositive();
        $this->testOnlineCheckUpToDateAndUpdateAvailableAndDigestDrift();
        $this->testOnlineCheckOtherDatabaseEnginesAndOfflineGracefulDegradation();
        $this->testReleaseUrlSanitizationAndCacheReevaluationAfterRebuild();
        $this->testCacheSymlinkProtection();
        $this->testSystemHealthIntegrationAndActionItems();
        $this->testSecurityAndFrontendGuardrails();

        echo "✅ [OK] SystemUpdateCheckTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testParseRealRepositoryDockerPins(): void
    {
        $service = new SystemUpdateCheckService($this->rootDir, isDockerOverride: true);
        $pins = $service->parseLocalDockerPins();

        $this->assertTrue(is_array($pins['php']), 'Dockerfile PHP-Pin wird geparst');
        $this->assertSame('php', $pins['php']['repository'] ?? null);
        $this->assertSame('8.4', $pins['php']['branch'] ?? null);
        $this->assertSame('apache-bookworm', $pins['php']['variant'] ?? null);
        $this->assertSame('8.4-apache-bookworm', $pins['php']['floating_tag'] ?? null);
        $this->assertTrue(
            preg_match('/^sha256:[a-f0-9]{64}$/', (string) ($pins['php']['digest'] ?? '')) === 1,
            'Dockerfile PHP-Pin enthält gültigen SHA-256-Digest'
        );

        $this->assertTrue(is_array($pins['mysql']), 'docker-compose.yml MySQL-Pin wird geparst');
        $this->assertSame('8.4', $pins['mysql']['branch'] ?? null);
        $this->assertTrue(
            preg_match('/^sha256:[a-f0-9]{64}$/', (string) ($pins['mysql']['digest'] ?? '')) === 1,
            'docker-compose.yml MySQL-Pin enthält gültigen SHA-256-Digest'
        );

        $this->assertTrue(is_array($pins['mailpit']), 'docker-compose.yml Mailpit-Pin wird geparst');
        $this->assertTrue(
            preg_match('/^sha256:[a-f0-9]{64}$/', (string) ($pins['mailpit']['digest'] ?? '')) === 1,
            'docker-compose.yml Mailpit-Pin enthält gültigen SHA-256-Digest'
        );
    }

    private function testOfflineDockerDriftAndBareMetalNoFalsePositives(): void
    {
        $tmpDir = $this->createFixtureRepo(
            appVersion: '1.7.0',
            phpTag:     '8.4.29-apache-bookworm',
            phpDigest:  'sha256:' . str_repeat('a', 64),
            mysqlTag:   '8.4.13.1',
            mysqlDigest:'sha256:' . str_repeat('b', 64),
            mailpitTag: 'v1.35.2',
            mailpitDigest: 'sha256:' . str_repeat('c', 64),
            withProdCompose: true
        );

        try {
            // 1. Docker-Betrieb mit veralteter laufender PHP- & MySQL-Runtime -> sofortiger lokaler Drift
            $httpCalled = false;
            $dockerSvc = new SystemUpdateCheckService(
                basePath:                $tmpDir,
                httpFetcher:             static function () use (&$httpCalled): array {
                    $httpCalled = true;
                    return ['http_code' => 500, 'body' => ''];
                },
                isDockerOverride:        true,
                phpVersionOverride:      '8.4.4',
                appVersionOverride:      '1.7.0',
                appEnvOverride:          'production',
                demoModeOverride:        false,
                readOnlyRevisorOverride: false,
            );

            $report = $dockerSvc->getStatusSnapshot([
                'connected'   => true,
                'driver'      => 'mysql',
                'raw_version' => '8.4.4',
                'version'     => '8.4.4',
                'is_mariadb'  => false,
            ]);

            $this->assertFalse($httpCalled, 'getStatusSnapshot() darf niemals ausgehende HTTP-Requests senden');
            $this->assertTrue($report->isDocker, 'Docker-Modus wird gemeldet');
            $this->assertTrue($report->isProductionCompose, 'Produktions-Compose-Override wird erkannt');
            $this->assertSame('warning', $report->overallStatus);
            $this->assertSame(2, $report->rebuildRequiredCount, 'PHP und MySQL melden Container-Drift');
            $this->assertFalse($report->hasOnlineCheck);

            $byKey = $this->indexComponents($report->components);
            $this->assertSame(SystemUpdateStatus::REBUILD_REQUIRED, $byKey['php']->status);
            $this->assertTrue($byKey['php']->runtimeDrift);
            $this->assertStringContains('docker-compose.prod.yml', (string) $byKey['php']->updateCommand);
            $this->assertStringContains('build --pull app worker', (string) $byKey['php']->updateCommand);

            $this->assertSame(SystemUpdateStatus::REBUILD_REQUIRED, $byKey['database']->status);
            $this->assertTrue($byKey['database']->runtimeDrift);
            $this->assertStringContains('pull db', (string) $byKey['database']->updateCommand);
            $this->assertSame(2, count($report->recommendedCommands));

            // 2. Bare-Metal-Betrieb mit PHP 8.4.4 trotz Dockerfile 8.4.29 -> KEIN Container-Drift-Fehlalarm
            $bareMetalSvc = new SystemUpdateCheckService(
                basePath:                $tmpDir,
                isDockerOverride:        false,
                phpVersionOverride:      '8.4.4',
                appVersionOverride:      '1.7.0',
                appEnvOverride:          'production',
                demoModeOverride:        false,
                readOnlyRevisorOverride: false,
            );

            $bmReport = $bareMetalSvc->getStatusSnapshot([
                'connected'   => true,
                'driver'      => 'mysql',
                'raw_version' => '8.4.4',
                'version'     => '8.4.4',
                'is_mariadb'  => false,
            ]);

            $this->assertFalse($bmReport->isDocker);
            $this->assertSame(0, $bmReport->rebuildRequiredCount, 'Bare-Metal erzeugt keinen Dockerfile-Drift-Alarm');
            $bmByKey = $this->indexComponents($bmReport->components);
            $this->assertSame(SystemUpdateStatus::UNCHECKED, $bmByKey['php']->status);
            $this->assertNull($bmByKey['php']->pinnedImage, 'Bare-Metal zeigt keinen Docker-Pin bei PHP');
            $this->assertSame(SystemUpdateStatus::UNCHECKED, $bmByKey['database']->status);
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testMysqlFourSegmentNormalizationPreventsFalsePositive(): void
    {
        $tmpDir = $this->createFixtureRepo(
            appVersion:    '1.7.0',
            phpTag:        '8.4.29-apache-bookworm',
            phpDigest:     'sha256:' . str_repeat('a', 64),
            mysqlTag:      '8.4.13.1',
            mysqlDigest:   'sha256:' . str_repeat('b', 64),
            mailpitTag:    'v1.35.2',
            mailpitDigest: 'sha256:' . str_repeat('c', 64),
        );

        try {
            $svc = new SystemUpdateCheckService(
                basePath:           $tmpDir,
                isDockerOverride:   true,
                phpVersionOverride: '8.4.29',
                appVersionOverride: '1.7.0',
            );

            // Oracle MySQL 8.4.13.1 meldet SELECT VERSION() = '8.4.13'
            $report = $svc->getStatusSnapshot([
                'connected'   => true,
                'driver'      => 'mysql',
                'raw_version' => '8.4.13',
                'version'     => '8.4.13',
                'is_mariadb'  => false,
            ]);

            $byKey = $this->indexComponents($report->components);
            $this->assertSame(0, $report->rebuildRequiredCount, '8.4.13 gegen Pin 8.4.13.1 darf keinen Fehlalarm auslösen');
            $this->assertFalse($byKey['database']->runtimeDrift);
            $this->assertSame(SystemUpdateStatus::UNCHECKED, $byKey['database']->status);
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testOnlineCheckUpToDateAndUpdateAvailableAndDigestDrift(): void
    {
        $phpDigest     = 'sha256:' . str_repeat('1', 64);
        $mysqlDigest   = 'sha256:' . str_repeat('2', 64);
        $mailpitDigest = 'sha256:' . str_repeat('3', 64);

        $tmpDir = $this->createFixtureRepo(
            appVersion:    '1.7.0',
            phpTag:        '8.4.29-apache-bookworm',
            phpDigest:     $phpDigest,
            mysqlTag:      '8.4.13.1',
            mysqlDigest:   $mysqlDigest,
            mailpitTag:    'v1.35.2',
            mailpitDigest: $mailpitDigest,
        );

        try {
            $dbInfo = [
                'connected'   => true,
                'driver'      => 'mysql',
                'raw_version' => '8.4.13',
                'version'     => '8.4.13',
                'is_mariadb'  => false,
            ];

            // Fall A: Alles aktuell
            $upToDateFetcher = static function (string $url) use ($phpDigest, $mysqlDigest, $mailpitDigest): array {
                if (str_contains($url, 'api.github.com')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'tag_name'     => 'v1.7.0',
                        'published_at' => '2027-01-02T07:00:00Z',
                        'html_url'     => 'https://github.com/Hiosher/serviceanker/releases/tag/v1.7.0',
                    ])];
                }
                if (str_contains($url, 'www.php.net')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'version' => '8.4.29',
                        'date'    => '17 Dec 2026',
                    ])];
                }
                if (str_contains($url, 'library/php/tags/8.4-apache-bookworm')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'name'            => '8.4-apache-bookworm',
                        'digest'          => $phpDigest,
                        'tag_last_pushed' => '2026-12-19T10:04:14Z',
                    ])];
                }
                if (str_contains($url, 'library/mysql/tags')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'results' => [
                            ['name' => '8.4', 'digest' => $mysqlDigest, 'tag_last_pushed' => '2026-12-22T05:02:52Z'],
                            ['name' => '8.4.13', 'digest' => $mysqlDigest, 'tag_last_pushed' => '2026-12-22T05:02:58Z'],
                            ['name' => '8.4.13.1', 'digest' => $mysqlDigest, 'tag_last_pushed' => '2026-12-22T05:03:03Z'],
                        ],
                    ])];
                }
                if (str_contains($url, 'axllent/mailpit/tags')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'results' => [
                            ['name' => 'latest', 'digest' => $mailpitDigest, 'tag_last_pushed' => '2027-01-01T20:51:27Z'],
                            ['name' => 'v1.35.2', 'digest' => $mailpitDigest, 'tag_last_pushed' => '2027-01-01T20:51:30Z'],
                        ],
                    ])];
                }
                throw new RuntimeException('Unerwartete URL: ' . $url);
            };

            $svcA = new SystemUpdateCheckService($tmpDir, $upToDateFetcher, true, '8.4.29', '1.7.0', 'production', false, false);
            $repA = $svcA->checkForUpdates($dbInfo);

            $this->assertSame('ok', $repA->overallStatus);
            $this->assertTrue($repA->hasOnlineCheck);
            $this->assertFalse($repA->fromCache);
            $this->assertSame(0, $repA->updatesAvailableCount);
            $this->assertSame(0, $repA->rebuildRequiredCount);
            $this->assertSame(0, $repA->optionalUpdatesCount);
            foreach ($repA->components as $c) {
                $this->assertSame(SystemUpdateStatus::UP_TO_DATE, $c->status, "Komponente {$c->key} ist aktuell");
            }

            // Fall B: Neuere Releases für alle 4 Komponenten (Mailpit zählt nur als optional)
            $newPhpDigest     = 'sha256:' . str_repeat('4', 64);
            $newMysqlDigest   = 'sha256:' . str_repeat('5', 64);
            $newMailpitDigest = 'sha256:' . str_repeat('6', 64);

            $updatesFetcher = static function (string $url) use ($newPhpDigest, $newMysqlDigest, $newMailpitDigest): array {
                if (str_contains($url, 'api.github.com')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'tag_name'     => 'v1.8.0',
                        'published_at' => '2027-02-01T12:00:00Z',
                        'html_url'     => 'https://github.com/Hiosher/serviceanker/releases/tag/v1.8.0',
                    ])];
                }
                if (str_contains($url, 'www.php.net')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'version' => '8.4.30',
                        'date'    => '15 Jan 2027',
                    ])];
                }
                if (str_contains($url, 'library/php/tags/8.4-apache-bookworm')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'name'            => '8.4-apache-bookworm',
                        'digest'          => $newPhpDigest,
                        'tag_last_pushed' => '2027-01-16T08:00:00Z',
                    ])];
                }
                if (str_contains($url, 'library/mysql/tags')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'results' => [
                            ['name' => '8.4', 'digest' => $newMysqlDigest, 'tag_last_pushed' => '2027-01-20T05:00:00Z'],
                            ['name' => '8.4.14', 'digest' => $newMysqlDigest, 'tag_last_pushed' => '2027-01-20T05:01:00Z'],
                        ],
                    ])];
                }
                if (str_contains($url, 'axllent/mailpit/tags')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'results' => [
                            ['name' => 'latest', 'digest' => $newMailpitDigest, 'tag_last_pushed' => '2027-01-18T10:00:00Z'],
                            ['name' => 'v1.36.0', 'digest' => $newMailpitDigest, 'tag_last_pushed' => '2027-01-18T10:01:00Z'],
                        ],
                    ])];
                }
                throw new RuntimeException('Unerwartete URL: ' . $url);
            };

            $svcB = new SystemUpdateCheckService($tmpDir, $updatesFetcher, true, '8.4.29', '1.7.0', 'production', false, false);
            $repB = $svcB->checkForUpdates($dbInfo);

            $this->assertSame('warning', $repB->overallStatus);
            $this->assertSame(3, $repB->updatesAvailableCount, '3 produktive Updates (App, PHP, MySQL)');
            $this->assertSame(1, $repB->optionalUpdatesCount, '1 optionales Dev-Update (Mailpit)');
            $byKeyB = $this->indexComponents($repB->components);
            $this->assertSame(SystemUpdateStatus::UPDATE_AVAILABLE, $byKeyB['serviceanker']->status);
            $this->assertSame('1.8.0', $byKeyB['serviceanker']->latestVersion);
            $this->assertSame(SystemUpdateStatus::UPDATE_AVAILABLE, $byKeyB['php']->status);
            $this->assertSame('8.4.30-apache-bookworm', $byKeyB['php']->latestTag);
            $this->assertSame(SystemUpdateStatus::UPDATE_AVAILABLE, $byKeyB['database']->status);
            $this->assertSame('8.4.14', $byKeyB['database']->latestVersion);
            $this->assertSame(SystemUpdateStatus::UPDATE_AVAILABLE, $byKeyB['mailpit']->status);
            $this->assertTrue($byKeyB['mailpit']->isOptionalDevTool);

            // Fall C: Gleiche PHP-/MySQL-Version, aber neuerer Docker-Hub-Digest (Security-Rebuild!)
            $digestRebuildFetcher = static function (string $url) use ($newPhpDigest, $newMysqlDigest, $mailpitDigest): array {
                if (str_contains($url, 'api.github.com')) {
                    return ['http_code' => 200, 'body' => json_encode(['tag_name' => 'v1.7.0'])];
                }
                if (str_contains($url, 'www.php.net')) {
                    return ['http_code' => 200, 'body' => json_encode(['version' => '8.4.29', 'date' => '17 Dec 2026'])];
                }
                if (str_contains($url, 'library/php/tags/8.4-apache-bookworm')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'name'            => '8.4-apache-bookworm',
                        'digest'          => $newPhpDigest,
                        'tag_last_pushed' => '2027-01-05T08:00:00Z',
                    ])];
                }
                if (str_contains($url, 'library/mysql/tags')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'results' => [
                            ['name' => '8.4', 'digest' => $newMysqlDigest, 'tag_last_pushed' => '2027-01-05T05:00:00Z'],
                            ['name' => '8.4.13.1', 'digest' => $newMysqlDigest, 'tag_last_pushed' => '2027-01-05T05:01:00Z'],
                        ],
                    ])];
                }
                return ['http_code' => 200, 'body' => json_encode([
                    'results' => [
                        ['name' => 'latest', 'digest' => $mailpitDigest],
                        ['name' => 'v1.35.2', 'digest' => $mailpitDigest],
                    ],
                ])];
            };

            $svcC = new SystemUpdateCheckService($tmpDir, $digestRebuildFetcher, true, '8.4.29', '1.7.0', 'production', false, false);
            $repC = $svcC->checkForUpdates($dbInfo);
            $byKeyC = $this->indexComponents($repC->components);

            $this->assertSame(SystemUpdateStatus::IMAGE_REBUILD_AVAILABLE, $byKeyC['php']->status);
            $this->assertTrue($byKeyC['php']->digestDrift);
            $this->assertSame(SystemUpdateStatus::IMAGE_REBUILD_AVAILABLE, $byKeyC['database']->status);
            $this->assertTrue($byKeyC['database']->digestDrift);
            $this->assertSame(2, $repC->updatesAvailableCount);
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testOnlineCheckOtherDatabaseEnginesAndOfflineGracefulDegradation(): void
    {
        $tmpDir = $this->createFixtureRepo(
            appVersion: '1.7.0',
            phpTag:     '8.4.29-apache-bookworm',
            phpDigest:  'sha256:' . str_repeat('a', 64),
            mysqlTag:   '8.4.13.1',
            mysqlDigest:'sha256:' . str_repeat('b', 64),
            mailpitTag: null,
            mailpitDigest: null,
        );

        try {
            // PostgreSQL + partieller Ausfall von GitHub (Graceful Degradation)
            $pgFetcher = static function (string $url): array {
                if (str_contains($url, 'api.github.com')) {
                    throw new RuntimeException('Connection timed out');
                }
                if (str_contains($url, 'www.php.net')) {
                    return ['http_code' => 200, 'body' => json_encode(['version' => '8.4.29', 'date' => '17 Dec 2026'])];
                }
                if (str_contains($url, 'library/postgres/tags')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'results' => [
                            ['name' => '16.4', 'digest' => 'sha256:' . str_repeat('7', 64)],
                            ['name' => '16.8', 'digest' => 'sha256:' . str_repeat('8', 64)],
                        ],
                    ])];
                }
                return ['http_code' => 503, 'body' => ''];
            };

            $svcPg = new SystemUpdateCheckService($tmpDir, $pgFetcher, false, '8.4.29', '1.7.0', 'production', false, false);
            $repPg = $svcPg->checkForUpdates([
                'connected'   => true,
                'driver'      => 'pgsql',
                'raw_version' => 'PostgreSQL 16.4 on x86_64-pc-linux-gnu',
                'version'     => '16.4',
                'is_mariadb'  => false,
            ]);
            $byKeyPg = $this->indexComponents($repPg->components);
            $this->assertSame(SystemUpdateStatus::UNREACHABLE, $byKeyPg['serviceanker']->status);
            $this->assertSame(SystemUpdateStatus::UP_TO_DATE, $byKeyPg['php']->status);
            $this->assertSame(SystemUpdateStatus::UPDATE_AVAILABLE, $byKeyPg['database']->status);
            $this->assertSame('16.8', $byKeyPg['database']->latestVersion);
            $this->assertSame(1, $repPg->unreachableCount);

            // MS SQL Server -> Status MANUAL, ohne externen DB-Call
            $sqlsrvCalled = false;
            $msFetcher = static function (string $url) use (&$sqlsrvCalled): array {
                if (str_contains($url, 'hub.docker.com')) {
                    $sqlsrvCalled = true;
                }
                if (str_contains($url, 'api.github.com')) {
                    return ['http_code' => 200, 'body' => json_encode(['tag_name' => 'v1.7.0'])];
                }
                return ['http_code' => 200, 'body' => json_encode(['version' => '8.4.29'])];
            };

            $svcMs = new SystemUpdateCheckService($tmpDir, $msFetcher, false, '8.4.29', '1.7.0', 'production', false, false);
            $repMs = $svcMs->checkForUpdates([
                'connected'   => true,
                'driver'      => 'sqlsrv',
                'raw_version' => 'Microsoft SQL Server 2022 (RTM-CU15)',
                'version'     => 'MS-SQL',
                'is_mariadb'  => false,
            ]);
            $byKeyMs = $this->indexComponents($repMs->components);
            $this->assertSame(SystemUpdateStatus::MANUAL, $byKeyMs['database']->status);
            $this->assertFalse($sqlsrvCalled, 'MS SQL Server löst keinen Docker-Hub-Abruf aus');
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testReleaseUrlSanitizationAndCacheReevaluationAfterRebuild(): void
    {
        $oldDigest = 'sha256:' . str_repeat('a', 64);
        $newDigest = 'sha256:' . str_repeat('f', 64);

        $tmpDir = $this->createFixtureRepo(
            appVersion:    '1.7.0',
            phpTag:        '8.4.28-apache-bookworm',
            phpDigest:     $oldDigest,
            mysqlTag:      '8.4.13.1',
            mysqlDigest:   'sha256:' . str_repeat('b', 64),
            mailpitTag:    null,
            mailpitDigest: null,
        );

        try {
            $fetcher = static function (string $url) use ($newDigest): array {
                if (str_contains($url, 'api.github.com')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'tag_name' => 'v1.7.0',
                        'html_url' => 'javascript:alert(1)',
                    ])];
                }
                if (str_contains($url, 'www.php.net')) {
                    return ['http_code' => 200, 'body' => json_encode(['version' => '8.4.29', 'date' => '17 Dec 2026'])];
                }
                if (str_contains($url, 'library/php/tags/8.4-apache-bookworm')) {
                    return ['http_code' => 200, 'body' => json_encode([
                        'name'   => '8.4-apache-bookworm',
                        'digest' => $newDigest,
                    ])];
                }
                return ['http_code' => 200, 'body' => json_encode([
                    'results' => [
                        ['name' => '8.4', 'digest' => 'sha256:' . str_repeat('b', 64)],
                        ['name' => '8.4.13.1', 'digest' => 'sha256:' . str_repeat('b', 64)],
                    ],
                ])];
            };

            $dbInfo = ['connected' => true, 'driver' => 'mysql', 'raw_version' => '8.4.13', 'version' => '8.4.13', 'is_mariadb' => false];

            $svc1 = new SystemUpdateCheckService($tmpDir, $fetcher, true, '8.4.28', '1.7.0', 'production', false, false);
            $rep1 = $svc1->checkForUpdates($dbInfo);
            $byKey1 = $this->indexComponents($rep1->components);

            $this->assertSame(
                'https://github.com/Hiosher/serviceanker/releases',
                $byKey1['serviceanker']->releaseUrl,
                'Unsichere javascript:-Release-URL wird gegen die Allowlist abgewiesen'
            );
            $this->assertSame(SystemUpdateStatus::UPDATE_AVAILABLE, $byKey1['php']->status);
            $this->assertTrue(is_file($tmpDir . '/storage/cache/system_update_check.json'), 'JSON-Cache wurde persistiert');

            // Container wird auf 8.4.29 + neuen Digest aktualisiert -> Offline-Snapshot bewertet sofort gegen Cache neu!
            file_put_contents(
                $tmpDir . '/Dockerfile',
                "ARG PHP_BASE_IMAGE=php:8.4.29-apache-bookworm@{$newDigest}\nFROM \${PHP_BASE_IMAGE}\n"
            );

            $svc2 = new SystemUpdateCheckService($tmpDir, null, true, '8.4.29', '1.7.0', 'production', false, false);
            $rep2 = $svc2->getStatusSnapshot($dbInfo);
            $byKey2 = $this->indexComponents($rep2->components);

            $this->assertTrue($rep2->fromCache, 'Snapshot lädt Upstream-Daten aus lokalem Cache');
            $this->assertSame(SystemUpdateStatus::UP_TO_DATE, $byKey2['php']->status, 'Nach Container-Rebuild springt Status sofort auf Aktuell');
            $this->assertSame('ok', $rep2->overallStatus);
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testCacheSymlinkProtection(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        $tmpDir = $this->createFixtureRepo('1.7.0', '8.4.29-apache-bookworm', 'sha256:' . str_repeat('a', 64), '8.4.13.1', 'sha256:' . str_repeat('b', 64), null, null);
        $victimFile = $tmpDir . '/victim.txt';
        file_put_contents($victimFile, 'UNTOUCHED');
        @mkdir($tmpDir . '/storage/cache', 0750, true);
        @symlink($victimFile, $tmpDir . '/storage/cache/system_update_check.json');

        try {
            $svc = new SystemUpdateCheckService(
                $tmpDir,
                static fn(): array => ['http_code' => 200, 'body' => json_encode(['tag_name' => 'v1.7.0', 'version' => '8.4.29'])],
                false,
                '8.4.29',
                '1.7.0'
            );
            $svc->checkForUpdates(['connected' => true, 'driver' => 'sqlsrv', 'raw_version' => 'Microsoft SQL Server']);

            $this->assertSame('UNTOUCHED', file_get_contents($victimFile), 'Symlink-Ziel darf niemals vom Update-Cache überschrieben werden');
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testSystemHealthIntegrationAndActionItems(): void
    {
        $tmpDir = $this->createFixtureRepo(
            appVersion:    '1.7.0',
            phpTag:        '8.4.29-apache-bookworm',
            phpDigest:     'sha256:' . str_repeat('a', 64),
            mysqlTag:      '8.4.13.1',
            mysqlDigest:   'sha256:' . str_repeat('b', 64),
            mailpitTag:    null,
            mailpitDigest: null,
        );

        try {
            $updateSvc = new SystemUpdateCheckService(
                basePath:           $tmpDir,
                isDockerOverride:   true,
                phpVersionOverride: '8.4.4',
                appVersionOverride: '1.7.0',
                appEnvOverride:     'local',
                demoModeOverride:   false,
            );
            $healthSvc = new SystemHealthService(null, $tmpDir, 'local', false, $updateSvc);
            $updatesArr = $updateSvc->getStatusSnapshot(['connected' => true, 'driver' => 'mysql', 'raw_version' => '8.4.13', 'version' => '8.4.13', 'is_mariadb' => false])->toArray();

            $actions = $healthSvc->buildActionItems(
                ['status' => 'ok', 'branch' => '8.4'],
                ['items' => []],
                ['connected' => true, 'pending_migrations' => 0, 'status' => 'ok'],
                ['status' => 'ok', 'disk_status' => 'ok', 'logs_status' => 'ok', 'hardening_status' => 'ok', 'unwritable_paths' => [], 'writable_protected_paths' => []],
                $updatesArr
            );

            $this->assertSame(1, count($actions), 'Docker-PHP-Drift erzeugt genau 1 Handlungsschritt');
            $this->assertSame('Container & Updates', $actions[0]['category']);
            $this->assertStringContains('8.4.4 -> 8.4.29', $actions[0]['summary']);
            $this->assertTrue(count($actions[0]['steps']) >= 1);
            $this->assertStringContains('docker compose build --pull app worker', (string) $actions[0]['steps'][0]['command']);
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    private function testSecurityAndFrontendGuardrails(): void
    {
        $routesSrc = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assertStringContains("'/api/admin/system/update-check'", $routesSrc);
        $this->assertStringContains('SystemUpdateApiController::class', $routesSrc);

        $ctrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/SystemUpdateApiController.php');
        $this->assertStringContains('declare(strict_types=1);', $ctrlSrc);
        $this->assertStringContains('Session::isReadOnlyRevisor()', $ctrlSrc);
        $this->assertStringContains('DemoMode::isEnabled()', $ctrlSrc);
        $this->assertStringContains('RateLimiter::attempt(', $ctrlSrc);
        $this->assertTrue(!str_contains($ctrlSrc, 'RateLimiter::consume('), 'Kein nicht-existentes RateLimiter::consume()');
        $this->assertStringContains('Session::releaseLock()', $ctrlSrc);

        // Echte Laufzeitprüfung: RateLimiter::attempt() & SystemUpdateApiController instanziierbar
        $rlDir = sys_get_temp_dir() . '/sa_update_rl_' . bin2hex(random_bytes(4));
        mkdir($rlDir, 0750, true);
        try {
            $rl1 = \App\Core\RateLimiter::attempt('admin_system_update_check', '42', 2, 600, null, $rlDir);
            $rl2 = \App\Core\RateLimiter::attempt('admin_system_update_check', '42', 2, 600, null, $rlDir);
            $rl3 = \App\Core\RateLimiter::attempt('admin_system_update_check', '42', 2, 600, null, $rlDir);
            $this->assertTrue($rl1['allowed'] && $rl2['allowed'], 'Erste zwei RateLimiter::attempt()-Aufrufe erlaubt');
            $this->assertFalse($rl3['allowed'], 'Dritter Aufruf über Limit wird gedrosselt');
        } finally {
            $this->removeDir($rlDir);
        }
        $controller = new \App\Controllers\Api\SystemUpdateApiController();
        $this->assertTrue(method_exists($controller, 'check'), 'SystemUpdateApiController::check() existiert');

        $demoSrc = (string) file_get_contents($this->rootDir . '/app/Core/DemoMode.php');
        $this->assertStringContains("'/api/admin/system/update-check'", $demoSrc);

        $svcSrc = (string) file_get_contents($this->rootDir . '/app/Services/SystemUpdateCheckService.php');
        $this->assertStringContains('UrlSafetyValidator::assertSafeOutgoingUrl(', $svcSrc);
        $this->assertStringContains('UrlSafetyValidator::applyOptionalCorporateProxy(', $svcSrc);
        $this->assertStringContains('UrlSafetyValidator::execCurlBounded(', $svcSrc);

        $viewSrc = (string) file_get_contents($this->rootDir . '/views/admin/settings/system.php');
        $this->assertStringContains('id="system-update-check-card"', $viewSrc);
        $this->assertStringContains('data-fs-key="admin_system_updates"', $viewSrc);
        $this->assertStringContains('safe_href($compReleaseUrl)', $viewSrc);

        $jsSrc = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/admin_settings.js');
        $this->assertStringContains('function initSystemUpdateCheck()', $jsSrc);
        $this->assertStringContains('initSystemUpdateCheck,', $jsSrc);
        $this->assertStringContains('X-CSRF-Token', $jsSrc);
        $this->assertStringContains('payload?.error?.message', $jsSrc);
    }

    /**
     * @param list<\App\DTOs\SystemUpdateComponentDto> $components
     * @return array<string, \App\DTOs\SystemUpdateComponentDto>
     */
    private function indexComponents(array $components): array
    {
        $map = [];
        foreach ($components as $c) {
            $map[$c->key] = $c;
        }
        return $map;
    }

    private function createFixtureRepo(
        string $appVersion,
        string $phpTag,
        string $phpDigest,
        string $mysqlTag,
        string $mysqlDigest,
        ?string $mailpitTag,
        ?string $mailpitDigest,
        bool $withProdCompose = false
    ): string {
        $dir = sys_get_temp_dir() . '/sa_update_check_' . bin2hex(random_bytes(5));
        mkdir($dir . '/storage/cache', 0750, true);
        file_put_contents($dir . '/VERSION', $appVersion . "\n");
        file_put_contents(
            $dir . '/Dockerfile',
            "ARG PHP_BASE_IMAGE=php:{$phpTag}@{$phpDigest}\nFROM \${PHP_BASE_IMAGE}\n"
        );

        $compose = "services:\n  db:\n    image: mysql:{$mysqlTag}@{$mysqlDigest}\n";
        if ($mailpitTag !== null && $mailpitDigest !== null) {
            $compose .= "  mailpit:\n    image: axllent/mailpit:{$mailpitTag}@{$mailpitDigest}\n";
        }
        file_put_contents($dir . '/docker-compose.yml', $compose);

        if ($withProdCompose) {
            file_put_contents($dir . '/docker-compose.prod.yml', "services:\n  app:\n    read_only: true\n");
        }

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDir($path);
            }
        }
        @rmdir($dir);
    }

    private function assertTrue(bool $cond, string $msg = ''): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException('Assertion fehlgeschlagen (expected true): ' . $msg);
        }
    }

    private function assertFalse(bool $cond, string $msg = ''): void
    {
        $this->assertions++;
        if ($cond) {
            throw new RuntimeException('Assertion fehlgeschlagen (expected false): ' . $msg);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Assertion fehlgeschlagen: erwartet ' . var_export($expected, true)
                . ', erhalten ' . var_export($actual, true)
                . ($msg !== '' ? " ({$msg})" : '')
            );
        }
    }

    private function assertNull(mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException('Assertion fehlgeschlagen (expected null): ' . $msg);
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $msg = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: '{$needle}' nicht gefunden" . ($msg !== '' ? " ({$msg})" : ''));
        }
    }
}
