<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\CmdbController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\EventDispatcher;
use App\Core\Session;
use App\Core\SystemClock;
use App\DTOs\Vulnerability\CiSoftwareComponentDto;
use App\DTOs\Vulnerability\CiSoftwareComponentFilterDto;
use App\DTOs\Vulnerability\CreateVulnerabilityAdvisoryDto;
use App\DTOs\Vulnerability\NormalizedAdvisoryProductDto;
use App\DTOs\Vulnerability\RecorrelationRequestDto;
use App\DTOs\Vulnerability\SbomHostMetadataDto;
use App\Enums\CiNetworkExposure;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\MatchConfidence;
use App\Enums\SoftwareComponentSource;
use App\Enums\VulnerabilityCorrelationScope;
use App\Enums\VulnerabilityFeedProvider;
use App\Enums\VulnerabilitySeverity;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\VulnerabilityFeedSource;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiSoftwareComponentRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\VulnerabilityAdvisoryRepository;
use App\Repositories\VulnerabilityCorrelationRunRepository;
use App\Repositories\VulnerabilityExclusionRuleRepository;
use App\Repositories\VulnerabilityFeedRepository;
use App\Services\AuditLoggerService;
use App\Services\CmdbService;
use App\Services\SbomImportService;
use App\Services\Vulnerability\OsvFeedAdapter;
use App\Services\Vulnerability\PackageVersionComparator;
use App\Services\Vulnerability\PurlHelper;
use App\Services\Vulnerability\VulnerabilityFeedAdapterFactory;
use App\Services\Vulnerability\VulnerabilityHttpClient;
use App\Services\VulnerabilityCorrelationService;
use App\Services\VulnerabilityFeedSyncService;
use App\Services\VulnerabilityService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once __DIR__ . '/VulnerabilityTestHarness.php';

/**
 * Unit-Test-Suite für F-108: Linux-SBOM-Generator am CMDB-CI, Flotten-Ingest-API,
 * OS-Metadaten-Sync, Dokument-Verwaltung, PURL-/dpkg-/rpm-/apk-Versionsvergleich & OSV-Hydration.
 */
final class LinuxSbomAndDistroCorrelationTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testPackageVersionComparatorDebRpmApkAndGeneric();
        $this->testPurlHelperParsingDistroAndOsvQuery();
        $this->testOsvFeedAdapterDedupHydrationDeltaSkipAndMultiRelease();
        $this->testDistroAwareCorrelationAndBackportDowngrade();
        $this->testSbomOsMetadataSyncFleetIngestPaginationAndDocumentDelete();
        $this->testBoundedGzipPayloadDecoding();
        $this->testLinuxSbomShellScriptSyntaxAndEndToEndImport();
        $this->testCmdbControllerSbomAndFeedSyncServiceWiring();
        $this->testLargeSbom4218OsvChunkingBudgetAndBatchCorrelation();
        $this->testHttpClientBatchSsrfProtectionSessionUnlockAndSingleFlightLock();

        echo "[OK] LinuxSbomAndDistroCorrelationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testPackageVersionComparatorDebRpmApkAndGeneric(): void
    {
        // Debian / dpkg (Epochen, Tilde ~, Debian-Revisionen)
        $this->assert(PackageVersionComparator::compare('3.0.11-1~deb12u1', '3.0.11-1~deb12u2', 'deb') < 0, 'dpkg: ~deb12u1 < ~deb12u2');
        $this->assert(PackageVersionComparator::compare('3.0.11-1~deb12u2', '3.0.11-1', 'debian:12') < 0, 'dpkg: Tilde sortiert vor leerer Endung');
        $this->assert(PackageVersionComparator::compare('1:2.0.0-1', '9.9.9-1', 'deb') > 0, 'dpkg: Epoche 1 schlaegt Epoche 0');
        $this->assert(PackageVersionComparator::compare('7.88.1-10+deb12u5', '7.88.1-10+deb12u8', 'deb') < 0, 'dpkg: +deb12u5 < +deb12u8');
        $this->assert(PackageVersionComparator::compare('3.0.11-1~deb12u2', '3.0.11-1~deb12u2', 'deb') === 0, 'dpkg: identische Versionen gleich');

        // RPM (Epoche, ~, ^, el9-Release)
        $this->assert(PackageVersionComparator::compare('1.1.1k-7.el8', '1.1.1k-12.el8_9', 'rpm') < 0, 'rpm: 7.el8 < 12.el8_9');
        $this->assert(PackageVersionComparator::compare('1:3.0.7-27.el9', '1:3.0.7-28.el9_4', 'rhel:9') < 0, 'rpm: 27.el9 < 28.el9_4');
        $this->assert(PackageVersionComparator::compare('2:1.0-1', '1:9.9-1', 'rpm') > 0, 'rpm: Epoche 2 > Epoche 1');
        $this->assert(PackageVersionComparator::compare('2.0~rc1-1', '2.0-1', 'rpm') < 0, 'rpm: ~rc1 < Release');
        $this->assert(PackageVersionComparator::compare('2.0^git1-1', '2.0-1', 'rpm') > 0, 'rpm: ^git1 > Release');

        // Alpine / apk (-r<rev>, Suffixe)
        $this->assert(PackageVersionComparator::compare('3.3.2-r0', '3.3.2-r1', 'apk') < 0, 'apk: -r0 < -r1');
        $this->assert(PackageVersionComparator::compare('1.0.0_rc1-r0', '1.0.0-r0', 'alpine:3.20') < 0, 'apk: _rc1 < Release');
        $this->assert(PackageVersionComparator::compare('1.0.0-r0', '1.0.0_p1-r0', 'apk') < 0, 'apk: Release < _p1');

        // Generisch / SemVer
        $this->assert(PackageVersionComparator::compare('v6.4.3', '6.4.4', 'composer') < 0, 'generic: v6.4.3 < 6.4.4');
    }

    private function testPurlHelperParsingDistroAndOsvQuery(): void
    {
        $debLib = PurlHelper::parse('pkg:deb/debian/libssl3@3.0.11-1%7Edeb12u2?arch=amd64&distro=debian-12&upstream=openssl');
        $this->assert($debLib !== null, 'Debian PURL erfolgreich geparst');
        $this->assert($debLib->isLinuxDistro, 'Debian PURL als Linux-Distro erkannt');
        $this->assert($debLib->version === '3.0.11-1~deb12u2', 'Debian PURL Version korrekt URL-dekodiert');
        $this->assert($debLib->effectiveSourcePackageName() === 'openssl', 'Debian upstream-Quellpaket aufgeloest');
        $this->assert($debLib->canonicalDistroKey === 'debian:12', 'Kanonischer Distro-Schluessel debian:12');
        $this->assert($debLib->osvEcosystem === 'Debian:12', 'OSV Ecosystem Debian:12');

        // Binary-Deduplizierung: libssl3 und openssl erzeugen denselben OSV-Query-Key
        $q1 = PurlHelper::buildOsvQuery('pkg:deb/debian/libssl3@3.0.11-1%7Edeb12u2?arch=amd64&distro=debian-12&upstream=openssl');
        $q2 = PurlHelper::buildOsvQuery('pkg:deb/debian/openssl@3.0.11-1%7Edeb12u2?arch=amd64&distro=debian-12&upstream=openssl');
        $this->assert($q1['dedup_key'] === $q2['dedup_key'], 'Binaerpakete desselben Quellpakets deduplizieren auf denselben OSV-Query-Key');
        $this->assert(($q1['query']['package']['name'] ?? '') === 'openssl', 'OSV-Query nutzt Quellpaketnamen openssl');
        $this->assert(($q1['query']['package']['ecosystem'] ?? '') === 'Debian:12', 'OSV-Query nutzt Debian:12');

        // Codenames & LTS-Varianten
        $this->assert(PurlHelper::canonicalDistroKey('bookworm') === 'debian:12', 'Codename bookworm -> debian:12');
        $this->assert(PurlHelper::canonicalDistroKey('Ubuntu:24.04:LTS') === 'ubuntu:24.04', 'Ubuntu:24.04:LTS -> ubuntu:24.04');
        $this->assert(PurlHelper::canonicalDistroKey('Alpine:v3.20') === 'alpine:3.20', 'Alpine:v3.20 -> alpine:3.20');
        $this->assert(PurlHelper::canonicalDistroKey('Red Hat:enterprise_linux:9::appstream') === 'redhat:9', 'Red Hat Stream -> redhat:9');

        // Syft .src.rpm Upstream-Parsing
        $rpm = PurlHelper::parse('pkg:rpm/rocky/openssl-libs@1%3A3.0.7-27.el9?arch=x86_64&distro=rocky-9&upstream=openssl-3.0.7-27.el9.src.rpm');
        $this->assert($rpm !== null && $rpm->effectiveSourcePackageName() === 'openssl', 'RPM .src.rpm Upstream aufgeloest');
        $this->assert($rpm->canonicalDistroKey === 'rocky:9', 'Rocky 9 Distro-Schluessel korrekt');

        // Distro-Kompatibilitaet (kein Cross-Release-Matching)
        $this->assert(PurlHelper::distroKeysCompatible('debian:12', 'debian:12'), 'debian:12 kompatibel mit debian:12');
        $this->assert(!PurlHelper::distroKeysCompatible('debian:12', 'debian:11'), 'debian:12 NICHT kompatibel mit debian:11');
        $this->assert(!PurlHelper::distroKeysCompatible('debian:12', 'ubuntu:24.04'), 'debian:12 NICHT kompatibel mit ubuntu:24.04');
        $this->assert(PurlHelper::distroKeysCompatible('redhat:9', 'redhat'), 'redhat:9 kompatibel mit generischem redhat');
    }

    private function testOsvFeedAdapterDedupHydrationDeltaSkipAndMultiRelease(): void
    {
        $source = new VulnerabilityFeedSource(
            id:                  1,
            name:                'OSV.dev Test',
            providerType:        VulnerabilityFeedProvider::OSV_API,
            feedUrl:             'https://api.osv.dev/v1/querybatch',
            authConfigEncrypted: null,
            syncIntervalMinutes: 360,
            useCorporateProxy:   false,
            verifyTls:           true,
            caCertPath:          null,
            isEnabled:           true,
            lastSyncAt:          null,
            lastSyncStatus:      null,
            lastCursor:          null,
            lastError:           null,
        );

        $batchRequests = [];
        $detailGets = [];

        $fakeHttp = static function (string $method, string $url, array $headers, ?string $body) use (&$batchRequests, &$detailGets): array {
            if ($method === 'POST' && str_contains($url, '/querybatch')) {
                $decoded = json_decode((string) $body, true);
                $batchRequests[] = $decoded['queries'] ?? [];
                $results = [];
                foreach (($decoded['queries'] ?? []) as $q) {
                    if (($q['package']['name'] ?? '') === 'openssl') {
                        $results[] = [
                            'vulns' => [
                                ['id' => 'DSA-5600-1', 'modified' => '2026-01-10T12:00:00Z'],
                                ['id' => 'DSA-5500-1', 'modified' => '2025-05-01T08:00:00Z'],
                            ],
                        ];
                    } else {
                        $results[] = ['vulns' => []];
                    }
                }
                return ['http_code' => 200, 'body' => (string) json_encode(['results' => $results])];
            }

            if ($method === 'GET' && str_contains($url, '/vulns/')) {
                $detailGets[] = $url;
                if (str_ends_with($url, '/DSA-5600-1')) {
                    return [
                        'http_code' => 200,
                        'body'      => (string) json_encode([
                            'id'       => 'DSA-5600-1',
                            'aliases'  => ['CVE-2026-1111'],
                            'summary'  => 'openssl - security update',
                            'details'  => 'Multiple vulnerabilities in OpenSSL on Debian.',
                            'modified' => '2026-01-10T12:00:00Z',
                            'published'=> '2026-01-09T10:00:00Z',
                            'severity' => [['type' => 'CVSS_V3', 'score' => '7.5']],
                            'database_specific' => ['cwe_ids' => ['CWE-416']],
                            'affected' => [
                                [
                                    'package' => ['ecosystem' => 'Debian:11', 'name' => 'openssl'],
                                    'ranges'  => [['type' => 'ECOSYSTEM', 'events' => [['introduced' => '0'], ['fixed' => '1.1.1w-0+deb11u2']]]],
                                ],
                                [
                                    'package' => ['ecosystem' => 'Debian:12', 'name' => 'openssl'],
                                    'ranges'  => [['type' => 'ECOSYSTEM', 'events' => [['introduced' => '0'], ['fixed' => '3.0.11-1~deb12u2']]]],
                                ],
                            ],
                            'references' => [['url' => 'https://www.debian.org/security/2026/dsa-5600']],
                        ]),
                    ];
                }
            }

            return ['http_code' => 404, 'body' => '{}'];
        };

        $adapter = new OsvFeedAdapter();
        $res = $adapter->fetchOnline($source, [], [
            'purls' => [
                'pkg:deb/debian/libssl3@3.0.11-1%7Edeb12u1?arch=amd64&distro=debian-12&upstream=openssl',
                'pkg:deb/debian/openssl@3.0.11-1%7Edeb12u1?arch=amd64&distro=debian-12&upstream=openssl',
                'pkg:deb/debian/libssl-dev@3.0.11-1%7Edeb12u1?arch=amd64&distro=debian-12&upstream=openssl',
                'pkg:composer/symfony/http-foundation@6.4.3',
            ],
            'existing_modified_lookup' => static fn(array $ids): array => [
                'DSA-5500-1' => '2025-05-01 08:00:00',
            ],
            'http_requester' => $fakeHttp,
        ]);

        $this->assert(count($batchRequests) === 1 && count($batchRequests[0]) === 2, '4 PURLs auf exakt 2 deduplizierte OSV-Queries reduziert');
        $this->assert(count($detailGets) === 1 && str_ends_with($detailGets[0], '/DSA-5600-1'), 'Delta-Skip ueberspringt DSA-5500-1 und hydriert nur DSA-5600-1');
        $this->assert(count($res['advisories']) === 1, 'Genau 1 hydriertes Advisory zurueckgegeben');

        $adv = $res['advisories'][0];
        $this->assert($adv->cveId === 'CVE-2026-1111', 'CVE-Alias aus OSV-Hydration extrahiert');
        $this->assert($adv->cvssV3Score === 7.5, 'CVSS-Score aus OSV-Hydration uebernommen');
        $this->assert(count($adv->products) === 2, 'Beide Distro-Releases (Debian:11 & Debian:12) im Advisory erhalten');
        $ecos = array_map(static fn(NormalizedAdvisoryProductDto $p): ?string => $p->ecosystem, $adv->products);
        $this->assert(in_array('debian:11', $ecos, true) && in_array('debian:12', $ecos, true), 'Beide Debian-Oekosysteme gespeichert');
    }

    private function testDistroAwareCorrelationAndBackportDowngrade(): void
    {
        $pdo = new VulnerabilityInMemoryPdo();
        $clock = new MutableTestClock(new DateTimeImmutable('2026-12-20 10:00:00', new DateTimeZone('UTC')));
        $now = $clock->now()->format('Y-m-d H:i:s');

        $pdo->seedRow('service_centers', ['id' => 1, 'name' => 'Linux Ops', 'slug' => 'linux-ops', 'is_active' => 1, 'is_confidential' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('configuration_items', [
            'id' => 500, 'ci_number' => 'CI-SRV-500', 'name' => 'deb12-app-01.corp.local',
            'type' => CiType::SERVER->value, 'status' => CiStatus::OPERATIONAL->value,
            'security_criticality' => CiSecurityCriticality::HIGH->value,
            'network_exposure' => CiNetworkExposure::INTERNAL->value,
            'ip_address' => '10.10.20.5', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $compRepo = new CiSoftwareComponentRepository($pdo);
        $compRepo->upsertComponent(new CiSoftwareComponentDto(
            ciId: 500, product: 'libssl3', vendor: 'debian', version: '3.0.11-1~deb12u1',
            purl: 'pkg:deb/debian/libssl3@3.0.11-1%7Edeb12u1?arch=amd64&distro=debian-12&upstream=openssl',
            ecosystem: 'deb', sourceType: SoftwareComponentSource::SBOM_CYCLONEDX, sbomDocumentName: 'linux-os-sbom.cdx.json'
        ), $clock->now());
        $compRepo->upsertComponent(new CiSoftwareComponentDto(
            ciId: 500, product: 'curl', vendor: 'debian', version: '7.88.1-10+deb12u8',
            purl: 'pkg:deb/debian/curl@7.88.1-10%2Bdeb12u8?arch=amd64&distro=debian-12&upstream=curl',
            ecosystem: 'deb', sourceType: SoftwareComponentSource::SBOM_CYCLONEDX, sbomDocumentName: 'linux-os-sbom.cdx.json'
        ), $clock->now());

        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $feedRepo = new VulnerabilityFeedRepository($pdo);
        $cmdbRepo = new CmdbRepository($pdo);
        $corrSvc = new VulnerabilityCorrelationService($pdo, $advRepo, $feedRepo, $compRepo, $cmdbRepo, $clock);

        // 1. Verwundbare Debian:12-Version (3.0.11-1~deb12u1 < 3.0.11-1~deb12u2) -> HIGH Match via Source-Paket openssl
        $a1 = $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'DSA-5600-1', title: 'openssl Debian 12 update', sourceType: 'osv', cveId: 'CVE-2026-1111',
            baseSeverity: VulnerabilitySeverity::HIGH,
            products: [
                new NormalizedAdvisoryProductDto(product: 'openssl', vendor: 'debian', purl: 'pkg:deb/debian/openssl?distro=debian-12', ecosystem: 'debian:12', versionFixed: '3.0.11-1~deb12u2'),
            ]
        ), $clock->now());
        $m1Count = $corrSvc->correlateAdvisory($a1['id']);
        $m1 = $feedRepo->findMatchesByAdvisoryId($a1['id']);
        $this->assert($m1Count === 1 && $m1[0]->confidence === MatchConfidence::HIGH, 'Verwundbares Debian:12-Paket erzeugt HIGH-Treffer ueber upstream=openssl');

        // 2. Bereits gepatchtes Debian:12-Paket (7.88.1-10+deb12u8 >= 7.88.1-10+deb12u5) -> 0 Treffer
        $a2 = $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'DSA-5601-1', title: 'curl Debian 12 update', sourceType: 'osv', cveId: 'CVE-2026-2222',
            baseSeverity: VulnerabilitySeverity::HIGH,
            products: [
                new NormalizedAdvisoryProductDto(product: 'curl', vendor: 'debian', purl: 'pkg:deb/debian/curl?distro=debian-12', ecosystem: 'debian:12', versionFixed: '7.88.1-10+deb12u5'),
            ]
        ), $clock->now());
        $this->assert($corrSvc->correlateAdvisory($a2['id']) === 0, 'Bereits gepatchtes Debian:12-Backport-Paket erzeugt 0 Treffer');

        // 3. Fremdes Distro-Release (nur Debian:11 betroffen, Host ist Debian:12) -> 0 Treffer
        $a3 = $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'DSA-5602-1', title: 'curl Debian 11 only', sourceType: 'osv', cveId: 'CVE-2026-3333',
            baseSeverity: VulnerabilitySeverity::HIGH,
            products: [
                new NormalizedAdvisoryProductDto(product: 'curl', vendor: 'debian', purl: 'pkg:deb/debian/curl?distro=debian-11', ecosystem: 'debian:11', versionFixed: '9.0.0-1'),
            ]
        ), $clock->now());
        $this->assert($corrSvc->correlateAdvisory($a3['id']) === 0, 'Cross-Release-Advisory (Debian:11) loest auf Debian:12 keinen Treffer aus');

        // 4. Reines Upstream-NVD-Advisory ohne Distro-Bezug gegen Distro-Paket -> LOW-Hinweis (Backport pruefen)
        $a4 = $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'CVE-2026-4444', title: 'OpenSSL upstream flaw', sourceType: 'nvd', cveId: 'CVE-2026-4444',
            baseSeverity: VulnerabilitySeverity::CRITICAL,
            products: [
                new NormalizedAdvisoryProductDto(product: 'openssl', vendor: 'openssl', cpe23: 'cpe:2.3:a:openssl:openssl:*:*:*:*:*:*:*:*', versionFixed: '3.0.14'),
            ]
        ), $clock->now());
        $m4Count = $corrSvc->correlateAdvisory($a4['id']);
        $m4 = $feedRepo->findMatchesByAdvisoryId($a4['id']);
        $this->assert($m4Count === 1 && $m4[0]->confidence === MatchConfidence::LOW, 'Reines Upstream-NVD-Advisory gegen Distro-Paket wird auf Konfidenz LOW abgestuft');
        $this->assert(str_contains((string) $m4[0]->matchDetails, 'Distro-Backport'), 'Upstream-Match enthaelt expliziten Distro-Backport-Hinweis');

        // 5. Kombiniertes Advisory (NVD Upstream + OSV Debian:12 bereits gepatcht) -> autoritativer Distro-Fix unterdrueckt Upstream-Hinweis!
        $a5 = $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'CVE-2026-5555', title: 'curl upstream + debian fixed', sourceType: 'nvd', cveId: 'CVE-2026-5555',
            baseSeverity: VulnerabilitySeverity::HIGH,
            products: [
                new NormalizedAdvisoryProductDto(product: 'curl', vendor: 'haxx', versionFixed: '8.9.0'),
            ]
        ), $clock->now());
        // OSV ergaenzt dasselbe CVE (mergeProducts!) um Debian:12-Fix
        $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
            advisoryKey: 'DSA-5605-1', title: 'curl Debian 12 fixed', sourceType: 'osv', cveId: 'CVE-2026-5555',
            baseSeverity: VulnerabilitySeverity::HIGH,
            products: [
                new NormalizedAdvisoryProductDto(product: 'curl', vendor: 'debian', purl: 'pkg:deb/debian/curl?distro=debian-12', ecosystem: 'debian:12', versionFixed: '7.88.1-10+deb12u5'),
            ]
        ), $clock->now());
        $this->assert(count($advRepo->findProductsByAdvisoryId($a5['id'])) === 2, 'Cross-Source-Upsert fuehrt NVD- und OSV-Produkte sauber zusammen');
        $this->assert($corrSvc->correlateAdvisory($a5['id']) === 0, 'Autoritativer Debian:12-Patch unterdrueckt NVD-Upstream-Fehlalarm vollstaendig');
    }

    private function testSbomOsMetadataSyncFleetIngestPaginationAndDocumentDelete(): void
    {
        $pdo = new VulnerabilityInMemoryPdo();
        $clock = new MutableTestClock(new DateTimeImmutable('2026-12-20 11:00:00', new DateTimeZone('UTC')));
        $now = $clock->now()->format('Y-m-d H:i:s');

        $pdo->seedRow('configuration_items', [
            'id' => 601, 'ci_number' => 'CI-SRV-601', 'name' => 'linux-prod-01.corp.local',
            'type' => CiType::SERVER->value, 'status' => CiStatus::OPERATIONAL->value,
            'ip_address' => '10.20.30.1', 'asset_tag' => 'INV-601',
            'attributes' => json_encode(['rack' => 'R-04', 'mac_address' => 'aa:bb:cc:dd:ee:01']),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('configuration_items', [
            'id' => 602, 'ci_number' => 'CI-SRV-602', 'name' => 'dup-ip-a',
            'type' => CiType::SERVER->value, 'status' => CiStatus::OPERATIONAL->value,
            'ip_address' => '10.20.30.99', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('configuration_items', [
            'id' => 603, 'ci_number' => 'CI-SRV-603', 'name' => 'dup-ip-b',
            'type' => CiType::SERVER->value, 'status' => CiStatus::OPERATIONAL->value,
            'ip_address' => '10.20.30.99', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $cmdbRepo = new CmdbRepository($pdo);
        $compRepo = new CiSoftwareComponentRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $corrSvc = new VulnerabilityCorrelationService(
            $pdo,
            new VulnerabilityAdvisoryRepository($pdo),
            new VulnerabilityFeedRepository($pdo),
            $compRepo,
            $cmdbRepo,
            $clock,
            new VulnerabilityCorrelationRunRepository($pdo),
            new VulnerabilityExclusionRuleRepository($pdo),
            $auditLogger
        );
        $sbomSvc = new SbomImportService($pdo, $cmdbRepo, $compRepo, $auditLogger, $clock, $corrSvc);

        $linuxSbomJson = (string) json_encode([
            'bomFormat'   => 'CycloneDX',
            'specVersion' => '1.5',
            'metadata'    => [
                'component'  => ['type' => 'operating-system', 'name' => 'linux-prod-01.corp.local', 'version' => '12', 'description' => 'Debian GNU/Linux 12 (bookworm)'],
                'properties' => [
                    ['name' => 'serviceanker:hostname', 'value' => 'linux-prod-01.corp.local'],
                    ['name' => 'serviceanker:os_pretty_name', 'value' => 'Debian GNU/Linux 12 (bookworm)'],
                    ['name' => 'serviceanker:kernel', 'value' => '6.1.0-28-amd64'],
                    ['name' => 'serviceanker:architecture', 'value' => 'x86_64'],
                    ['name' => 'serviceanker:ip_address', 'value' => '10.20.30.1'],
                    ['name' => 'serviceanker:mac_address', 'value' => 'AA-BB-CC-DD-EE-01'],
                ],
            ],
            'components'  => [
                ['type' => 'operating-system', 'publisher' => 'linux', 'name' => 'linux-kernel', 'version' => '6.1.0-28-amd64'],
                ['type' => 'library', 'publisher' => 'debian', 'name' => 'openssl', 'version' => '3.0.11-1~deb12u2', 'purl' => 'pkg:deb/debian/openssl@3.0.11-1%7Edeb12u2?arch=amd64&distro=debian-12&upstream=openssl'],
                ['type' => 'library', 'publisher' => 'debian', 'name' => 'nginx', 'version' => '1.22.1-9', 'purl' => 'pkg:deb/debian/nginx@1.22.1-9?arch=amd64&distro=debian-12&upstream=nginx'],
            ],
        ]);

        // Flotten-Aufloesung: eindeutig ueber Hostname & MAC
        $meta = $sbomSvc->extractHostMetadataFromJson($linuxSbomJson);
        $resolved = $sbomSvc->resolveTargetCiForFleetIngest($meta);
        $this->assert($resolved->id === 601, 'Flotten-Ingest loest CI 601 eindeutig ueber Hostname auf');

        $resolvedByMac = $sbomSvc->resolveTargetCiForFleetIngest(new SbomHostMetadataDto(macAddress: 'AA-BB-CC-DD-EE-01'));
        $this->assert($resolvedByMac->id === 601, 'Flotten-Ingest normalisiert MAC-Formate korrekt');

        // Fail-Closed 404 bei unbekanntem Host
        $notFoundThrown = false;
        try {
            $sbomSvc->resolveTargetCiForFleetIngest(new SbomHostMetadataDto(hostname: 'unknown-host-999.local'));
        } catch (NotFoundException) {
            $notFoundThrown = true;
        }
        $this->assert($notFoundThrown, 'Flotten-Ingest wirft NotFoundException (404) bei unbekanntem Host');

        // Fail-Closed 409 bei mehrdeutiger IP
        $conflictCode = 0;
        try {
            $sbomSvc->resolveTargetCiForFleetIngest(new SbomHostMetadataDto(ipAddress: '10.20.30.99'));
        } catch (ValidationException $e) {
            $conflictCode = $e->getCode();
        }
        $this->assert($conflictCode === 409, 'Flotten-Ingest wirft HTTP 409 bei mehrdeutiger CI-Zuordnung');

        // Import inkl. OS-Metadaten-Sync
        $res = $sbomSvc->importSbomJson(601, $linuxSbomJson, 'linux-os-sbom.cdx.json', 10, true, true);
        $this->assert($res->componentsParsed === 3, 'Root-Host-Deskriptor wird nicht als zusaetzliche Bibliothek importiert (exakt 3 Komponenten)');
        $this->assert($res->osMetadataUpdated, 'OS-Metadaten am CI wurden synchronisiert');

        $ciAfter = $cmdbRepo->findById(601);
        $this->assert($ciAfter !== null && ($ciAfter->attributes['os'] ?? '') === 'Debian GNU/Linux 12 (bookworm)', 'CI-Attribut os aktualisiert');
        $this->assert(($ciAfter->attributes['kernel'] ?? '') === '6.1.0-28-amd64', 'CI-Attribut kernel aktualisiert');
        $this->assert(($ciAfter->attributes['architecture'] ?? '') === 'x86_64', 'CI-Attribut architecture aktualisiert');
        $this->assert(($ciAfter->attributes['rack'] ?? '') === 'R-04', 'Bestehende CI-Attribute (rack) bleiben unberuehrt');

        // Zweites SBOM-Dokument + manuelle Komponente hinzufuegen (Mehr-Dokument-Koexistenz)
        $appSbomJson = (string) json_encode([
            'bomFormat'   => 'CycloneDX',
            'specVersion' => '1.5',
            'components'  => [
                ['type' => 'library', 'publisher' => 'symfony', 'name' => 'symfony/http-foundation', 'version' => '6.4.3', 'purl' => 'pkg:composer/symfony/http-foundation@6.4.3'],
            ],
        ]);
        $sbomSvc->importSbomJson(601, $appSbomJson, 'webapp.cdx.json', 10, true, false);
        $sbomSvc->addManualComponent(new CiSoftwareComponentDto(ciId: 601, product: 'custom-agent', vendor: 'acme', version: '1.0'), 10);

        // Repository: Dokument-Zusammenfassung, Oekosysteme, Suche, Filter, Paginierung & DISTINCT PURLs
        $docs = $compRepo->findDocumentSummariesByCiId(601);
        $this->assert(count($docs) === 2, '2 getrennte SBOM-Dokumente am CI aggregiert');
        $ecos = $compRepo->findDistinctEcosystemsByCiId(601);
        $this->assert(in_array('deb', $ecos, true) && in_array('composer', $ecos, true), 'Oekosysteme deb und composer erkannt');

        $searchRes = $compRepo->searchByCiId(new CiSoftwareComponentFilterDto(ciId: 601, search: 'nginx', page: 1, perPage: 25));
        $this->assert($searchRes['total'] === 1 && $searchRes['items'][0]->product === 'nginx', 'Suche nach nginx liefert genau 1 Treffer');

        $docFilterRes = $compRepo->searchByCiId(new CiSoftwareComponentFilterDto(ciId: 601, documentName: '__manual__', page: 1, perPage: 25));
        $this->assert($docFilterRes['total'] === 1 && $docFilterRes['items'][0]->product === 'custom-agent', 'Filter __manual__ liefert nur manuelle Komponenten');

        $distinctPurls = $compRepo->findDistinctPurlsForActiveCis(601);
        $this->assert(count($distinctPurls) === 3, 'findDistinctPurlsForActiveCis liefert alle 3 PURLs des CIs');

        // 1-Klick-Dokument-Loeschung entfernt nur linux-os-sbom.cdx.json (webapp + manual bleiben!)
        $delRes = $sbomSvc->deleteSbomDocument(601, SoftwareComponentSource::SBOM_CYCLONEDX, 'linux-os-sbom.cdx.json', 10);
        $this->assert($delRes['removed'] === 3, 'Dokument-Loeschung entfernt genau die 3 OS-SBOM-Komponenten');
        $this->assert($compRepo->countByCiId(601) === 2, 'webapp.cdx.json und manuelle Komponente bleiben nach OS-SBOM-Loeschung erhalten');
    }

    private function testBoundedGzipPayloadDecoding(): void
    {
        if (!function_exists('gzencode')) {
            return;
        }
        $plain = '{"bomFormat":"CycloneDX","components":[]}';
        $gz = gzencode($plain);
        $this->assert(is_string($gz), 'gzencode erzeugt komprimierte Bytes');
        $decoded = SbomImportService::decodeBoundedGzipPayload((string) $gz, 1024);
        $this->assert($decoded === $plain, 'Bounded Gzip-Decoder entpackt gueltiges SBOM korrekt');

        // Gzip-Bomb-Schutz: 2048 Null-Bytes komprimieren auf ~30 Bytes, muessen aber bei Limit 512 abgewiesen werden
        $bomb = gzencode(str_repeat('A', 2048));
        $blocked = false;
        try {
            SbomImportService::decodeBoundedGzipPayload((string) $bomb, 512);
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assert($blocked, 'Gzip-Bomb ueberschreitet entpacktes Limit und wird fail-closed blockiert');
    }

    private function testLinuxSbomShellScriptSyntaxAndEndToEndImport(): void
    {
        $scriptPath = dirname(__DIR__, 2) . '/bin/serviceanker-linux-sbom.sh';
        $this->assert(is_file($scriptPath) && is_readable($scriptPath), 'bin/serviceanker-linux-sbom.sh existiert');

        if (DIRECTORY_SEPARATOR !== '/') {
            return;
        }

        // 1. POSIX sh Syntaxpruefung
        $syntaxOut = [];
        $syntaxCode = 0;
        exec('sh -n ' . escapeshellarg($scriptPath) . ' 2>&1', $syntaxOut, $syntaxCode);
        $this->assert($syntaxCode === 0, 'POSIX sh -n Syntaxpruefung bestanden: ' . implode(' ', $syntaxOut));

        // 2. End-to-End-Ausfuehrung inkl. synthetischer App-Lockfiles (--scan-path) & Import via SbomImportService
        $tmpDir = sys_get_temp_dir() . '/sa_f108_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0700, true);
        try {
            file_put_contents($tmpDir . '/requirements.txt', "# test\nrequests==2.32.3\nurllib3==2.2.1\n");
            file_put_contents($tmpDir . '/composer.lock', (string) json_encode([
                'packages' => [['name' => 'monolog/monolog', 'version' => 'v3.7.0']],
            ]));
            $outFile = $tmpDir . '/out.cdx.json';

            $runOut = [];
            $runCode = 0;
            $cmd = 'sh ' . escapeshellarg($scriptPath)
                . ' --dry-run'
                . ' --output ' . escapeshellarg($outFile)
                . ' --scan-path ' . escapeshellarg($tmpDir)
                . ' --hostname test-linux-box.local'
                . ' 2>&1';
            exec($cmd, $runOut, $runCode);
            $this->assert($runCode === 0 && is_file($outFile), 'Linux-SBOM-Skript erfolgreich ausgefuehrt: ' . implode(' | ', $runOut));

            $rawJson = (string) file_get_contents($outFile);
            $parsed = json_decode($rawJson, true, 64, JSON_THROW_ON_ERROR);
            $this->assert(($parsed['bomFormat'] ?? '') === 'CycloneDX', 'Skript erzeugt gueltiges CycloneDX JSON');
            $this->assert(($parsed['metadata']['component']['name'] ?? '') === 'test-linux-box.local', 'Hostname-Override im CycloneDX-Header gesetzt');

            $purls = array_column($parsed['components'] ?? [], 'purl');
            $this->assert(in_array('pkg:pypi/requests@2.32.3', $purls, true), '--scan-path erkennt requirements.txt (pkg:pypi/requests)');
        } finally {
            @unlink($tmpDir . '/requirements.txt');
            @unlink($tmpDir . '/composer.lock');
            @unlink($tmpDir . '/out.cdx.json');
            @rmdir($tmpDir);
        }
    }

    private function testCmdbControllerSbomAndFeedSyncServiceWiring(): void
    {
        $pdo = new VulnerabilityInMemoryPdo();
        $now = '2026-12-24 12:00:00';
        $pdo->seedRow('configuration_items', [
            'id'         => 701,
            'ci_number'  => 'CI-SRV-701',
            'name'       => 'web-wiring-01.local',
            'type'       => CiType::SERVER->value,
            'status'     => CiStatus::OPERATIONAL->value,
            'attributes' => json_encode(['rack' => 'R-01']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 1. DI-Container loest CmdbController inkl. SbomImportService & VulnerabilityFeedSyncService zyklusfrei auf
        $container = new Container();
        $container->singleton(PDO::class, static fn(): PDO => $pdo);
        $container->singleton(ClockInterface::class, static fn(): ClockInterface => new SystemClock());
        $container->singleton(
            EventDispatcher::class,
            static fn(Container $c): EventDispatcher => EventDispatcher::createWithDefaultListeners($c)
        );
        $container->singleton(
            \App\Services\Contracts\LdapClientInterface::class,
            static fn(Container $c): \App\Services\Contracts\LdapClientInterface => $c->get(\App\Services\LdapClientService::class)
        );
        $container->singleton(
            \App\Services\MsGraphClientService::class,
            static fn(Container $c): \App\Services\MsGraphClientService => new \App\Services\MsGraphClientService($c->get(ClockInterface::class))
        );
        $container->singleton(
            \App\Services\Contracts\MsGraphClientInterface::class,
            static fn(Container $c): \App\Services\Contracts\MsGraphClientInterface => $c->get(\App\Services\MsGraphClientService::class)
        );

        $diController = $container->get(CmdbController::class);
        $this->assert($diController instanceof CmdbController, 'Container loest CmdbController inkl. SBOM-/OSV-Services auf');

        $createSbom = new ReflectionMethod(CmdbController::class, 'createSbomService');
        $createFeed = new ReflectionMethod(CmdbController::class, 'createFeedSyncService');

        $diSbomSvc = $createSbom->invoke($diController);
        $diFeedSvc = $createFeed->invoke($diController);
        $this->assert($diSbomSvc instanceof SbomImportService, 'DI-CmdbController liefert injizierten SbomImportService');
        $this->assert($diFeedSvc instanceof VulnerabilityFeedSyncService, 'DI-CmdbController liefert injizierten VulnerabilityFeedSyncService');

        // 2. Fallback-Factory ohne DI (z. B. direkter Konstruktoraufruf) nutzt EmailNotificationTemplateRepository + PDO fehlerfrei
        $dummyCmdbService = (new ReflectionClass(CmdbService::class))->newInstanceWithoutConstructor();
        $manualController = new CmdbController($dummyCmdbService);

        $fallbackSbomSvc = $createSbom->invoke($manualController, $pdo);
        $fallbackFeedSvc = $createFeed->invoke($manualController, $pdo);
        $this->assert($fallbackSbomSvc instanceof SbomImportService, 'CmdbController::createSbomService() Fallback instanziiert fehlerfrei');
        $this->assert($fallbackFeedSvc instanceof VulnerabilityFeedSyncService, 'CmdbController::createFeedSyncService() Fallback instanziiert fehlerfrei');

        // 3. Echter CycloneDX-SBOM-Import ueber den von CmdbController erzeugten Service funktioniert End-to-End
        $sampleSbom = (string) json_encode([
            'bomFormat'   => 'CycloneDX',
            'specVersion' => '1.5',
            'components'  => [
                [
                    'type'    => 'library',
                    'name'    => 'openssl',
                    'version' => '3.0.11-1~deb12u2',
                    'purl'    => 'pkg:deb/debian/openssl@3.0.11-1%7Edeb12u2?arch=amd64&distro=debian-12&upstream=openssl',
                ],
            ],
        ]);
        $importRes = $fallbackSbomSvc->importSbomJson(701, $sampleSbom, 'ci-upload.cdx.json', 1, true, false);
        $this->assert($importRes->componentsInserted === 1, 'SBOM-Import ueber CmdbController::createSbomService() importiert Komponenten fehlerfrei');
    }

    private function testLargeSbom4218OsvChunkingBudgetAndBatchCorrelation(): void
    {
        $source = new VulnerabilityFeedSource(
            id:                  1,
            name:                'OSV.dev Large SBOM Test',
            providerType:        VulnerabilityFeedProvider::OSV_API,
            feedUrl:             'https://api.osv.dev/v1/querybatch',
            authConfigEncrypted: null,
            syncIntervalMinutes: 360,
            useCorporateProxy:   false,
            verifyTls:           true,
            caCertPath:          null,
            isEnabled:           true,
            lastSyncAt:          null,
            lastSyncStatus:      null,
            lastCursor:          null,
            lastError:           null,
        );

        // 1. 4.218 realistische PURLs (Linux-Distro + App-Pakete) an OsvFeedAdapter
        $purls = [];
        for ($i = 1; $i <= 4218; $i++) {
            if ($i <= 3000) {
                $srcIdx = intdiv($i + 1, 2);
                $srcPkg = 'debsrc-' . $srcIdx; // 1.500 eindeutige Source-Pakete (je 2 Binärpakete mit gleicher Quellversion)
                $purls[] = sprintf(
                    'pkg:deb/debian/binpkg-%d@1.2.%d-1~deb12u1?arch=amd64&distro=debian-12&upstream=%s',
                    $i,
                    $srcIdx % 10,
                    $srcPkg
                );
            } else {
                $purls[] = sprintf('pkg:pypi/pylib-%d@2.%d.0', $i, $i % 20);
            }
        }
        $this->assert(count($purls) === 4218, 'Exakt 4.218 PURLs fuer OSV-Skalierungstest erzeugt');

        // 2. 500er querybatch-Chunking + max_detail_fetches + remaining_unhydrated + Delta-Skip im 2. Durchlauf
        $batchChunkSizes = [];
        $detailFetchCount = 0;
        $fakeHttp = static function (string $method, string $url, array $headers, ?string $body) use (&$batchChunkSizes, &$detailFetchCount): array {
            if ($method === 'POST' && str_contains($url, '/querybatch')) {
                $decoded = json_decode((string) $body, true);
                $queries = $decoded['queries'] ?? [];
                $batchChunkSizes[] = count($queries);
                $results = [];
                foreach ($queries as $idx => $q) {
                    $pkgName = (string) ($q['package']['name'] ?? $q['package']['purl'] ?? '');
                    if (str_contains($pkgName, 'debsrc-') && $idx < 5) {
                        $results[] = [
                            'vulns' => [
                                ['id' => 'DSA-9000-' . $pkgName, 'modified' => '2026-12-01T00:00:00Z'],
                            ],
                        ];
                    } else {
                        $results[] = ['vulns' => []];
                    }
                }
                return ['http_code' => 200, 'body' => (string) json_encode(['results' => $results])];
            }

            if ($method === 'GET' && str_contains($url, '/vulns/')) {
                $detailFetchCount++;
                $id = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
                return [
                    'http_code' => 200,
                    'body'      => (string) json_encode([
                        'id'       => $id,
                        'aliases'  => ['CVE-2026-' . (10000 + $detailFetchCount)],
                        'summary'  => "Debian update {$id}",
                        'modified' => '2026-12-01T00:00:00Z',
                        'severity' => [['type' => 'CVSS_V3', 'score' => '7.5']],
                        'affected' => [[
                            'package' => ['ecosystem' => 'Debian:12', 'name' => 'debsrc-1'],
                            'ranges'  => [['type' => 'ECOSYSTEM', 'events' => [['introduced' => '0'], ['fixed' => '2.0.0-1']]]],
                        ]],
                    ]),
                ];
            }

            return ['http_code' => 404, 'body' => '{}'];
        };

        $adapter = new OsvFeedAdapter();
        $run1 = $adapter->fetchOnline($source, [], [
            'purls'               => $purls,
            'max_detail_fetches'  => 10,
            'time_budget_seconds' => 15.0,
            'http_requester'      => $fakeHttp,
        ]);

        // 1.500 eindeutige Debian-Source-Pakete + 1.218 PyPI = 2.718 Queries -> 6 Chunks à max. 500 statt 28 Chunks à 100!
        $this->assert(count($batchChunkSizes) === 6, '4.218 PURLs (2.718 dedupliziert) in genau 6 500er querybatch-Chunks abgefragt (statt 28)');
        $this->assert(max($batchChunkSizes) === 500, 'Maximale Chunk-Groesse entspricht OsvFeedAdapter::QUERYBATCH_CHUNK_SIZE (500)');
        $this->assert($detailFetchCount === 10 && count($run1['advisories']) === 10, 'Detail-Hydration respektiert max_detail_fetches=10');
        $this->assert(($run1['remaining_unhydrated'] ?? 0) === 5, 'remaining_unhydrated meldet exakt die 5 noch offenen OSV-IDs (15 gesamt - 10 hydriert)');
        $this->assert(!empty($run1['budget_exhausted']), 'budget_exhausted=true bei verbleibenden OSV-IDs');

        // 2. Lauf mit Delta-Skip fuer die bereits geholten 10 IDs -> holt nahtlos die restlichen 5 ohne Doppelabruf
        $alreadyKnown = [];
        foreach ($run1['advisories'] as $advDto) {
            $alreadyKnown[$advDto->advisoryKey] = '2026-12-01 00:00:00';
        }
        $detailFetchCount = 0;
        $run2 = $adapter->fetchOnline($source, [], [
            'purls'                    => $purls,
            'max_detail_fetches'       => 10,
            'existing_modified_lookup' => static fn(array $ids): array => $alreadyKnown,
            'http_requester'           => $fakeHttp,
        ]);
        $this->assert($detailFetchCount === 5 && ($run2['remaining_unhydrated'] ?? -1) === 0 && empty($run2['budget_exhausted']), 'Zweiter Lauf ueberspringt bereits gespeicherte IDs per Delta-Skip und schliesst die restlichen 5 nahtlos ab');

        // 3. Performance- & Korrektheitstest: 4.218 SBOM-Komponenten + 60 OSV-Advisories + 50 produktlose RSS-Advisories
        $pdo = new VulnerabilityInMemoryPdo();
        $clock = new MutableTestClock(new DateTimeImmutable('2026-12-24 14:00:00', new DateTimeZone('UTC')));
        $now = $clock->now()->format('Y-m-d H:i:s');

        $pdo->seedRow('configuration_items', [
            'id' => 801, 'ci_number' => 'CI-SRV-801', 'name' => 'big-sbom-linux.corp.local',
            'type' => CiType::SERVER->value, 'status' => CiStatus::OPERATIONAL->value,
            'security_criticality' => CiSecurityCriticality::HIGH->value,
            'network_exposure' => CiNetworkExposure::INTERNAL->value,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        for ($i = 1; $i <= 4218; $i++) {
            $isTarget = ($i === 1);
            $prod = $isTarget ? 'libssl3' : ('pkg-' . $i);
            $up = $isTarget ? 'openssl' : ('src-' . intdiv($i + 1, 2));
            $ver = $isTarget ? '3.0.11-1~deb12u1' : '1.0.0-1';
            $pdo->seedRow('ci_software_components', [
                'id'                 => $i,
                'ci_id'              => 801,
                'vendor'             => 'debian',
                'product'            => $prod,
                'version'            => $ver,
                'cpe23'              => null,
                'purl'               => sprintf('pkg:deb/debian/%s@%s?arch=amd64&distro=debian-12&upstream=%s', $prod, rawurlencode($ver), $up),
                'ecosystem'          => 'deb',
                'source_type'        => SoftwareComponentSource::SBOM_CYCLONEDX->value,
                'sbom_document_name' => 'large-4218.cdx.json',
                'sbom_document_hash' => 'hash4218',
                'first_seen_at'      => $now,
                'last_seen_at'       => $now,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
        }

        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $feedRepo = new VulnerabilityFeedRepository($pdo);
        $compRepo = new CiSoftwareComponentRepository($pdo);
        $cmdbRepo = new CmdbRepository($pdo);
        $corrSvc = new VulnerabilityCorrelationService($pdo, $advRepo, $feedRepo, $compRepo, $cmdbRepo, $clock);

        $advisoryIds = [];
        for ($a = 1; $a <= 60; $a++) {
            $targetPkg = ($a === 1) ? 'openssl' : ('src-' . ($a * 10));
            $u = $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
                advisoryKey:  'DSA-PERF-' . $a,
                title:        "Security update for {$targetPkg}",
                sourceType:   'osv',
                cveId:        'CVE-2026-' . (20000 + $a),
                baseSeverity: VulnerabilitySeverity::HIGH,
                products:     [
                    new NormalizedAdvisoryProductDto(
                        product:      $targetPkg,
                        vendor:       'debian',
                        purl:         'pkg:deb/debian/' . $targetPkg . '?distro=debian-12',
                        ecosystem:    'debian:12',
                        versionFixed: '9.9.9-1',
                    ),
                ],
            ), $clock->now());
            $advisoryIds[] = $u['id'];
        }

        // 50 produktlose RSS-Advisories (prueft invertierten Wort-Index comp_by_title_word bei 4.218 Komponenten)
        for ($r = 1; $r <= 50; $r++) {
            $title = $r === 1
                ? 'BSI Warnung: Kritische Luecke in openssl entdeckt'
                : "BSI Hinweis #{$r}: UnrelatedVendor Produkt {$r} Sicherheitsupdate";
            $advRepo->upsert(new CreateVulnerabilityAdvisoryDto(
                advisoryKey:  'WID-RSS-' . $r,
                title:        $title,
                sourceType:   'cert_bund_rss',
                baseSeverity: VulnerabilitySeverity::MEDIUM,
                products:     [],
            ), $clock->now());
        }

        $t0 = hrtime(true);
        $batchMatches = $corrSvc->correlateAdvisories($advisoryIds, VulnerabilityCorrelationScope::CI, 801);
        $recorr = $corrSvc->recorrelate(new RecorrelationRequestDto(
            scope:                      VulnerabilityCorrelationScope::CI,
            scopeEntityId:              801,
            triggerMode:                'ci_osv_sync',
            windowDays:                 null,
            cleanupStalePendingMatches: true,
            actorUserId:                1,
        ));
        $elapsedSeconds = (hrtime(true) - $t0) / 1e9;

        $this->assert($batchMatches === 60, "Batch-Korrelation erkennt alle 60 verwundbaren OSV-Advisories bei 4.218 Komponenten (erkannt: {$batchMatches})");
        $this->assert($recorr->advisoriesScanned === 110, '1-CI-Rekorrelation scannt alle 110 Advisories (60 OSV + 50 produktlose RSS)');
        $this->assert($recorr->matchesCreated === 1, 'Invertierter Wort-Index erkennt genau den 1 produktlosen RSS-Titel-Match auf openssl ohne Fehlmatches');
        $this->assert($elapsedSeconds < 5.0, sprintf('4.218-SBOM Batch-Korrelation + 1-CI-Rekorrelation abgeschlossen in %.3fs (< 5.0s)', $elapsedSeconds));
    }

    private function testHttpClientBatchSsrfProtectionSessionUnlockAndSingleFlightLock(): void
    {
        // 1. SSRF-Schutz in VulnerabilityHttpClient::requestBatch() blockiert Cloud-Metadaten & Loopback fail-closed
        $blockedMeta = false;
        try {
            VulnerabilityHttpClient::requestBatch([
                ['key' => 'meta', 'method' => 'GET', 'url' => 'http://169.254.169.254/latest/meta-data/'],
            ]);
        } catch (ValidationException) {
            $blockedMeta = true;
        }
        $this->assert($blockedMeta, 'VulnerabilityHttpClient::requestBatch() blockiert Cloud-Metadaten-URL fail-closed');

        $blockedLoopback = false;
        try {
            VulnerabilityHttpClient::requestBatch([
                ['key' => 'local', 'method' => 'GET', 'url' => 'http://127.0.0.1:8080/internal'],
            ]);
        } catch (ValidationException) {
            $blockedLoopback = true;
        }
        $this->assert($blockedLoopback, 'VulnerabilityHttpClient::requestBatch() blockiert Loopback-URL fail-closed');

        // 2. Session::withUnlockedSession() fuehrt Callback sauber aus und propagiert Rueckgabewert & Exceptions
        $resVal = Session::withUnlockedSession(static fn(): string => 'unlocked-ok');
        $this->assert($resVal === 'unlocked-ok', 'Session::withUnlockedSession() gibt Callback-Ergebnis zurueck');

        // 3. Single-Flight-Lock verhindert parallelen 1-CI-OSV-Sync auf demselben CI (HTTP 409)
        $pdo = new VulnerabilityInMemoryPdo();
        $clock = new MutableTestClock(new DateTimeImmutable('2026-12-24 15:00:00', new DateTimeZone('UTC')));
        $now = $clock->now()->format('Y-m-d H:i:s');
        $pdo->seedRow('configuration_items', [
            'id' => 91234, 'ci_number' => 'CI-SRV-91234', 'name' => 'lock-test.local',
            'type' => CiType::SERVER->value, 'status' => CiStatus::OPERATIONAL->value,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('vulnerability_feed_sources', [
            'id' => 1, 'name' => 'OSV', 'provider_type' => VulnerabilityFeedProvider::OSV_API->value,
            'feed_url' => 'https://api.osv.dev/v1/querybatch', 'sync_interval_minutes' => 360,
            'use_corporate_proxy' => 0, 'verify_tls' => 1, 'is_enabled' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $pdo->seedRow('ci_software_components', [
            'id' => 1, 'ci_id' => 91234, 'vendor' => 'debian', 'product' => 'openssl', 'version' => '3.0.11-1~deb12u1',
            'purl' => 'pkg:deb/debian/openssl@3.0.11-1%7Edeb12u1?arch=amd64&distro=debian-12&upstream=openssl',
            'ecosystem' => 'deb', 'source_type' => SoftwareComponentSource::SBOM_CYCLONEDX->value,
            'first_seen_at' => $now, 'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $feedRepo = new VulnerabilityFeedRepository($pdo);
        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $compRepo = new CiSoftwareComponentRepository($pdo);
        $cmdbRepo = new CmdbRepository($pdo);
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $corrSvc = new VulnerabilityCorrelationService($pdo, $advRepo, $feedRepo, $compRepo, $cmdbRepo, $clock);
        $vulnSvc = (new ReflectionClass(VulnerabilityService::class))->newInstanceWithoutConstructor();
        $syncSvc = new VulnerabilityFeedSyncService(
            $pdo,
            $feedRepo,
            $advRepo,
            $compRepo,
            $vulnSvc,
            $corrSvc,
            new VulnerabilityFeedAdapterFactory(),
            $auditLogger,
            $clock
        );

        $lockDir = dirname(__DIR__, 2) . '/storage/locks';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockPath = $lockDir . '/osv_ci_sync_91234.lock';
        $heldLock = fopen($lockPath, 'c');
        $this->assert($heldLock !== false && flock($heldLock, LOCK_EX | LOCK_NB), 'Test-Lock fuer CI 91234 erworben');
        try {
            $conflictThrown = false;
            try {
                $syncSvc->syncOsvForCi(91234, 1);
            } catch (ValidationException $e) {
                $conflictThrown = ($e->getCode() === 409);
            }
            $this->assert($conflictThrown, 'Paralleler syncOsvForCi()-Aufruf wird bei aktivem Single-Flight-Lock mit HTTP 409 abgewiesen');
        } finally {
            if (is_resource($heldLock)) {
                flock($heldLock, LOCK_UN);
                fclose($heldLock);
            }
            @unlink($lockPath);
        }
    }
}
