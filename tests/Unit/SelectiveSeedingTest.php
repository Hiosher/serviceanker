<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Enums\LocationType;
use App\Repositories\CiTopologyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\LocationRepository;
use App\Services\CiTopologyService;
use Database\Seeds\DatabaseSeeder;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/database/seeds/DatabaseSeeder.php';

final class SelectiveSeedingTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-021: Selektives Seeding im Deployment (Core vs. Testdaten)...\n";

        $this->testCoreOnlySeedingInitializesRolesAndAdminOnly();
        $this->testCoreOnlySeedingIsIdempotent();
        $this->testTestDataSeedingInitializesFullEnvironment();
        $this->testTestDataSeedingIsIdempotent();
        $this->testCustomAdminPasswordIsApplied();
        $this->testCmdbCrossLinksSacmAndTopologyGraph();
        $this->testCmdbSeedingUpgradesExistingMinimalInventoryIdempotently();
        $this->testCmdbSeedingSupportsEnglishLocale();

        echo "✅ [OK] SelectiveSeedingTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testCoreOnlySeedingInitializesRolesAndAdminOnly(): void
    {
        $mockPdo = new MockSeederPdo();
        $logs = [];
        $logger = static function (string $msg) use (&$logs): void {
            $logs[] = $msg;
        };

        $stats = DatabaseSeeder::run($mockPdo, withTestData: false, adminPassword: null, logger: $logger);

        // 1. Rollen & Berechtigungen
        $this->assertSame(6, count($mockPdo->roles), 'Core-Modus: Exakt 6 ITIL-Rollen');
        $this->assertSame(1, $mockPdo->roles['admin']['is_system'] ?? 0, 'Core-Modus: admin ist Systemrolle (is_system=1)');
        $this->assertSame('admin', $mockPdo->roles['admin']['base_role'] ?? '', 'Core-Modus: admin base_role synchronisiert');
        $this->assertSame('revisor', $mockPdo->roles['revisor']['base_role'] ?? '', 'Core-Modus: revisor base_role synchronisiert');
        $this->assertSame(165, count($mockPdo->permissions), 'Core-Modus: Alle 165 Berechtigungen synchronisiert');
        $this->assertSame(1, $mockPdo->permissions['data.policies.manage']['requires_dual_control'] ?? 0, 'Core-Modus: data.policies.manage 4AP-Flag aktiv');
        $this->assertSame(1, $mockPdo->permissions['data.users.import']['requires_dual_control'] ?? 0, 'Core-Modus: data.users.import 4AP-Flag aktiv');
        $this->assertSame(1, $mockPdo->permissions['user.manage']['requires_dual_control'] ?? 0, 'Core-Modus: user.manage 4AP-Flag aktiv');
        $this->assertSame(1, $mockPdo->permissions['system.settings']['requires_dual_control'] ?? 0, 'Core-Modus: system.settings 4AP-Flag aktiv');
        $this->assertSame(1, $mockPdo->permissions['system.logs.view']['requires_dual_control'] ?? 0, 'Core-Modus: system.logs.view 4AP-Flag aktiv');
        $this->assertSame(1, $mockPdo->permissions['approval.override']['requires_dual_control'] ?? 0, 'Core-Modus: approval.override 4AP-Flag aktiv');
        $adminRoleId = (string) ($mockPdo->roles['admin']['id'] ?? '');
        $overridePermId = (string) ($mockPdo->permissions['approval.override']['id'] ?? '');
        $this->assertFalse(isset($mockPdo->rolePermissions[$adminRoleId . ':' . $overridePermId]), 'Core-Modus: admin erhält approval.override nicht standardmäßig');
        $this->assertTrue(count($mockPdo->rolePermissions) >= 165, 'Core-Modus: Vollständige Rollen-Berechtigungs-Matrix verknüpft');

        // 2. Benutzer: Zwei Admin-Konten ('admin' & 'admin2' für das 4-Augen-Prinzip)
        $this->assertSame(2, count($mockPdo->users), 'Core-Modus: Genau 2 Admin-Benutzer angelegt');
        $this->assertTrue(isset($mockPdo->users['admin']), 'Core-Modus: admin-Konto vorhanden');
        $this->assertTrue(isset($mockPdo->users['admin2']), 'Core-Modus: admin2-Konto vorhanden');
        $this->assertFalse(isset($mockPdo->users['agent']), 'Core-Modus: agent-Konto NICHT angelegt');
        $this->assertFalse(isset($mockPdo->users['requester']), 'Core-Modus: requester-Konto NICHT angelegt');
        $this->assertFalse(isset($mockPdo->users['revisor']), 'Core-Modus: revisor-Konto NICHT angelegt');

        // 3. Audit-Log
        $this->assertSame(2, count($mockPdo->auditLogs), 'Core-Modus: 2 Audit-Logs für admin & admin2 angelegt');

        // 4. Service-Center
        $this->assertSame(3, count($mockPdo->serviceCenters), 'Core-Modus: 3 Standard-Service-Center');
        $this->assertSame(2, count($mockPdo->serviceCenterUsers), 'Core-Modus: 2 SC-Zuweisungen (admin & admin2)');

        // 5. System-Vorlagen & SLAs
        $this->assertSame(7, count($mockPdo->catalogItems), 'Core-Modus: 7 Service-Katalog- & Incident-Vorlagen');
        $this->assertSame(4, count($mockPdo->slaProfiles), 'Core-Modus: 4 Standard-SLA-Profile');

        // 6. Testdaten dürfen NICHT existieren!
        $this->assertSame(0, count($mockPdo->locations), 'Core-Modus: Keine Demo-Standorte (Locations)');
        $this->assertSame(0, $stats['locations'], 'Core-Modus: Statistik meldet 0 angelegte Locations');
        $this->assertSame(null, $mockPdo->users['admin']['location_id'] ?? null, 'Core-Modus: admin hat keine Demo-location_id');
        $this->assertSame(0, count($mockPdo->tickets), 'Core-Modus: Keine Beispiel-Tickets');
        $this->assertSame(0, count($mockPdo->ticketComments), 'Core-Modus: Keine Ticket-Kommentare');
        $this->assertSame(0, count($mockPdo->cis), 'Core-Modus: Keine CMDB-Assets');
        $this->assertSame(0, count($mockPdo->ciRelationships), 'Core-Modus: Keine CMDB-Abhängigkeiten');
        $this->assertSame(0, count($mockPdo->ticketAssetLinks), 'Core-Modus: Keine Ticket-Asset-Links');
        $this->assertSame(0, count($mockPdo->ciBaselines), 'Core-Modus: Keine SACM-Baselines');
        $this->assertSame(0, count($mockPdo->ciDrifts), 'Core-Modus: Keine SACM-Drifts');
        $this->assertSame(0, count($mockPdo->knownErrors), 'Core-Modus: Keine KEDB-Einträge');
        $this->assertSame(0, count($mockPdo->kbArticles), 'Core-Modus: Keine KB-Artikel');

        $this->assertSame(0, $stats['with_test_data'], 'Statistik weist Core-Modus aus');
    }

    private function testCoreOnlySeedingIsIdempotent(): void
    {
        $mockPdo = new MockSeederPdo();

        // Erstlauf
        DatabaseSeeder::run($mockPdo, withTestData: false);

        // Zweitlauf
        $stats2 = DatabaseSeeder::run($mockPdo, withTestData: false);

        $this->assertSame(2, count($mockPdo->users), 'Core-Idempotenz: Weiterhin genau 2 Admin-Benutzer');
        $this->assertSame(6, count($mockPdo->roles), 'Core-Idempotenz: Weiterhin genau 6 Rollen');
        $this->assertSame(0, count($mockPdo->tickets), 'Core-Idempotenz: Weiterhin 0 Tickets');
        $this->assertSame(0, $stats2['users_created'], 'Zweitlauf legt 0 neue Benutzer an');
    }

    private function testTestDataSeedingInitializesFullEnvironment(): void
    {
        $mockPdo = new MockSeederPdo();

        $stats = DatabaseSeeder::run($mockPdo, withTestData: true);

        // 1. Alle 7 Benutzer (2 Admins + 5 Rollen)
        $this->assertSame(7, count($mockPdo->users), 'Testdaten-Modus: 7 Benutzerkonten (inkl. 2 Admins)');
        $this->assertTrue(isset($mockPdo->users['admin']), 'admin vorhanden');
        $this->assertTrue(isset($mockPdo->users['admin2']), 'admin2 vorhanden');
        $this->assertTrue(isset($mockPdo->users['revisor']), 'revisor vorhanden');
        $this->assertTrue(isset($mockPdo->users['teamlead']), 'teamlead vorhanden');
        $this->assertTrue(isset($mockPdo->users['agent']), 'agent vorhanden');
        $this->assertTrue(isset($mockPdo->users['approver']), 'approver vorhanden');
        $this->assertTrue(isset($mockPdo->users['requester']), 'requester vorhanden');

        // 2. Tickets & Kommentare
        $this->assertSame(2, count($mockPdo->tickets), 'Testdaten-Modus: 2 Beispiel-Tickets');
        $this->assertTrue(isset($mockPdo->tickets['INC-2026-00001']), 'INC-2026-00001 vorhanden');
        $this->assertTrue(isset($mockPdo->tickets['SRQ-2026-00002']), 'SRQ-2026-00002 vorhanden');
        $this->assertSame(3, count($mockPdo->ticketComments), 'Testdaten-Modus: 3 Kommentare');

        // 2b. Hierarchische Standorte (Locations, F-126) inkl. Benutzer- & CI-Verknüpfung
        $this->assertSame(33, count($mockPdo->locations), 'Testdaten-Modus: 33 hierarchische Standorte angelegt');
        $this->assertSame(33, $stats['locations'], 'Testdaten-Modus: Statistik meldet 33 neue Locations');

        $locationRepo = new LocationRepository($mockPdo);
        $treeAll = $locationRepo->findAllTree(onlyActive: false, includeUsageCounts: true);
        $treeActive = $locationRepo->findAllTree(onlyActive: true, includeUsageCounts: true);
        $this->assertSame(33, count($treeAll), 'LocationRepository liefert vollständigen 33-Knoten-Baum ohne Waisen');
        $this->assertSame(32, count($treeActive), 'LocationRepository filtert 1 inaktiven Raum (FRA-B-ALT) aus aktiver Sicht');

        $byCode = [];
        $byId = [];
        $typeCounts = ['site' => 0, 'building' => 0, 'floor' => 0, 'room' => 0];
        $totalUserCount = 0;
        $totalCiCount = 0;
        foreach ($treeAll as $loc) {
            $byCode[$loc->code ?? ''] = $loc;
            $byId[$loc->id] = $loc;
            $typeCounts[$loc->type->value]++;
            $totalUserCount += $loc->userCount;
            $totalCiCount += $loc->ciCount;
            $this->assertTrue(strlen($loc->fullPath) > 0 && strlen($loc->fullPath) <= 150, "Standortpfad '{$loc->code}' passt in VARCHAR(150)");
        }
        $this->assertSame(3, $typeCounts['site'], 'Locations: 3 Standorte (Sites)');
        $this->assertSame(5, $typeCounts['building'], 'Locations: 5 Gebäude (Buildings)');
        $this->assertSame(7, $typeCounts['floor'], 'Locations: 7 Etagen (Floors)');
        $this->assertSame(18, $typeCounts['room'], 'Locations: 18 Räume (Rooms)');
        $this->assertFalse($byCode['FRA-B-ALT']->isActive ?? true, 'Locations: FRA-B-ALT ist bewusst inaktiv für Statusfilter');

        foreach ($treeAll as $loc) {
            $parentType = $loc->parentId !== null && isset($byId[$loc->parentId]) ? $byId[$loc->parentId]->type : null;
            $this->assertTrue($loc->type->isParentTypeAllowed($parentType), "Hierarchie gültig für {$loc->code} ({$loc->type->value})");
        }
        // Direkte Räume unter Gebäude & unter Standort prüfen
        $this->assertSame(LocationType::BUILDING, $byId[$byCode['FRA-B-LAG']->parentId]->type, 'FRA-B-LAG hängt direkt unter Gebäude FRA-B');
        $this->assertSame(LocationType::SITE, $byId[$byCode['FRA-PF']->parentId]->type, 'FRA-PF hängt direkt unter Standort FRA');

        // Benutzer-Standorte (alle 7 Konten verknüpft)
        $this->assertSame(7, $totalUserCount, 'Locations: Alle 7 Demo-Benutzer mit einem Standort verknüpft');
        $this->assertSame($byCode['FRA-A-201']->id, $mockPdo->users['admin']['location_id'] ?? null, 'admin -> Büro 2.01');
        $this->assertSame($byCode['FRA-A-204']->id, $mockPdo->users['agent']['location_id'] ?? null, 'agent -> Büro 2.04');
        $this->assertSame($byCode['FRA-A-312']->id, $mockPdo->users['requester']['location_id'] ?? null, 'requester -> Büro 3.12');
        $this->assertSame($byCode['MUC-S-105']->id, $mockPdo->users['revisor']['location_id'] ?? null, 'revisor -> München Büro 1.05');

        // Physische CIs verknüpft (18 Kern + CI-DIR-AD = 19), Cloud-CIs bleiben bewusst Freitext ohne location_id (5)
        $this->assertSame(19, $totalCiCount, 'Locations: Exakt 19 On-Premise-CIs (inkl. CI-DIR-AD) strukturiert verknüpft');
        $this->assertSame($byCode['FRA-DC1-APP']->id, $mockPdo->cis['CI-SRV-001']['location_id'] ?? null, 'CI-SRV-001 -> FRA-DC1-APP');
        $this->assertSame($byCode['FRA-DC1-APP']->fullPath, $mockPdo->cis['CI-SRV-001']['location'] ?? '', 'CI-SRV-001 Klartextpfad synchronisiert');
        $this->assertSame($byCode['FRA-DC1-CORE']->id, $mockPdo->cis['CI-DIR-AD']['location_id'] ?? null, 'IRM-CI CI-DIR-AD -> FRA-DC1-CORE');
        $this->assertSame($byCode['FRA-A-312']->id, $mockPdo->cis['CI-WKS-001']['location_id'] ?? null, 'CI-WKS-001 -> Büro 3.12');
        $this->assertSame($byCode['FRA-B-LAG']->id, $mockPdo->cis['CI-SRV-099']['location_id'] ?? null, 'CI-SRV-099 -> Lager');
        foreach (['CI-CLD-001', 'CI-CLD-002', 'CI-APP-SAP', 'CI-APP-JIRA', 'CI-APP-HR'] as $cloudCi) {
            $this->assertSame(null, $mockPdo->cis[$cloudCi]['location_id'] ?? null, "Cloud-CI {$cloudCi} bleibt ohne physische location_id");
        }
        $this->assertSame(21, count($locationRepo->findSubtreeIds($byCode['FRA']->id)), 'Teilbaum Standort Frankfurt umfasst 21 Knoten');
        $this->assertSame(5, count($locationRepo->findSubtreeIds($byCode['FRA-DC1']->id)), 'Teilbaum RZ-Frankfurt-1 umfasst 5 Knoten');
        $this->assertSame(8, count($locationRepo->findSubtreeIds($byCode['MUC']->id)), 'Teilbaum Niederlassung München umfasst 8 Knoten');

        // 3. CMDB Assets & Topologie-Beziehungen (20 Kern-CIs + 4 IRM-CIs = 24 CIs, 46 Beziehungen)
        $this->assertSame(24, count($mockPdo->cis), 'Testdaten-Modus: 24 CMDB-Assets (20 Kern + 4 IRM)');
        $this->assertSame(20, $stats['cmdb_cis'], 'Testdaten-Modus: Statistik meldet 20 neue Kern-CMDB-CIs');
        $this->assertSame(46, count($mockPdo->ciRelationships), 'Testdaten-Modus: 46 CMDB-Topologie-Beziehungen (37 Kern + 9 IRM)');
        $this->assertSame(46, $stats['cmdb_relationships'], 'Testdaten-Modus: Statistik meldet 46 neue Beziehungen');
        foreach (['CI-SRV-001', 'CI-SRV-002', 'CI-SRV-005', 'CI-SRV-099', 'CI-DB-001', 'CI-DB-002', 'CI-DB-003', 'CI-NET-001', 'CI-NET-002', 'CI-NET-003', 'CI-GW-001', 'CI-SW-001', 'CI-SW-002', 'CI-SW-003', 'CI-CLD-001', 'CI-CLD-002', 'CI-WKS-001', 'CI-WKS-002', 'CI-APP-SAP', 'CI-DIR-AD', 'CI-APP-JIRA', 'CI-APP-HR'] as $expectedCi) {
            $this->assertTrue(isset($mockPdo->cis[$expectedCi]), "{$expectedCi} vorhanden");
        }
        $seenTypes = array_unique(array_column($mockPdo->cis, 'type'));
        foreach (['server', 'workstation', 'network', 'software', 'cloud_service', 'database'] as $ciType) {
            $this->assertTrue(in_array($ciType, $seenTypes, true), "CI-Typ '{$ciType}' im Seeding abgedeckt");
        }
        $seenStatuses = array_unique(array_column($mockPdo->cis, 'status'));
        foreach (['operational', 'degraded', 'maintenance', 'decommissioned'] as $ciStatus) {
            $this->assertTrue(in_array($ciStatus, $seenStatuses, true), "CI-Status '{$ciStatus}' im Seeding abgedeckt");
        }
        $seenRelTypes = array_unique(array_map(static fn(array $r): string => (string) ($r[':rel'] ?? ''), $mockPdo->ciRelationships));
        foreach (['depends_on', 'connects_to', 'runs_on', 'installed_on', 'backup_of'] as $relType) {
            $this->assertTrue(in_array($relType, $seenRelTypes, true), "Relationstyp '{$relType}' im Seeding abgedeckt");
        }
        // Keine Selbst-Schleifen und keine überlappenden Knotenpaare im Graphen
        $seenPairs = [];
        foreach ($mockPdo->ciRelationships as $rel) {
            $p = (int) ($rel[':parent'] ?? 0);
            $c = (int) ($rel[':child'] ?? 0);
            $this->assertTrue($p > 0 && $c > 0 && $p !== $c, 'Beziehung verbindet zwei verschiedene CIs');
            $pairKey = min($p, $c) . ':' . max($p, $c);
            $this->assertFalse(isset($seenPairs[$pairKey]), "Kein doppeltes Knotenpaar ({$pairKey}) in Topologie");
            $seenPairs[$pairKey] = true;
        }

        // 4. KEDB & KB
        $this->assertSame(1, count($mockPdo->knownErrors), 'Testdaten-Modus: 1 KEDB-Eintrag');
        $this->assertTrue(isset($mockPdo->knownErrors['KEDB-2026-0001']), 'KEDB-2026-0001 vorhanden');
        $this->assertSame(2, count($mockPdo->kbArticles), 'Testdaten-Modus: 2 KB-Artikel');

        $this->assertSame(1, $stats['with_test_data'], 'Statistik weist Testdaten-Modus aus');
    }

    private function testTestDataSeedingIsIdempotent(): void
    {
        $mockPdo = new MockSeederPdo();

        DatabaseSeeder::run($mockPdo, withTestData: true);

        // Manuelle Anpassung an Benutzer- und CI-Standort simulieren -> Zweitlauf darf sie NICHT überschreiben
        $customLocId = null;
        foreach ($mockPdo->locations as $locRow) {
            if (($locRow['code'] ?? '') === 'MUC-S-201') {
                $customLocId = $locRow['id'];
                break;
            }
        }
        $this->assertTrue($customLocId !== null, 'Custom-Zielstandort MUC-S-201 vorhanden');
        $mockPdo->users['requester']['location_id'] = $customLocId;
        $mockPdo->cis['CI-WKS-001']['location_id'] = $customLocId;

        $stats2 = DatabaseSeeder::run($mockPdo, withTestData: true);

        $this->assertSame(7, count($mockPdo->users), 'Testdaten-Idempotenz: Genau 7 Benutzer');
        $this->assertSame(33, count($mockPdo->locations), 'Testdaten-Idempotenz: Weiterhin exakt 33 Standorte');
        $this->assertSame(0, $stats2['locations'], 'Zweitlauf legt 0 neue Standorte an');
        $this->assertSame($customLocId, $mockPdo->users['requester']['location_id'], 'Zweitlauf überschreibt manuell gesetzten Benutzer-Standort nicht');
        $this->assertSame($customLocId, $mockPdo->cis['CI-WKS-001']['location_id'], 'Zweitlauf überschreibt manuell gesetzten CI-Standort nicht');
        $this->assertSame(2, count($mockPdo->tickets), 'Testdaten-Idempotenz: Genau 2 Tickets');
        $this->assertSame(24, count($mockPdo->cis), 'Testdaten-Idempotenz: Weiterhin exakt 24 CIs');
        $this->assertSame(46, count($mockPdo->ciRelationships), 'Testdaten-Idempotenz: Weiterhin exakt 46 Beziehungen');
        $this->assertSame(0, $stats2['cmdb_cis'], 'Zweitlauf legt 0 neue CIs an');
        $this->assertSame(0, $stats2['cmdb_relationships'], 'Zweitlauf legt 0 neue CI-Beziehungen an');
        $this->assertSame(1, count($mockPdo->knownErrors), 'Testdaten-Idempotenz: Genau 1 KEDB-Eintrag');
        $this->assertSame(2, count($mockPdo->kbArticles), 'Testdaten-Idempotenz: Genau 2 KB-Artikel');
    }

    private function testCustomAdminPasswordIsApplied(): void
    {
        $mockPdo = new MockSeederPdo();
        $customPassword = 'SecureAdminSecret2026!';

        DatabaseSeeder::run($mockPdo, withTestData: false, adminPassword: $customPassword);

        $this->assertTrue(isset($mockPdo->users['admin']), 'Admin angelegt');
        $this->assertTrue(isset($mockPdo->users['admin2']), 'Zweiter Admin angelegt');
        $storedHash = $mockPdo->users['admin']['password_hash'];
        $storedHash2 = $mockPdo->users['admin2']['password_hash'];
        $this->assertTrue(password_verify($customPassword, $storedHash), 'Individuelles Admin-Initialpasswort wurde korrekt gehasht');
        $this->assertTrue(password_verify($customPassword, $storedHash2), 'Individuelles Admin-Initialpasswort wurde auch für admin2 korrekt gehasht');
    }

    private function testCmdbCrossLinksSacmAndTopologyGraph(): void
    {
        $mockPdo = new MockSeederPdo();
        $silent = static function (string $msg): void {};

        DatabaseSeeder::run($mockPdo, withTestData: true, adminPassword: 'TestAdminPassword2026!', logger: $silent, locale: 'de');
        DatabaseSeeder::run($mockPdo, withTestData: true, adminPassword: 'TestAdminPassword2026!', logger: $silent, locale: 'de');

        // 1. Querverknüpfungen & Status-Page-Links
        $this->assertSame(5, count($mockPdo->ticketAssetLinks), 'CMDB-CrossLinks: 5 Ticket-Asset-Verknüpfungen (idempotent)');
        $this->assertSame(3, count($mockPdo->changeAssetLinks), 'CMDB-CrossLinks: 3 Change-Asset-Verknüpfungen (idempotent)');
        $this->assertSame(2, count($mockPdo->contractAssetLinks), 'CMDB-CrossLinks: 2 Vertrags-Asset-Verknüpfungen (idempotent)');
        $linkedServices = array_filter($mockPdo->monitoredServices, static fn(array $s): bool => ($s['ci_id'] ?? null) !== null);
        $this->assertSame(3, count($linkedServices), 'CMDB-CrossLinks: Alle 3 Status-Page-Dienste mit Kern-CIs verknüpft');

        // 2. SACM Baseline, Snapshots & Drifts
        $this->assertSame(1, count($mockPdo->ciBaselines), 'SACM: Genau 1 aktive Produktions-Baseline angelegt');
        $this->assertTrue(isset($mockPdo->ciBaselines['BASE#20261001-0001']), 'SACM: BASE#20261001-0001 vorhanden');
        $this->assertSame(5, count($mockPdo->ciBaselineItems), 'SACM: 5 eingefrorene Baseline-Snapshots angelegt (idempotent)');
        $this->assertSame(2, count($mockPdo->ciDrifts), 'SACM: 2 realistische Configuration Drifts angelegt (idempotent)');

        // Prüfen, dass Baseline-Snapshots bewusst den Soll-Zustand vor den Drifts abbilden
        $srvId = $mockPdo->cis['CI-SRV-001']['id'];
        $db2Id = $mockPdo->cis['CI-DB-002']['id'];
        $srvSnap = json_decode((string) ($mockPdo->ciBaselineItems[$srvId]['snapshot_data'] ?? '{}'), true);
        $db2Snap = json_decode((string) ($mockPdo->ciBaselineItems[$db2Id]['snapshot_data'] ?? '{}'), true);
        $this->assertSame(32, $srvSnap['attributes']['ram_gb'] ?? null, 'SACM-Snapshot CI-SRV-001 friert Soll-RAM 32 GB ein (Live: 64 GB)');
        $this->assertSame('operational', $db2Snap['status'] ?? null, 'SACM-Snapshot CI-DB-002 friert Soll-Status operational ein (Live: degraded)');
        $this->assertTrue(!empty($srvSnap['relationships']), 'SACM-Snapshot CI-SRV-001 enthält eingefrorene Beziehungen');

        // 3. Echte Topologie- & Blast-Radius-Traversierung über CiTopologyService
        $db1Id = $mockPdo->cis['CI-DB-001']['id'];
        $topologyService = new CiTopologyService(new CiTopologyRepository($mockPdo), new CmdbRepository($mockPdo));
        $graph = $topologyService->getTopologyGraph($db1Id, 2);
        $this->assertTrue($graph['summary']['node_count'] >= 10, 'Topologie ab CI-DB-001 (Tiefe 2) umfasst >= 10 Knoten');
        $this->assertTrue($graph['summary']['edge_count'] >= 12, 'Topologie ab CI-DB-001 (Tiefe 2) umfasst >= 12 Kanten');
        $this->assertTrue($graph['summary']['has_drifts'], 'Topologie-Graph markiert aktive Drifts im ERP-Stack');

        $blast = $topologyService->calculateBlastRadius($db1Id, 4);
        $this->assertTrue($blast['total_impacted_count'] >= 15, 'Blast-Radius ab CI-DB-001 erreicht >= 15 abhängige CIs');
    }

    private function testCmdbSeedingUpgradesExistingMinimalInventoryIdempotently(): void
    {
        $mockPdo = new MockSeederPdo();
        $silent = static function (string $msg): void {};

        // Historischen 2-CI-Zustand ohne Asset-Tags simulieren
        DatabaseSeeder::run($mockPdo, withTestData: false, adminPassword: 'TestAdminPassword2026!', logger: $silent, locale: 'de');
        $mockPdo->nextId++;
        $srvId = $mockPdo->nextId;
        $mockPdo->cis['CI-SRV-001'] = [
            'id'        => $srvId,
            'ci_number' => 'CI-SRV-001',
            'name'      => 'ERP Core Application Server',
            'type'      => 'server',
            'status'    => 'operational',
            'asset_tag' => null,
        ];
        $mockPdo->nextId++;
        $dbId = $mockPdo->nextId;
        $mockPdo->cis['CI-DB-001'] = [
            'id'        => $dbId,
            'ci_number' => 'CI-DB-001',
            'name'      => 'PostgreSQL Primary Cluster',
            'type'      => 'database',
            'status'    => 'operational',
            'asset_tag' => null,
        ];
        $mockPdo->ciRelationships["{$srvId}_{$dbId}_depends_on"] = [
            ':parent' => $srvId,
            ':child'  => $dbId,
            ':rel'    => 'depends_on',
        ];

        $stats = DatabaseSeeder::run($mockPdo, withTestData: true, adminPassword: 'TestAdminPassword2026!', logger: $silent, locale: 'de');
        $this->assertSame(33, $stats['locations'], 'Upgrade-Lauf: 33 Standorte angelegt');
        $this->assertSame(18, $stats['cmdb_cis'], 'Upgrade-Lauf: 18 fehlende Kern-CIs ergänzt (2 bestehende erhalten)');
        $this->assertSame(45, $stats['cmdb_relationships'], 'Upgrade-Lauf: 45 fehlende Beziehungen ergänzt (1 bestehende erhalten)');
        $this->assertSame(24, count($mockPdo->cis), 'Upgrade-Lauf: Gesamtbestand 24 CIs');
        $this->assertSame(46, count($mockPdo->ciRelationships), 'Upgrade-Lauf: Gesamtbestand 46 Beziehungen');
        $this->assertSame('AST-SRV-001', $mockPdo->cis['CI-SRV-001']['asset_tag'], 'Upgrade-Lauf: Fehlendes Asset-Tag für CI-SRV-001 nachgezogen');
        $this->assertTrue(($mockPdo->cis['CI-SRV-001']['location_id'] ?? null) !== null, 'Upgrade-Lauf: Fehlende location_id für CI-SRV-001 nachgezogen');
        $this->assertTrue(str_contains((string) ($mockPdo->cis['CI-SRV-001']['location'] ?? ''), 'RZ-Frankfurt-1'), 'Upgrade-Lauf: Strukturierter Standortpfad für CI-SRV-001 synchronisiert');
        $this->assertTrue(($mockPdo->users['admin']['location_id'] ?? null) !== null, 'Upgrade-Lauf: Fehlende location_id für admin nachgezogen');
    }

    private function testCmdbSeedingSupportsEnglishLocale(): void
    {
        $mockPdo = new MockSeederPdo();
        $silent = static function (string $msg): void {};

        DatabaseSeeder::run($mockPdo, withTestData: true, adminPassword: 'TestAdminPassword2026!', logger: $silent, locale: 'en');

        $this->assertSame('Corporate Laptop ThinkPad T14s (Finance)', $mockPdo->cis['CI-WKS-001']['name'] ?? '', 'EN-Seeding: Englischer Workstation-Name');
        $this->assertSame(
            'Frankfurt HQ › DC-Frankfurt-1 › Basement (Technical) › App & DB Server Room',
            $mockPdo->cis['CI-SRV-001']['location'] ?? '',
            'EN-Seeding: Englischer strukturierter Rechenzentrums-Standortpfad'
        );
        $this->assertSame(
            'Frankfurt HQ › Building A – Administration › 3rd Floor › Office 3.12 (Finance)',
            $mockPdo->cis['CI-WKS-001']['location'] ?? '',
            'EN-Seeding: Englischer strukturierter Büro-Standortpfad'
        );
        $locNamesByCode = [];
        foreach ($mockPdo->locations as $locRow) {
            $locNamesByCode[$locRow['code']] = $locRow['name'];
        }
        $this->assertSame('Frankfurt HQ', $locNamesByCode['FRA'] ?? '', 'EN-Seeding: Englischer Standortname FRA');
        $this->assertSame('Munich Branch', $locNamesByCode['MUC'] ?? '', 'EN-Seeding: Englischer Standortname MUC');
        $this->assertSame('Training Room East (Renovation)', $locNamesByCode['FRA-B-ALT'] ?? '', 'EN-Seeding: Englischer Name inaktiver Raum');
        $this->assertTrue(str_contains((string) ($mockPdo->ciBaselines['BASE#20261001-0001']['name'] ?? ''), 'Production Baseline'), 'EN-Seeding: Englischer SACM-Baseline-Name');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed: [{$message}] Erwartet " . var_export($expected, true) . ", erhalten " . var_export($actual, true));
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: [{$message}] Erwartet true, erhalten false");
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: [{$message}] Erwartet false, erhalten true");
        }
    }
}

if (!class_exists('Tests\Unit\MockSeederPdo')) {
    final class MockSeederPdo extends PDO
    {
        public array $roles = [];
        public array $permissions = [];
        public array $rolePermissions = [];
        public array $users = [];
        public array $auditLogs = [];
        public array $serviceCenters = [];
        public array $serviceCenterUsers = [];
        public array $catalogItems = [];
        public array $tickets = [];
        public array $ticketComments = [];
        public array $slaProfiles = [];
        public array $holidays = [];
        public array $routingRules = [];
        public array $slaPauses = [];
        public array $subtasks = [];
        public array $locations = [];
        public array $cis = [];
        public array $ciRelationships = [];
        public array $ticketAssetLinks = [];
        public array $changes = [];
        public array $changeAssetLinks = [];
        public array $contracts = [];
        public array $contractAssetLinks = [];
        public array $monitoredServices = [];
        public array $ciBaselines = [];
        public array $ciBaselineItems = [];
        public array $ciDrifts = [];
        public array $knownErrors = [];
        public array $kbArticles = [];

        public int $nextId = 1;
        public int $lastInsertId = 0;
        public bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }

        public function lastInsertId(?string $name = null): string
        {
            return (string) $this->lastInsertId;
        }

        public function prepare(string $query, array $options = []): PDOStatement
        {
            return new MockSeederStatement($this, $query);
        }

        public function query(string $query, ?int $fetchMode = null, mixed $classname = null, mixed $constructorArgs = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $stmt = new MockSeederStatement($this, $query);
            $stmt->execute();
            return $stmt;
        }

        public function p(?array $params, string $key): mixed
        {
            if ($params === null) return null;
            $colon = str_starts_with($key, ':') ? $key : ':' . $key;
            $uncolon = ltrim($key, ':');
            return $params[$colon] ?? ($params[$uncolon] ?? null);
        }

        public function handleExecute(string $sql, ?array $params, mixed &$scalarResult, ?array &$lastResult): void
        {
            $sql = trim($sql);

            // Table existence checks
            if (str_starts_with($sql, 'SELECT 1 FROM `') && str_contains($sql, 'WHERE 1 = 0')) {
                $scalarResult = 1;
                return;
            }

            // 1. Roles
            if (str_contains($sql, 'SELECT `id` FROM `roles` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->roles[$slug]) ? $this->roles[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `roles`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->roles[$slug] = [
                    'id'          => $this->nextId,
                    'slug'        => $slug,
                    'name'        => (string) $this->p($params, 'name'),
                    'description' => (string) $this->p($params, 'description'),
                ];
                $this->lastInsertId = $this->nextId;
                return;
            }
            if (str_contains($sql, 'UPDATE `roles` SET `is_system` = 1')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->roles[$slug])) {
                    $this->roles[$slug]['is_system'] = 1;
                    $this->roles[$slug]['base_role'] = (string) $this->p($params, 'base_role');
                }
                return;
            }
            if (str_contains($sql, 'UPDATE `roles` SET `base_role` = \'asset_manager\'')) {
                if (isset($this->roles['asset_manager'])) {
                    $this->roles['asset_manager']['base_role'] = 'asset_manager';
                }
                return;
            }
            if (str_contains($sql, 'UPDATE `roles` SET')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->roles[$slug])) {
                    $this->roles[$slug]['name'] = (string) $this->p($params, 'name');
                    $this->roles[$slug]['description'] = (string) $this->p($params, 'description');
                }
                return;
            }
            if (str_contains($sql, 'SELECT `slug`, `id` FROM `roles`')) {
                $map = [];
                foreach ($this->roles as $slug => $data) {
                    $map[$slug] = $data['id'];
                }
                $lastResult = $map;
                return;
            }

            // 2. Permissions
            if (str_contains($sql, 'SELECT `id` FROM `permissions` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->permissions[$slug]) ? $this->permissions[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `permissions`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->permissions[$slug] = [
                    'id'          => $this->nextId,
                    'slug'        => $slug,
                    'module'      => (string) $this->p($params, 'module'),
                    'description' => (string) $this->p($params, 'description'),
                ];
                $this->lastInsertId = $this->nextId;
                return;
            }
            if (str_contains($sql, 'UPDATE `permissions` SET `requires_dual_control` = 1')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->permissions[$slug])) {
                    $this->permissions[$slug]['requires_dual_control'] = 1;
                }
                return;
            }
            if (str_contains($sql, 'UPDATE `permissions` SET')) {
                $slug = (string) $this->p($params, 'slug');
                if (isset($this->permissions[$slug])) {
                    $this->permissions[$slug]['module'] = (string) $this->p($params, 'module');
                    $this->permissions[$slug]['description'] = (string) $this->p($params, 'description');
                }
                return;
            }
            if (str_contains($sql, 'SELECT `slug`, `id` FROM `permissions`')) {
                $map = [];
                foreach ($this->permissions as $slug => $data) {
                    $map[$slug] = $data['id'];
                }
                $lastResult = $map;
                return;
            }

            // 3. Role Permissions
            if (str_contains($sql, 'SELECT 1 FROM `role_permissions` WHERE `role_id` = :role_id AND `permission_id` = :permission_id')) {
                $key = ((string) $this->p($params, 'role_id')) . '_' . ((string) $this->p($params, 'permission_id'));
                $scalarResult = isset($this->rolePermissions[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `role_permissions`')) {
                $key = ((string) $this->p($params, 'role_id')) . '_' . ((string) $this->p($params, 'permission_id'));
                $this->rolePermissions[$key] = true;
                return;
            }

            // 4. Users & Audit
            if (str_contains($sql, 'SELECT `id` FROM `users` WHERE `username` = :username')) {
                $username = (string) $this->p($params, 'username');
                $scalarResult = isset($this->users[$username]) ? $this->users[$username]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `users`')) {
                $username = (string) $this->p($params, 'username');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->users[$username] = [
                    'id'            => $this->nextId,
                    'role_id'       => (int) $this->p($params, 'role_id'),
                    'username'      => $username,
                    'email'         => (string) $this->p($params, 'email'),
                    'password_hash' => (string) $this->p($params, 'password_hash'),
                    'first_name'    => (string) $this->p($params, 'first_name'),
                    'last_name'     => (string) $this->p($params, 'last_name'),
                    'department'    => (string) $this->p($params, 'department'),
                    'location_id'   => null,
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `users`') && str_contains($sql, 'SET `location_id` = :location_id') && str_contains($sql, 'WHERE `username` = :username')) {
                $username = (string) $this->p($params, 'username');
                if (isset($this->users[$username]) && ($this->users[$username]['location_id'] ?? null) === null) {
                    $this->users[$username]['location_id'] = (int) $this->p($params, 'location_id');
                }
                return;
            }
            if (str_contains($sql, 'SELECT `location_id`, COUNT(*) AS `cnt`') && str_contains($sql, 'FROM `users`')) {
                $counts = [];
                foreach ($this->users as $u) {
                    if (isset($u['location_id']) && $u['location_id'] !== null) {
                        $lid = (int) $u['location_id'];
                        $counts[$lid] = ($counts[$lid] ?? 0) + 1;
                    }
                }
                $rows = [];
                foreach ($counts as $lid => $cnt) {
                    $rows[] = ['location_id' => $lid, 'cnt' => $cnt];
                }
                $lastResult = $rows;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `audit_logs`')) {
                $this->nextId++;
                $this->auditLogs[] = [
                    'id'        => $this->nextId,
                    'entity_id' => (int) $this->p($params, 'entity_id'),
                    'values'    => (string) $this->p($params, 'new_values'),
                ];
                return;
            }

            // 5. Service Centers
            if (str_contains($sql, 'SELECT `id` FROM `service_centers` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->serviceCenters[$slug]) ? $this->serviceCenters[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `service_centers`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->serviceCenters[$slug] = [
                    'id'   => (int) ($this->p($params, 'id') ?: $this->nextId),
                    'slug' => $slug,
                    'name' => (string) $this->p($params, 'name'),
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `service_centers` SET')) {
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `service_center_users`')) {
                $key = ((string) $this->p($params, 'sc_id')) . '_' . ((string) $this->p($params, 'user_id'));
                $scalarResult = isset($this->serviceCenterUsers[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `service_center_users`')) {
                $key = ((string) $this->p($params, 'sc_id')) . '_' . ((string) $this->p($params, 'user_id'));
                $this->serviceCenterUsers[$key] = true;
                return;
            }
            if (str_contains($sql, 'FROM `users` u') && str_contains($sql, 'JOIN `roles` r')) {
                $uIds = [];
                foreach ($this->users as $u) {
                    $uIds[] = $u['id'];
                }
                $lastResult = $uIds;
                return;
            }

            // 6. Service Catalog
            if (str_contains($sql, 'SELECT `id` FROM `service_catalog_items` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->catalogItems[$slug]) ? $this->catalogItems[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `service_catalog_items`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->catalogItems[$slug] = [
                    'id'   => $this->nextId,
                    'slug' => $slug,
                    'name' => (string) $this->p($params, 'name'),
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `service_catalog_items` SET')) {
                return;
            }

            // 7. Tickets & Comments
            if (str_contains($sql, 'SELECT COUNT(*) FROM `tickets`')) {
                $scalarResult = count($this->tickets);
                return;
            }
            if (str_contains($sql, 'SELECT `username`, `id` FROM `users`')) {
                $map = [];
                foreach ($this->users as $u => $d) {
                    $map[$u] = $d['id'];
                }
                $lastResult = $map;
                return;
            }
            if (str_contains($sql, 'SELECT `slug`, `id` FROM `service_catalog_items`')) {
                $map = [];
                foreach ($this->catalogItems as $s => $d) {
                    $map[$s] = $d['id'];
                }
                $lastResult = $map;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `tickets`')) {
                $num = (string) $this->p($params, 'ticket_number');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->tickets[$num] = [
                    'id'            => $this->nextId,
                    'ticket_number' => $num,
                    'type'          => (string) $this->p($params, 'type'),
                    'title'         => (string) $this->p($params, 'title'),
                ];
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ticket_comments`')) {
                $this->nextId++;
                $this->ticketComments[] = [
                    'id'        => $this->nextId,
                    'ticket_id' => (int) $this->p($params, 'ticket_id'),
                    'body'      => (string) $this->p($params, 'body'),
                ];
                return;
            }

            // 8. SLA Profiles & Routing
            if (str_contains($sql, 'SELECT `id` FROM `sla_profiles` WHERE `slug` = :slug')) {
                $slug = (string) $this->p($params, 'slug');
                $scalarResult = isset($this->slaProfiles[$slug]) ? $this->slaProfiles[$slug]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `sla_profiles`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->nextId++;
                $this->slaProfiles[$slug] = [
                    'id'       => $this->nextId,
                    'slug'     => $slug,
                    'priority' => (string) $this->p($params, 'priority'),
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `sla_profiles` SET')) {
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `sla_calendar_holidays`')) {
                $scalarResult = false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `sla_calendar_holidays`')) {
                $this->holidays[] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `routing_rules`')) {
                $scalarResult = false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `routing_rules`')) {
                $this->routingRules[] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT `priority`, `id` FROM `sla_profiles`')) {
                $map = [];
                foreach ($this->slaProfiles as $s) {
                    $map[$s['priority']] = $s['id'];
                }
                $lastResult = $map;
                return;
            }
            if (str_contains($sql, 'UPDATE `tickets` SET `sla_profile_id`')) {
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `tickets` WHERE `ticket_number` =')) {
                $num = $this->p($params, 'num');
                if ($num !== null) {
                    $scalarResult = isset($this->tickets[(string) $num]) ? $this->tickets[(string) $num]['id'] : false;
                } else {
                    $scalarResult = isset($this->tickets['SRQ-2026-00002']) ? $this->tickets['SRQ-2026-00002']['id'] : 2;
                }
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `sla_pauses`')) {
                $scalarResult = count($this->slaPauses);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `sla_pauses`')) {
                $this->slaPauses[] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `ticket_subtasks`')) {
                $scalarResult = count($this->subtasks);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ticket_subtasks`')) {
                $this->subtasks[] = $params;
                return;
            }

            // 8b. Locations (F-126)
            if (str_contains($sql, 'FROM `locations`') && !str_contains($sql, 'WHERE 1 = 0')) {
                $rows = array_values($this->locations);
                usort($rows, static function (array $a, array $b): int {
                    return (($a['sort_order'] ?? 100) <=> ($b['sort_order'] ?? 100))
                        ?: strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''))
                        ?: (($a['id'] ?? 0) <=> ($b['id'] ?? 0));
                });
                $lastResult = $rows;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `locations`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $parentRaw = $this->p($params, 'parent_id');
                $this->locations[$this->nextId] = [
                    'id'          => $this->nextId,
                    'parent_id'   => $parentRaw !== null ? (int) $parentRaw : null,
                    'type'        => (string) $this->p($params, 'type'),
                    'name'        => (string) $this->p($params, 'name'),
                    'code'        => $this->p($params, 'code'),
                    'description' => $this->p($params, 'description'),
                    'sort_order'  => (int) ($this->p($params, 'sort_order') ?? 100),
                    'is_active'   => (int) ($this->p($params, 'is_active') ?? 1),
                    'created_at'  => (string) ($this->p($params, 'created_at') ?? '2026-12-31 08:00:00'),
                    'updated_at'  => (string) ($this->p($params, 'updated_at') ?? '2026-12-31 08:00:00'),
                ];
                return;
            }

            // 9. CMDB
            if (str_contains($sql, 'SELECT `location_id`, COUNT(*) AS `cnt`') && str_contains($sql, 'FROM `configuration_items`')) {
                $counts = [];
                foreach ($this->cis as $ciRow) {
                    if (isset($ciRow['location_id']) && $ciRow['location_id'] !== null) {
                        $lid = (int) $ciRow['location_id'];
                        $counts[$lid] = ($counts[$lid] ?? 0) + 1;
                    }
                }
                $rows = [];
                foreach ($counts as $lid => $cnt) {
                    $rows[] = ['location_id' => $lid, 'cnt' => $cnt];
                }
                $lastResult = $rows;
                return;
            }
            if (str_contains($sql, 'UPDATE `configuration_items`') && str_contains($sql, 'SET `location_id` = :location_id') && str_contains($sql, 'AND `location_id` IS NULL')) {
                $targetId = (int) $this->p($params, 'id');
                foreach ($this->cis as $num => $ciRow) {
                    if ($ciRow['id'] === $targetId && ($ciRow['location_id'] ?? null) === null) {
                        $this->cis[$num]['location_id'] = (int) $this->p($params, 'location_id');
                        $this->cis[$num]['location'] = (string) $this->p($params, 'location');
                        break;
                    }
                }
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `configuration_items`')) {
                $scalarResult = count($this->cis);
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `configuration_items` WHERE `ci_number` =')) {
                $num = (string) ($this->p($params, 'ci_number') ?? $this->p($params, 'num') ?? '');
                $scalarResult = isset($this->cis[$num]) ? $this->cis[$num]['id'] : false;
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `configuration_items` WHERE `asset_tag` =')) {
                $tag = (string) ($this->p($params, 'asset_tag') ?? '');
                $found = false;
                foreach ($this->cis as $ciRow) {
                    if (($ciRow['asset_tag'] ?? null) === $tag && $tag !== '') {
                        $found = $ciRow['id'];
                        break;
                    }
                }
                $scalarResult = $found;
                return;
            }
            if (str_contains($sql, 'UPDATE `configuration_items`') && str_contains($sql, 'AND `asset_tag` IS NULL')) {
                $targetId = (int) $this->p($params, 'id');
                foreach ($this->cis as $num => $ciRow) {
                    if ($ciRow['id'] === $targetId && ($ciRow['asset_tag'] ?? null) === null) {
                        $this->cis[$num]['asset_tag'] = $this->p($params, 'asset_tag');
                        $this->cis[$num]['barcode_data'] = $this->p($params, 'barcode_data');
                        break;
                    }
                }
                return;
            }
            if (str_contains($sql, 'SELECT * FROM `configuration_items` WHERE `id` = :id')) {
                $targetId = (int) $this->p($params, 'id');
                foreach ($this->cis as $ciRow) {
                    if ($ciRow['id'] === $targetId) {
                        $lastResult = [$ciRow];
                        return;
                    }
                }
                $lastResult = [];
                return;
            }
            if (str_contains($sql, 'FROM `configuration_items` ci') && str_contains($sql, 'WHERE ci.id = :id')) {
                $targetId = (int) $this->p($params, 'id');
                foreach ($this->cis as $ciRow) {
                    if ($ciRow['id'] === $targetId) {
                        $openDrifts = 0;
                        foreach ($this->ciDrifts as $d) {
                            if ((int) ($d[':cid'] ?? 0) === $targetId && in_array((string) ($d[':status'] ?? ''), ['detected', 'acknowledged'], true)) {
                                $openDrifts++;
                            }
                        }
                        $lastResult = [$ciRow + ['open_drifts' => $openDrifts]];
                        return;
                    }
                }
                $lastResult = [];
                return;
            }
            if (str_contains($sql, 'SELECT id, ci_number, name, type, status') && str_contains($sql, 'FROM `configuration_items`')) {
                $targetId = (int) $this->p($params, 'id');
                foreach ($this->cis as $ciRow) {
                    if ($ciRow['id'] === $targetId) {
                        $lastResult = [$ciRow];
                        return;
                    }
                }
                $lastResult = [];
                return;
            }
            if (str_contains($sql, 'INSERT INTO `configuration_items`')) {
                $num = (string) $this->p($params, 'ci_number');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $now = (string) ($this->p($params, 'created_at') ?? '2026-12-11 08:00:00');
                $this->cis[$num] = [
                    'id'           => $this->nextId,
                    'ci_number'    => $num,
                    'name'         => (string) $this->p($params, 'name'),
                    'type'         => (string) $this->p($params, 'type'),
                    'status'       => (string) $this->p($params, 'status'),
                    'owner_id'     => $this->p($params, 'owner_id'),
                    'location_id'  => null,
                    'location'     => $this->p($params, 'location'),
                    'ip_address'   => $this->p($params, 'ip_address'),
                    'attributes'   => $this->p($params, 'attributes'),
                    'asset_tag'    => $this->p($params, 'asset_tag'),
                    'barcode_data' => $this->p($params, 'barcode_data'),
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `ci_relationships`') && str_contains($sql, '`relation_type` = :rel')) {
                $key = ((string) $this->p($params, 'parent')) . '_' . ((string) $this->p($params, 'child')) . '_' . ((string) $this->p($params, 'rel'));
                $scalarResult = isset($this->ciRelationships[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'FROM `ci_relationships`') && str_contains($sql, 'CASE WHEN parent_ci_id = :id1')) {
                $currId = (int) $this->p($params, 'id1');
                $affected = [];
                foreach ($this->ciRelationships as $rel) {
                    $p = (int) ($rel[':parent'] ?? 0);
                    $c = (int) ($rel[':child'] ?? 0);
                    if ($p === $currId) {
                        $affected[$c] = ['affected_id' => $c];
                    } elseif ($c === $currId) {
                        $affected[$p] = ['affected_id' => $p];
                    }
                }
                $lastResult = array_values($affected);
                return;
            }
            if (str_contains($sql, 'FROM `ci_relationships`') && (str_contains($sql, 'parent_ci_id = :ci_id1') || str_contains($sql, '`parent_ci_id` = :p_id'))) {
                $targetId = (int) ($this->p($params, 'ci_id1') ?? $this->p($params, 'p_id') ?? 0);
                $rows = [];
                foreach ($this->ciRelationships as $rel) {
                    $p = (int) ($rel[':parent'] ?? 0);
                    $c = (int) ($rel[':child'] ?? 0);
                    if ($p === $targetId || $c === $targetId) {
                        $rows[] = [
                            'parent_ci_id'  => $p,
                            'child_ci_id'   => $c,
                            'relation_type' => (string) ($rel[':rel'] ?? ''),
                        ];
                    }
                }
                $lastResult = $rows;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ci_relationships`')) {
                $key = ((string) $this->p($params, 'parent')) . '_' . ((string) $this->p($params, 'child')) . '_' . ((string) $this->p($params, 'rel'));
                $this->ciRelationships[$key] = $params;
                return;
            }

            // 9b. Ticket/Change/Contract/Status-Page Asset Links & SACM
            if (str_contains($sql, 'SELECT 1 FROM `ticket_asset_links`')) {
                $key = ((string) $this->p($params, 'tid')) . '_' . ((string) $this->p($params, 'cid'));
                $scalarResult = isset($this->ticketAssetLinks[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ticket_asset_links`')) {
                $key = ((string) $this->p($params, 'tid')) . '_' . ((string) $this->p($params, 'cid'));
                $this->ticketAssetLinks[$key] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `changes`')) {
                $scalarResult = count($this->changes);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `changes`')) {
                $num = (string) $this->p($params, 'change_number');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->changes[$num] = ['id' => $this->nextId, 'change_number' => $num];
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `changes` WHERE `change_number` = :num')) {
                $num = (string) $this->p($params, 'num');
                $scalarResult = isset($this->changes[$num]) ? $this->changes[$num]['id'] : false;
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `change_asset_links`')) {
                $key = ((string) $this->p($params, 'chg_id')) . '_' . ((string) $this->p($params, 'cid'));
                $scalarResult = isset($this->changeAssetLinks[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `change_asset_links`')) {
                $key = ((string) $this->p($params, 'chg_id')) . '_' . ((string) $this->p($params, 'cid'));
                $this->changeAssetLinks[$key] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `contracts`')) {
                $scalarResult = count($this->contracts);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `contracts`')) {
                $num = (string) $this->p($params, 'contract_number');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->contracts[$num] = ['id' => $this->nextId, 'contract_number' => $num];
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `contracts` WHERE `contract_number` = :num')) {
                $num = (string) $this->p($params, 'num');
                $scalarResult = isset($this->contracts[$num]) ? $this->contracts[$num]['id'] : false;
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `contract_asset_links`')) {
                $key = ((string) $this->p($params, 'ctr_id')) . '_' . ((string) $this->p($params, 'cid'));
                $scalarResult = isset($this->contractAssetLinks[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `contract_asset_links`')) {
                $key = ((string) $this->p($params, 'ctr_id')) . '_' . ((string) $this->p($params, 'cid'));
                $this->contractAssetLinks[$key] = $params;
                return;
            }
            if (str_contains($sql, 'SELECT COUNT(*) FROM `monitored_services`')) {
                $scalarResult = count($this->monitoredServices);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `monitored_services`')) {
                $ord = (int) $this->p($params, 'display_order');
                $this->monitoredServices[$ord] = [
                    'name'          => (string) $this->p($params, 'name'),
                    'display_order' => $ord,
                    'ci_id'         => null,
                ];
                return;
            }
            if (str_contains($sql, 'UPDATE `monitored_services`') && str_contains($sql, 'SET `ci_id` = :cid')) {
                $ord = (int) $this->p($params, 'ord');
                if (isset($this->monitoredServices[$ord]) && $this->monitoredServices[$ord]['ci_id'] === null) {
                    $this->monitoredServices[$ord]['ci_id'] = (int) $this->p($params, 'cid');
                }
                return;
            }
            if (str_contains($sql, 'SELECT `id` FROM `ci_baselines` WHERE `baseline_number` = :num')) {
                $num = (string) $this->p($params, 'num');
                $scalarResult = isset($this->ciBaselines[$num]) ? $this->ciBaselines[$num]['id'] : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ci_baselines`')) {
                $num = (string) $this->p($params, 'num');
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->ciBaselines[$num] = [
                    'id'   => $this->nextId,
                    'num'  => $num,
                    'name' => (string) $this->p($params, 'name'),
                ];
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `ci_baseline_items`')) {
                $cid = (int) $this->p($params, 'cid');
                $scalarResult = isset($this->ciBaselineItems[$cid]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ci_baseline_items`')) {
                $cid = (int) $this->p($params, 'cid');
                $this->ciBaselineItems[$cid] = [
                    'baseline_id'   => (int) $this->p($params, 'bid'),
                    'ci_id'         => $cid,
                    'snapshot_data' => (string) $this->p($params, 'snap'),
                ];
                return;
            }
            if (str_contains($sql, 'SELECT 1 FROM `ci_drifts`')) {
                $key = ((string) $this->p($params, 'cid')) . '_' . ((string) $this->p($params, 'field'));
                $scalarResult = isset($this->ciDrifts[$key]) ? 1 : false;
                return;
            }
            if (str_contains($sql, 'INSERT INTO `ci_drifts`')) {
                $key = ((string) $this->p($params, 'cid')) . '_' . ((string) $this->p($params, 'field'));
                $this->ciDrifts[$key] = $params;
                return;
            }

            // 10. KEDB
            if (str_contains($sql, 'SELECT COUNT(*) FROM `known_errors`')) {
                $scalarResult = count($this->knownErrors);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `known_errors`')) {
                $num = (string) $this->p($params, 'num');
                $this->knownErrors[$num] = $params;
                return;
            }

            // 11. KB
            if (str_contains($sql, 'SELECT COUNT(*) FROM `kb_articles`')) {
                $scalarResult = count($this->kbArticles);
                return;
            }
            if (str_contains($sql, 'INSERT INTO `kb_articles`')) {
                $slug = (string) $this->p($params, 'slug');
                $this->kbArticles[$slug] = $params;
                return;
            }
        }
    }
}

if (!class_exists('Tests\Unit\MockSeederStatement')) {
    final class MockSeederStatement extends PDOStatement
    {
        private MockSeederPdo $pdo;
        private string $sql;
        private ?array $lastResult = null;
        private mixed $scalarResult = null;
        private int $cursor = 0;

        public function __construct(MockSeederPdo $pdo, string $sql)
        {
            $this->pdo = $pdo;
            $this->sql = trim($sql);
        }

        public function execute(?array $params = null): bool
        {
            $this->lastResult = null;
            $this->scalarResult = null;
            $this->cursor = 0;
            $this->pdo->handleExecute($this->sql, $params, $this->scalarResult, $this->lastResult);
            return true;
        }

        public function fetchColumn(?int $column = 0): mixed
        {
            return $this->scalarResult;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed $class = null, mixed $constructorArgs = null, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_KEY_PAIR) {
                return $this->lastResult ?? [];
            }
            if ($mode === PDO::FETCH_COLUMN) {
                return array_values($this->lastResult ?? []);
            }
            return $this->lastResult ?? [];
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (is_array($this->lastResult) && !empty($this->lastResult)) {
                $rows = array_values($this->lastResult);
                return $rows[$this->cursor++] ?? false;
            }
            return false;
        }
    }
}
