<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\LocaleContext;
use App\Core\Session;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\ConfigurationItem;
use App\Models\IncidentIntakeArea;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Verifiziert das einheitliche 2-Spalten-Layout der Ticket-Erfassung (F-115):
 * - Identische Grid-/Seitenleisten-/Sticky-Footer-Architektur zu views/tickets/show.php
 * - Exakte Seitenleisten-Reihenfolge: Melder & Mitmelder → Klassifizierung → CMDB → Dateianhänge
 * - Initialzustände (offen/zugeklappt), Live-Badges, CMDB-Vorauswahl ohne oberen Banner
 * - Service-Anfragen ohne „Weitere Leistungen“-Spalte, mit eigener Zusatzangaben-Karte & Strg+V-Paste
 * - JS-/CSS-/Controller-/i18n-Verträge (inkl. Auto-Aufklappen bei Validierungsfehlern)
 */
final class UnifiedTicketCreateLayoutTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testIncidentCreateStaffLayoutAndSidebarOrder();
        $this->testIncidentCreateRequesterWithSelectedCiAndRestrictedCenter();
        $this->testIncidentCreateExplicitServiceCenterChoiceAndDefaults();
        $this->testRequestCreateStepTwoLayoutAndCustomFieldsCard();
        $this->testRequestCreateEndUserRestrictedCoRequestersCardCollapsed();
        $this->testEnglishLocaleRenderingOnCreateViews();
        $this->testFrontendAndControllerContracts();

        echo "✅ [OK] UnifiedTicketCreateLayoutTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testIncidentCreateStaffLayoutAndSidebarOrder(): void
    {
        $staff = $this->createUser(10, 'Anna', 'Agent', 'anna.agent@example.local', 'IT Service Desk', UserRole::AGENT);
        $colleague = $this->createUser(11, 'Max', 'Melder', 'max.melder@example.local', 'Vertrieb', UserRole::REQUESTER);
        $scIt = $this->createServiceCenter(1, 'IT Service Desk', 'it', 'IT', false, true);
        $ci = $this->createCi(42, 'CI-SRV-0042', 'Mailserver 01', 'AT-0042');
        $template = $this->createCatalogItem(5, 'VPN-Ausfall', 'Netzwerk & VPN', 'VPN bricht ab', TicketType::INCIDENT);

        $html = $this->withSession([
            'user_id'     => 10,
            'role_slug'   => 'agent',
            'base_role'   => 'agent',
            'permissions' => ['ticket.work', 'cmdb.view'],
        ], fn(): string => $this->renderView('views/tickets/create_incident.php', [
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => [$template],
            'categories'           => ['Netzwerk & VPN', 'Arbeitsplatz & Hardware'],
            'structuredCategories' => [],
            'serviceCenters'       => [$scIt],
            'activeBanners'        => [],
            'selectedCi'           => null,
            'activeUsers'          => [$staff, $colleague],
            'availableCis'         => [$ci],
            'isCmdbModuleEnabled'  => true,
            'isStaff'              => true,
            'currentUserId'        => 10,
            'currentUser'          => $staff,
            'initialTitle'         => '',
            'initialDescription'   => '',
        ]));

        $this->assert(str_contains($html, 'class="page-toolbar"'), 'Störungserfassung enthält .page-toolbar');
        $this->assert(str_contains($html, 'class="grid-ticket-detail"'), 'Störungserfassung nutzt .grid-ticket-detail');
        $this->assert(str_contains($html, '<aside class="form-stack ticket-detail-sidebar">'), 'Störungserfassung nutzt sticky .ticket-detail-sidebar');
        $this->assert(str_contains($html, 'class="ticket-sticky-footer-wrap"'), 'Störungserfassung nutzt .ticket-sticky-footer-wrap');

        // Linke Spalte: Vorlage, Betreff, Beschreibung – keine Anhangs-Vorschau links
        $asidePos = strpos($html, '<aside class="form-stack ticket-detail-sidebar">');
        $this->assert($asidePos !== false, 'Seitenleiste vorhanden');
        $leftHtml = substr($html, 0, (int) $asidePos);
        $sidebarHtml = substr($html, (int) $asidePos);

        $this->assert(str_contains($leftHtml, 'id="template_selector"'), 'Vorlagen-Auswahl liegt in der linken Hauptspalte');
        $this->assert(str_contains($leftHtml, 'id="incident_ci_id"'), 'CI-Auswahl liegt in Stufe 2 der linken Hauptspalte');
        $this->assert(str_contains($leftHtml, 'id="incident-routing-banner"'), 'Live-Zuständigkeitsanzeige liegt in Stufe 2 der linken Hauptspalte');
        $this->assert(str_contains($leftHtml, 'id="title"'), 'Betreff liegt in der linken Hauptspalte');
        $this->assert(str_contains($leftHtml, 'id="deflection-suggestions"'), 'Deflection-Container liegt in der linken Hauptspalte');
        $this->assert(str_contains($leftHtml, 'id="service_center_id"'), 'Service-Center liegt bei Störungen in der linken Hauptspalte');
        $this->assert(!str_contains($leftHtml, 'id="category"'), 'Kategorie-Auswahl entfällt bei Störungen (F-127 Option A)');
        $this->assert(str_contains($leftHtml, 'id="description"'), 'Beschreibung liegt in der linken Hauptspalte');
        $this->assert(str_contains($leftHtml, 'data-objective-priority-questions="true"') && str_contains($leftHtml, 'Wer ist betroffen?') && str_contains($leftHtml, 'Kannst du weiterarbeiten?'), 'Beide objektiven Fragen erscheinen auch für Staff direkt in Schritt 3');
        $this->assert(str_contains($sidebarHtml, 'data-live-impact-label="true"') && str_contains($sidebarHtml, 'data-live-urgency-label="true"'), 'Seitenleiste Klassifizierung spiegelt Auswirkung & Dringlichkeit live');
        $this->assert(!str_contains($leftHtml, 'id="description-screenshot-preview"'), 'Screenshot-Vorschau liegt nicht mehr unter der Beschreibung');
        $this->assert(!str_contains($sidebarHtml, 'id="service_center_id"') && !str_contains($sidebarHtml, 'id="category"'), 'Service-Center und Kategorie liegen nicht in der rechten Störungs-Seitenleiste');

        // Exakte Reihenfolge in der Seitenleiste wie in show.php
        $posCoReq = strpos($sidebarHtml, 'id="ticket-co-requesters-card"');
        $posClass = strpos($sidebarHtml, 'id="ticket-create-classification-card"');
        $posCmdb  = strpos($sidebarHtml, 'id="ticket-linked-assets-card"');
        $posAtt   = strpos($sidebarHtml, 'id="ticket-create-attachments-card"');
        $this->assert($posCoReq !== false && $posClass !== false && $posCmdb !== false && $posAtt !== false, 'Alle 4 Seitenleisten-Karten sind vorhanden');
        $this->assert($posCoReq < $posClass && $posClass < $posCmdb && $posCmdb < $posAtt, 'Seitenleisten-Karten folgen exakt der Reihenfolge der Bearbeitungssicht');

        // Initialzustände (offen vs. zugeklappt)
        $this->assert(preg_match('/<details[^>]*id="ticket-co-requesters-card"[^>]*\bopen\b/', $sidebarHtml) === 1, 'Melder & Mitmelder startet für Staff offen');
        $this->assert(preg_match('/<details[^>]*id="ticket-create-classification-card"[^>]*\bopen\b/', $sidebarHtml) === 1, 'Klassifizierung startet immer offen');
        $this->assert(preg_match('/<details[^>]*id="ticket-linked-assets-card"[^>]*\bopen\b/', $sidebarHtml) === 0, 'CMDB-Karte startet ohne Vorauswahl zugeklappt');
        $this->assert(preg_match('/<details[^>]*id="ticket-create-attachments-card"[^>]*\bopen\b/', $sidebarHtml) === 0, 'Dateianhänge-Karte startet zugeklappt');

        // Hauptmelder, Klassifizierung, Live-Badges & Sticky-Footer
        $this->assert(str_contains($sidebarHtml, 'Anna Agent'), 'Aktueller Hauptmelder wird in der Karte angezeigt');
        $this->assert(str_contains($sidebarHtml, 'IT Service Desk · anna.agent@example.local'), 'Abteilung & E-Mail des Hauptmelders werden angezeigt');
        $this->assert(str_contains($sidebarHtml, 'data-live-priority-badge="true"'), 'Klassifizierung zeigt Live-Prioritäts-Badge');
        $this->assert(str_contains($sidebarHtml, Priority::P4_LOW->label()), 'Niedrigste Standard-Priorität (P4 – Niedrig) ist auch für Staff vorbelegt');
        $this->assert(str_contains($leftHtml, 'Betroffenes Gerät / Anwendung (optional)'), 'CI-Feld spricht verständlich von Gerät / Anwendung statt System');
        $this->assert(str_contains($leftHtml, 'data-single-service-center="1"') && !str_contains($leftHtml, 'Bitte Service-Center auswählen'), 'Bei genau einem wählbaren Service-Center wird dieses direkt vorbelegt');
        $this->assert(str_contains($sidebarHtml, 'id="description-screenshot-preview"'), 'Screenshot-/Dateivorschau liegt in der Karte Dateianhänge');

        $footerPos = strpos($html, 'id="ticket-create-action-bar-wrap"');
        $this->assert($footerPos !== false, 'Sticky-Fußzeile vorhanden');
        $footerHtml = substr($html, (int) $footerPos);
        $this->assert(str_contains($footerHtml, 'badge-type-incident'), 'Sticky-Fußzeile zeigt Störungs-Typ-Badge');
        $this->assert(str_contains($footerHtml, 'data-live-priority-badge="true"'), 'Sticky-Fußzeile spiegelt Live-Prioritäts-Badge');
        $this->assert(substr_count($html, 'btn-primary') === 1, 'Genau ein .btn-primary im gesamten Arbeitsbereich');
    }

    private function testIncidentCreateRequesterWithSelectedCiAndRestrictedCenter(): void
    {
        $requester = $this->createUser(20, 'Erika', 'Enduser', 'erika@example.local', 'Personal', UserRole::REQUESTER);
        $other = $this->createUser(21, 'Tim', 'Test', 'tim@example.local', 'Einkauf', UserRole::REQUESTER);
        $scHr = $this->createServiceCenter(2, 'HR Vertraulich', 'hr', 'HR', true, false);
        $ci = $this->createCi(99, 'CI-WS-0099', 'ThinkPad T14', 'INV-0099');

        $html = $this->withSession([
            'user_id'     => 20,
            'role_slug'   => 'requester',
            'base_role'   => 'requester',
            'permissions' => [],
        ], fn(): string => $this->renderView('views/tickets/create_incident.php', [
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => [],
            'categories'           => ['Allgemein'],
            'structuredCategories' => [],
            'serviceCenters'       => [$scHr],
            'activeBanners'        => [],
            'selectedCi'           => $ci,
            'activeUsers'          => [$requester, $other],
            'availableCis'         => [],
            'isCmdbModuleEnabled'  => true,
            'isStaff'              => false,
            'currentUserId'        => 20,
            'currentUser'          => $requester,
            'initialTitle'         => '',
            'initialDescription'   => '',
        ]));

        $this->assert(!str_contains($html, 'linked-ci-banner'), 'Kein separater .linked-ci-banner mehr oben im Formular');
        $this->assert(preg_match('/<details[^>]*id="ticket-linked-assets-card"[^>]*\bopen\b/', $html) === 1, 'CMDB-Karte klappt bei vorausgewähltem CI automatisch auf');
        $this->assert(str_contains($html, 'name="ci_id"') && preg_match('/<option value="99"[^>]*selected/', $html) === 1, 'Vorausgewähltes CI ist im ci_id-Feld vorselektiert');
        $this->assert(str_contains($html, 'ThinkPad T14') && str_contains($html, 'INV-0099'), 'CMDB-Karte zeigt Gerätename & Inventarnummer');
        $this->assert(str_contains($html, 'data-cmdb-count-badge="true">1<'), 'CMDB-Badge zeigt 1 bei vorausgewähltem Gerät');

        // Restriktives Service-Center für Endanwender: Karte Melder & Mitmelder bleibt sichtbar, aber zugeklappt
        $this->assert(str_contains($html, 'id="ticket-co-requesters-card"'), 'Melder & Mitmelder bleibt auch bei Restriktion sichtbar');
        $this->assert(preg_match('/<details[^>]*id="ticket-co-requesters-card"[^>]*\bopen\b/', $html) === 0, 'Melder & Mitmelder startet bei restriktivem Center für Endanwender zugeklappt');
        $this->assert(str_contains($html, 'Erika Enduser'), 'Eigener Hauptmelder ist auch bei Restriktion sichtbar');

        // Objektive Melder-Fragen (F-127) statt subjektiver user_priority
        $this->assert(!str_contains($html, 'id="user_priority"'), 'Subjektives user_priority-Feld wurde durch objektive Fragen abgelöst');
        $this->assert(str_contains($html, 'id="impact" name="impact"') && str_contains($html, 'id="urgency" name="urgency"'), 'Objektive Auswirkungs- und Dringlichkeitsfelder vorhanden');
        $this->assert(str_contains($html, Priority::P4_LOW->label()), 'Endanwender-Default-Priorität ist P4 – Niedrig');
    }

    private function testIncidentCreateExplicitServiceCenterChoiceAndDefaults(): void
    {
        $now = new DateTimeImmutable('2026-01-10 08:00:00', new DateTimeZone('UTC'));
        $requester = $this->createUser(20, 'Erika', 'Enduser', 'erika@example.local', 'Personal', UserRole::REQUESTER);
        $staff = $this->createUser(10, 'Anna', 'Agent', 'anna.agent@example.local', 'IT Service Desk', UserRole::AGENT);
        $scIt = $this->createServiceCenter(1, 'IT Service Desk', 'it', 'IT', false, true);
        $scFac = $this->createServiceCenter(2, 'Facilitymanagement', 'facility', 'FM', false, true);
        $areaFacility = new IncidentIntakeArea(10, 'facility', 'Facilitymanagement', 'Gebäude & Technik', 'home', [], 2, 'Facilitymanagement', 10, true, 0, $now, $now);
        $areaOther = new IncidentIntakeArea(11, 'other', 'Sonstiges', 'Allgemein', 'help-circle', [], null, null, 20, true, 0, $now, $now);

        // 1. Melder mit >= 2 Service-Centern ohne CI/Vorlage/Bereichs-SC -> keine Vorbelegung, Pflichtfeld + Warn-Badge
        $reqHtml = $this->withSession([
            'user_id'     => 20,
            'role_slug'   => 'requester',
            'base_role'   => 'requester',
            'permissions' => [],
        ], fn(): string => $this->renderView('views/tickets/create_incident.php', [
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => [],
            'intakeAreas'          => [$areaFacility, $areaOther],
            'initialAreaId'        => null,
            'serviceCenters'       => [$scIt, $scFac],
            'activeBanners'        => [],
            'selectedCi'           => null,
            'activeUsers'          => [$requester],
            'availableCis'         => [],
            'isCmdbModuleEnabled'  => true,
            'isStaff'              => false,
            'currentUserId'        => 20,
            'currentUser'          => $requester,
            'initialTitle'         => '',
            'initialDescription'   => '',
        ]));

        $this->assert(str_contains($reqHtml, 'Zuständiges Service-Center (1st-Level) *'), 'Melder sieht Pflicht-Label mit 1st-Level-Hinweis und Stern');
        $this->assert(preg_match('/<select[^>]*id="service_center_id"[^>]*data-single-service-center="0"[^>]*required/', $reqHtml) === 1, 'Service-Center-Select ist ab 2 Centern als Pflichtfeld markiert');
        $this->assert(preg_match('/<option value="" selected>[^<]*Bitte Service-Center auswählen/', $reqHtml) === 1, 'Leere Platzhalter-Option ist initial ausgewählt');
        $this->assert(preg_match('/<option value="1"[^>]*selected/', $reqHtml) === 0, 'IT-Service-Center wird nicht mehr automatisch vorbelegt');
        $this->assert(str_contains($reqHtml, 'badge-warning') && str_contains($reqHtml, 'Auswahl erforderlich'), 'Routing-Banner zeigt Warn-Badge „Auswahl erforderlich“');
        $this->assert(str_contains($reqHtml, 'Bitte zuständiges Service-Center auswählen'), 'Routing-Banner fordert zur bewussten Auswahl auf');
        $this->assert(preg_match('/<span class="badge badge-neutral is-hidden" data-live-routing-badge="true"><\/span>/', $reqHtml) === 1, 'Sticky-Routing-Badge bleibt ausgeblendet solange kein SC gewählt ist');
        $this->assert(preg_match('/<option value="low" selected>Nur ich selbst<\/option>/', $reqHtml) === 1, 'Auswirkung startet auf niedrigster Stufe „Nur ich selbst“');
        $this->assert(preg_match('/<option value="low" selected>Ja – ich kann weiterarbeiten \(Workaround vorhanden\)<\/option>/', $reqHtml) === 1, 'Dringlichkeit startet auf niedrigster Stufe');

        // 2. Staff mit >= 2 Service-Centern -> ebenfalls keine Vorbelegung, Staff-Label ohne 1st-Level-Zusatz, niedrigste Priorität
        $staffHtml = $this->withSession([
            'user_id'     => 10,
            'role_slug'   => 'agent',
            'base_role'   => 'agent',
            'permissions' => ['ticket.work'],
        ], fn(): string => $this->renderView('views/tickets/create_incident.php', [
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => [],
            'intakeAreas'          => [$areaFacility, $areaOther],
            'initialAreaId'        => null,
            'serviceCenters'       => [$scIt, $scFac],
            'activeBanners'        => [],
            'selectedCi'           => null,
            'activeUsers'          => [$staff, $requester],
            'availableCis'         => [],
            'isCmdbModuleEnabled'  => true,
            'isStaff'              => true,
            'currentUserId'        => 10,
            'currentUser'          => $staff,
            'initialTitle'         => '',
            'initialDescription'   => '',
        ]));

        $this->assert(str_contains($staffHtml, '<label for="service_center_id" class="text-bold">Zuständiges Service-Center *</label>'), 'Staff sieht Pflicht-Label „Zuständiges Service-Center *“');
        $this->assert(preg_match('/<option value="" selected>/', $staffHtml) === 1, 'Auch für Staff ist bei >= 2 Centern initial kein SC vorbelegt');
        $this->assert(preg_match('/<option value="low" selected>Nur ich selbst<\/option>/', $staffHtml) === 1, 'Auch für Staff ist Auswirkung auf niedrigster Stufe vorbelegt');

        // 3. Vorausgewählter Einstiegsbereich mit Standard-SC (?area=facility) -> vorbelegt, aber weiterhin sichtbar & änderbar
        $areaHtml = $this->withSession([
            'user_id'     => 20,
            'role_slug'   => 'requester',
            'base_role'   => 'requester',
            'permissions' => [],
        ], fn(): string => $this->renderView('views/tickets/create_incident.php', [
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => [],
            'intakeAreas'          => [$areaFacility, $areaOther],
            'initialAreaId'        => 10,
            'serviceCenters'       => [$scIt, $scFac],
            'activeBanners'        => [],
            'selectedCi'           => null,
            'activeUsers'          => [$requester],
            'availableCis'         => [],
            'isCmdbModuleEnabled'  => true,
            'isStaff'              => false,
            'currentUserId'        => 20,
            'currentUser'          => $requester,
            'initialTitle'         => '',
            'initialDescription'   => '',
        ]));

        $this->assert(preg_match('/<option value="2"[^>]*selected>/', $areaHtml) === 1, 'Einstiegsbereich mit Standard-SC belegt das Dropdown mit dem Bereichs-SC vor');
        $this->assert(str_contains($areaHtml, 'Standard des gewählten Einstiegsbereichs') && str_contains($areaHtml, 'badge-info'), 'Banner zeigt Bereichs-Standard als wählbar an');

        // 4. EN-Lokalisierung für „Affected Device / Application (optional)“ & Service-Center-Pflichthinweis
        $enIncidentHtml = LocaleContext::runWithLocale('en', fn(): string => $this->withSession([
            'user_id'     => 20,
            'role_slug'   => 'requester',
            'base_role'   => 'requester',
            'permissions' => [],
        ], fn(): string => $this->renderView('views/tickets/create_incident.php', [
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'templates'            => [],
            'intakeAreas'          => [],
            'initialAreaId'        => null,
            'serviceCenters'       => [$scIt, $scFac],
            'activeBanners'        => [],
            'selectedCi'           => null,
            'activeUsers'          => [$requester],
            'availableCis'         => [$this->createCi(42, 'CI-APP-42', 'ERP Client', null)],
            'isCmdbModuleEnabled'  => true,
            'isStaff'              => false,
            'currentUserId'        => 20,
            'currentUser'          => $requester,
            'initialTitle'         => '',
            'initialDescription'   => '',
        ])));

        $this->assert(str_contains($enIncidentHtml, 'Affected Device / Application (optional)'), 'EN-Störungserfassung rendert „Affected Device / Application (optional)“');
        $this->assert(str_contains($enIncidentHtml, 'Please select a responsible Service Center') && str_contains($enIncidentHtml, 'Selection required'), 'EN-Störungserfassung rendert Pflicht-Hinweis im Routing-Banner');
    }

    private function testRequestCreateStepTwoLayoutAndCustomFieldsCard(): void
    {
        $staff = $this->createUser(10, 'Anna', 'Agent', 'anna.agent@example.local', 'IT Service Desk', UserRole::AGENT);
        $scIt = $this->createServiceCenter(1, 'IT Service Desk', 'it', 'IT', false, true);
        $item = $this->createCatalogItem(
            id: 7,
            name: 'Software-Lizenz bestellen',
            category: 'Software',
            description: 'Beschaffung einer Standard-Lizenz',
            type: TicketType::SERVICE_REQUEST,
            requiresApproval: true,
            formSchema: [
                ['name' => 'cost_center', 'label' => 'Kostenstelle', 'type' => 'text', 'required' => true],
            ]
        );

        $html = $this->withSession([
            'user_id'     => 10,
            'role_slug'   => 'agent',
            'base_role'   => 'agent',
            'permissions' => ['ticket.work'],
        ], fn(): string => $this->renderView('views/tickets/create_request.php', [
            'catalogItems'                => [$item],
            'selectedCatalogId'           => 7,
            'activeItem'                  => $item,
            'urgencies'                   => Urgency::cases(),
            'serviceCenters'              => [$scIt],
            'categories'                  => ['Software'],
            'searchQuery'                 => '',
            'selectedCategory'            => '',
            'activeUsers'                 => [$staff],
            'isStaff'                     => true,
            'allowOnBehalfForEndUser'     => true,
            'allowCoRequestersForEndUser' => true,
            'currentUserId'               => 10,
            'currentUser'                 => $staff,
        ]));

        $this->assert(str_contains($html, 'class="page-toolbar"'), 'Anfrage-Schritt-2 enthält .page-toolbar');
        $this->assert(!str_contains($html, 'grid-admin-users'), 'Altes .grid-admin-users wurde durch .grid-ticket-detail abgelöst');
        $this->assert(!str_contains($html, 'catalog-side-link'), 'Alte Seitenleiste „Weitere Leistungen“ wurde entfernt');
        $this->assert(str_contains($html, 'class="grid-ticket-detail"'), 'Anfrage-Schritt-2 nutzt .grid-ticket-detail');
        $this->assert(str_contains($html, '<aside class="form-stack ticket-detail-sidebar">'), 'Anfrage-Schritt-2 nutzt sticky .ticket-detail-sidebar');

        $asidePos = strpos($html, '<aside class="form-stack ticket-detail-sidebar">');
        $this->assert($asidePos !== false, 'Seitenleiste vorhanden');
        $leftHtml = substr($html, 0, (int) $asidePos);
        $sidebarHtml = substr($html, (int) $asidePos);

        // Linke Spalte: Betreff → Begründung (+ Strg+V) → separate Karte Zusatzangaben
        $posTitle = strpos($leftHtml, 'id="title"');
        $posDesc  = strpos($leftHtml, 'id="description"');
        $posCf    = strpos($leftHtml, 'id="ticket-create-custom-fields-card"');
        $this->assert($posTitle !== false && $posDesc !== false && $posCf !== false, 'Betreff, Begründung und separate Zusatzangaben-Karte vorhanden');
        $this->assert($posTitle < $posDesc && $posDesc < $posCf, 'Reihenfolge links entspricht der Bearbeitungssicht (Betreff → Begründung → Zusatzangaben)');
        $this->assert(str_contains($leftHtml, 'Strg'), 'Screenshot-Paste-Hinweis auch bei Service-Anfragen vorhanden');
        $this->assert(str_contains($leftHtml, 'Workflow') && !str_contains($leftHtml, 'Genehmigung'), 'Leistungs-Kopf zeigt neutrales Workflow-Badge statt Genehmigung');

        // Rechte Spalte: Melder & Mitmelder → Klassifizierung (inkl. feste Kategorie & Workflow-Hinweis) → Dateianhänge
        $posCoReq = strpos($sidebarHtml, 'id="ticket-co-requesters-card"');
        $posClass = strpos($sidebarHtml, 'id="ticket-create-classification-card"');
        $posAtt   = strpos($sidebarHtml, 'id="ticket-create-attachments-card"');
        $this->assert($posCoReq !== false && $posClass !== false && $posAtt !== false, 'Alle 3 Seitenleisten-Karten bei Anfrage vorhanden');
        $this->assert($posCoReq < $posClass && $posClass < $posAtt, 'Reihenfolge rechts ist Melder & Mitmelder → Klassifizierung → Dateianhänge');
        $this->assert(str_contains($sidebarHtml, 'data-live-urgency-badge="true"'), 'Klassifizierung zeigt Live-Dringlichkeits-Badge');
        $this->assert(str_contains($sidebarHtml, 'ticket-create-meta-list'), 'Klassifizierung zeigt feste Kategorie & Workflow-Hinweis');
        $this->assert(str_contains($sidebarHtml, '<dt>Ablauf</dt>') && str_contains($sidebarHtml, 'Workflow') && !str_contains($sidebarHtml, 'Genehmigung'), 'Klassifizierung zeigt Ablauf/Workflow statt Genehmigung');
        $this->assert(str_contains($sidebarHtml, 'id="request-screenshot-preview"'), 'Anhang-Vorschau liegt in der rechten Karte Dateianhänge');

        // Sticky-Footer
        $footerPos = strpos($html, 'id="ticket-create-action-bar-wrap"');
        $this->assert($footerPos !== false, 'Sticky-Fußzeile bei Anfrage vorhanden');
        $footerHtml = substr($html, (int) $footerPos);
        $this->assert(str_contains($footerHtml, 'badge-type-request'), 'Sticky-Fußzeile zeigt Anfrage-Typ-Badge');
        $this->assert(str_contains($footerHtml, 'Software-Lizenz bestellen'), 'Sticky-Fußzeile zeigt gewählte Leistung');
        $this->assert(str_contains($footerHtml, 'Workflow') && !str_contains($footerHtml, 'Genehmigung'), 'Sticky-Fußzeile zeigt Workflow-Badge statt Genehmigung');
        $this->assert(substr_count($html, 'btn-primary') === 1, 'Genau ein .btn-primary im Anfrageformular');
    }

    private function testRequestCreateEndUserRestrictedCoRequestersCardCollapsed(): void
    {
        $requester = $this->createUser(20, 'Erika', 'Enduser', 'erika@example.local', 'Personal', UserRole::REQUESTER);
        $colleague = $this->createUser(21, 'Max', 'Kollege', 'max@example.local', 'Personal', UserRole::REQUESTER);
        $item = $this->createCatalogItem(8, 'Sonderantrag', 'HR', 'Vertraulicher Antrag', TicketType::SERVICE_REQUEST, false);

        $html = $this->withSession([
            'user_id'     => 20,
            'role_slug'   => 'requester',
            'base_role'   => 'requester',
            'permissions' => [],
        ], fn(): string => $this->renderView('views/tickets/create_request.php', [
            'catalogItems'                => [$item],
            'selectedCatalogId'           => 8,
            'activeItem'                  => $item,
            'urgencies'                   => Urgency::cases(),
            'serviceCenters'              => [],
            'categories'                  => ['HR'],
            'searchQuery'                 => '',
            'selectedCategory'            => '',
            'activeUsers'                 => [$requester, $colleague],
            'isStaff'                     => false,
            'allowOnBehalfForEndUser'     => false,
            'allowCoRequestersForEndUser' => false,
            'currentUserId'               => 20,
            'currentUser'                 => $requester,
        ]));

        $this->assert(str_contains($html, 'id="ticket-co-requesters-card"'), 'Melder & Mitmelder bleibt auch bei gesperrter Vorlage konsistent sichtbar');
        $this->assert(preg_match('/<details[^>]*id="ticket-co-requesters-card"[^>]*\bopen\b/', $html) === 0, 'Gesperrte Melder-Karte startet zugeklappt');
        $this->assert(str_contains($html, 'Erika Enduser'), 'Eigener Hauptmelder bleibt sichtbar');
        $this->assert(!str_contains($html, 'id="req_on_behalf_of_user_id"'), 'Kein „Im Auftrag“-Dropdown wenn für Endanwender gesperrt');
        $this->assert(str_contains($html, 'deaktiviert'), 'Dezent formulierter Sperr-Hinweis sichtbar');
    }

    private function testEnglishLocaleRenderingOnCreateViews(): void
    {
        $requester = $this->createUser(20, 'Jane', 'Doe', 'jane@example.local', 'Finance', UserRole::REQUESTER);
        $item = $this->createCatalogItem(9, 'VPN Access', 'Network', 'Remote VPN access', TicketType::SERVICE_REQUEST, true);

        $enHtml = LocaleContext::runWithLocale('en', fn(): string => $this->withSession([
            'user_id'     => 20,
            'role_slug'   => 'requester',
            'base_role'   => 'requester',
            'permissions' => [],
        ], fn(): string => $this->renderView('views/tickets/create_request.php', [
            'catalogItems'                => [$item],
            'selectedCatalogId'           => 9,
            'activeItem'                  => $item,
            'urgencies'                   => Urgency::cases(),
            'serviceCenters'              => [],
            'categories'                  => ['Network'],
            'searchQuery'                 => '',
            'selectedCategory'            => '',
            'activeUsers'                 => [$requester],
            'isStaff'                     => false,
            'allowOnBehalfForEndUser'     => false,
            'allowCoRequestersForEndUser' => false,
            'currentUserId'               => 20,
            'currentUser'                 => $requester,
        ])));

        $this->assert(str_contains($enHtml, 'Requester &amp; Co-Requesters'), 'EN-Überschrift Requester & Co-Requesters gerendert');
        $this->assert(str_contains($enHtml, 'Classification'), 'EN-Überschrift Classification gerendert');
        $this->assert(str_contains($enHtml, '<dt>Process</dt>') && str_contains($enHtml, 'Workflow') && !str_contains($enHtml, 'Approval'), 'EN-Anfrageformular rendert Process/Workflow statt Approval');
        $this->assert(str_contains($enHtml, 'Attachments'), 'EN-Überschrift Attachments gerendert');
        $this->assert(str_contains($enHtml, 'Select files up to 10 MB'), 'EN-Hinweis für Dateianhänge gerendert');
    }

    private function testFrontendAndControllerContracts(): void
    {
        $ticketsJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/tickets.js');
        $this->assert(str_contains($ticketsJs, 'function initCollapsibleFormValidation'), 'tickets.js öffnet zugeklappte Karten bei Validierungsfehlern');
        $this->assert(str_contains($ticketsJs, 'syncIncidentPriorityBadge'), 'tickets.js aktualisiert Live-Prioritäts-Badges bei Störungen');
        $this->assert(str_contains($ticketsJs, 'function resetTemplatePrefills') && str_contains($ticketsJs, 'appliedTemplate.title') && str_contains($ticketsJs, 'appliedTemplate.description'), 'tickets.js entfernt unveränderte Vorlagen-Vorbelegungen beim Zurückstellen auf „Keine Vorlage“ und schützt eigene Melder-Eingaben');
        $this->assert(str_contains($ticketsJs, 'syncRequestUrgencyBadge'), 'tickets.js aktualisiert Live-Dringlichkeits-Badge bei Anfragen');
        $this->assert(str_contains($ticketsJs, "enableScreenshotPaste('description', 'attachment', 'request-screenshot-preview')"), 'tickets.js aktiviert Strg+V-Screenshot-Paste auch bei Anfragen');
        $this->assert(str_contains($ticketsJs, 'data-attachment-card="true"'), 'tickets.js synchronisiert Zähler-Badge & Auto-Aufklappen der Anhangs-Karte');
        $this->assert(str_contains($ticketsJs, 'function initTicketSidebarViewportBounds'), 'tickets.js berechnet die nutzbare Höhe der rechten Seitenleiste oberhalb der Sticky-Fußzeile');
        $this->assert(str_contains($ticketsJs, '--ticket-sidebar-max-height'), 'tickets.js setzt --ticket-sidebar-max-height dynamisch');

        $coReqJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/ticket_co_requesters.js');
        $this->assert(str_contains($coReqJs, 'syncPrimaryRequesterCard'), 'ticket_co_requesters.js aktualisiert Hauptmelder-Zeile live');
        $this->assert(str_contains($coReqJs, 'syncCountBadge'), 'ticket_co_requesters.js aktualisiert Melder-Zähler-Badge live');

        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $this->assert(str_contains($css, '.ticket-create-form'), 'components.css definiert .ticket-create-form');
        $this->assert(str_contains($css, '.ticket-create-attachment-preview'), 'components.css definiert .ticket-create-attachment-preview');
        $this->assert(str_contains($css, '.ticket-deflection-slot'), 'components.css definiert .ticket-deflection-slot');
        $this->assert(str_contains($css, '--ticket-sidebar-max-height'), 'components.css nutzt --ticket-sidebar-max-height für .ticket-detail-sidebar');
        $this->assert(str_contains($css, '.ticket-detail-sidebar::after'), 'components.css stellt unteren Scroll-Abstand in Flex-Seitenleiste sicher');

        $ctrl = (string) file_get_contents($this->rootDir . '/app/Controllers/TicketController.php');
        $this->assert(str_contains($ctrl, 'resolveCurrentUserForView'), 'TicketController löst currentUser für Erfassungsmasken auf');
        $this->assert(str_contains($ctrl, "'currentUser'"), 'TicketController übergibt currentUser an die Views');
    }

    /**
     * @param array<string, mixed> $sessionVars
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withSession(array $sessionVars, callable $callback): mixed
    {
        $prev = $_SESSION ?? [];
        $_SESSION = $sessionVars;
        try {
            return $callback();
        } finally {
            $_SESSION = $prev;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderView(string $relPath, array $data): string
    {
        $fullPath = $this->rootDir . '/' . $relPath;
        extract($data, EXTR_SKIP);
        ob_start();
        require $fullPath;
        return (string) ob_get_clean();
    }

    private function createUser(int $id, string $first, string $last, string $email, ?string $dept, UserRole $role): User
    {
        $now = new DateTimeImmutable('2026-01-10 08:00:00', new DateTimeZone('UTC'));
        return new User(
            id: $id,
            roleId: 1,
            role: $role,
            roleName: $role->label(),
            username: strtolower($first . '.' . $last),
            email: $email,
            passwordHash: 'hash',
            firstName: $first,
            lastName: $last,
            department: $dept,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            roleSlug: $role->value,
        );
    }

    private function createServiceCenter(int $id, string $name, string $slug, string $prefix, bool $confidential, bool $allowCoReq): ServiceCenter
    {
        $now = new DateTimeImmutable('2026-01-10 08:00:00', new DateTimeZone('UTC'));
        return new ServiceCenter(
            id: $id,
            name: $name,
            slug: $slug,
            codePrefix: $prefix,
            description: null,
            contactEmail: null,
            isConfidential: $confidential,
            isActive: true,
            createdAt: $now,
            updatedAt: $now,
            allowRequesterCoRequesters: $allowCoReq,
        );
    }

    private function createCi(int $id, string $number, string $name, ?string $assetTag): ConfigurationItem
    {
        $now = new DateTimeImmutable('2026-01-10 08:00:00', new DateTimeZone('UTC'));
        return new ConfigurationItem(
            id: $id,
            ciNumber: $number,
            name: $name,
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: 'RZ-1',
            ipAddress: '10.0.0.10',
            attributes: [],
            createdAt: $now,
            updatedAt: $now,
            assetTag: $assetTag,
        );
    }

    /**
     * @param list<array<string, mixed>> $formSchema
     */
    private function createCatalogItem(
        int $id,
        string $name,
        string $category,
        string $description,
        TicketType $type,
        bool $requiresApproval = false,
        array $formSchema = [],
    ): ServiceCatalogItem {
        $now = new DateTimeImmutable('2026-01-10 08:00:00', new DateTimeZone('UTC'));
        return new ServiceCatalogItem(
            id: $id,
            slug: 'item-' . $id,
            name: $name,
            category: $category,
            description: $description,
            formSchema: $formSchema,
            defaultImpact: Impact::MEDIUM,
            defaultUrgency: Urgency::MEDIUM,
            defaultPriority: Priority::P3_MEDIUM,
            requiresApproval: $requiresApproval,
            isActive: true,
            createdAt: $now,
            updatedAt: $now,
            templateType: $type,
            defaultTitlePrefix: $name . ': ',
            defaultDescriptionTemplate: '',
            isPublic: true,
            sortOrder: 1,
            defaultServiceCenterId: null,
            keywords: '',
            isCsatEnabled: false,
        );
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }
}
