<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\DTOs\CreateIncidentDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveIncidentIntakeAreaDto;
use App\DTOs\SaveTicketTemplateDto;
use App\DTOs\TicketIntakeSnapshotDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\ServiceCenterSupportLevel;
use App\Enums\SystemModule;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Models\ConfigurationItem;
use App\Models\IncidentIntakeArea;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Repositories\IncidentIntakeAreaRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\DatabaseMigrationService;
use App\Services\IncidentIntakeAreaService;
use App\Services\IncidentIntakeService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\TemplateManagementService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;
use stdClass;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrationstests für F-127:
 * Service-Center-Support-Level (1st/2nd-Level), CI-1st/2nd-Level-Routing mit Typ-Vorlagen-Vererbung,
 * Admin-Einstiegsbereiche (Max-8-Limit, Löschschutz, Audit), datensparsame Anti-IDOR-CI-Auswahl,
 * Routing-Vorrangregel (CI gewinnt vor Vorlage), Option A (kein Kategorie-Zwang bei Störungen)
 * sowie 2nd-Level-Eskalationshinweis und statische Migrations-/View-/Navigations-Integrität.
 */
final class GuidedIncidentIntakeAndCiRoutingTest
{
    private string $rootDir;
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        if (getenv('APP_KEY') === false && !isset($_ENV['APP_KEY'])) {
            $testKey = 'f127-unit-test-key-32-bytes-minimum-1234';
            putenv('APP_KEY=' . $testKey);
            $_ENV['APP_KEY'] = $testKey;
        }
        $this->rootDir = dirname(__DIR__, 2);
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-30 10:00:00', new DateTimeZone('UTC'));
            }
        };
        LocaleContext::set('de');
    }

    public function runAll(): void
    {
        $this->testSupportLevelEnumAndLocalization();
        $this->testIntakeAreaServiceCrudMaxLimitSlugAndDeletionGuards();
        $this->testEffectiveCiRoutingDirectAndTemplateInheritance();
        $this->testRoutingPrecedenceCiWinsOverTemplateAndFirstLevelFailClosed();
        $this->testDataMinimizedCiPickerAndAntiIdorIsolation();
        $this->testSecondLevelEscalationHint();
        $this->testIncidentTemplateAllowsNoServiceCenterAndEmptyCategory();
        $this->testNavigationShowsIntakeAreasOnlyForAdminWithTicketing();
        $this->testTicketIntakeSnapshotSerializationGdprAndViewContract();
        $this->testStaticMigrationsTransferOrderViewsAndI18nIntegrity();

        echo "✅ [OK] GuidedIncidentIntakeAndCiRoutingTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testSupportLevelEnumAndLocalization(): void
    {
        $this->assert(ServiceCenterSupportLevel::FIRST_LEVEL->isFirstLevel(), 'FIRST_LEVEL->isFirstLevel() ist true');
        $this->assert(!ServiceCenterSupportLevel::FIRST_LEVEL->isSecondLevel(), 'FIRST_LEVEL->isSecondLevel() ist false');
        $this->assert(ServiceCenterSupportLevel::SECOND_LEVEL->isSecondLevel(), 'SECOND_LEVEL->isSecondLevel() ist true');
        $this->assert(!ServiceCenterSupportLevel::SECOND_LEVEL->isFirstLevel(), 'SECOND_LEVEL->isFirstLevel() ist false');

        $this->assert(
            ServiceCenterSupportLevel::fromNullable(null) === ServiceCenterSupportLevel::FIRST_LEVEL,
            'fromNullable(null) liefert FIRST_LEVEL als Default'
        );
        $this->assert(
            ServiceCenterSupportLevel::fromNullable('invalid_level') === ServiceCenterSupportLevel::FIRST_LEVEL,
            'fromNullable(ungültig) fällt sicher auf FIRST_LEVEL zurück'
        );
        $this->assert(
            ServiceCenterSupportLevel::fromNullable('second_level') === ServiceCenterSupportLevel::SECOND_LEVEL,
            'fromNullable("second_level") liefert SECOND_LEVEL'
        );

        LocaleContext::set('de');
        $this->assert(str_contains(ServiceCenterSupportLevel::FIRST_LEVEL->label(), '1st-Level'), 'DE-Label enthält 1st-Level');
        $this->assert(ServiceCenterSupportLevel::SECOND_LEVEL->shortLabel() === '2nd-Level', 'DE-Kurzlabel ist 2nd-Level');

        LocaleContext::set('en');
        $this->assert(str_contains(ServiceCenterSupportLevel::FIRST_LEVEL->label(), 'First Contact'), 'EN-Label enthält First Contact');
        $this->assert(str_contains(ServiceCenterSupportLevel::SECOND_LEVEL->label(), 'Specialist Team'), 'EN-Label enthält Specialist Team');
        LocaleContext::set('de');

        $this->assert(ServiceCenterSupportLevel::FIRST_LEVEL->badgeClass() === 'badge-info', '1st-Level Badge-Klasse ist badge-info');
        $this->assert(ServiceCenterSupportLevel::SECOND_LEVEL->badgeClass() === 'badge-neutral', '2nd-Level Badge-Klasse ist badge-neutral');
    }

    private function testIntakeAreaServiceCrudMaxLimitSlugAndDeletionGuards(): void
    {
        $h = $this->createHarness();
        $service = new IncidentIntakeAreaService(
            pdo:                     $h['pdo'],
            areaRepository:          $h['areaRepo'],
            auditLogRepository:      $h['auditRepo'],
            serviceCenterRepository: $h['scRepo'],
            clock:                   $this->clock,
        );

        // 1. Neuanlage mit automatischer Slug-Generierung & Icon-Fallback
        $created = $service->saveArea(new SaveIncidentIntakeAreaDto(
            id:                     null,
            name:                   'Facility Management',
            slug:                   '',
            description:            'Gebäudetechnik, Klima, Zugang',
            icon:                   'not-an-allowed-icon',
            ciTypes:                ['workstation', 'INVALID TYPE!!', 'building'],
            defaultServiceCenterId: 1,
            sortOrder:              40,
            isActive:               true,
            actorUserId:            1,
            ipAddress:              '127.0.0.1',
            userAgent:              'PHPUnit',
        ));
        $this->assert($created->slug === 'facility-management', 'Slug wird sauber aus Name normalisiert');
        $this->assert($created->icon === IncidentIntakeArea::DEFAULT_ICON, 'Unbekanntes Icon fällt auf DEFAULT_ICON zurück');
        $this->assert($created->ciTypes === ['workstation', 'building'], 'Ungültige CI-Typ-Schlüssel werden herausgefiltert');
        $this->assert(count($h['store']->auditLogs) === 1 && $h['store']->auditLogs[0]->action === 'intake_area_created', 'Audit-Log bei Anlage geschrieben');

        // 2. Duplikat-Slug wirft ConflictException
        $conflictThrown = false;
        try {
            $service->saveArea(new SaveIncidentIntakeAreaDto(
                id:          null,
                name:        'Facility Duplikat',
                slug:        'facility-management',
                isActive:    true,
                actorUserId: 1,
            ));
        } catch (ConflictException) {
            $conflictThrown = true;
        }
        $this->assert($conflictThrown, 'Doppelter Slug wirft ConflictException');

        // 3. Ungültiges / inaktives Standard-Service-Center wirft ValidationException
        $invalidScThrown = false;
        try {
            $service->saveArea(new SaveIncidentIntakeAreaDto(
                id:                     null,
                name:                   'Inaktives Center',
                slug:                   'inaktives-center',
                defaultServiceCenterId: 999,
                isActive:               true,
                actorUserId:            1,
            ));
        } catch (ValidationException) {
            $invalidScThrown = true;
        }
        $this->assert($invalidScThrown, 'Unbekanntes Standard-Service-Center wird abgewiesen');

        // 4. Wildwuchs-Schutz (MAX_ACTIVE_AREAS = 8): 3 Seeded + 1 erstellt = 4 aktiv -> 4 weitere anlegen (8 aktiv)
        for ($i = 5; $i <= IncidentIntakeAreaService::MAX_ACTIVE_AREAS; $i++) {
            $service->saveArea(new SaveIncidentIntakeAreaDto(
                id:          null,
                name:        'Bereich ' . $i,
                slug:        'bereich-' . $i,
                isActive:    true,
                actorUserId: 1,
            ));
        }
        $this->assert(count($service->listActive()) === IncidentIntakeAreaService::MAX_ACTIVE_AREAS, 'Exakt 8 aktive Bereiche erreicht');

        $maxLimitThrown = false;
        try {
            $service->saveArea(new SaveIncidentIntakeAreaDto(
                id:          null,
                name:        'Bereich Neun',
                slug:        'bereich-neun',
                isActive:    true,
                actorUserId: 1,
            ));
        } catch (ValidationException) {
            $maxLimitThrown = true;
        }
        $this->assert($maxLimitThrown, '9. aktiver Einstiegsbereich wird durch Wildwuchs-Limit (8) blockiert');

        // Inaktiver 9. Bereich darf angelegt werden, Aktivierung schlägt aber fehl bis ein anderer deaktiviert wird
        $inactive9 = $service->saveArea(new SaveIncidentIntakeAreaDto(
            id:          null,
            name:        'Bereich Reserve',
            slug:        'bereich-reserve',
            isActive:    false,
            actorUserId: 1,
        ));
        $this->assert(!$inactive9->isActive, 'Inaktiver 9. Bereich ist zulässig');

        $toggleBlocked = false;
        try {
            $service->toggleActive($inactive9->id, 1);
        } catch (ValidationException) {
            $toggleBlocked = true;
        }
        $this->assert($toggleBlocked, 'Aktivieren des 9. Bereichs bei 8 aktiven wird blockiert');

        // Einen aktiven deaktivieren -> Reserve darf aktiviert werden
        $deactivated = $service->toggleActive($created->id, 1);
        $this->assert(!$deactivated->isActive, 'toggleActive deaktiviert Bereich');
        $activated = $service->toggleActive($inactive9->id, 1);
        $this->assert($activated->isActive, 'Nach Deaktivierung darf Reserve-Bereich aktiviert werden');

        // 5. Löschschutz bei verknüpften Störungsvorlagen
        // Bereich 2 (software) hat in unserem Harness eine verknüpfte Vorlage (templateCount = 1)
        $deleteBlocked = false;
        try {
            $service->deleteArea(2, 1);
        } catch (ValidationException) {
            $deleteBlocked = true;
        }
        $this->assert($deleteBlocked, 'Löschen eines Bereichs mit verknüpfter Vorlage wird blockiert');

        // Unverknüpften Bereich löschen klappt + Audit-Log
        $auditBefore = count($h['store']->auditLogs);
        $service->deleteArea($created->id, 1);
        $this->assert($service->getById($created->id) === null, 'Unverknüpfter Bereich wurde gelöscht');
        $this->assert(count($h['store']->auditLogs) === $auditBefore + 1, 'Löschung schreibt Audit-Log');
    }

    private function testEffectiveCiRoutingDirectAndTemplateInheritance(): void
    {
        $h = $this->createHarness();
        $intake = $h['intakeService'];
        $templates = $h['cmdbTplRepo']->findAll();
        $centersById = [];
        foreach ($h['scRepo']->findAllActive() as $sc) {
            $centersById[$sc->id] = $sc;
        }

        // CI 101: direktes 1st-Level (SC 1) + 2nd-Level (SC 20) -> 1st-Level gewinnt
        $ciBoth = $h['cmdbRepo']->findById(101);
        $rBoth = $intake->resolveEffectiveCiRouting($ciBoth, $templates, $centersById);
        $this->assert($rBoth['effective_service_center_id'] === 1, 'CI mit 1st & 2nd routet zuerst an 1st-Level (SC 1)');
        $this->assert($rBoth['effective_source'] === 'ci_first_level', 'Routing-Quelle ist ci_first_level');
        $this->assert(!$rBoth['first_level_inherited'] && !$rBoth['second_level_inherited'], 'Direkte SC-Zuweisungen sind nicht geerbt');
        $this->assert($rBoth['second_level_id'] === 20, '2nd-Level-Ziel (SC 20) bleibt als Hinweis bekannt');

        // CI 102: 1st-Level leer, nur direktes 2nd-Level (SC 20) -> direkt an 2nd-Level!
        $ciSecondOnly = $h['cmdbRepo']->findById(102);
        $rSecond = $intake->resolveEffectiveCiRouting($ciSecondOnly, $templates, $centersById);
        $this->assert($rSecond['effective_service_center_id'] === 20, 'CI mit leerem 1st-Level & gepflegtem 2nd-Level routet direkt an 2nd-Level (SC 20)');
        $this->assert($rSecond['effective_source'] === 'ci_second_level', 'Routing-Quelle ist ci_second_level');

        // CI 103: beide Felder am CI leer, erbt 1st-Level (SC 2) & 2nd-Level (SC 20) von CMDB-Typ-Vorlage 'workstation'
        $ciInherited = $h['cmdbRepo']->findById(103);
        $rInh = $intake->resolveEffectiveCiRouting($ciInherited, $templates, $centersById);
        $this->assert($rInh['effective_service_center_id'] === 2, 'CI ohne eigene SC erbt 1st-Level aus Typ-Vorlage (SC 2)');
        $this->assert($rInh['first_level_inherited'] === true, 'first_level_inherited ist true');
        $this->assert($rInh['second_level_id'] === 20 && $rInh['second_level_inherited'] === true, '2nd-Level ebenfalls aus Typ-Vorlage geerbt');

        // CI 104: Typ 'cloud_service' hat in Typ-Vorlage nur 2nd-Level (SC 21), 1st-Level leer -> erbt direkt 2nd-Level!
        $ciCloudInh = $h['cmdbRepo']->findById(104);
        $rCloud = $intake->resolveEffectiveCiRouting($ciCloudInh, $templates, $centersById);
        $this->assert($rCloud['effective_service_center_id'] === 21, 'Typ-Vorlage mit nur 2nd-Level routet CI direkt an 2nd-Level (SC 21)');
        $this->assert($rCloud['effective_source'] === 'ci_second_level', 'Geerbtes reines 2nd-Level liefert ci_second_level');
    }

    private function testRoutingPrecedenceCiWinsOverTemplateAndFirstLevelFailClosed(): void
    {
        $h = $this->createHarness();
        $intake = $h['intakeService'];
        $requester = $h['users'][3]; // Max Melder (locationId = 50)
        $agent = $h['users'][2];     // Anna Agent (Staff)

        // Fall 1: CI (1st-Level SC 1) UND Vorlage (SC 2) gleichzeitig gewählt -> CI gewinnt!
        $res1 = $intake->resolveRouting(
            ciId:                  101, // Mein Laptop (1st: SC 1, 2nd: SC 20)
            catalogItemId:         501, // Vorlage mit SC 2
            intakeAreaId:          1,
            manualServiceCenterId: 2,
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($res1->serviceCenterId === 1 && $res1->routingSource === 'ci_first_level', 'CI (1st-Level) gewinnt vor Vorlage und manueller Auswahl');
        $this->assert($res1->ciId === 101 && $res1->catalogItemId === 501, 'CI-ID und Vorlagen-ID bleiben erhalten');

        // Fall 2: CI hat NUR 2nd-Level (SC 20) UND Vorlage hat SC 2 -> CI (2nd-Level) gewinnt vor Vorlage!
        $res2 = $intake->resolveRouting(
            ciId:                  102, // SAP ERP (software, incident_intake_visible=1, 1st: null, 2nd: SC 20)
            catalogItemId:         501, // Vorlage mit SC 2
            intakeAreaId:          2,
            manualServiceCenterId: 1,
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($res2->serviceCenterId === 20 && $res2->routingSource === 'ci_second_level', 'CI mit nur 2nd-Level gewinnt vor Vorlage und routet direkt an 2nd-Level');

        // Fall 3: CI ohne eigenes & ohne geerbtes SC (CI 105 Typ 'network' ohne Defaults) + Vorlage mit SC 2 -> Vorlage gewinnt!
        $res3 = $intake->resolveRouting(
            ciId:                  105, // Drucker Raum 2.04 (location 50, kein SC)
            catalogItemId:         501, // Vorlage mit SC 2
            intakeAreaId:          1,
            manualServiceCenterId: 1,
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($res3->serviceCenterId === 2 && $res3->routingSource === 'template', 'Vorlage greift, wenn CI kein SC hat');

        // Fall 4: Vorlage OHNE Service-Center (502) & CI ohne SC -> Manuelle 1st-Level-Auswahl (SC 2) durch Melder greift!
        $res4 = $intake->resolveRouting(
            ciId:                  105,
            catalogItemId:         502, // Vorlage ohne Service-Center!
            intakeAreaId:          3,
            manualServiceCenterId: 2, // aktives 1st-Level SC
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($res4->serviceCenterId === 2 && $res4->routingSource === 'manual', 'Bei Vorlage & CI ohne SC greift manuelle 1st-Level-Auswahl');

        // Fall 5: Fail-Closed 1st-Level-Schutz für Melder: Melder manipuliert POST service_center_id=20 (2nd-Level!) -> ABGEWIESEN!
        $res5 = $intake->resolveRouting(
            ciId:                  null,
            catalogItemId:         502,
            intakeAreaId:          null,
            manualServiceCenterId: 20, // 2nd-Level!
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($res5->serviceCenterId === 1 && $res5->routingSource === 'fallback', 'Melder darf 2nd-Level-SC manuell nicht erzwingen (Fail-Closed -> Fallback 1st-Level SC 1)');

        // Fall 6: Staff DARF dasselbe 2nd-Level-SC manuell wählen!
        $res6 = $intake->resolveRouting(
            ciId:                  null,
            catalogItemId:         502,
            intakeAreaId:          null,
            manualServiceCenterId: 20,
            category:              '',
            isStaffCreator:        true,
            requesterUser:         $agent,
            canViewAllCmdb:        true,
        );
        $this->assert($res6->serviceCenterId === 20 && $res6->routingSource === 'manual', 'Staff darf 2nd-Level-SC manuell wählen');

        // Fall 7: Bereichs-Standard-SC greift, wenn weder CI, Vorlage noch manuelles SC gewählt
        $res7 = $intake->resolveRouting(
            ciId:                  null,
            catalogItemId:         null,
            intakeAreaId:          1, // hardware -> defaultServiceCenterId = 2
            manualServiceCenterId: null,
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($res7->serviceCenterId === 2 && $res7->routingSource === 'intake_area_default', 'Bereichs-Standard-SC greift als nächster Fallback');

        // Fall 8 (Portal-Pflichtmodus): >= 2 wählbare 1st-Level-SCs ohne CI/Vorlage/Bereichs-SC/manuelle Wahl -> ValidationException (Melder)
        $threwRequester = false;
        try {
            $intake->resolveRouting(
                ciId:                         null,
                catalogItemId:                502, // Vorlage ohne SC
                intakeAreaId:                 3,   // Sonstiges ohne Standard-SC
                manualServiceCenterId:        null,
                category:                     '',
                isStaffCreator:               false,
                requesterUser:                $requester,
                canViewAllCmdb:               false,
                requireExplicitServiceCenter: true,
            );
        } catch (ValidationException) {
            $threwRequester = true;
        }
        $this->assert($threwRequester, 'Portal-Pflichtmodus verlangt bewusste SC-Auswahl bei >= 2 wählbaren 1st-Level-SCs (Melder)');

        // Fall 9 (Portal-Pflichtmodus): >= 2 wählbare SCs ohne Auswahl -> ValidationException auch für Staff
        $threwStaff = false;
        try {
            $intake->resolveRouting(
                ciId:                         null,
                catalogItemId:                null,
                intakeAreaId:                 null,
                manualServiceCenterId:        null,
                category:                     '',
                isStaffCreator:               true,
                requesterUser:                $agent,
                canViewAllCmdb:               true,
                requireExplicitServiceCenter: true,
            );
        } catch (ValidationException) {
            $threwStaff = true;
        }
        $this->assert($threwStaff, 'Portal-Pflichtmodus verlangt bewusste SC-Auswahl auch für Staff bei >= 2 aktiven SCs');

        // Fall 10 (Portal-Pflichtmodus): Manipuliertes 2nd-Level-SC durch Melder wird fail-closed mit ValidationException abgewiesen
        $threwTampered = false;
        try {
            $intake->resolveRouting(
                ciId:                         null,
                catalogItemId:                null,
                intakeAreaId:                 1,  // selbst mit Bereichs-Standard darf ein manipuliertes 2nd-Level-SC nicht still akzeptiert werden
                manualServiceCenterId:        20, // 2nd-Level!
                category:                     '',
                isStaffCreator:               false,
                requesterUser:                $requester,
                canViewAllCmdb:               false,
                requireExplicitServiceCenter: true,
            );
        } catch (ValidationException) {
            $threwTampered = true;
        }
        $this->assert($threwTampered, 'Portal-Pflichtmodus lehnt manipuliertes 2nd-Level-SC durch Melder mit ValidationException ab');

        // Fall 11 (Portal-Pflichtmodus, No-JS): Einstiegsbereich mit gepflegtem Standard-SC bleibt ohne manuelles SC gültig
        $resAreaPortal = $intake->resolveRouting(
            ciId:                         null,
            catalogItemId:                null,
            intakeAreaId:                 1, // hardware -> defaultServiceCenterId = 2
            manualServiceCenterId:        null,
            category:                     '',
            isStaffCreator:               false,
            requesterUser:                $requester,
            canViewAllCmdb:               false,
            requireExplicitServiceCenter: true,
        );
        $this->assert($resAreaPortal->serviceCenterId === 2 && $resAreaPortal->routingSource === 'intake_area_default', 'Portal-Pflichtmodus akzeptiert gepflegten Bereichs-Standard (No-JS-kompatibel)');

        // Fall 12 (Portal-Pflichtmodus, Sonderfall genau 1 wählbares 1st-Level-SC): automatische Zuordnung ohne Fehler
        $hSingle = $this->createHarness();
        unset($hSingle['store']->centers[2]); // Nur noch SC 1 als 1st-Level aktiv (plus 2nd-Level SC 20/21)
        $resSingle = $hSingle['intakeService']->resolveRouting(
            ciId:                         null,
            catalogItemId:                null,
            intakeAreaId:                 3,
            manualServiceCenterId:        null,
            category:                     '',
            isStaffCreator:               false,
            requesterUser:                $hSingle['users'][3],
            canViewAllCmdb:               false,
            requireExplicitServiceCenter: true,
        );
        $this->assert($resSingle->serviceCenterId === 1 && $resSingle->routingSource === 'fallback', 'Portal-Pflichtmodus weist bei genau 1 wählbarem 1st-Level-SC automatisch zu');
    }

    private function testDataMinimizedCiPickerAndAntiIdorIsolation(): void
    {
        $h = $this->createHarness();
        $intake = $h['intakeService'];
        $requester = $h['users'][3]; // Max Melder (id=3, locationId=50)

        $requesterCis = $intake->getSelectableCisForUser($requester, canViewAllCmdb: false);
        $byId = [];
        foreach ($requesterCis as $entry) {
            $byId[$entry['id']] = $entry;
        }

        // Darf sehen:
        $this->assert(isset($byId[101]) && $byId[101]['group'] === 'mine', 'Eigenes zugewiesenes Notebook (101) erscheint in Gruppe mine');
        $this->assert(isset($byId[105]) && $byId[105]['group'] === 'location', 'Unzugewiesener Raum-Drucker (105) am eigenen Standort erscheint in Gruppe location');
        $this->assert(isset($byId[102]) && $byId[102]['group'] === 'shared', 'Freigegebene Software SAP (102) erscheint in Gruppe shared');
        $this->assert(isset($byId[104]) && $byId[104]['group'] === 'shared', 'Freigegebener Cloud-Dienst (104) erscheint in Gruppe shared');

        // Darf NICHT sehen (Datensparsamkeit & Infrastruktur-Schutz):
        $this->assert(!isset($byId[106]), 'Interner Core-Server (106) bleibt vor Endanwendern verborgen');
        $this->assert(!isset($byId[107]), 'Persönlicher Laptop eines Kollegen (107) am selben Standort bleibt verborgen');
        $this->assert(!isset($byId[108]), 'Explizit ausgeblendete Software (incidentSelectable=false, 108) bleibt verborgen');
        $this->assert(!isset($byId[109]), 'Ausgemustertes Gerät (decommissioned, 109) bleibt verborgen');

        // Keine sensiblen Infrastruktur-Felder im Melder-Payload
        $sample = $byId[101];
        $this->assert(!array_key_exists('ip_address', $sample) && !array_key_exists('attributes', $sample) && !array_key_exists('owner_id', $sample), 'CI-Auswahl-Payload für Melder ist datensparsam (keine IPs/Attribute/Owner)');

        // Anti-IDOR: Melder übermittelt manipulierte ci_id=106 (interner Server mit 2nd-Level SC 21)
        $this->assert($intake->canUserSelectCi(106, $requester, false) === null, 'Anti-IDOR blockiert direkten Zugriff auf internen Server (106) für Melder');
        $this->assert($intake->canUserSelectCi(107, $requester, false) === null, 'Anti-IDOR blockiert fremdes persönliches Gerät (107) für Melder');
        $idorRouting = $intake->resolveRouting(
            ciId:                  106, // Verbotener Server mit SC 21!
            catalogItemId:         null,
            intakeAreaId:          null,
            manualServiceCenterId: 1,
            category:              '',
            isStaffCreator:        false,
            requesterUser:         $requester,
            canViewAllCmdb:        false,
        );
        $this->assert($idorRouting->ciId === null && $idorRouting->serviceCenterId === 1 && $idorRouting->routingSource === 'manual', 'Verbotene ci_id im POST wird verworfen und löst kein Server-Routing aus');

        // Staff sieht alle aktiven CIs inkl. Server (106), außer decommissioned (109)
        $staffCis = $intake->getSelectableCisForUser($h['users'][2], canViewAllCmdb: true);
        $staffIds = array_column($staffCis, 'id');
        $this->assert(in_array(106, $staffIds, true) && in_array(107, $staffIds, true), 'Staff sieht interne Server & Kollegen-Geräte');
        $this->assert(!in_array(109, $staffIds, true), 'Ausgemusterte CIs erscheinen auch für Staff nicht');
    }

    private function testSecondLevelEscalationHint(): void
    {
        $h = $this->createHarness();
        $intake = $h['intakeService'];
        $ciBoth = $h['cmdbRepo']->findById(101); // 1st: SC 1, 2nd: SC 20

        // Ticket liegt im 1st-Level (SC 1) -> Hinweis auf 2nd-Level (SC 20)
        $hint = $intake->getSecondLevelEscalationHint([$ciBoth], currentTicketServiceCenterId: 1);
        $this->assert($hint !== null && $hint['service_center_id'] === 20, '2nd-Level-Hinweis zeigt SC 20 für Ticket in 1st-Level SC 1');
        $this->assert($hint['ci_number'] === 'CI-WS-101', '2nd-Level-Hinweis nennt betroffenes CI');

        // Ticket liegt bereits im 2nd-Level (SC 20) -> kein redundanter Hinweis
        $noHint = $intake->getSecondLevelEscalationHint([$ciBoth], currentTicketServiceCenterId: 20);
        $this->assert($noHint === null, 'Kein 2nd-Level-Hinweis, wenn Ticket bereits im 2nd-Level-Center liegt');
    }

    private function testIncidentTemplateAllowsNoServiceCenterAndEmptyCategory(): void
    {
        $h = $this->createHarness();
        $tplSvc = new TemplateManagementService(
            pdo:                $h['pdo'],
            repository:         $h['catalogRepo'],
            auditLogRepository: $h['auditRepo'],
            clock:              $this->clock,
            scopeService:       null,
            userRepository:     $h['userRepo'],
        );

        // Incident-Vorlage OHNE Service-Center und OHNE Kategorie (Option A + flexibles SC) -> ERLAUBT
        $incTpl = $tplSvc->createTemplate(
            dto: new SaveTicketTemplateDto(
                name:                       'Monitor bleibt schwarz',
                slug:                       'monitor-schwarz',
                templateType:               TicketType::INCIDENT,
                category:                   '',
                description:                'Checkliste bei schwarzem Bildschirm',
                defaultTitlePrefix:         'Monitor ohne Bild: ',
                defaultDescriptionTemplate: 'Kabel geprüft?',
                fields:                     [],
                defaultImpact:              Impact::LOW,
                defaultUrgency:             Urgency::MEDIUM,
                requiresApproval:           false,
                isPublic:                   true,
                sortOrder:                  10,
                defaultServiceCenterId:     null,
                intakeAreaId:               1,
            ),
            actorUserId: 1,
        );
        $this->assert($incTpl->defaultServiceCenterId === null, 'Incident-Vorlage lässt sich ohne Service-Center speichern');
        $this->assert($incTpl->category === '', 'Incident-Vorlage benötigt keine Kategorie (Option A)');
        $this->assert($incTpl->intakeAreaId === 1, 'Incident-Vorlage speichert zugeordneten Einstiegsbereich');

        // Service-Request-Vorlage OHNE Kategorie -> weiterhin ValidationException!
        $srqFailed = false;
        try {
            $tplSvc->createTemplate(
                dto: new SaveTicketTemplateDto(
                    name:                       'Neue Tastatur',
                    slug:                       'neue-tastatur',
                    templateType:               TicketType::SERVICE_REQUEST,
                    category:                   '',
                    description:                'Bestellung Tastatur',
                    defaultTitlePrefix:         null,
                    defaultDescriptionTemplate: null,
                    fields:                     [],
                    defaultImpact:              Impact::LOW,
                    defaultUrgency:             Urgency::LOW,
                    requiresApproval:           false,
                    isPublic:                   true,
                    sortOrder:                  20,
                    defaultServiceCenterId:     1,
                ),
                actorUserId: 1,
            );
        } catch (ValidationException) {
            $srqFailed = true;
        }
        $this->assert($srqFailed, 'Service-Request-Vorlage verlangt weiterhin eine Kategorie');
    }

    private function testNavigationShowsIntakeAreasOnlyForAdminWithTicketing(): void
    {
        $makeModSvc = static fn(array $m): ModuleManagementService => new class($m) extends ModuleManagementService {
            /** @param array<string, bool> $m */
            public function __construct(private array $m) {}
            public function isEnabled(SystemModule|string $module): bool
            {
                $key = $module instanceof SystemModule ? $module->value : $module;
                return $this->m[$key] ?? false;
            }
        };

        $collectHrefs = static function (array $groups): array {
            $hrefs = [];
            foreach ($groups as $g) {
                foreach ($g->items as $it) {
                    $hrefs[] = $it->href;
                }
            }
            return $hrefs;
        };

        // Admin mit system.settings & aktivem Ticketing -> sieht /admin/incident-intake-areas
        $navAdmin = new NavigationService(
            moduleService:             $makeModSvc([SystemModule::TICKETING->value => true]),
            permissionChecker:         static fn(string $p): bool => in_array($p, ['system.settings', 'ticket.create'], true),
            mimResponderChecker:       static fn(int $uid): bool => false,
            pendingDualControlCounter: static fn(): int => 0,
            openContractViolationsCounter: static fn(): int => 0,
            dueFollowUpsCounter:       static fn(int $u, string $r): int => 0,
        );
        $adminHrefs = $collectHrefs($navAdmin->buildForContext(new NavigationContextDto(
            currentPath: '/admin/incident-intake-areas',
            currentTab:  '',
            roleSlug:    'admin',
            userId:      1,
        )));
        $this->assert(in_array('/admin/incident-intake-areas', $adminHrefs, true), 'Admin sieht /admin/incident-intake-areas bei aktivem Ticketing');

        // Teamlead ohne system.settings -> sieht /admin/incident-intake-areas NICHT (Admin-only)
        $navLead = new NavigationService(
            moduleService:             $makeModSvc([SystemModule::TICKETING->value => true]),
            permissionChecker:         static fn(string $p): bool => in_array($p, ['template.manage', 'ticket.work', 'ticket.create'], true),
            mimResponderChecker:       static fn(int $uid): bool => false,
            pendingDualControlCounter: static fn(): int => 0,
            openContractViolationsCounter: static fn(): int => 0,
            dueFollowUpsCounter:       static fn(int $u, string $r): int => 0,
        );
        $leadHrefs = $collectHrefs($navLead->buildForContext(new NavigationContextDto(
            currentPath: '/tickets',
            currentTab:  '',
            roleSlug:    'teamlead',
            userId:      2,
        )));
        $this->assert(!in_array('/admin/incident-intake-areas', $leadHrefs, true), 'Teamlead ohne system.settings sieht /admin/incident-intake-areas nicht');

        // Admin bei deaktiviertem Ticketing -> sieht /admin/incident-intake-areas NICHT
        $navNoTicketing = new NavigationService(
            moduleService:             $makeModSvc([]),
            permissionChecker:         static fn(string $p): bool => $p === 'system.settings',
            mimResponderChecker:       static fn(int $uid): bool => false,
            pendingDualControlCounter: static fn(): int => 0,
            openContractViolationsCounter: static fn(): int => 0,
            dueFollowUpsCounter:       static fn(int $u, string $r): int => 0,
        );
        $noTicketHrefs = $collectHrefs($navNoTicketing->buildForContext(new NavigationContextDto(
            currentPath: '/',
            currentTab:  '',
            roleSlug:    'admin',
            userId:      1,
        )));
        $this->assert(!in_array('/admin/incident-intake-areas', $noTicketHrefs, true), 'Bei deaktiviertem Ticketing ist /admin/incident-intake-areas ausgeblendet');
    }

    private function testTicketIntakeSnapshotSerializationGdprAndViewContract(): void
    {
        $snap = new TicketIntakeSnapshotDto(
            impact:            Impact::HIGH,
            urgency:           Urgency::CRITICAL,
            intakeAreaId:      1,
            intakeAreaName:    'Hardware & Arbeitsplatz',
            catalogItemId:     501,
            catalogItemName:   'VPN-Ausfall',
            ciId:              101,
            ciNumber:          'CI-WS-101',
            ciName:            'ThinkPad Max',
            ciLocation:        'Werk 1 > Bau A > R 2.04',
            requesterLocation: 'Werk 1 > Bau A > R 2.04',
        );

        $json = $snap->toJson();
        $restored = TicketIntakeSnapshotDto::fromJson($json);
        $this->assert($restored !== null, 'TicketIntakeSnapshotDto lässt sich verlustfrei aus JSON wiederherstellen');
        $this->assert($restored->impact === Impact::HIGH && $restored->urgency === Urgency::CRITICAL, 'Impact & Urgency im Snapshot erhalten');
        $this->assert($restored->intakeAreaName === 'Hardware & Arbeitsplatz', 'Einstiegsbereich-Name im Snapshot erhalten');
        $this->assert($restored->catalogItemName === 'VPN-Ausfall', 'Vorlagenname im Snapshot erhalten');
        $this->assert($restored->ciId === 101 && $restored->ciNumber === 'CI-WS-101' && $restored->ciName === 'ThinkPad Max', 'CI-Metadaten im Snapshot erhalten');
        $this->assert($restored->requesterLocation === 'Werk 1 > Bau A > R 2.04', 'Melder-Standort im Snapshot erhalten');

        // Lokalisierte Antworten (DE & EN)
        LocaleContext::set('de');
        $this->assert(str_contains($restored->impactAnswerLabel(), 'Standort'), 'DE-Antwort für Impact::HIGH ist lesbarer Klartext');
        $this->assert(str_contains($restored->urgencyAnswerLabel(), 'Ausfall'), 'DE-Antwort für Urgency::CRITICAL ist lesbarer Klartext');
        LocaleContext::set('en');
        $this->assert(str_contains($restored->impactAnswerLabel(), 'site'), 'EN-Antwort für Impact::HIGH ist lesbarer Klartext');
        $this->assert(str_contains($restored->urgencyAnswerLabel(), 'outage'), 'EN-Antwort für Urgency::CRITICAL ist lesbarer Klartext');
        LocaleContext::set('de');

        // DSGVO-Standortbereinigung
        $scrubbed = $restored->withoutRequesterLocation();
        $this->assert($scrubbed->requesterLocation === null, 'DSGVO-Scrub entfernt requesterLocation aus Snapshot');
        $this->assert($scrubbed->ciName === 'ThinkPad Max' && $scrubbed->impact === Impact::HIGH, 'DSGVO-Scrub bewahrt nicht-personenbezogene Störungsdaten');

        // Fehlertoleranz bei leerem oder korruptem JSON
        $this->assert(TicketIntakeSnapshotDto::fromJson(null) === null, 'fromJson(null) liefert null');
        $this->assert(TicketIntakeSnapshotDto::fromJson('{broken') === null, 'fromJson(kaputt) liefert null');
        $this->assert(TicketIntakeSnapshotDto::fromArray(['impact' => 'invalid', 'urgency' => 'low']) === null, 'Ungültiger Enum-Wert wird abgelehnt');

        // Migration 108 in allen 4 Dialekten prüfen
        $mig108Files = [
            'database/migrations/108_add_ticket_intake_snapshot.sql',
            'database/migrations/mysql/108_add_ticket_intake_snapshot.sql',
            'database/migrations/pgsql/108_add_ticket_intake_snapshot.sql',
            'database/migrations/sqlsrv/108_add_ticket_intake_snapshot.sql',
        ];
        foreach ($mig108Files as $rel) {
            $full = $this->rootDir . '/' . $rel;
            $this->assert(is_file($full), "Migration 108 existiert: {$rel}");
            $this->assert(str_contains((string) file_get_contents($full), 'intake_snapshot_json'), "{$rel} ergänzt tickets.intake_snapshot_json");
        }
        $this->assert(
            file_get_contents($this->rootDir . '/' . $mig108Files[0]) === file_get_contents($this->rootDir . '/' . $mig108Files[1]),
            'Root-Migration 108 und mysql/108 sind byte-identisch'
        );

        // Controller setzt captureIntakeSnapshot: true und requireExplicitServiceCenter: true im Portal-Handler
        $ctrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/TicketController.php');
        $this->assert(preg_match('/captureIntakeSnapshot:\s*true/', $ctrlSrc) === 1, 'TicketController::storeIncident() aktiviert Snapshot-Erfassung');
        $this->assert(preg_match('/requireExplicitServiceCenter:\s*true/', $ctrlSrc) === 1, 'TicketController::storeIncident() aktiviert Portal-Service-Center-Pflichtprüfung');
        $repSrc = (string) file_get_contents($this->rootDir . '/app/Repositories/ReportingRepository.php');
        $this->assert(str_contains($repSrc, 'scrubRequesterLocationInSnapshotsForUser'), 'ReportingRepository::anonymizeUser() bereinigt Snapshot-Standorte');

        // View-Vertrag in views/tickets/show.php: Block direkt unter Beschreibung, rollensicherer CI-Link
        $showSrc = (string) file_get_contents($this->rootDir . '/views/tickets/show.php');
        $this->assert(str_contains($showSrc, 'id="ticket-intake-snapshot"'), 'views/tickets/show.php rendert Block #ticket-intake-snapshot');
        $this->assert(str_contains($showSrc, 'intake_snapshot_impact_label') && str_contains($showSrc, 'intake_snapshot_urgency_label'), 'views/tickets/show.php zeigt beide objektiven Fragen im Erfassungs-Block');
        $this->assert(str_contains($showSrc, '$canLinkSnapshotCi'), 'views/tickets/show.php verlinkt das CI im Snapshot rollenabhängig (kein 403-Link für Melder)');
    }

    private function testStaticMigrationsTransferOrderViewsAndI18nIntegrity(): void
    {
        $migFiles = [
            'database/migrations/107_add_guided_incident_intake_and_ci_routing.sql',
            'database/migrations/mysql/107_add_guided_incident_intake_and_ci_routing.sql',
            'database/migrations/pgsql/107_add_guided_incident_intake_and_ci_routing.sql',
            'database/migrations/sqlsrv/107_add_guided_incident_intake_and_ci_routing.sql',
        ];
        foreach ($migFiles as $rel) {
            $full = $this->rootDir . '/' . $rel;
            $this->assert(is_file($full), "Migration existiert: {$rel}");
            $sql = (string) file_get_contents($full);
            $this->assert(str_contains($sql, 'incident_intake_areas'), "{$rel} legt incident_intake_areas an");
            $this->assert(str_contains($sql, 'support_level'), "{$rel} ergänzt service_centers.support_level");
            $this->assert(str_contains($sql, 'first_level_service_center_id'), "{$rel} ergänzt CI 1st-Level-SC");
            $this->assert(str_contains($sql, 'second_level_service_center_id'), "{$rel} ergänzt CI 2nd-Level-SC");
        }

        // MySQL & Root Migration müssen byte-identisch sein
        $this->assert(
            file_get_contents($this->rootDir . '/' . $migFiles[0]) === file_get_contents($this->rootDir . '/' . $migFiles[1]),
            'Root-Migration 107 und mysql/107 sind byte-identisch'
        );

        // SQL Server darf kein ON DELETE SET NULL / CASCADE für Multiple-Cascade-Paths enthalten
        $sqlsrvSql = (string) file_get_contents($this->rootDir . '/' . $migFiles[3]);
        $this->assert(!str_contains(strtoupper($sqlsrvSql), 'ON DELETE SET NULL'), 'sqlsrv/107 verwendet ON DELETE NO ACTION statt SET NULL (Msg 1785)');

        // TRANSFER_ORDER topologische Reihenfolge
        $order = (new DatabaseMigrationService())->getTableTransferOrder();
        $posSc = array_search('service_centers', $order, true);
        $posAreas = array_search('incident_intake_areas', $order, true);
        $posCat = array_search('service_catalog_items', $order, true);
        $posTickets = array_search('tickets', $order, true);
        $this->assert($posSc !== false && $posAreas !== false && $posCat !== false && $posTickets !== false, 'TRANSFER_ORDER enthält incident_intake_areas');
        $this->assert($posSc < $posAreas && $posAreas < $posCat && $posAreas < $posTickets, 'TRANSFER_ORDER respektiert FK-Reihenfolge service_centers < incident_intake_areas < service_catalog_items/tickets');

        // View-Verträge: Option A (keine Kategorie), objektive Fragen (kein user_priority), 3 Stufen, 1x .btn-primary
        $createView = (string) file_get_contents($this->rootDir . '/views/tickets/create_incident.php');
        $this->assert(!str_contains($createView, 'id="category"'), 'create_incident.php enthält kein Kategorie-Feld mehr (Option A)');
        $this->assert(!str_contains($createView, 'id="user_priority"'), 'create_incident.php enthält kein subjektives user_priority-Feld mehr');
        $this->assert(str_contains($createView, 'data-intake-step="1"') && str_contains($createView, 'data-intake-step="2"') && str_contains($createView, 'data-intake-step="3"'), 'create_incident.php gliedert in 3 geführte Stufen');
        $this->assert(str_contains($createView, 'id="incident-routing-banner"'), 'create_incident.php enthält Live-Zuständigkeitsbanner');
        $this->assert(str_contains($createView, 'service_center_placeholder') && str_contains($createView, 'routing_badge_required'), 'create_incident.php unterstützt leeren Pflicht-Zustand für Service-Center ab 2 Centern');
        $this->assert(str_contains($createView, '$defaultImpact  = Impact::LOW;') && str_contains($createView, '$defaultUrgency = Urgency::LOW;'), 'create_incident.php belegt niedrigste Stufen für bewusstes Hochstufen vor');
        $this->assert(str_contains($createView, 'objective_impact_label') && str_contains($createView, 'objective_urgency_label'), 'create_incident.php nutzt beide objektiven Fragen');
        $this->assert(substr_count($createView, 'btn-primary') === 1, 'Genau ein .btn-primary in create_incident.php');

        // Routen-Schutz
        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(str_contains($routes, "'/admin/incident-intake-areas'") && str_contains($routes, "'can:system.settings'"), 'Einstiegsbereiche sind per can:system.settings geschützt');
    }

    /**
     * Erzeugt einen In-Memory-Test-Harness mit Subclass-Repositories & Fake-PDO (ohne SQLite-Abhängigkeit).
     *
     * @return array{
     *     store: stdClass,
     *     pdo: PDO,
     *     users: array<int, User>,
     *     scRepo: ServiceCenterRepository,
     *     areaRepo: IncidentIntakeAreaRepository,
     *     cmdbRepo: CmdbRepository,
     *     cmdbTplRepo: CmdbTypeTemplateRepository,
     *     catalogRepo: ServiceCatalogRepository,
     *     ticketRepo: TicketRepository,
     *     userRepo: UserRepository,
     *     auditRepo: AuditLogRepository,
     *     intakeService: IncidentIntakeService
     * }
     */
    private function createHarness(): array
    {
        $now = new DateTimeImmutable('2026-12-30 09:00:00', new DateTimeZone('UTC'));
        $store = new stdClass();
        $store->auditLogs = [];
        $store->nextAreaId = 4;
        $store->nextTemplateId = 600;

        $store->centers = [
            1  => new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT Service Desk', contactEmail: 'it@example.test', isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::FIRST_LEVEL),
            2  => new ServiceCenter(id: 2, slug: 'workplace', codePrefix: 'WP', name: 'Workplace Desk', contactEmail: 'wp@example.test', isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::FIRST_LEVEL),
            20 => new ServiceCenter(id: 20, slug: 'sap-basis', codePrefix: 'SAP', name: 'SAP-Basis (2nd-Level)', contactEmail: 'sap@example.test', isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::SECOND_LEVEL),
            21 => new ServiceCenter(id: 21, slug: 'cloud-ops', codePrefix: 'CLD', name: 'Cloud Ops (2nd-Level)', contactEmail: 'cld@example.test', isActive: true, createdAt: $now, updatedAt: $now, supportLevel: ServiceCenterSupportLevel::SECOND_LEVEL),
        ];

        $store->areas = [
            1 => new IncidentIntakeArea(1, 'hardware', 'Hardware & Arbeitsplatz', 'PC, Monitor, Drucker', 'monitor', ['workstation'], 2, 'Workplace Desk', 10, true, 0, $now, $now),
            2 => new IncidentIntakeArea(2, 'software', 'Software & Anwendungen', 'Programme & Cloud', 'layers', ['software', 'cloud_service'], null, null, 20, true, 1, $now, $now),
            3 => new IncidentIntakeArea(3, 'other', 'Sonstiges', 'Allgemeine Störungen', 'help-circle', [], null, null, 30, true, 0, $now, $now),
        ];

        $store->cmdbTemplates = [
            'workstation'   => new CmdbTypeTemplate(id: 1, ciType: CiType::WORKSTATION, fields: [], updatedAt: $now, label: 'Arbeitsplatzgerät', icon: 'workstation', isSystem: true, supportsPersonalAssignment: true, defaultFirstLevelServiceCenterId: 2, defaultSecondLevelServiceCenterId: 20, incidentIntakeVisible: false),
            'software'      => new CmdbTypeTemplate(id: 2, ciType: CiType::SOFTWARE, fields: [], updatedAt: $now, label: 'Software', icon: 'package', isSystem: true, incidentIntakeVisible: true),
            'cloud_service' => new CmdbTypeTemplate(id: 3, ciType: CiType::CLOUD_SERVICE, fields: [], updatedAt: $now, label: 'Cloud-Dienst', icon: 'cloud', isSystem: true, defaultFirstLevelServiceCenterId: null, defaultSecondLevelServiceCenterId: 21, incidentIntakeVisible: true),
            'server'        => new CmdbTypeTemplate(id: 4, ciType: CiType::SERVER, fields: [], updatedAt: $now, label: 'Server', icon: 'server', isSystem: true, defaultFirstLevelServiceCenterId: null, defaultSecondLevelServiceCenterId: 21, incidentIntakeVisible: false),
            'network'       => new CmdbTypeTemplate(id: 5, ciType: CiType::NETWORK, fields: [], updatedAt: $now, label: 'Netzwerk', icon: 'network', isSystem: true, incidentIntakeVisible: false),
        ];

        $store->cis = [
            // 101: Persönlicher Laptop von Max (id=3), direktes 1st (SC 1) & 2nd (SC 20)
            101 => new ConfigurationItem(id: 101, ciNumber: 'CI-WS-101', name: 'ThinkPad Max', type: CiType::WORKSTATION, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: '10.0.0.101', attributes: null, createdAt: $now, updatedAt: $now, assetTag: 'INV-101', locationId: 50, locationPath: 'Werk 1 > Bau A > R 2.04', assignedUserId: 3, assignedUserName: 'Max Melder', firstLevelServiceCenterId: 1, firstLevelServiceCenterName: 'IT Service Desk', secondLevelServiceCenterId: 20, secondLevelServiceCenterName: 'SAP-Basis (2nd-Level)', incidentSelectable: null),
            // 102: Shared Software SAP (1st leer, direktes 2nd SC 20)
            102 => new ConfigurationItem(id: 102, ciNumber: 'CI-SW-102', name: 'SAP ERP', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now, secondLevelServiceCenterId: 20, secondLevelServiceCenterName: 'SAP-Basis (2nd-Level)', incidentSelectable: null),
            // 103: Workstation ohne eigene SC -> erbt 1st SC 2 & 2nd SC 20 von Typ-Vorlage
            103 => new ConfigurationItem(id: 103, ciNumber: 'CI-WS-103', name: 'Pool-PC', type: CiType::WORKSTATION, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now, locationId: 50, locationPath: 'Werk 1 > Bau A > R 2.04'),
            // 104: Cloud-Dienst ohne eigene SC -> erbt reines 2nd-Level SC 21 von Typ-Vorlage
            104 => new ConfigurationItem(id: 104, ciNumber: 'CI-CLD-104', name: 'M365 Exchange', type: CiType::CLOUD_SERVICE, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now),
            // 105: Raum-Drucker (network, kein SC) am Standort 50 (unzugewiesen -> Gruppe location)
            105 => new ConfigurationItem(id: 105, ciNumber: 'CI-NET-105', name: 'Drucker R 2.04', type: CiType::NETWORK, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: '10.0.0.105', attributes: null, createdAt: $now, updatedAt: $now, locationId: 50, locationPath: 'Werk 1 > Bau A > R 2.04'),
            // 106: Interner Core-Server (server, nicht sichtbar für Melder!)
            106 => new ConfigurationItem(id: 106, ciNumber: 'CI-SRV-106', name: 'AD-Domain-Controller-01', type: CiType::SERVER, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: '10.1.0.10', attributes: null, createdAt: $now, updatedAt: $now, secondLevelServiceCenterId: 21, secondLevelServiceCenterName: 'Cloud Ops (2nd-Level)'),
            // 107: Persönlicher Laptop eines Kollegen (assignedUserId=4) am selben Standort 50 -> verborgen vor Max!
            107 => new ConfigurationItem(id: 107, ciNumber: 'CI-WS-107', name: 'ThinkPad Kollege', type: CiType::WORKSTATION, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now, locationId: 50, locationPath: 'Werk 1 > Bau A > R 2.04', assignedUserId: 4, assignedUserName: 'Erika Kollegin'),
            // 108: Explizit vor Meldern ausgeblendete Software (incidentSelectable = false)
            108 => new ConfigurationItem(id: 108, ciNumber: 'CI-SW-108', name: 'Interne Admin-Konsole', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now, incidentSelectable: false),
            // 109: Ausgemustertes Gerät (decommissioned)
            109 => new ConfigurationItem(id: 109, ciNumber: 'CI-WS-109', name: 'Altgerät', type: CiType::WORKSTATION, status: CiStatus::DECOMMISSIONED, ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now, assignedUserId: 3, assignedUserName: 'Max Melder', incidentSelectable: true),
        ];

        $store->catalogItems = [
            501 => new ServiceCatalogItem(501, 'vpn-outage', 'VPN-Ausfall', 'Netzwerk', 'VPN bricht ab', [], Impact::MEDIUM, Urgency::HIGH, Priority::P2_HIGH, false, true, $now, $now, TicketType::INCIDENT, 'VPN: ', null, true, 10, 2, null, false, null, null, null, null, null, null, null, [], true, true, true, 2, 'Software & Anwendungen'),
            502 => new ServiceCatalogItem(502, 'general-issue', 'Allgemeine Störung', '', 'Ohne festes Service-Center', [], Impact::LOW, Urgency::LOW, Priority::P4_LOW, false, true, $now, $now, TicketType::INCIDENT, null, null, true, 20, null, null, false, null, null, null, null, null, null, null, [], true, true, true, 3, 'Sonstiges'),
        ];

        $users = [
            1 => new User(id: 1, roleId: 1, role: UserRole::ADMIN, roleName: 'Administrator', username: 'admin', email: 'admin@example.test', passwordHash: 'x', firstName: 'Anna', lastName: 'Admin', department: 'IT', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now, roleSlug: 'admin'),
            2 => new User(id: 2, roleId: 2, role: UserRole::AGENT, roleName: 'Bearbeiter', username: 'agent', email: 'agent@example.test', passwordHash: 'x', firstName: 'Bernd', lastName: 'Agent', department: 'IT', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now, roleSlug: 'agent'),
            3 => new User(id: 3, roleId: 3, role: UserRole::REQUESTER, roleName: 'Melder', username: 'max', email: 'max@example.test', passwordHash: 'x', firstName: 'Max', lastName: 'Melder', department: 'Vertrieb', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null, failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now, roleSlug: 'requester', locationId: 50, locationPath: 'Werk 1 > Bau A > R 2.04'),
        ];

        $pdo = new class extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function getAttribute(int $attribute): mixed { return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : null; }
        };

        $auditRepo = new class($pdo, $store) extends AuditLogRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function record(RecordAuditLogDto $dto): int
            {
                $this->store->auditLogs[] = $dto;
                return count($this->store->auditLogs);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->store->auditLogs[] = $dto;
                return count($this->store->auditLogs);
            }
        };

        $scRepo = new class($pdo, $store) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function findAllActive(): array { return array_values($this->store->centers); }
            public function findById(int $id): ?ServiceCenter { return $this->store->centers[$id] ?? null; }
        };

        $areaRepo = new class($pdo, $store) extends IncidentIntakeAreaRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function findAll(bool $onlyActive = false): array
            {
                $list = array_values($this->store->areas);
                if ($onlyActive) {
                    $list = array_values(array_filter($list, static fn(IncidentIntakeArea $a): bool => $a->isActive));
                }
                return $list;
            }
            public function findById(int $id): ?IncidentIntakeArea { return $this->store->areas[$id] ?? null; }
            public function findBySlug(string $slug): ?IncidentIntakeArea
            {
                foreach ($this->store->areas as $a) {
                    if ($a->slug === $slug) return $a;
                }
                return null;
            }
            public function countActive(?int $excludeId = null): int
            {
                $c = 0;
                foreach ($this->store->areas as $a) {
                    if ($a->isActive && ($excludeId === null || $a->id !== $excludeId)) $c++;
                }
                return $c;
            }
            public function countLinkedTemplates(int $areaId): int
            {
                return $this->store->areas[$areaId]->templateCount ?? 0;
            }
            public function insert(SaveIncidentIntakeAreaDto $dto, string $normalizedSlug, DateTimeImmutable $nowUtc): int
            {
                $id = $this->store->nextAreaId++;
                $scName = $dto->defaultServiceCenterId !== null ? ($this->store->centers[$dto->defaultServiceCenterId]->name ?? null) : null;
                $this->store->areas[$id] = new IncidentIntakeArea(
                    $id, $normalizedSlug, $dto->name, $dto->description, $dto->icon, $dto->ciTypes,
                    $dto->defaultServiceCenterId, $scName, $dto->sortOrder, $dto->isActive, 0, $nowUtc, $nowUtc
                );
                return $id;
            }
            public function update(int $id, SaveIncidentIntakeAreaDto $dto, string $normalizedSlug, DateTimeImmutable $nowUtc): void
            {
                $old = $this->store->areas[$id];
                $scName = $dto->defaultServiceCenterId !== null ? ($this->store->centers[$dto->defaultServiceCenterId]->name ?? null) : null;
                $this->store->areas[$id] = new IncidentIntakeArea(
                    $id, $normalizedSlug, $dto->name, $dto->description, $dto->icon, $dto->ciTypes,
                    $dto->defaultServiceCenterId, $scName, $dto->sortOrder, $dto->isActive, $old->templateCount, $old->createdAt, $nowUtc
                );
            }
            public function setActive(int $id, bool $isActive, DateTimeImmutable $nowUtc): void
            {
                $old = $this->store->areas[$id];
                $this->store->areas[$id] = new IncidentIntakeArea(
                    $old->id, $old->slug, $old->name, $old->description, $old->icon, $old->ciTypes,
                    $old->defaultServiceCenterId, $old->defaultServiceCenterName, $old->sortOrder, $isActive, $old->templateCount, $old->createdAt, $nowUtc
                );
            }
            public function delete(int $id): void { unset($this->store->areas[$id]); }
        };

        $cmdbRepo = new class($pdo, $store) extends CmdbRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->store->cis[$id] ?? null; }
            public function findActiveForIncidentIntake(int $limit = 1000): array
            {
                return array_values(array_filter(
                    $this->store->cis,
                    static fn(ConfigurationItem $c): bool => $c->status !== CiStatus::DECOMMISSIONED
                ));
            }
        };

        $cmdbTplRepo = new class($pdo, $store) extends CmdbTypeTemplateRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function findAll(): array { return $this->store->cmdbTemplates; }
        };

        $ticketRepo = new class($pdo, $store) extends TicketRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem { return $this->store->catalogItems[$id] ?? null; }
        };

        $catalogRepo = new class($pdo, $store) extends ServiceCatalogRepository {
            public function __construct(PDO $pdo, private stdClass $store) { parent::__construct($pdo); }
            public function findBySlug(string $slug): ?ServiceCatalogItem
            {
                foreach ($this->store->catalogItems as $it) {
                    if ($it->slug === $slug) return $it;
                }
                return null;
            }
            public function findById(int $id): ?ServiceCatalogItem { return $this->store->catalogItems[$id] ?? null; }
            public function insert(ServiceCatalogItem $item): int
            {
                $id = $this->store->nextTemplateId++;
                $this->store->catalogItems[$id] = new ServiceCatalogItem(
                    $id, $item->slug, $item->name, $item->category, $item->description, $item->formSchema,
                    $item->defaultImpact, $item->defaultUrgency, $item->defaultPriority, $item->requiresApproval,
                    $item->isActive, $item->createdAt, $item->updatedAt, $item->templateType, $item->defaultTitlePrefix,
                    $item->defaultDescriptionTemplate, $item->isPublic, $item->sortOrder, $item->defaultServiceCenterId,
                    $item->keywords, $item->isCsatEnabled, $item->workflowDefinition, $item->defaultChangeCategory,
                    $item->defaultTargetType, $item->defaultDeploymentTypeId, $item->defaultRiskLevel,
                    $item->defaultRollbackTemplate, $item->defaultTestPlanTemplate, $item->subtaskTemplates,
                    $item->isSlaEnabled, $item->allowCoRequesters, $item->allowOnBehalfOf, $item->intakeAreaId, $item->intakeAreaName
                );
                return $id;
            }
            public function updateIntakeAreaId(int $id, ?int $intakeAreaId): void {}
        };

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, private array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
        };

        $intakeService = new IncidentIntakeService(
            pdo:                     $pdo,
            cmdbRepository:          $cmdbRepo,
            cmdbTemplateRepository:  $cmdbTplRepo,
            serviceCenterRepository: $scRepo,
            intakeAreaRepository:    $areaRepo,
            ticketRepository:        $ticketRepo,
            slaRepository:           null,
        );

        return [
            'store'         => $store,
            'pdo'           => $pdo,
            'users'         => $users,
            'scRepo'        => $scRepo,
            'areaRepo'      => $areaRepo,
            'cmdbRepo'      => $cmdbRepo,
            'cmdbTplRepo'   => $cmdbTplRepo,
            'catalogRepo'   => $catalogRepo,
            'ticketRepo'    => $ticketRepo,
            'userRepo'      => $userRepo,
            'auditRepo'     => $auditRepo,
            'intakeService' => $intakeService,
        ];
    }

    private function assert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
        $this->assertions++;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new GuidedIncidentIntakeAndCiRoutingTest())->runAll();
}
