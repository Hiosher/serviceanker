<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestEntitlementDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningQueueItem;
use App\Models\OrgPosition;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketAssetLink;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use App\Services\TicketCustomFieldFormatterService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Verifiziert die Auflösung, Lokalisierung, Deduplizierung und Darstellung von
 * validierten Vorlagen- und IRM-Zusatzfeldern in der Ticket-Detailansicht.
 */
final class TicketCustomFieldFormatterTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private PDO $pdo;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-23 12:00:00', new DateTimeZone('UTC'));
        $this->pdo = new class extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };
    }

    public function runAll(): void
    {
        $this->testIrmPositionAccessRequestLegacyDbPayload();
        $this->testIrmUserExceptionAccessRequestWithTemporaryDate();
        $this->testIrmProvisioningManualAndEscalatedLegacyPayload();
        $this->testIrmProvisioningFallbackWithoutQueueLookup();
        $this->testIrmCertificationRevocationPayload();
        $this->testGenericCatalogRequestWithCmdbCiAndDate();
        $this->testIrmServicesPersistCleanSnapshotsAndOmitEmptyValidUntil();
        $this->testShowViewRenderingAndXssEscaping();

        echo "✅ [OK] TicketCustomFieldFormatterTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testIrmPositionAccessRequestLegacyDbPayload(): void
    {
        // Exaktes Szenario aus dem Bugreport (inkl. MySQL-JSON-Schlüsselsortierung nach Länge)
        $ticket = $this->createTicket(
            ticketNumber:    'IRM#2026-12-23-0001',
            catalogItemId:   99,
            catalogItemName: 'Berechtigung anfordern',
            customFields:    [
                'ci_id'              => 22,
                'valid_until'        => null,
                'is_exception'       => false,
                'justification'      => 'Zugriff für Monatsabschluss erforderlich',
                'validity_type'      => 'permanent',
                'entitlement_id'     => 7,
                'recipient_type'     => 'position',
                'target_position'    => 'Financial Controller & Business Analyst (POS-FIN-CTRL)',
                'target_position_id' => 7,
            ],
        );

        $catalogItem = $this->createIrmAccessCatalogItem();
        $formatter = new TicketCustomFieldFormatterService(
            cmdbRepository: $this->createStubCmdbRepo(),
            irmRepository:  $this->createStubIrmRepo(),
            userRepository: $this->createStubUserRepo(),
        );

        $resultDe = $formatter->formatForTicket($ticket, $catalogItem, [], 'de');
        $this->assertSame('Berechtigung anfordern', $resultDe->contextLabel, 'DE Kontextlabel vom Katalog-Eintrag');

        $keys = array_map(static fn($f) => $f->key, $resultDe->fields);
        $this->assertSame(
            ['ci_id', 'entitlement_id', 'recipient_type', 'target_position', 'is_exception', 'validity_type', 'justification'],
            $keys,
            'Fachliche Feldreihenfolge stabil, target_position_id dedupliziert und leeres valid_until ausgeblendet'
        );

        $byKey = $this->indexByKey($resultDe->fields);
        $this->assertSame('Anwendung / System (CI)', $byKey['ci_id']->label, 'CI-Label korrekt');
        $this->assertSame('SAP S/4HANA Finance (CI-0022)', $byKey['ci_id']->value, 'CI-ID 22 auf Name + Nummer aufgelöst');
        $this->assertSame('Gewünschte Berechtigung', $byKey['entitlement_id']->label, 'Berechtigungs-Label korrekt');
        $this->assertSame('SAP FI-CO Buchhaltung (SAP_FICO_WRITE)', $byKey['entitlement_id']->value, 'Entitlement-ID 7 auf Name + Kennung aufgelöst');
        $this->assertSame('Empfängertyp', $byKey['recipient_type']->label, 'Empfängertyp-Label lokalisiert (kein Roh-Key recipient_type)');
        $this->assertSame('Organisatorische Stelle (Standard)', $byKey['recipient_type']->value, 'recipient_type=position lokalisiert');
        $this->assertSame('Berechtigungsempfänger (Stelle)', $byKey['target_position']->label, 'Stellen-Label lokalisiert');
        $this->assertSame('Financial Controller & Business Analyst (POS-FIN-CTRL)', $byKey['target_position']->value, 'Stellenname korrekt');
        $this->assertSame('Sonderberechtigung (Ausnahme)', $byKey['is_exception']->label, 'is_exception-Label lokalisiert');
        $this->assertSame('Nein', $byKey['is_exception']->value, 'is_exception=false als Nein');
        $this->assertSame('Gültigkeitsdauer', $byKey['validity_type']->label, 'Gültigkeitsdauer-Label korrekt');
        $this->assertSame('Dauerhaft (Unbefristet)', $byKey['validity_type']->value, 'validity_type=permanent lokalisiert');
        $this->assertSame('Begründung des Zugriffs', $byKey['justification']->label, 'Begründungs-Label korrekt');
        $this->assertTrue($byKey['justification']->isMultiline, 'Begründung als mehrzeilig markiert');
        $this->assert(!isset($byKey['target_position_id']), 'Redundante target_position_id wird nicht doppelt angezeigt');
        $this->assert(!isset($byKey['valid_until']), 'Leeres valid_until wird nicht als leere Kachel gerendert');

        // Englische Lokalisierung prüfen
        $resultEn = $formatter->formatForTicket($ticket, $catalogItem, [], 'en');
        $byKeyEn = $this->indexByKey($resultEn->fields);
        $this->assertSame('Recipient Type', $byKeyEn['recipient_type']->label, 'EN Label für recipient_type');
        $this->assertSame('Organizational Position (Standard)', $byKeyEn['recipient_type']->value, 'EN Wert für position');
        $this->assertSame('Permanent (Unlimited)', $byKeyEn['validity_type']->value, 'EN Wert für permanent');
        $this->assertSame('No', $byKeyEn['is_exception']->value, 'EN Wert für false');
    }

    private function testIrmUserExceptionAccessRequestWithTemporaryDate(): void
    {
        $ticket = $this->createTicket(
            ticketNumber:    'IRM#2026-12-23-0002',
            catalogItemId:   99,
            catalogItemName: 'Berechtigung anfordern',
            customFields:    [
                'recipient_type'          => 'user',
                'ci_id'                   => 22,
                'entitlement_id'          => 7,
                'target_user_id'          => 15,
                'target_user'             => 'Erika Musterfrau',
                'validity_type'           => 'temporary',
                'valid_until'             => '2027-03-31',
                'justification'           => 'Projektunterstützung Q1',
                'is_exception'            => true,
                'exception_justification' => 'Vertretung während Elternzeit',
            ],
        );

        $formatter = new TicketCustomFieldFormatterService(
            cmdbRepository: $this->createStubCmdbRepo(),
            irmRepository:  $this->createStubIrmRepo(),
            userRepository: $this->createStubUserRepo(),
        );

        $resDe = $formatter->formatForTicket($ticket, $this->createIrmAccessCatalogItem(), [], 'de');
        $byKeyDe = $this->indexByKey($resDe->fields);

        $this->assertSame('Einzelperson (Sonderrecht / Ausnahme)', $byKeyDe['recipient_type']->value, 'recipient_type=user lokalisiert');
        $this->assertSame('Berechtigungsempfänger (Person)', $byKeyDe['target_user']->label, 'Personen-Label statt veraltetem (Benutzer-ID)');
        $this->assertSame('Erika Musterfrau (emusterfrau)', $byKeyDe['target_user']->value, 'target_user über UserRepository mit Username aufgelöst');
        $this->assert(!isset($byKeyDe['target_user_id']), 'Redundante target_user_id wird nicht doppelt angezeigt');
        $this->assertSame('Ja', $byKeyDe['is_exception']->value, 'is_exception=true als Ja');
        $this->assertSame('Befristet bis Stichtag', $byKeyDe['validity_type']->value, 'validity_type=temporary lokalisiert');
        $this->assertSame('31.03.2027', $byKeyDe['valid_until']->value, 'valid_until im deutschen Datumsformat ohne Zeitzonen-Versatz');
        $this->assertSame('Ausnahmebegründung (Sonderrecht)', $byKeyDe['exception_justification']->label, 'Ausnahmebegründung korrekt beschriftet');
        $this->assertSame('Vertretung während Elternzeit', $byKeyDe['exception_justification']->value, 'Ausnahmebegründung korrekt befüllt');
        $this->assertTrue($byKeyDe['exception_justification']->isMultiline, 'Ausnahmebegründung als mehrzeilig markiert');

        $resEn = $formatter->formatForTicket($ticket, $this->createIrmAccessCatalogItem(), [], 'en');
        $byKeyEn = $this->indexByKey($resEn->fields);
        $this->assertSame('2027-03-31', $byKeyEn['valid_until']->value, 'EN Datumsformat YYYY-MM-DD');
        $this->assertSame('Entitlement Recipient (User)', $byKeyEn['target_user']->label, 'EN Personen-Label');
    }

    private function testIrmProvisioningManualAndEscalatedLegacyPayload(): void
    {
        // Exaktes Szenario 2 aus dem Bugreport (Bestandsticket ohne catalog_item_id und ohne Snapshot-Namen)
        $ticket = $this->createTicket(
            ticketNumber:    'IRM#2026-12-23-0003',
            catalogItemId:   null,
            catalogItemName: null,
            customFields:    [
                'ci_id'                      => 22,
                'action'                     => 'grant',
                'irm_queue_item_id'          => 46,
                'escalated_from_failed'      => true,
                'original_provisioning_type' => 'ldap_group',
            ],
        );

        $linkedAssets = [
            new TicketAssetLink(
                id:         1,
                ticketId:   $ticket->id,
                ciId:       22,
                ciNumber:   'CI-0022',
                ciName:     'SAP S/4HANA Finance',
                ciType:     'application',
                ciStatus:   'active',
                impactType: 'affected',
                createdAt:  $this->now,
            ),
        ];

        $formatter = new TicketCustomFieldFormatterService(
            cmdbRepository: null,
            irmRepository:  $this->createStubIrmRepo(),
            userRepository: $this->createStubUserRepo(),
        );

        $resDe = $formatter->formatForTicket($ticket, null, $linkedAssets, 'de');
        $this->assertSame('IRM-Bereitstellungsauftrag', $resDe->contextLabel, 'Kontextlabel für katalogloses IRM-Bereitstellungsticket gesetzt');

        $byKey = $this->indexByKey($resDe->fields);
        $this->assertSame('Aktion', $byKey['action']->label, 'action lokalisiert');
        $this->assertSame('Berechtigung vergeben', $byKey['action']->value, 'grant auf IrmQueueAction::GRANT->label() aufgelöst');
        $this->assertSame('Anwendung / System (CI)', $byKey['ci_id']->label, 'ci_id lokalisiert');
        $this->assertSame('SAP S/4HANA Finance (CI-0022)', $byKey['ci_id']->value, 'CI über linkedAssets ohne Extra-Query aufgelöst');
        $this->assertSame('Berechtigung', $byKey['entitlement_name']->label, 'Berechtigung aus Queue-Job angereichert');
        $this->assertSame('SAP FI-CO Buchhaltung (SAP_FICO_WRITE)', $byKey['entitlement_name']->value, 'Berechtigungsname aus Queue-Job #46');
        $this->assertSame('Berechtigungsempfänger (Person)', $byKey['target_user']->label, 'Empfänger aus Queue-Job angereichert');
        $this->assertSame('Erika Musterfrau (erika@example.com)', $byKey['target_user']->value, 'Empfängername + E-Mail aus Queue-Job #46');
        $this->assertSame('Zielsystem-Kennung / Rolle', $byKey['provisioning_target']->label, 'Zielkennung aus Queue-Job angereichert');
        $this->assertSame('CN=SG_SAP_FICO,OU=Groups,DC=example,DC=local', $byKey['provisioning_target']->value, 'LDAP-DN aus Queue-Job #46');
        $this->assertSame('Bereitstellungsauftrag (Warteschlange)', $byKey['irm_queue_item_id']->label, 'Queue-ID-Label lokalisiert');
        $this->assertSame('#46', $byKey['irm_queue_item_id']->value, 'Queue-ID als #46 formatiert');
        $this->assertSame('Aus fehlgeschlagenem Auftrag eskaliert', $byKey['escalated_from_failed']->label, 'Eskalations-Label lokalisiert');
        $this->assertSame('Ja', $byKey['escalated_from_failed']->value, 'Eskalation als Ja');
        $this->assertSame('Ursprüngliche Bereitstellungsart', $byKey['original_provisioning_type']->label, 'Provisionierungsart-Label lokalisiert');
        $this->assertSame('LDAP / Active Directory Gruppe', $byKey['original_provisioning_type']->value, 'ldap_group auf Enum-Label aufgelöst');

        // Englische Übersetzung prüfen
        $resEn = $formatter->formatForTicket($ticket, null, $linkedAssets, 'en');
        $this->assertSame('IRM Provisioning Task', $resEn->contextLabel, 'EN Kontextlabel');
        $byKeyEn = $this->indexByKey($resEn->fields);
        $this->assertSame('Grant Entitlement', $byKeyEn['action']->value, 'EN Aktionslabel');
        $this->assertSame('LDAP / Active Directory Group', $byKeyEn['original_provisioning_type']->value, 'EN Provisionierungsart');
    }

    private function testIrmProvisioningFallbackWithoutQueueLookup(): void
    {
        $ticket = $this->createTicket(
            ticketNumber:    'IRM#2026-12-23-0004',
            catalogItemId:   null,
            catalogItemName: null,
            customFields:    [
                'ci_id'                      => 999,
                'action'                     => 'revoke',
                'irm_queue_item_id'          => 888,
                'escalated_from_failed'      => true,
                'original_provisioning_type' => 'webhook',
            ],
        );

        // Ohne Repositories -> Graceful Degradation auf Fallbacks ohne Exception
        $formatter = new TicketCustomFieldFormatterService();
        $res = $formatter->formatForTicket($ticket, null, [], 'de');
        $byKey = $this->indexByKey($res->fields);

        $this->assertSame('Berechtigung entziehen', $byKey['action']->value, 'revoke korrekt lokalisiert');
        $this->assertSame('CI #999', $byKey['ci_id']->value, 'CI-Fallback bei fehlendem Lookup');
        $this->assertSame('#888', $byKey['irm_queue_item_id']->value, 'Queue-ID-Referenz');
        $this->assertSame('REST Webhook / Externe Schnittstelle', $byKey['original_provisioning_type']->value, 'webhook korrekt lokalisiert');
        $this->assert(!isset($byKey['entitlement_name']), 'Nicht auflösbare Zusatzfelder erzeugen keine Leer-Kacheln');
    }

    private function testIrmCertificationRevocationPayload(): void
    {
        $ticket = $this->createTicket(
            ticketNumber:    'IRM#2026-12-23-0005',
            catalogItemId:   null,
            catalogItemName: null,
            customFields:    [
                'campaign_id'  => 10,
                'cert_item_id' => 77,
                'delta_status' => 'unauthorized',
                'ci_id'        => 22,
            ],
        );

        $formatter = new TicketCustomFieldFormatterService(
            cmdbRepository: $this->createStubCmdbRepo(),
            irmRepository:  $this->createStubIrmRepo(),
            userRepository: $this->createStubUserRepo(),
        );

        $res = $formatter->formatForTicket($ticket, null, [], 'de');
        $this->assertSame('IRM-Rezertifizierung – Soll-Ist-Entzug', $res->contextLabel, 'Kontextlabel für Rezertifizierungs-Ticket');
        $byKey = $this->indexByKey($res->fields);

        $this->assertSame('SAP S/4HANA Finance (CI-0022)', $byKey['ci_id']->value, 'CI aufgelöst');
        $this->assertSame('Jahresprüfung SAP Q4 (#10)', $byKey['campaign_id']->value, 'Kampagnenname aufgelöst');
        $this->assertSame('Unberechtigt / Wildwuchs (Ist ohne Soll)', $byKey['delta_status']->value, 'Delta-Status über Enum lokalisiert');
        $this->assertSame('Erika Musterfrau (erika@example.com)', $byKey['target_user']->value, 'Benutzer aus Cert-Item angereichert');
        $this->assertSame('SAP FI-CO Buchhaltung (SAP_FICO_WRITE)', $byKey['entitlement_name']->value, 'Berechtigung aus Cert-Item angereichert');
        $this->assertSame('#77', $byKey['cert_item_id']->value, 'Prüfungseintrag-ID formatiert');
    }

    private function testGenericCatalogRequestWithCmdbCiAndDate(): void
    {
        $catalogItem = new ServiceCatalogItem(
            id:               12,
            slug:             'vpn-access',
            name:             'VPN-Zugang',
            category:         'Netzwerk',
            description:      'VPN-Zugang beantragen',
            formSchema:       [
                ['name' => 'target_system', 'label' => 'Zielsystem', 'type' => 'cmdb_ci', 'required' => true],
                ['name' => 'valid_from', 'label' => 'Gültig ab', 'type' => 'date', 'required' => true],
                ['name' => 'valid_until', 'label' => 'Gültig bis (optional)', 'type' => 'date', 'required' => false],
                ['name' => 'needs_mfa', 'label' => 'Hardware-Token benötigt', 'type' => 'boolean', 'required' => false],
                ['name' => 'notes', 'label' => 'Bemerkungen', 'type' => 'textarea', 'required' => false],
            ],
            defaultImpact:    Impact::LOW,
            defaultUrgency:   Urgency::MEDIUM,
            defaultPriority:  Priority::P3_MEDIUM,
            requiresApproval: true,
            isActive:         true,
            createdAt:        $this->now,
            updatedAt:        $this->now,
        );

        // Bewusst gemischte Schlüsselreihenfolge (wie MySQL JSON)
        $ticket = $this->createTicket(
            ticketNumber:    'REQ#2026-12-23-0010',
            catalogItemId:   12,
            catalogItemName: 'VPN-Zugang',
            customFields:    [
                'notes'         => "Zeile 1\nZeile 2",
                'needs_mfa'     => true,
                'valid_from'    => '2026-12-24',
                'valid_until'   => null,
                'target_system' => 22,
            ],
        );

        $formatter = new TicketCustomFieldFormatterService(
            cmdbRepository: $this->createStubCmdbRepo(),
        );
        $res = $formatter->formatForTicket($ticket, $catalogItem, [], 'de');

        $this->assertSame('VPN-Zugang', $res->contextLabel, 'Katalog-Name erhalten');
        $this->assertSame(
            ['target_system', 'valid_from', 'needs_mfa', 'notes'],
            array_map(static fn($f) => $f->key, $res->fields),
            'Schema-Reihenfolge eingehalten und leeres optionales Datum ausgeblendet'
        );

        $byKey = $this->indexByKey($res->fields);
        $this->assertSame('Zielsystem', $byKey['target_system']->label, 'Benutzerdefiniertes Schema-Label erhalten');
        $this->assertSame('SAP S/4HANA Finance (CI-0022)', $byKey['target_system']->value, 'cmdb_ci-Feld auch bei regulären Katalog-Tickets aufgelöst');
        $this->assertSame('24.12.2026', $byKey['valid_from']->value, 'Datum lokalisiert formatiert');
        $this->assertSame('Ja', $byKey['needs_mfa']->value, 'Boolean formatiert');
        $this->assertTrue($byKey['notes']->isMultiline, 'Textarea als mehrzeilig markiert');
    }

    private function testIrmServicesPersistCleanSnapshotsAndOmitEmptyValidUntil(): void
    {
        $insertedTickets = [];
        $ticketRepo = new class($this->pdo, $insertedTickets, $this->createIrmAccessCatalogItem()) extends TicketRepository {
            public function __construct(PDO $pdo, public array &$inserted, private ServiceCatalogItem $cat)
            {
                parent::__construct($pdo);
            }
            public function findCatalogItemBySlug(string $slug): ?ServiceCatalogItem { return $this->cat; }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, string $category,
                TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority,
                ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1,
                ?int $affectedCiId = null, ?int $problemId = null
            ): int {
                $id = count($this->inserted) + 1;
                $this->inserted[$id] = $customFields;
                return $id;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return 'IRM#2026-12-23-0099'; }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $cmdbRepo = $this->createStubCmdbRepo();
        $irmRepo  = $this->createStubIrmRepo();
        $userRepo = $this->createStubUserRepo();
        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        // 1. Stellen-Antrag (permanent) -> darf kein leeres valid_until speichern, speichert aber Snapshots
        $irmService->requestEntitlement(new RequestEntitlementDto(
            requesterId:      15,
            targetUserId:     null,
            ciId:             22,
            entitlementId:    7,
            validityType:     'permanent',
            validUntil:       null,
            justification:    'Erforderlich für das Controlling-Team',
            targetPositionId: 7,
            recipientType:    'position',
        ));

        $posCf = $insertedTickets[1] ?? [];
        $this->assert(!array_key_exists('valid_until', $posCf), 'Dauerhafter Stellen-Antrag speichert kein null-valid_until');
        $this->assertSame(7, $posCf['target_position_id'] ?? null, 'Maschinenlesbare target_position_id bleibt für onTicketApproved erhalten');
        $this->assertSame(7, $posCf['entitlement_id'] ?? null, 'Maschinenlesbare entitlement_id bleibt für onTicketApproved erhalten');
        $this->assertSame('SAP S/4HANA Finance (CI-0022)', $posCf['ci_name'] ?? null, 'CI-Snapshot gespeichert');
        $this->assertSame('SAP FI-CO Buchhaltung (SAP_FICO_WRITE)', $posCf['entitlement_name'] ?? null, 'Berechtigungs-Snapshot gespeichert');

        // 2. Manueller Bereitstellungsauftrag nach Eskalation
        $provService = new IrmProvisioningService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
            cmdbRepository:   $cmdbRepo,
        );
        $provService->convertFailedJobToManual(46, 1, '127.0.0.1', 'Test');

        $provCf = $insertedTickets[2] ?? [];
        $this->assertSame(46, $provCf['irm_queue_item_id'] ?? null, 'Queue-Item-ID erhalten');
        $this->assertSame('grant', $provCf['action'] ?? null, 'Action erhalten');
        $this->assertSame('SAP S/4HANA Finance', $provCf['ci_name'] ?? null, 'CI-Name im Bereitstellungsticket gespeichert');
        $this->assertSame('SAP FI-CO Buchhaltung (SAP_FICO_WRITE)', $provCf['entitlement_name'] ?? null, 'Berechtigung im Bereitstellungsticket gespeichert');
        $this->assertSame('Erika Musterfrau (erika@example.com)', $provCf['target_user'] ?? null, 'Empfänger im Bereitstellungsticket gespeichert');
        $this->assertSame('CN=SG_SAP_FICO,OU=Groups,DC=example,DC=local', $provCf['provisioning_target'] ?? null, 'Zielkennung im Bereitstellungsticket gespeichert');
        $this->assertSame(true, $provCf['escalated_from_failed'] ?? null, 'Eskalations-Flag erhalten');
        $this->assertSame('ldap_group', $provCf['original_provisioning_type'] ?? null, 'Ursprüngliche Bereitstellungsart erhalten');

        // 3. Soll-Ist Entzugsticket
        $irmService->decideCertificationItem(new DecideCertificationItemDto(
            campaignId: 10,
            itemId:     77,
            reviewerId: 2,
            decision:   IrmDecision::REVOKED,
            comment:    'Nicht im Sollkonzept enthalten',
        ));
        $certCf = $insertedTickets[3] ?? [];
        $this->assertSame(10, $certCf['campaign_id'] ?? null, 'campaign_id erhalten');
        $this->assertSame('Jahresprüfung SAP Q4', $certCf['campaign_name'] ?? null, 'campaign_name als Snapshot gespeichert');
        $this->assertSame('SAP S/4HANA Finance (CI-0022)', $certCf['ci_name'] ?? null, 'ci_name als Snapshot gespeichert');
    }

    private function testShowViewRenderingAndXssEscaping(): void
    {
        $prevLocale = LocaleContext::current();
        LocaleContext::set('de');

        try {
            $ticket = $this->createTicket(
                ticketNumber:    'IRM#2026-12-23-0042',
                catalogItemId:   99,
                catalogItemName: 'Berechtigung anfordern',
                customFields:    [
                    'ci_id'              => 22,
                    'valid_until'        => null,
                    'is_exception'       => false,
                    'justification'      => "Benötigt für <script>alert(1)</script>\nMonatsabschluss",
                    'validity_type'      => 'permanent',
                    'entitlement_id'     => 7,
                    'recipient_type'     => 'position',
                    'target_position'    => 'Financial Controller & Business Analyst (POS-FIN-CTRL)',
                    'target_position_id' => 7,
                ],
            );

            $formatter = new TicketCustomFieldFormatterService(
                cmdbRepository: $this->createStubCmdbRepo(),
                irmRepository:  $this->createStubIrmRepo(),
                userRepository: $this->createStubUserRepo(),
            );
            $formatted = $formatter->formatForTicket($ticket, $this->createIrmAccessCatalogItem(), [], 'de');

            $html = $this->renderShowView([
                'ticket'                => $ticket,
                'catalogItem'           => $this->createIrmAccessCatalogItem(),
                'formattedCustomFields' => $formatted,
            ]);

            $this->assert(str_contains($html, 'Validierte Vorlagen-Zusatzfelder'), 'Abschnitts-Überschrift gerendert');
            $this->assert(str_contains($html, '(Berechtigung anfordern)'), 'Katalog-Kontext gerendert');
            $this->assert(str_contains($html, 'SAP S/4HANA Finance (CI-0022)'), 'Aufgelöster CI-Name im HTML');
            $this->assert(str_contains($html, 'SAP FI-CO Buchhaltung (SAP_FICO_WRITE)'), 'Aufgelöste Berechtigung im HTML');
            $this->assert(str_contains($html, 'Organisatorische Stelle (Standard)'), 'Lokalisierter Empfängertyp im HTML');
            $this->assert(str_contains($html, 'Dauerhaft (Unbefristet)'), 'Lokalisierte Gültigkeitsdauer im HTML');
            $this->assert(str_contains($html, 'custom-field-item-wide'), 'Mehrzeilige Begründung nutzt Vollbreiten-Klasse');
            $this->assert(!str_contains($html, '<script>alert(1)</script>'), 'XSS-Payload im Begründungstext sicher escaped');
            $this->assert(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Escaped Text im HTML enthalten');
            $this->assert(!str_contains($html, '>recipient_type<'), 'Kein Roh-Key recipient_type im HTML');
            $this->assert(!str_contains($html, '>target_position_id<'), 'Kein Roh-Key target_position_id im HTML');
            $this->assert(!str_contains($html, '>is_exception<'), 'Kein Roh-Key is_exception im HTML');
            $this->assert(!str_contains($html, '>Befristet bis (Stichtag)<'), 'Leeres valid_until wird im HTML nicht gerendert');

            // Zweite View-Prüfung: Manueller Bereitstellungsauftrag (ohne Katalog-Eintrag)
            $provTicket = $this->createTicket(
                ticketNumber:    'IRM#2026-12-23-0043',
                catalogItemId:   null,
                catalogItemName: null,
                customFields:    [
                    'ci_id'                      => 22,
                    'action'                     => 'grant',
                    'irm_queue_item_id'          => 46,
                    'escalated_from_failed'      => true,
                    'original_provisioning_type' => 'ldap_group',
                ],
            );
            $provFormatted = $formatter->formatForTicket($provTicket, null, [], 'de');
            $provHtml = $this->renderShowView([
                'ticket'                => $provTicket,
                'catalogItem'           => null,
                'formattedCustomFields' => $provFormatted,
            ]);

            $this->assert(str_contains($provHtml, '(IRM-Bereitstellungsauftrag)'), 'Provisioning-Kontextlabel im HTML');
            $this->assert(str_contains($provHtml, 'Berechtigung vergeben'), 'Lokalisierte Aktion im HTML');
            $this->assert(str_contains($provHtml, 'LDAP / Active Directory Gruppe'), 'Lokalisierte Bereitstellungsart im HTML');
            $this->assert(str_contains($provHtml, '#46'), 'Formatierte Queue-ID im HTML');
            $this->assert(!str_contains($provHtml, '>ci_id<'), 'Kein Roh-Key ci_id im Provisioning-HTML');
            $this->assert(!str_contains($provHtml, '>irm_queue_item_id<'), 'Kein Roh-Key irm_queue_item_id im Provisioning-HTML');
            $this->assert(!str_contains($provHtml, '>escalated_from_failed<'), 'Kein Roh-Key escalated_from_failed im Provisioning-HTML');
            $this->assert(!str_contains($provHtml, '>original_provisioning_type<'), 'Kein Roh-Key original_provisioning_type im Provisioning-HTML');
            $this->assert(!str_contains($provHtml, '>ldap_group<'), 'Kein Roh-Wert ldap_group im Provisioning-HTML');
        } finally {
            LocaleContext::set($prevLocale);
        }
    }

    // =========================================================================
    // Hilfsmethoden & Stubs
    // =========================================================================

    /**
     * @param array<string, mixed>|null $customFields
     */
    private function createTicket(
        string $ticketNumber,
        ?int $catalogItemId,
        ?string $catalogItemName,
        ?array $customFields,
    ): Ticket {
        return new Ticket(
            id:                  42,
            ticketNumber:        $ticketNumber,
            type:                TicketType::SERVICE_REQUEST,
            catalogItemId:       $catalogItemId,
            catalogItemName:     $catalogItemName,
            requesterId:         15,
            requesterName:       'Erika Musterfrau',
            requesterDepartment: 'Finanzen',
            assignedAgentId:     2,
            assignedAgentName:   'Max Agent',
            masterTicketId:      null,
            title:               'IRM Test-Ticket',
            description:         'Testbeschreibung',
            category:            'Zugriff & Identität',
            status:              TicketStatus::NEW,
            impact:              Impact::LOW,
            urgency:             Urgency::MEDIUM,
            priority:            Priority::P3_MEDIUM,
            customFields:        $customFields,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $this->now,
            updatedAt:           $this->now,
        );
    }

    private function createIrmAccessCatalogItem(): ServiceCatalogItem
    {
        return new ServiceCatalogItem(
            id:               99,
            slug:             'irm-access-request',
            name:             'Berechtigung anfordern',
            category:         'Zugriff & Identität',
            description:      'Standardisierter Berechtigungsantrag',
            formSchema:       [
                ['name' => 'ci_id', 'label' => 'Anwendung / System (CI)', 'type' => 'cmdb_ci', 'required' => true],
                ['name' => 'entitlement_id', 'label' => 'Gewünschte Berechtigung', 'type' => 'number', 'required' => true],
                ['name' => 'target_user_id', 'label' => 'Berechtigungsempfänger (Benutzer-ID)', 'type' => 'number', 'required' => true],
                ['name' => 'validity_type', 'label' => 'Gültigkeitsdauer', 'type' => 'select', 'required' => true, 'options' => ['permanent', 'temporary']],
                ['name' => 'valid_until', 'label' => 'Befristet bis (Stichtag)', 'type' => 'date', 'required' => false],
                ['name' => 'justification', 'label' => 'Begründung des Zugriffs', 'type' => 'textarea', 'required' => true],
            ],
            defaultImpact:    Impact::LOW,
            defaultUrgency:   Urgency::MEDIUM,
            defaultPriority:  Priority::P3_MEDIUM,
            requiresApproval: true,
            isActive:         true,
            createdAt:        $this->now,
            updatedAt:        $this->now,
        );
    }

    private function createStubCmdbRepo(): CmdbRepository
    {
        $ci = new ConfigurationItem(
            id:              22,
            ciNumber:        'CI-0022',
            name:            'SAP S/4HANA Finance',
            type:            CiType::SOFTWARE,
            status:          CiStatus::OPERATIONAL,
            ownerId:         2,
            ownerName:       'Max Agent',
            location:        'RZ1',
            ipAddress:       null,
            attributes:      null,
            createdAt:       $this->now,
            updatedAt:       $this->now,
            businessOwnerId: 2,
            accessManagerId: 2,
        );

        return new class($this->pdo, $ci) extends CmdbRepository {
            public function __construct(PDO $pdo, private ConfigurationItem $ci) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $id === 22 ? $this->ci : null; }
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int { return 1; }
            public function insertApproval(
                int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug,
                \App\Enums\ApprovalStatus $status = \App\Enums\ApprovalStatus::PENDING,
                string $approverSource = 'role', ?int $deputyUserId = null,
                ?int $positionId = null, ?int $customGroupId = null, ?string $ldapGroupName = null
            ): int {
                return 1;
            }
        };
    }

    private function createStubIrmRepo(): IrmRepository
    {
        $now = $this->now;
        $ent = new IrmEntitlement(
            id:                  7,
            ciId:                22,
            name:                'SAP FI-CO Buchhaltung',
            identifier:          'SAP_FICO_WRITE',
            description:         'Buchungsrechte',
            riskLevel:           IrmRiskLevel::MEDIUM,
            isAutoProvisionable: true,
            provisioningType:    IrmProvisioningType::LDAP_GROUP,
            provisioningTarget:  'CN=SG_SAP_FICO,OU=Groups,DC=example,DC=local',
            isActive:            true,
            createdAt:           $now,
            updatedAt:           $now,
            ciName:              'SAP S/4HANA Finance',
        );
        $pos = new OrgPosition(
            id:                   7,
            name:                 'Financial Controller & Business Analyst',
            code:                 'POS-FIN-CTRL',
            description:          null,
            department:           'Finanzen',
            supervisorPositionId: null,
            isActive:             true,
            createdAt:            $now,
            updatedAt:            $now,
        );
        $queueItem = new IrmProvisioningQueueItem(
            id:                    46,
            userEntitlementId:     701,
            action:                IrmQueueAction::GRANT,
            status:                IrmQueueStatus::FAILED,
            attempts:              3,
            errorMessage:          'LDAP-Verbindung abgelehnt',
            scheduledAt:           $now,
            processedAt:           $now,
            createdAt:             $now,
            userId:                15,
            userName:              'Erika Musterfrau',
            userEmail:             'erika@example.com',
            entitlementName:       'SAP FI-CO Buchhaltung',
            entitlementIdentifier: 'SAP_FICO_WRITE',
            provisioningType:      IrmProvisioningType::LDAP_GROUP,
            provisioningTarget:    'CN=SG_SAP_FICO,OU=Groups,DC=example,DC=local',
            ciId:                  22,
            ciName:                'SAP S/4HANA Finance',
            accessManagerId:       2,
        );
        $campaign = new IrmCertificationCampaign(
            id:           10,
            name:         'Jahresprüfung SAP Q4',
            ciId:         22,
            reviewerId:   2,
            deadline:     '2026-12-31',
            status:       IrmCampaignStatus::ACTIVE,
            createdAt:    $now,
            ciName:       'SAP S/4HANA Finance',
            campaignType: IrmCampaignType::SOLL_IST,
        );
        $certItem = new IrmCertificationItem(
            id:                    77,
            campaignId:            10,
            userEntitlementId:     null,
            decision:              IrmDecision::PENDING,
            comment:               null,
            decidedAt:             null,
            decidedBy:             null,
            userId:                15,
            userName:              'Erika Musterfrau',
            userEmail:             'erika@example.com',
            entitlementName:       'SAP FI-CO Buchhaltung',
            entitlementIdentifier: 'SAP_FICO_WRITE',
            deltaStatus:           IrmDeltaStatus::UNAUTHORIZED,
        );

        return new class($this->pdo, $ent, $pos, $queueItem, $campaign, $certItem) extends IrmRepository {
            public function __construct(
                PDO $pdo,
                private IrmEntitlement $ent,
                private OrgPosition $pos,
                private IrmProvisioningQueueItem $queueItem,
                private IrmCertificationCampaign $campaign,
                private IrmCertificationItem $certItem,
            ) {
                parent::__construct($pdo);
            }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $id === 7 ? $this->ent : null; }
            public function findPositionById(int $id): ?OrgPosition { return $id === 7 ? $this->pos : null; }
            public function findEntitlementIdsForPosition(int $positionId): array { return []; }
            public function findPendingPositionEntitlementIds(int $positionId): array { return []; }
            public function findSupervisorUserForPosition(int $positionId): ?User { return null; }
            public function findSupervisorUserForUser(int $userId): ?User { return null; }
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array { return []; }
            public function findQueueItemById(int $id): ?IrmProvisioningQueueItem { return $id === 46 ? $this->queueItem : null; }
            public function linkManualTicketToQueueItem(int $queueItemId, int $ticketId): void {}
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage, ?DateTimeImmutable $processedAt = null): void {}
            public function updateUserEntitlementStatus(int $userEntitlementId, IrmEntitlementStatus $status): void {}
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $id === 10 ? $this->campaign : null; }
            public function findCertificationItemById(int $itemId): ?IrmCertificationItem { return $itemId === 77 ? $this->certItem : null; }
            public function decideCertificationItem(int $itemId, IrmDecision $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $decidedAt, bool $isOverride = false): void {}
            public function checkAndUpdateCampaignCompletion(int $campaignId): void {}
        };
    }

    private function createStubUserRepo(): UserRepository
    {
        $user = new User(
            id:                  15,
            roleId:              5,
            role:                UserRole::REQUESTER,
            roleName:            'Melder',
            username:            'emusterfrau',
            email:               'erika@example.com',
            passwordHash:        '',
            firstName:           'Erika',
            lastName:            'Musterfrau',
            department:          'Finanzen',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $this->now,
            updatedAt:           $this->now,
        );

        return new class($this->pdo, $user) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 15 ? $this->user : null; }
        };
    }

    /**
     * @param list<\App\DTOs\FormattedCustomFieldDto> $fields
     * @return array<string, \App\DTOs\FormattedCustomFieldDto>
     */
    private function indexByKey(array $fields): array
    {
        $map = [];
        foreach ($fields as $f) {
            $map[$f->key] = $f;
        }
        return $map;
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderShowView(array $vars): string
    {
        $defaults = [
            'catalogItem'          => null,
            'formattedCustomFields'=> null,
            'comments'             => [],
            'attachments'          => [],
            'allowedNextStatuses'  => [],
            'assignableStaff'      => [],
            'currentRole'          => UserRole::AGENT,
            'serviceCenters'       => [],
            'slaMetrics'           => null,
            'slaPauses'            => [],
            'subtasks'             => [],
            'approvals'            => [],
            'workflowSteps'        => [],
            'isWorkflowBlocked'    => false,
            'childTickets'         => [],
            'linkedAssets'         => [],
            'availableCis'         => [],
            'impacts'              => Impact::cases(),
            'urgencies'            => Urgency::cases(),
            'linkedBroadcasts'     => [],
            'activeBroadcasts'     => [],
            'senderContext'        => null,
            'emailsByCommentId'    => [],
            'threadEmails'         => [],
            'initialInboundEmail'  => null,
            'cannedResponses'      => [],
            'availableMacros'      => [],
            'aiAvailability'       => [
                'allowed'  => false,
                'summary'  => false,
                'reply'    => false,
                'triage'   => false,
                'kb_draft' => false,
            ],
            'hasStaffCenterAccess' => true,
            'canViewAuditTrail'    => false,
            'ticketAuditLogs'      => [],
            'canLeadTicketCenter'  => false,
        ];

        $data = array_merge($defaults, $vars);
        extract($data, EXTR_SKIP);

        ob_start();
        require dirname(__DIR__, 2) . '/views/tickets/show.php';
        return (string) ob_get_clean();
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new \RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assert($condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = var_export($expected, true);
            $actStr = var_export($actual, true);
            throw new \RuntimeException("Assertion fehlgeschlagen ({$message}): Erwartet {$expStr}, erhalten {$actStr}");
        }
    }
}
