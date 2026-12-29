<?php
declare(strict_types=1);

namespace Database\Seeds;

use PDO;

/**
 * ServiceAnker IRM Seeder (Feature 014: Identity & Rights Management)
 *
 * Idempotenter Seeder für alle Bereiche des IRM:
 * 1. Organisatorische Stellen (Hierarchie & disziplinarische Vorgesetzte)
 * 2. Mitarbeiter-Stellenzuordnungen (Primär- & Sekundärstellen/Vertretungen)
 * 3. CMDB CIs mit IRM-Rollen (Fachverantwortlicher / Business Owner & Berechtigungsmanager)
 * 4. Berechtigungen / Entitlements (unterschiedliche Risikostufen, LDAP- & Ticket-Bereitstellung)
 * 5. Sollkonzept (Stellen-Berechtigungsmatrix)
 * 6. Ist-Berechtigungen (stellenbasiert & befristete Sonderrechte / Exceptions)
 * 7. Dual-Mode Provisionierungs-Queue (completed, pending [LDAP & manuell], failed mit Error-Log)
 * 8. Rezertifizierungs-Kampagnen & Items (Access Reviews: aktiv & abgeschlossen)
 */
final class IrmSeeder
{
    /**
     * Führt das Seeding aller IRM-Bereiche idempotent durch.
     *
     * @param PDO $pdo
     * @param (callable(string): void)|null $logger
     * @param string $locale Zielsprache der Initialdaten ('de' oder 'en', Standard: 'de')
     * @return array<string, int>
     */
    public static function run(PDO $pdo, ?callable $logger = null, string $locale = 'de'): array
    {
        $candidateLocale = strtolower(trim($locale));
        $isValidLocale = class_exists(\App\Core\LocaleRegistry::class)
            ? \App\Core\LocaleRegistry::isValidCode($candidateLocale)
            : (preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $candidateLocale) === 1);
        $effectiveLocale = ($isValidLocale && in_array($candidateLocale, ['de', 'en'], true))
            ? $candidateLocale
            : 'de';
        $isEn = ($effectiveLocale === 'en');

        $log = $logger ?? static function (string $msg): void {
            echo $msg . PHP_EOL;
        };

        $stats = [
            'positions'             => 0,
            'user_positions'        => 0,
            'cis_updated'           => 0,
            'entitlements'          => 0,
            'position_entitlements' => 0,
            'user_entitlements'     => 0,
            'queue_items'           => 0,
            'campaigns'             => 0,
            'campaign_items'        => 0,
            'target_templates'      => 0,
            'target_snapshots'      => 0,
        ];

        // --------------------------------------------------------------------
        // 0. Vorbedingungen: Bestehende Benutzer laden
        // --------------------------------------------------------------------
        $userMap = $pdo->query("SELECT `username`, `id` FROM `users`")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (empty($userMap)) {
            $log($isEn
                ? "  [WARNING] No users found in 'users'. Aborting IRM seeding."
                : "  [WARNUNG] Keine Benutzer in 'users' gefunden. Breche IRM-Seeding ab.");
            return $stats;
        }

        $adminId     = isset($userMap['admin']) ? (int) $userMap['admin'] : (int) reset($userMap);
        $teamleadId  = isset($userMap['teamlead']) ? (int) $userMap['teamlead'] : $adminId;
        $agentId     = isset($userMap['agent']) ? (int) $userMap['agent'] : $adminId;
        $approverId  = isset($userMap['approver']) ? (int) $userMap['approver'] : $adminId;
        $requesterId = isset($userMap['requester']) ? (int) $userMap['requester'] : $adminId;
        $revisorId   = isset($userMap['revisor']) ? (int) $userMap['revisor'] : $adminId;

        // --------------------------------------------------------------------
        // 1. Organisatorische Stellen (org_positions)
        // --------------------------------------------------------------------
        $positionsData = $isEn ? [
            [
                'code'        => 'POS-EXEC-CIO',
                'name'        => 'Chief Information Officer (CIO)',
                'department'  => 'IT Governance & Platform',
                'description' => 'Overall leadership of the IT organization, IT strategy, and information security.',
                'supervisor'  => null,
            ],
            [
                'code'        => 'POS-IT-LEAD',
                'name'        => 'IT Service Desk & Support Team Lead',
                'department'  => 'IT Service Desk (Tier 1/2)',
                'description' => 'Functional and disciplinary leadership of the IT Service Desk and Incident Management.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
            [
                'code'        => 'POS-IT-AGENT',
                'name'        => 'IT Service Desk Specialist (Tier 1/2)',
                'department'  => 'IT Service Desk (Tier 1/2)',
                'description' => 'Handling service requests, incident tickets, and access provisioning orders.',
                'supervisor'  => 'POS-IT-LEAD',
            ],
            [
                'code'        => 'POS-IT-ADMIN',
                'name'        => 'Senior Systems & Cloud Administrator',
                'department'  => 'IT Infrastructure & Platform',
                'description' => 'Administration of identity services, directory services, virtualization, and server infrastructure.',
                'supervisor'  => 'POS-IT-LEAD',
            ],
            [
                'code'        => 'POS-FIN-HEAD',
                'name'        => 'Head of Finance & Controlling',
                'department'  => 'Finance & Accounting',
                'description' => 'Responsibility for general ledger accounting, payment operations, monthly closings, and internal control guidelines.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
            [
                'code'        => 'POS-FIN-ACC',
                'name'        => 'Senior Financial Accountant',
                'department'  => 'Finance & Accounting',
                'description' => 'Journal entry posting, general ledger account reconciliation, and accounts payable/receivable management.',
                'supervisor'  => 'POS-FIN-HEAD',
            ],
            [
                'code'        => 'POS-FIN-CTRL',
                'name'        => 'Financial Controller & Business Analyst',
                'department'  => 'Finance & Accounting',
                'description' => 'Cost center reporting, budget tracking, variance analysis, and financial forecasting.',
                'supervisor'  => 'POS-FIN-HEAD',
            ],
            [
                'code'        => 'POS-HR-HEAD',
                'name'        => 'Head of People & Culture (HR Lead)',
                'department'  => 'Human Resources',
                'description' => 'Overall responsibility for human resources management, employment contracts, and people operations.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
            [
                'code'        => 'POS-HR-BP',
                'name'        => 'HR Business Partner & Talent Manager',
                'department'  => 'Human Resources',
                'description' => 'Managing the employee lifecycle (Joiner/Mover/Leaver) and personnel administration.',
                'supervisor'  => 'POS-HR-HEAD',
            ],
            [
                'code'        => 'POS-REV-AUD',
                'name'        => 'IT Compliance & Internal Auditor',
                'department'  => 'Internal Audit & Compliance',
                'description' => 'Independent review of access entitlements, SOX/TISAX/ISO 27001 audits, and compliance audit reports.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
        ] : [
            [
                'code'        => 'POS-EXEC-CIO',
                'name'        => 'Chief Information Officer (CIO)',
                'department'  => 'IT-Governance & Platform',
                'description' => 'Gesamtleitung der IT-Organisation, IT-Strategie und Informationssicherheit.',
                'supervisor'  => null,
            ],
            [
                'code'        => 'POS-IT-LEAD',
                'name'        => 'Teamleiter IT Service Desk & Support',
                'department'  => 'IT Service Desk (1st/2nd Level)',
                'description' => 'Fachliche und disziplinarische Leitung des IT Service Desk und Incident Management.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
            [
                'code'        => 'POS-IT-AGENT',
                'name'        => 'IT Service Desk Specialist (1st/2nd Level)',
                'department'  => 'IT Service Desk (1st/2nd Level)',
                'description' => 'Bearbeitung von Service Requests, Störungsmeldungen und Berechtigungsaufträgen.',
                'supervisor'  => 'POS-IT-LEAD',
            ],
            [
                'code'        => 'POS-IT-ADMIN',
                'name'        => 'Senior System- & Cloud-Administrator',
                'department'  => 'IT-Infrastruktur & Platform',
                'description' => 'Administration von Identitätsdiensten, Verzeichnisdiensten, Virtualisierung und Server-Infrastruktur.',
                'supervisor'  => 'POS-IT-LEAD',
            ],
            [
                'code'        => 'POS-FIN-HEAD',
                'name'        => 'Leitung Finanzbuchhaltung & Controlling',
                'department'  => 'Finanzbuchhaltung',
                'description' => 'Verantwortung für Hauptbuchhaltung, Zahlungsverkehr, Monatsabschlüsse und IKS-Richtlinien.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
            [
                'code'        => 'POS-FIN-ACC',
                'name'        => 'Senior Financial Accountant (Hauptbuchhalter)',
                'department'  => 'Finanzbuchhaltung',
                'description' => 'Erfassung von Buchungsbelegen, Abstimmung von Sachkonten und Debitoren/Kreditoren-Pflege.',
                'supervisor'  => 'POS-FIN-HEAD',
            ],
            [
                'code'        => 'POS-FIN-CTRL',
                'name'        => 'Financial Controller & Business Analyst',
                'department'  => 'Finanzbuchhaltung',
                'description' => 'Kostenstellen-Reporting, Budgetkontrolle, Abweichungsanalysen und Forecasts.',
                'supervisor'  => 'POS-FIN-HEAD',
            ],
            [
                'code'        => 'POS-HR-HEAD',
                'name'        => 'Head of People & Culture (HR-Leitung)',
                'department'  => 'Human Resources',
                'description' => 'Gesamtverantwortung für Personalmanagement, Arbeitsverträge und People Operations.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
            [
                'code'        => 'POS-HR-BP',
                'name'        => 'HR Business Partner & Talent Manager',
                'department'  => 'Human Resources',
                'description' => 'Betreuung des Mitarbeiter-Lebenszyklus (Joiner/Mover/Leaver) und Personalverwaltung.',
                'supervisor'  => 'POS-HR-HEAD',
            ],
            [
                'code'        => 'POS-REV-AUD',
                'name'        => 'IT-Compliance & Internal Auditor',
                'department'  => 'Internal Audit & Compliance',
                'description' => 'Unabhängige Prüfung von Zugriffsberechtigungen, SOX/TISAX/ISO 27001-Audits und Revisionsberichten.',
                'supervisor'  => 'POS-EXEC-CIO',
            ],
        ];

        // 1a. Stellen anlegen / sicherstellen
        $stmtFindPos = $pdo->prepare("SELECT `id` FROM `org_positions` WHERE `code` = :code LIMIT 1");
        $stmtInsertPos = $pdo->prepare("
            INSERT INTO `org_positions` (`name`, `code`, `description`, `department`, `supervisor_position_id`, `is_active`, `created_at`)
            VALUES (:name, :code, :description, :department, NULL, 1, CURRENT_TIMESTAMP)
        ");

        $posMap = [];
        foreach ($positionsData as $p) {
            $stmtFindPos->execute([':code' => $p['code']]);
            $existingId = $stmtFindPos->fetchColumn();

            if ($existingId !== false && $existingId !== null) {
                $posMap[$p['code']] = (int) $existingId;
            } else {
                $stmtInsertPos->execute([
                    ':name'        => $p['name'],
                    ':code'        => $p['code'],
                    ':description' => $p['description'],
                    ':department'  => $p['department'],
                ]);
                $posMap[$p['code']] = (int) $pdo->lastInsertId();
                $stats['positions']++;
            }
        }

        // 1b. Vorgesetzten-Beziehungen (supervisor_position_id) aktualisieren
        $stmtUpdateSup = $pdo->prepare("
            UPDATE `org_positions`
            SET `supervisor_position_id` = :sup_id
            WHERE `id` = :pos_id
        ");
        foreach ($positionsData as $p) {
            $posId = $posMap[$p['code']] ?? null;
            $supId = $p['supervisor'] !== null && isset($posMap[$p['supervisor']]) ? $posMap[$p['supervisor']] : null;
            if ($posId !== null) {
                $stmtUpdateSup->execute([
                    ':sup_id' => $supId,
                    ':pos_id' => $posId,
                ]);
            }
        }
        $log($isEn
            ? "  [OK] " . count($posMap) . " organizational positions synchronized (hierarchy linked)."
            : "  [OK] " . count($posMap) . " organisatorische Stellen synchronisiert (Hierarchie verknüpft).");

        // --------------------------------------------------------------------
        // 2. Mitarbeiter-Stellenzuordnungen (user_positions)
        // --------------------------------------------------------------------
        $userPosAssignments = [
            // Admin: Leitender Systemadministrator
            [
                'user_id'     => $adminId,
                'pos_code'    => 'POS-IT-ADMIN',
                'is_primary'  => 1,
                'valid_from'  => '2025-01-01',
                'valid_until' => null,
            ],
            // Teamlead: Teamleiter IT Service Desk
            [
                'user_id'     => $teamleadId,
                'pos_code'    => 'POS-IT-LEAD',
                'is_primary'  => 1,
                'valid_from'  => '2025-01-01',
                'valid_until' => null,
            ],
            // Agent: IT Support Specialist
            [
                'user_id'     => $agentId,
                'pos_code'    => 'POS-IT-AGENT',
                'is_primary'  => 1,
                'valid_from'  => '2025-01-01',
                'valid_until' => null,
            ],
            // Approver: Leitung Finanzbuchhaltung
            [
                'user_id'     => $approverId,
                'pos_code'    => 'POS-FIN-HEAD',
                'is_primary'  => 1,
                'valid_from'  => '2025-01-01',
                'valid_until' => null,
            ],
            // Requester: Senior Accountant (Primärstelle)
            [
                'user_id'     => $requesterId,
                'pos_code'    => 'POS-FIN-ACC',
                'is_primary'  => 1,
                'valid_from'  => '2025-01-01',
                'valid_until' => null,
            ],
            // Requester: Vertretungsfunktion als Financial Controller (Sekundärstelle)
            [
                'user_id'     => $requesterId,
                'pos_code'    => 'POS-FIN-CTRL',
                'is_primary'  => 0,
                'valid_from'  => '2026-06-01',
                'valid_until' => '2026-12-31',
            ],
            // Revisor: Compliance Auditor
            [
                'user_id'     => $revisorId,
                'pos_code'    => 'POS-REV-AUD',
                'is_primary'  => 1,
                'valid_from'  => '2025-01-01',
                'valid_until' => null,
            ],
        ];

        $stmtCheckUserPos = $pdo->prepare("
            SELECT `id` FROM `user_positions`
            WHERE `user_id` = :uid AND `position_id` = :pid AND `valid_from` = :vfrom
            LIMIT 1
        ");
        $stmtInsertUserPos = $pdo->prepare("
            INSERT INTO `user_positions` (`user_id`, `position_id`, `is_primary`, `valid_from`, `valid_until`, `created_at`)
            VALUES (:uid, :pid, :is_prim, :vfrom, :vuntil, CURRENT_TIMESTAMP)
        ");

        foreach ($userPosAssignments as $upa) {
            $pid = $posMap[$upa['pos_code']] ?? null;
            if ($pid === null) {
                continue;
            }
            $stmtCheckUserPos->execute([
                ':uid'   => $upa['user_id'],
                ':pid'   => $pid,
                ':vfrom' => $upa['valid_from'],
            ]);
            if (!$stmtCheckUserPos->fetchColumn()) {
                $stmtInsertUserPos->execute([
                    ':uid'    => $upa['user_id'],
                    ':pid'    => $pid,
                    ':is_prim'=> $upa['is_primary'],
                    ':vfrom'  => $upa['valid_from'],
                    ':vuntil' => $upa['valid_until'],
                ]);
                $stats['user_positions']++;
            }
        }
        $log($isEn
            ? "  [OK] " . count($userPosAssignments) . " employee position assignments verified/updated."
            : "  [OK] " . count($userPosAssignments) . " Mitarbeiter-Stellenzuordnungen geprüft/aktualisiert.");

        // --------------------------------------------------------------------
        // 3. CMDB CIs mit IRM-Verantwortlichkeiten (Fach- & Berechtigungsmanager)
        // --------------------------------------------------------------------
        $ciDefinitions = [
            [
                'ci_number'                    => 'CI-APP-SAP',
                'name'                         => 'SAP S/4HANA Enterprise ERP',
                'type'                         => 'software',
                'status'                       => 'operational',
                'owner_id'                     => $approverId,
                'business_owner_id'            => $approverId,
                'access_manager_id'            => $agentId,
                'business_owner_position_id'   => $posMap['POS-FIN-HEAD'] ?? null,
                'technical_owner_position_id'  => $posMap['POS-IT-ADMIN'] ?? null,
                'access_manager_position_id'   => $posMap['POS-IT-AGENT'] ?? null,
                'location'                     => 'Cloud / AWS Frankfurt',
                'ip_address'                   => '10.200.10.50',
                'attributes'                   => json_encode(['version' => '2023 FPS02', 'database' => 'SAP HANA 2.0 SPS07']),
            ],
            [
                'ci_number'                    => 'CI-DIR-AD',
                'name'                         => 'Active Directory Enterprise Domain Controller',
                'type'                         => 'server',
                'status'                       => 'operational',
                'owner_id'                     => $adminId,
                'business_owner_id'            => $teamleadId,
                'access_manager_id'            => $adminId,
                'business_owner_position_id'   => $posMap['POS-IT-LEAD'] ?? null,
                'technical_owner_position_id'  => $posMap['POS-IT-ADMIN'] ?? null,
                'access_manager_position_id'   => $posMap['POS-IT-ADMIN'] ?? null,
                'location'                     => $isEn ? 'DC-Frankfurt-1 / Rack 02' : 'RZ-Frankfurt-1 / Rack 02',
                'ip_address'                   => '10.100.0.5',
                'attributes'                   => json_encode(['os' => 'Windows Server 2022 Datacenter', 'domain' => 'serviceanker.local']),
            ],
            [
                'ci_number'                    => 'CI-APP-JIRA',
                'name'                         => 'Atlassian Jira & Confluence Suite',
                'type'                         => 'cloud_service',
                'status'                       => 'operational',
                'owner_id'                     => $teamleadId,
                'business_owner_id'            => $teamleadId,
                'access_manager_id'            => $agentId,
                'business_owner_position_id'   => $posMap['POS-IT-LEAD'] ?? null,
                'technical_owner_position_id'  => $posMap['POS-IT-LEAD'] ?? null,
                'access_manager_position_id'   => $posMap['POS-IT-AGENT'] ?? null,
                'location'                     => 'Atlassian Cloud EU',
                'ip_address'                   => null,
                'attributes'                   => json_encode(['edition' => 'Enterprise Cloud', 'sso' => 'SAML 2.0 Azure AD']),
            ],
            [
                'ci_number'                    => 'CI-APP-HR',
                'name'                         => 'Personio HR Core & Payroll Cloud',
                'type'                         => 'cloud_service',
                'status'                       => 'operational',
                'owner_id'                     => $approverId,
                'business_owner_id'            => $approverId,
                'access_manager_id'            => $agentId,
                'business_owner_position_id'   => $posMap['POS-HR-HEAD'] ?? null,
                'technical_owner_position_id'  => $posMap['POS-IT-ADMIN'] ?? null,
                'access_manager_position_id'   => $posMap['POS-IT-AGENT'] ?? null,
                'location'                     => 'Personio Cloud Frankfurt',
                'ip_address'                   => null,
                'attributes'                   => json_encode(['modules' => ['Core', 'Payroll', 'Time', 'Recruiting']]),
            ],
        ];

        $stmtFindCi = $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :num LIMIT 1");
        $stmtInsertCi = $pdo->prepare("
            INSERT INTO `configuration_items` (
                `ci_number`, `name`, `type`, `status`, `owner_id`, `business_owner_id`, `access_manager_id`,
                `business_owner_position_id`, `technical_owner_position_id`, `access_manager_position_id`,
                `location`, `ip_address`, `attributes`, `created_at`
            ) VALUES (
                :ci_number, :name, :type, :status, :owner_id, :business_owner_id, :access_manager_id,
                :business_owner_position_id, :technical_owner_position_id, :access_manager_position_id,
                :location, :ip_address, :attributes, CURRENT_TIMESTAMP
            )
        ");
        $stmtUpdateCiRoles = $pdo->prepare("
            UPDATE `configuration_items`
            SET `business_owner_id` = :bo,
                `access_manager_id` = :am,
                `business_owner_position_id` = :bo_pos,
                `technical_owner_position_id` = :to_pos,
                `access_manager_position_id` = :am_pos
            WHERE `id` = :id
        ");

        $ciMap = [];
        foreach ($ciDefinitions as $ci) {
            $stmtFindCi->execute([':num' => $ci['ci_number']]);
            $existingCiId = $stmtFindCi->fetchColumn();

            if ($existingCiId !== false && $existingCiId !== null) {
                $ciId = (int) $existingCiId;
                $stmtUpdateCiRoles->execute([
                    ':bo'     => $ci['business_owner_id'],
                    ':am'     => $ci['access_manager_id'],
                    ':bo_pos' => $ci['business_owner_position_id'],
                    ':to_pos' => $ci['technical_owner_position_id'],
                    ':am_pos' => $ci['access_manager_position_id'],
                    ':id'     => $ciId,
                ]);
                $ciMap[$ci['ci_number']] = $ciId;
                $stats['cis_updated']++;
            } else {
                $stmtInsertCi->execute([
                    ':ci_number'                   => $ci['ci_number'],
                    ':name'                        => $ci['name'],
                    ':type'                        => $ci['type'],
                    ':status'                      => $ci['status'],
                    ':owner_id'                    => $ci['owner_id'],
                    ':business_owner_id'           => $ci['business_owner_id'],
                    ':access_manager_id'           => $ci['access_manager_id'],
                    ':business_owner_position_id'  => $ci['business_owner_position_id'],
                    ':technical_owner_position_id' => $ci['technical_owner_position_id'],
                    ':access_manager_position_id'  => $ci['access_manager_position_id'],
                    ':location'                    => $ci['location'],
                    ':ip_address'                  => $ci['ip_address'],
                    ':attributes'                  => $ci['attributes'],
                ]);
                $ciId = (int) $pdo->lastInsertId();
                $ciMap[$ci['ci_number']] = $ciId;
                $stats['cis_updated']++;
            }
        }

        // Bestehende Kern-CIs aus DatabaseSeeder ebenfalls mit Rollen & organisatorischen Stellen ausstatten
        $existingCiUpdates = [
            [
                'ci_number' => 'CI-SRV-001',
                'bo'        => $approverId,
                'am'        => $agentId,
                'bo_pos'    => $posMap['POS-FIN-HEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-AGENT'] ?? null,
            ],
            [
                'ci_number' => 'CI-SRV-002',
                'bo'        => $adminId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-EXEC-CIO'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-SRV-003',
                'bo'        => $adminId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-EXEC-CIO'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-SRV-004',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-SRV-005',
                'bo'        => $adminId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-EXEC-CIO'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-SRV-099',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-DB-001',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-DB-002',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-DB-003',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-NET-001',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-NET-002',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-NET-003',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-GW-001',
                'bo'        => $teamleadId,
                'am'        => $agentId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-AGENT'] ?? null,
            ],
            [
                'ci_number' => 'CI-SW-001',
                'bo'        => $approverId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-FIN-HEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-SW-002',
                'bo'        => $teamleadId,
                'am'        => $agentId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-AGENT'] ?? null,
            ],
            [
                'ci_number' => 'CI-SW-003',
                'bo'        => $teamleadId,
                'am'        => $agentId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-AGENT'] ?? null,
            ],
            [
                'ci_number' => 'CI-CLD-001',
                'bo'        => $adminId,
                'am'        => $agentId,
                'bo_pos'    => $posMap['POS-EXEC-CIO'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-AGENT'] ?? null,
            ],
            [
                'ci_number' => 'CI-CLD-002',
                'bo'        => $adminId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-EXEC-CIO'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
            [
                'ci_number' => 'CI-WKS-001',
                'bo'        => $approverId,
                'am'        => $agentId,
                'bo_pos'    => $posMap['POS-FIN-HEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-AGENT'] ?? null,
                'am_pos'    => $posMap['POS-IT-AGENT'] ?? null,
            ],
            [
                'ci_number' => 'CI-WKS-002',
                'bo'        => $teamleadId,
                'am'        => $adminId,
                'bo_pos'    => $posMap['POS-IT-LEAD'] ?? null,
                'to_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
                'am_pos'    => $posMap['POS-IT-ADMIN'] ?? null,
            ],
        ];

        $stmtUpdateExistingCis = $pdo->prepare("
            UPDATE `configuration_items`
            SET `business_owner_id` = :bo,
                `access_manager_id` = :am,
                `business_owner_position_id` = :bo_pos,
                `technical_owner_position_id` = :to_pos,
                `access_manager_position_id` = :am_pos
            WHERE `ci_number` = :num
        ");

        foreach ($existingCiUpdates as $ecu) {
            $stmtUpdateExistingCis->execute([
                ':bo'     => $ecu['bo'],
                ':am'     => $ecu['am'],
                ':bo_pos' => $ecu['bo_pos'],
                ':to_pos' => $ecu['to_pos'],
                ':am_pos' => $ecu['am_pos'],
                ':num'    => $ecu['ci_number'],
            ]);
        }

        $log($isEn
            ? "  [OK] CIs linked with business owners, access managers, and organizational positions."
            : "  [OK] CIs mit Fachverantwortlichen, Berechtigungsmanagern & organisatorischen Stellen verknüpft.");

        // --------------------------------------------------------------------
        // 4. Berechtigungen / Entitlements (irm_entitlements)
        // --------------------------------------------------------------------
        $entitlementsData = $isEn ? [
            // SAP S/4HANA Entitlements
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP General Ledger Posting Access (GL Posting)',
                'identifier'   => 'SAP_FI_GL_POST',
                'description'  => 'Allows creating and posting journal entries and general ledger transactions in module FI-GL.',
                'risk_level'   => 'high',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Financial Data Read-Only Access (Display Only)',
                'identifier'   => 'SAP_FI_DISPLAY',
                'description'  => 'Audit-proof read-only access to charts of accounts, balance carryforwards, and financial reports.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_SAP_FI_Display,OU=SAP,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Payment Release (Dual Control)',
                'identifier'   => 'SAP_PAYMENT_RELEASE',
                'description'  => 'Critical entitlement for final approval and release of SEPA and international wire transfers.',
                'risk_level'   => 'critical',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Cost Center Reporting & Analytics',
                'identifier'   => 'SAP_COST_CENTER_REP',
                'description'  => 'Access to plan/actual comparisons, overhead allocations, and profit center metrics.',
                'risk_level'   => 'medium',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_SAP_CO_Reporting,OU=SAP,DC=serviceanker,DC=local',
            ],

            // Active Directory Entitlements
            [
                'ci_number'    => 'CI-DIR-AD',
                'name'         => 'Active Directory Standard Domain User',
                'identifier'   => 'AD_STANDARD_USER',
                'description'  => 'Standard domain user account for Windows logins, file shares, and corporate email.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=Domain Users,CN=Users,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-DIR-AD',
                'name'         => 'Cisco AnyConnect SSL-VPN Remote Access',
                'identifier'   => 'AD_VPN_ACCESS',
                'description'  => 'Entitlement for encrypted remote dial-in to the corporate network with MFA.',
                'risk_level'   => 'medium',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_VPN_Users,OU=Security,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-DIR-AD',
                'name'         => 'Tier-1 Infrastructure & Server Administrators',
                'identifier'   => 'AD_SERVER_ADMINS',
                'description'  => 'Privileged administrative access rights to core servers and hypervisor hosts.',
                'risk_level'   => 'critical',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],

            // Jira & Confluence Entitlements
            [
                'ci_number'    => 'CI-APP-JIRA',
                'name'         => 'Jira & Confluence Standard Collaborator',
                'identifier'   => 'JIRA_STANDARD_ACCESS',
                'description'  => 'Standard license for creating and editing tasks, epics, and wiki pages.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_Jira_Users,OU=Atlassian,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-APP-JIRA',
                'name'         => 'Jira Project & Workflow Administrator',
                'identifier'   => 'JIRA_PROJECT_ADMIN',
                'description'  => 'Configuration permissions for board filters, automation rules, and project roles.',
                'risk_level'   => 'medium',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],

            // Personio HR Entitlements
            [
                'ci_number'    => 'CI-APP-HR',
                'name'         => 'Personio Employee Self-Service',
                'identifier'   => 'HR_EMPLOYEE_SELF',
                'description'  => 'Self-service portal for personal time tracking, sick leave notifications, and PTO requests.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_HR_SelfService,OU=HR,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-APP-HR',
                'name'         => 'Personio Payroll & Personnel Records Specialist',
                'identifier'   => 'HR_PAYROLL_OFFICER',
                'description'  => 'Access to confidential payroll statements, bank details, and employee contracts.',
                'risk_level'   => 'high',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],
        ] : [
            // SAP S/4HANA Entitlements
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Hauptbuch-Buchungsberechtigung (GL Posting)',
                'identifier'   => 'SAP_FI_GL_POST',
                'description'  => 'Erlaubt das Erfassen und Buchen von Journalbelegen und Hauptbuchtransaktionen im Modul FI-GL.',
                'risk_level'   => 'high',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Finanzdaten Lesezugriff (Display Only)',
                'identifier'   => 'SAP_FI_DISPLAY',
                'description'  => 'Revisionssicherer Lesezugriff auf Kontenpläne, Saldenvorträge und Bilanzberichte.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_SAP_FI_Display,OU=SAP,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Zahlungsfreigabe (Dual-Control Vier-Augen-Prinzip)',
                'identifier'   => 'SAP_PAYMENT_RELEASE',
                'description'  => 'Kritische Berechtigung zur endgültigen Freigabe von SEPA-/Auslandsüberweisungen.',
                'risk_level'   => 'critical',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],
            [
                'ci_number'    => 'CI-APP-SAP',
                'name'         => 'SAP Kostenstellenberichte & Analytics',
                'identifier'   => 'SAP_COST_CENTER_REP',
                'description'  => 'Einsicht in Soll-/Ist-Vergleiche, Gemeinkosten-Verrechnungen und Profitcenter-Kennzahlen.',
                'risk_level'   => 'medium',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_SAP_CO_Reporting,OU=SAP,DC=serviceanker,DC=local',
            ],

            // Active Directory Entitlements
            [
                'ci_number'    => 'CI-DIR-AD',
                'name'         => 'Active Directory Standard Domain User',
                'identifier'   => 'AD_STANDARD_USER',
                'description'  => 'Standard-Domänenbenutzerkonto für Windows-Logins, Dateiablagen und E-Mail.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=Domain Users,CN=Users,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-DIR-AD',
                'name'         => 'Cisco AnyConnect SSL-VPN Fernzugriff',
                'identifier'   => 'AD_VPN_ACCESS',
                'description'  => 'Berechtigung zur verschlüsselten Remote-Einwahl ins Firmennetzwerk mit MFA.',
                'risk_level'   => 'medium',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_VPN_Users,OU=Security,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-DIR-AD',
                'name'         => 'Tier-1 Infrastructure & Server Administrators',
                'identifier'   => 'AD_SERVER_ADMINS',
                'description'  => 'Privilegierte administrative Zugriffsrechte auf Core-Server und Hypervisor-Hosts.',
                'risk_level'   => 'critical',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],

            // Jira & Confluence Entitlements
            [
                'ci_number'    => 'CI-APP-JIRA',
                'name'         => 'Jira & Confluence Standard Collaborator',
                'identifier'   => 'JIRA_STANDARD_ACCESS',
                'description'  => 'Standardlizenz zur Erstellung und Bearbeitung von Aufgaben, Epics und Wiki-Artikeln.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_Jira_Users,OU=Atlassian,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-APP-JIRA',
                'name'         => 'Jira Projekt- & Workflow-Administrator',
                'identifier'   => 'JIRA_PROJECT_ADMIN',
                'description'  => 'Konfigurationsrechte für Board-Filter, Automation-Rules und Projektrollen.',
                'risk_level'   => 'medium',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],

            // Personio HR Entitlements
            [
                'ci_number'    => 'CI-APP-HR',
                'name'         => 'Personio Mitarbeiter-Self-Service',
                'identifier'   => 'HR_EMPLOYEE_SELF',
                'description'  => 'Self-Service Portal für persönliche Zeiterfassung, Krankmeldungen und Urlaubsanträge.',
                'risk_level'   => 'low',
                'is_auto'      => 1,
                'prov_type'    => 'ldap_group',
                'prov_target'  => 'CN=GRP_HR_SelfService,OU=HR,DC=serviceanker,DC=local',
            ],
            [
                'ci_number'    => 'CI-APP-HR',
                'name'         => 'Personio Gehalts- & Personalakten-Bearbeiter',
                'identifier'   => 'HR_PAYROLL_OFFICER',
                'description'  => 'Zugriff auf vertrauliche Entgeltabrechnungen, Bankverbindungen und Mitarbeiterverträge.',
                'risk_level'   => 'high',
                'is_auto'      => 0,
                'prov_type'    => 'manual_ticket',
                'prov_target'  => null,
            ],
        ];

        $stmtFindEnt = $pdo->prepare("SELECT `id` FROM `irm_entitlements` WHERE `ci_id` = :ci_id AND `identifier` = :ident LIMIT 1");
        $stmtInsertEnt = $pdo->prepare("
            INSERT INTO `irm_entitlements` (
                `ci_id`, `name`, `identifier`, `description`, `risk_level`,
                `is_auto_provisionable`, `provisioning_type`, `provisioning_target`, `is_active`, `created_at`
            ) VALUES (
                :ci_id, :name, :identifier, :description, :risk_level,
                :is_auto, :prov_type, :prov_target, 1, CURRENT_TIMESTAMP
            )
        ");

        $entMap = [];
        foreach ($entitlementsData as $ent) {
            $ciId = $ciMap[$ent['ci_number']] ?? null;
            if ($ciId === null) {
                continue;
            }
            $stmtFindEnt->execute([
                ':ci_id' => $ciId,
                ':ident' => $ent['identifier'],
            ]);
            $existingEntId = $stmtFindEnt->fetchColumn();

            if ($existingEntId !== false && $existingEntId !== null) {
                $entMap[$ent['identifier']] = (int) $existingEntId;
            } else {
                $stmtInsertEnt->execute([
                    ':ci_id'       => $ciId,
                    ':name'        => $ent['name'],
                    ':identifier'  => $ent['identifier'],
                    ':description' => $ent['description'],
                    ':risk_level'  => $ent['risk_level'],
                    ':is_auto'     => $ent['is_auto'],
                    ':prov_type'   => $ent['prov_type'],
                    ':prov_target' => $ent['prov_target'],
                ]);
                $entId = (int) $pdo->lastInsertId();
                $entMap[$ent['identifier']] = $entId;
                $stats['entitlements']++;
            }
        }
        $log($isEn
            ? "  [OK] " . count($entMap) . " entitlements synchronized on CIs."
            : "  [OK] " . count($entMap) . " Berechtigungen/Entitlements an den CIs synchronisiert.");

        // --------------------------------------------------------------------
        // 5. Sollkonzept: Stellen-Berechtigungsmatrix (irm_position_entitlements)
        // --------------------------------------------------------------------
        $targetMatrix = [
            'POS-FIN-ACC' => [
                'SAP_FI_DISPLAY',
                'SAP_FI_GL_POST',
                'SAP_COST_CENTER_REP',
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'JIRA_STANDARD_ACCESS',
                'HR_EMPLOYEE_SELF',
            ],
            'POS-FIN-HEAD' => [
                'SAP_FI_DISPLAY',
                'SAP_FI_GL_POST',
                'SAP_PAYMENT_RELEASE',
                'SAP_COST_CENTER_REP',
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'JIRA_STANDARD_ACCESS',
                'HR_EMPLOYEE_SELF',
            ],
            'POS-FIN-CTRL' => [
                'SAP_FI_DISPLAY',
                'SAP_COST_CENTER_REP',
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'JIRA_STANDARD_ACCESS',
                'HR_EMPLOYEE_SELF',
            ],
            'POS-IT-AGENT' => [
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'JIRA_STANDARD_ACCESS',
                'JIRA_PROJECT_ADMIN',
                'HR_EMPLOYEE_SELF',
            ],
            'POS-IT-ADMIN' => [
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'AD_SERVER_ADMINS',
                'JIRA_STANDARD_ACCESS',
                'JIRA_PROJECT_ADMIN',
                'HR_EMPLOYEE_SELF',
            ],
            'POS-REV-AUD' => [
                'SAP_FI_DISPLAY',
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'HR_EMPLOYEE_SELF',
            ],
            'POS-HR-BP' => [
                'HR_EMPLOYEE_SELF',
                'HR_PAYROLL_OFFICER',
                'AD_STANDARD_USER',
                'AD_VPN_ACCESS',
                'JIRA_STANDARD_ACCESS',
            ],
        ];

        $stmtCheckPosEnt = $pdo->prepare("
            SELECT `id` FROM `irm_position_entitlements`
            WHERE `position_id` = :pid AND `entitlement_id` = :eid
            LIMIT 1
        ");
        $stmtInsertPosEnt = $pdo->prepare("
            INSERT INTO `irm_position_entitlements` (`position_id`, `entitlement_id`, `created_at`)
            VALUES (:pid, :eid, CURRENT_TIMESTAMP)
        ");

        $matrixCount = 0;
        foreach ($targetMatrix as $posCode => $entIdents) {
            $posId = $posMap[$posCode] ?? null;
            if ($posId === null) {
                continue;
            }
            foreach ($entIdents as $ident) {
                $entId = $entMap[$ident] ?? null;
                if ($entId === null) {
                    continue;
                }
                $stmtCheckPosEnt->execute([':pid' => $posId, ':eid' => $entId]);
                if (!$stmtCheckPosEnt->fetchColumn()) {
                    $stmtInsertPosEnt->execute([':pid' => $posId, ':eid' => $entId]);
                    $stats['position_entitlements']++;
                }
                $matrixCount++;
            }
        }
        $log($isEn
            ? "  [OK] Target access model synchronized ({$matrixCount} standard entitlement assignments in target matrix)."
            : "  [OK] Sollkonzept synchronisiert ({$matrixCount} Standard-Berechtigungszuordnungen in der Soll-Matrix).");

        // --------------------------------------------------------------------
        // 6. Ist-Berechtigungen (irm_user_entitlements)
        // --------------------------------------------------------------------
        // Referenz auf bestehendes Ticket (falls vorhanden) ermitteln
        $sampleTicketId = $pdo->query("SELECT `id` FROM `tickets` WHERE `ticket_number` = 'SRQ-2026-00002' LIMIT 1")->fetchColumn();
        $sampleTicketId = $sampleTicketId !== false ? (int) $sampleTicketId : null;

        $userEntitlementsData = [
            // Requester (Sabine Musterfrau) - Stellenbasierte Standardrechte aus POS-FIN-ACC
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'SAP_FI_DISPLAY',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-ACC',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-15 days')),
                'last_certified_by'  => $approverId,
            ],
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'SAP_FI_GL_POST',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-ACC',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'AD_STANDARD_USER',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-ACC',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-30 days')),
                'last_certified_by'  => $teamleadId,
            ],
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'HR_EMPLOYEE_SELF',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-ACC',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'JIRA_STANDARD_ACCESS',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-ACC',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],

            // Requester: Direkte Sonderberechtigung (Ausnahme: Befristeter VPN-Zugang)
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'AD_VPN_ACCESS',
                'assignment_type'    => 'direct_exception',
                'source_pos_code'    => null,
                'ticket_id'          => $sampleTicketId,
                'status'             => 'active',
                'valid_from'         => date('Y-m-d'),
                'valid_until'        => date('Y-m-d', strtotime('+90 days')),
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-5 days')),
                'last_certified_by'  => $approverId,
            ],

            // Requester: Beantragte Sonderberechtigung in Bereitstellung (SAP_PAYMENT_RELEASE)
            [
                'user_id'            => $requesterId,
                'ent_ident'          => 'SAP_PAYMENT_RELEASE',
                'assignment_type'    => 'direct_exception',
                'source_pos_code'    => null,
                'ticket_id'          => null,
                'status'             => 'pending_provisioning',
                'valid_from'         => date('Y-m-d'),
                'valid_until'        => date('Y-m-d', strtotime('+30 days')),
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],

            // Approver (Dr. Markus Freigabe) - Vollständige Finanzrechte
            [
                'user_id'            => $approverId,
                'ent_ident'          => 'SAP_PAYMENT_RELEASE',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-HEAD',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-60 days')),
                'last_certified_by'  => $adminId,
            ],
            [
                'user_id'            => $approverId,
                'ent_ident'          => 'AD_STANDARD_USER',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-FIN-HEAD',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],

            // Agent (Alex Support) - Support-Rechte
            [
                'user_id'            => $agentId,
                'ent_ident'          => 'AD_STANDARD_USER',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-IT-AGENT',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],
            [
                'user_id'            => $agentId,
                'ent_ident'          => 'AD_VPN_ACCESS',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-IT-AGENT',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-20 days')),
                'last_certified_by'  => $teamleadId,
            ],
            [
                'user_id'            => $agentId,
                'ent_ident'          => 'JIRA_PROJECT_ADMIN',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-IT-AGENT',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],

            // Admin: Privilegierter Server Admin
            [
                'user_id'            => $adminId,
                'ent_ident'          => 'AD_SERVER_ADMINS',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-IT-ADMIN',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-25 days')),
                'last_certified_by'  => $teamleadId,
            ],

            // Revisor: Revisionsleserecht
            [
                'user_id'            => $revisorId,
                'ent_ident'          => 'SAP_FI_DISPLAY',
                'assignment_type'    => 'position_based',
                'source_pos_code'    => 'POS-REV-AUD',
                'ticket_id'          => null,
                'status'             => 'active',
                'valid_from'         => '2025-01-01',
                'valid_until'        => null,
                'last_certified_at'  => date('Y-m-d H:i:s', strtotime('-15 days')),
                'last_certified_by'  => $approverId,
            ],

            // Teamlead: Veraltetes Sonderrecht (steht zum Entzug an: pending_revocation)
            [
                'user_id'            => $teamleadId,
                'ent_ident'          => 'HR_PAYROLL_OFFICER',
                'assignment_type'    => 'direct_exception',
                'source_pos_code'    => null,
                'ticket_id'          => null,
                'status'             => 'pending_revocation',
                'valid_from'         => '2025-06-01',
                'valid_until'        => date('Y-m-d', strtotime('-5 days')),
                'last_certified_at'  => null,
                'last_certified_by'  => null,
            ],
        ];

        $stmtCheckUserEnt = $pdo->prepare("
            SELECT `id` FROM `irm_user_entitlements`
            WHERE `user_id` = :uid AND `entitlement_id` = :eid AND `assignment_type` = :atype
            LIMIT 1
        ");
        $stmtInsertUserEnt = $pdo->prepare("
            INSERT INTO `irm_user_entitlements` (
                `user_id`, `entitlement_id`, `assignment_type`, `source_position_id`,
                `ticket_id`, `status`, `valid_from`, `valid_until`, `last_certified_at`, `last_certified_by`, `created_at`
            ) VALUES (
                :uid, :eid, :atype, :pos_id,
                :tid, :status, :vfrom, :vuntil, :cert_at, :cert_by, CURRENT_TIMESTAMP
            )
        ");

        $userEntMap = [];
        foreach ($userEntitlementsData as $ue) {
            $entId = $entMap[$ue['ent_ident']] ?? null;
            if ($entId === null) {
                continue;
            }
            $sourcePosId = $ue['source_pos_code'] !== null && isset($posMap[$ue['source_pos_code']])
                ? $posMap[$ue['source_pos_code']]
                : null;

            $stmtCheckUserEnt->execute([
                ':uid'   => $ue['user_id'],
                ':eid'   => $entId,
                ':atype' => $ue['assignment_type'],
            ]);
            $existingId = $stmtCheckUserEnt->fetchColumn();

            if ($existingId !== false && $existingId !== null) {
                $userEntMap[$ue['user_id'] . '_' . $ue['ent_ident']] = (int) $existingId;
            } else {
                $stmtInsertUserEnt->execute([
                    ':uid'     => $ue['user_id'],
                    ':eid'     => $entId,
                    ':atype'   => $ue['assignment_type'],
                    ':pos_id'  => $sourcePosId,
                    ':tid'     => $ue['ticket_id'],
                    ':status'  => $ue['status'],
                    ':vfrom'   => $ue['valid_from'],
                    ':vuntil'  => $ue['valid_until'],
                    ':cert_at' => $ue['last_certified_at'],
                    ':cert_by' => $ue['last_certified_by'],
                ]);
                $newId = (int) $pdo->lastInsertId();
                $userEntMap[$ue['user_id'] . '_' . $ue['ent_ident']] = $newId;
                $stats['user_entitlements']++;
            }
        }
        $log($isEn
            ? "  [OK] " . count($userEntMap) . " actual user entitlements seeded (position-based & direct exceptions)."
            : "  [OK] " . count($userEntMap) . " Ist-Berechtigungen (stellenbasiert & Sonderrechte) eingepflegt.");

        // --------------------------------------------------------------------
        // 7. Provisionierungs-Queue (irm_provisioning_queue)
        // --------------------------------------------------------------------
        // Wir erzeugen repräsentative Queue-Einträge für unterschiedliche Status:
        $queueData = [
            // 1. Bereits erfolgreich verarbeitetes LDAP-Grant
            [
                'key'           => $requesterId . '_AD_STANDARD_USER',
                'action'        => 'grant',
                'status'        => 'completed',
                'attempts'      => 1,
                'error_message' => null,
                'scheduled_at'  => date('Y-m-d H:i:s', strtotime('-1 hour')),
                'processed_at'  => date('Y-m-d H:i:s', strtotime('-55 minutes')),
            ],
            // 2. Offenes LDAP-Grant (wartet auf Worker)
            [
                'key'           => $requesterId . '_AD_VPN_ACCESS',
                'action'        => 'grant',
                'status'        => 'pending',
                'attempts'      => 0,
                'error_message' => null,
                'scheduled_at'  => date('Y-m-d H:i:s', strtotime('-5 minutes')),
                'processed_at'  => null,
            ],
            // 3. Offene manuelle Zuweisung (wartet auf Worker zur Erzeugung des Berechtigungsmanager-Tickets;
            //    'processing' ist strikt ein flüchtiger Worker-Zustand und darf niemals statisch geseedet werden)
            [
                'key'           => $requesterId . '_SAP_PAYMENT_RELEASE',
                'action'        => 'grant',
                'status'        => 'pending',
                'attempts'      => 0,
                'error_message' => null,
                'scheduled_at'  => date('Y-m-d H:i:s', strtotime('-15 minutes')),
                'processed_at'  => null,
            ],
            // 4. Fehlgeschlagener Revoke-Job mit Fehlerprotokoll
            [
                'key'           => $teamleadId . '_HR_PAYROLL_OFFICER',
                'action'        => 'revoke',
                'status'        => 'failed',
                'attempts'      => 3,
                'error_message' => $isEn
                    ? 'LDAP error (Code 49 - Invalid Credentials): Automated entitlement revocation denied.'
                    : 'LDAP-Fehler (Code 49 - Invalid Credentials): Automatische Berechtigungsentziehung verweigert.',
                'scheduled_at'  => date('Y-m-d H:i:s', strtotime('-3 hours')),
                'processed_at'  => date('Y-m-d H:i:s', strtotime('-2 hours')),
            ],
        ];

        $stmtCheckQueue = $pdo->prepare("
            SELECT `id` FROM `irm_provisioning_queue`
            WHERE `user_entitlement_id` = :ueid AND `action` = :act AND `status` = :st
            LIMIT 1
        ");
        $stmtInsertQueue = $pdo->prepare("
            INSERT INTO `irm_provisioning_queue` (
                `user_entitlement_id`, `action`, `status`, `attempts`, `error_message`,
                `scheduled_at`, `processed_at`, `created_at`
            ) VALUES (
                :ueid, :act, :st, :att, :err,
                :sched, :proc, CURRENT_TIMESTAMP
            )
        ");

        foreach ($queueData as $qd) {
            $userEntId = $userEntMap[$qd['key']] ?? null;
            if ($userEntId === null) {
                continue;
            }
            $stmtCheckQueue->execute([
                ':ueid' => $userEntId,
                ':act'  => $qd['action'],
                ':st'   => $qd['status'],
            ]);
            if (!$stmtCheckQueue->fetchColumn()) {
                $stmtInsertQueue->execute([
                    ':ueid'  => $userEntId,
                    ':act'   => $qd['action'],
                    ':st'    => $qd['status'],
                    ':att'   => $qd['attempts'],
                    ':err'   => $qd['error_message'],
                    ':sched' => $qd['scheduled_at'],
                    ':proc'  => $qd['processed_at'],
                ]);
                $stats['queue_items']++;
            }
        }
        $log($isEn
            ? "  [OK] Provisioning queue initialized with sample data (completed, pending [LDAP & manual], failed)."
            : "  [OK] Provisionierungs-Queue mit Beispieldaten initialisiert (completed, pending [LDAP & manuell], failed).");

        // --------------------------------------------------------------------
        // 8. Rezertifizierungs-Kampagnen & Items (Access Reviews)
        // --------------------------------------------------------------------
        $campaignsData = [
            [
                'name'        => $isEn
                    ? 'Q4/2026 Access Review – Financial Systems & SAP ERP'
                    : 'Q4/2026 Access Review – Finanzsysteme & SAP ERP',
                'ci_number'   => 'CI-APP-SAP',
                'reviewer_id' => $approverId,
                'deadline'    => date('Y-m-d', strtotime('+14 days')),
                'status'      => 'active',
                'items'       => [
                    [
                        'key'        => $requesterId . '_SAP_FI_DISPLAY',
                        'decision'   => 'confirmed',
                        'comment'    => $isEn
                            ? 'Regular target entitlement for general ledger accounting confirmed.'
                            : 'Reguläre Sollberechtigung für Hauptbuchhaltung bestätigt.',
                        'decided_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
                        'decided_by' => $approverId,
                    ],
                    [
                        'key'        => $requesterId . '_SAP_FI_GL_POST',
                        'decision'   => 'pending',
                        'comment'    => null,
                        'decided_at' => null,
                        'decided_by' => null,
                    ],
                    [
                        'key'        => $requesterId . '_SAP_PAYMENT_RELEASE',
                        'decision'   => 'pending',
                        'comment'    => null,
                        'decided_at' => null,
                        'decided_by' => null,
                    ],
                    [
                        'key'        => $revisorId . '_SAP_FI_DISPLAY',
                        'decision'   => 'confirmed',
                        'comment'    => $isEn
                            ? 'Read-only access approved for internal audit.'
                            : 'Lesezugriff für interne Revision freigegeben.',
                        'decided_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
                        'decided_by' => $approverId,
                    ],
                ],
            ],
            [
                'name'        => $isEn
                    ? 'Q3/2026 Audit Review – Privileged Active Directory Access'
                    : 'Q3/2026 Audit Review – Privilegierte Active Directory Zugriffe',
                'ci_number'   => 'CI-DIR-AD',
                'reviewer_id' => $teamleadId,
                'deadline'    => date('Y-m-d', strtotime('-20 days')),
                'status'      => 'completed',
                'items'       => [
                    [
                        'key'        => $adminId . '_AD_SERVER_ADMINS',
                        'decision'   => 'confirmed',
                        'comment'    => $isEn
                            ? 'System administrator verified for infrastructure operations.'
                            : 'Systemadministrator für Betriebsführung verifiziert.',
                        'decided_at' => date('Y-m-d H:i:s', strtotime('-25 days')),
                        'decided_by' => $teamleadId,
                    ],
                    [
                        'key'        => $agentId . '_AD_VPN_ACCESS',
                        'decision'   => 'confirmed',
                        'comment'    => $isEn
                            ? 'Business remote access approved for on-call duties.'
                            : 'Dienstlicher Fernzugriff für Bereitschaft genehmigt.',
                        'decided_at' => date('Y-m-d H:i:s', strtotime('-22 days')),
                        'decided_by' => $teamleadId,
                    ],
                    [
                        'key'        => $teamleadId . '_HR_PAYROLL_OFFICER',
                        'decision'   => 'revoked',
                        'comment'    => $isEn
                            ? 'Project completed. Entitlement is being revoked.'
                            : 'Projekt abgeschlossen. Berechtigung wird entzogen.',
                        'decided_at' => date('Y-m-d H:i:s', strtotime('-21 days')),
                        'decided_by' => $teamleadId,
                    ],
                ],
            ],
        ];

        $stmtCheckCamp = $pdo->prepare("SELECT `id` FROM `irm_certification_campaigns` WHERE `name` = :name LIMIT 1");
        $stmtInsertCamp = $pdo->prepare("
            INSERT INTO `irm_certification_campaigns` (`name`, `ci_id`, `reviewer_id`, `deadline`, `status`, `created_at`)
            VALUES (:name, :ci_id, :reviewer_id, :deadline, :status, CURRENT_TIMESTAMP)
        ");

        $stmtCheckCertItem = $pdo->prepare("
            SELECT `id` FROM `irm_certification_items`
            WHERE `campaign_id` = :cid AND `user_entitlement_id` = :ueid
            LIMIT 1
        ");
        $stmtInsertCertItem = $pdo->prepare("
            INSERT INTO `irm_certification_items` (
                `campaign_id`, `user_entitlement_id`, `decision`, `comment`, `decided_at`, `decided_by`
            ) VALUES (
                :cid, :ueid, :dec, :comm, :dec_at, :dec_by
            )
        ");

        foreach ($campaignsData as $c) {
            $ciId = $ciMap[$c['ci_number']] ?? null;
            if ($ciId === null) {
                continue;
            }

            $stmtCheckCamp->execute([':name' => $c['name']]);
            $campId = $stmtCheckCamp->fetchColumn();

            if ($campId === false || $campId === null) {
                $stmtInsertCamp->execute([
                    ':name'        => $c['name'],
                    ':ci_id'       => $ciId,
                    ':reviewer_id' => $c['reviewer_id'],
                    ':deadline'    => $c['deadline'],
                    ':status'      => $c['status'],
                ]);
                $campId = (int) $pdo->lastInsertId();
                $stats['campaigns']++;
            } else {
                $campId = (int) $campId;
            }

            foreach ($c['items'] as $item) {
                $userEntId = $userEntMap[$item['key']] ?? null;
                if ($userEntId === null) {
                    continue;
                }
                $stmtCheckCertItem->execute([
                    ':cid'  => $campId,
                    ':ueid' => $userEntId,
                ]);
                if (!$stmtCheckCertItem->fetchColumn()) {
                    $stmtInsertCertItem->execute([
                        ':cid'    => $campId,
                        ':ueid'   => $userEntId,
                        ':dec'    => $item['decision'],
                        ':comm'   => $item['comment'],
                        ':dec_at' => $item['decided_at'],
                        ':dec_by' => $item['decided_by'],
                    ]);
                    $stats['campaign_items']++;
                }
            }
        }
        $log($isEn
            ? "  [OK] Recertification campaigns (Access Reviews) and review items synchronized."
            : "  [OK] Rezertifizierungs-Kampagnen (Access Reviews) und Positionen erfolgreich synchronisiert.");

        // --------------------------------------------------------------------
        // 9. Zielsystem Import-Vorlagen & Snapshots (Soll-Ist Rezertifizierung)
        // --------------------------------------------------------------------
        $sapTemplateName = $isEn ? 'SAP ERP Entitlement Matrix' : 'SAP ERP Berechtigungsmatrix';
        $templatesData = [
            [
                'name'               => $isEn ? 'Active Directory Group Export' : 'Active Directory Gruppenexport',
                'ci_number'          => 'CI-DIR-AD',
                'description'        => $isEn
                    ? 'Standard AD PowerShell export (Get-ADGroupMember) including mail and memberOf.'
                    : 'Standard AD PowerShell Export (Get-ADGroupMember) mit Mail und MemberOf.',
                'delimiter'          => ';',
                'user_mapping'       => 'email',
                'user_col'           => 'mail',
                'ent_mapping'        => 'identifier',
                'ent_col'            => 'memberOf',
                'name_col'           => 'displayName',
                'status_col'         => 'enabled',
            ],
            [
                'name'               => $sapTemplateName,
                'ci_number'          => 'CI-APP-SAP',
                'description'        => $isEn
                    ? 'SAP user-role export from transaction SU01 / AGR_USERS.'
                    : 'SAP User-Role-Export aus Transaktion SU01 / AGR_USERS.',
                'delimiter'          => ';',
                'user_mapping'       => 'username',
                'user_col'           => 'bname',
                'ent_mapping'        => 'identifier',
                'ent_col'            => 'role_name',
                'name_col'           => 'name_text',
                'status_col'         => 'lock_status',
            ],
        ];

        $stmtCheckTmpl = $pdo->prepare("SELECT `id` FROM `irm_target_import_templates` WHERE `name` = :name LIMIT 1");
        $stmtInsertTmpl = $pdo->prepare("
            INSERT INTO `irm_target_import_templates` (
                `ci_id`, `name`, `description`, `delimiter`,
                `user_mapping_field`, `user_column_name`,
                `entitlement_mapping_field`, `entitlement_column_name`,
                `account_name_column`, `account_status_column`, `created_at`, `updated_at`
            ) VALUES (
                :ci_id, :name, :description, :delimiter,
                :user_mapping, :user_col,
                :ent_mapping, :ent_col,
                :name_col, :status_col, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");

        $tmplMap = [];
        foreach ($templatesData as $t) {
            $stmtCheckTmpl->execute([':name' => $t['name']]);
            $tmplId = $stmtCheckTmpl->fetchColumn();
            if ($tmplId === false || $tmplId === null) {
                $ciId = $ciMap[$t['ci_number']] ?? null;
                $stmtInsertTmpl->execute([
                    ':ci_id'        => $ciId,
                    ':name'         => $t['name'],
                    ':description'  => $t['description'],
                    ':delimiter'    => $t['delimiter'],
                    ':user_mapping' => $t['user_mapping'],
                    ':user_col'     => $t['user_col'],
                    ':ent_mapping'  => $t['ent_mapping'],
                    ':ent_col'      => $t['ent_col'],
                    ':name_col'     => $t['name_col'],
                    ':status_col'   => $t['status_col'],
                ]);
                $tmplId = (int) $pdo->lastInsertId();
                $stats['target_templates']++;
            }
            $tmplMap[$t['name']] = (int) $tmplId;
        }

        // Snapshot für SAP ERP
        $sapCiId = $ciMap['CI-APP-SAP'] ?? null;
        if ($sapCiId !== null) {
            $snapName = $isEn ? 'SAP ERP Cutoff Export Q4/2026' : 'SAP ERP Stichtagsexport Q4/2026';
            $snapNotes = $isEn ? 'Regular monthly export for audit review.' : 'Regulärer monatlicher Export für Revisionsprüfung.';
            $teamleadAccName = $isEn ? 'Team Lead Senior Financial Reviewer' : 'Teamlead Leitender Finanzprüfer';
            $requesterAccName = $isEn ? 'Sabine Miller (Requester)' : 'Max Mustermann Requester';
            $orphanAccName = $isEn ? 'Former External Consultant (Orphan Account)' : 'Ehemaliger Berater (Altaccount)';
            $revisorAccName = $isEn ? 'IT Auditor (Compliance)' : 'Revisor Revision';

            $stmtCheckSnap = $pdo->prepare("SELECT `id` FROM `irm_target_system_snapshots` WHERE `name` = :name LIMIT 1");
            $stmtCheckSnap->execute([':name' => $snapName]);
            $snapId = $stmtCheckSnap->fetchColumn();

            if ($snapId === false || $snapId === null) {
                $stmtInsertSnap = $pdo->prepare("
                    INSERT INTO `irm_target_system_snapshots` (
                        `ci_id`, `import_template_id`, `name`, `imported_by`,
                        `snapshot_date`, `filename`, `total_records`,
                        `matched_users_count`, `unmatched_users_count`, `notes`, `created_at`
                    ) VALUES (
                        :ci_id, :tmpl_id, :name, :imported_by,
                        CURRENT_DATE, 'sap_users_20261025.csv', 4,
                        3, 1, :notes, CURRENT_TIMESTAMP
                    )
                ");
                $stmtInsertSnap->execute([
                    ':ci_id'       => $sapCiId,
                    ':tmpl_id'     => $tmplMap[$sapTemplateName] ?? null,
                    ':name'        => $snapName,
                    ':imported_by' => $adminId,
                    ':notes'       => $snapNotes,
                ]);
                $snapId = (int) $pdo->lastInsertId();
                $stats['target_snapshots']++;

                // Snapshot Items
                $fiPostId = $entMap['SAP_FI_POST'] ?? null;
                $fiApprId = $entMap['SAP_FI_APPROVE'] ?? null;

                $stmtInsertSnapItem = $pdo->prepare("
                    INSERT INTO `irm_target_system_snapshot_items` (
                        `snapshot_id`, `raw_user_identifier`, `raw_entitlement_identifier`,
                        `raw_account_name`, `raw_account_status`, `matched_user_id`, `matched_entitlement_id`, `created_at`
                    ) VALUES (
                        :snap_id, :raw_user, :raw_ent, :raw_name, :raw_status, :user_id, :ent_id, CURRENT_TIMESTAMP
                    )
                ");

                // 1. Konform: teamlead hat SAP_FI_APPROVE
                $stmtInsertSnapItem->execute([
                    ':snap_id'    => $snapId,
                    ':raw_user'   => 'teamlead',
                    ':raw_ent'    => 'SAP_FI_APPROVE',
                    ':raw_name'   => $teamleadAccName,
                    ':raw_status' => 'ACTIVE',
                    ':user_id'    => $teamleadId,
                    ':ent_id'     => $fiApprId,
                ]);
                $snapItem1 = (int) $pdo->lastInsertId();

                // 2. Unberechtigt / Wildwuchs: requester hat SAP_FI_POST (ohne Sollrecht!)
                $stmtInsertSnapItem->execute([
                    ':snap_id'    => $snapId,
                    ':raw_user'   => 'requester',
                    ':raw_ent'    => 'SAP_FI_POST',
                    ':raw_name'   => $requesterAccName,
                    ':raw_status' => 'ACTIVE',
                    ':user_id'    => $requesterId,
                    ':ent_id'     => $fiPostId,
                ]);
                $snapItem2 = (int) $pdo->lastInsertId();

                // 3. Verwaist: ex_consultant_extern (existiert nicht in ServiceAnker)
                $stmtInsertSnapItem->execute([
                    ':snap_id'    => $snapId,
                    ':raw_user'   => 'ex_consultant_extern',
                    ':raw_ent'    => 'SAP_FI_POST',
                    ':raw_name'   => $orphanAccName,
                    ':raw_status' => 'ACTIVE',
                    ':user_id'    => null,
                    ':ent_id'     => $fiPostId,
                ]);
                $snapItem3 = (int) $pdo->lastInsertId();

                // 4. Konform: revisor hat SAP_FI_DISPLAY
                $fiDispId = $entMap['SAP_FI_DISPLAY'] ?? null;
                $stmtInsertSnapItem->execute([
                    ':snap_id'    => $snapId,
                    ':raw_user'   => 'revisor',
                    ':raw_ent'    => 'SAP_FI_DISPLAY',
                    ':raw_name'   => $revisorAccName,
                    ':raw_status' => 'ACTIVE',
                    ':user_id'    => $revisorId,
                    ':ent_id'     => $fiDispId,
                ]);
                $snapItem4 = (int) $pdo->lastInsertId();

                // Soll-Ist Kampagne anlegen
                $campSollIstName = $isEn
                    ? 'Q4/2026 Target-Actual Recertification – SAP S/4HANA Finance'
                    : 'Q4/2026 Soll-Ist Rezertifizierung – SAP S/4HANA Finance';
                $stmtCheckCamp->execute([':name' => $campSollIstName]);
                $sollIstCampId = $stmtCheckCamp->fetchColumn();

                if ($sollIstCampId === false || $sollIstCampId === null) {
                    $stmtInsertSollIstCamp = $pdo->prepare("
                        INSERT INTO `irm_certification_campaigns` (
                            `name`, `ci_id`, `reviewer_id`, `deadline`, `status`,
                            `campaign_type`, `target_snapshot_id`, `created_at`
                        ) VALUES (
                            :name, :ci_id, :reviewer_id, :deadline, 'active',
                            'soll_ist', :target_snapshot_id, CURRENT_TIMESTAMP
                        )
                    ");
                    $stmtInsertSollIstCamp->execute([
                        ':name'               => $campSollIstName,
                        ':ci_id'              => $sapCiId,
                        ':reviewer_id'        => $approverId,
                        ':deadline'           => date('Y-m-d', strtotime('+14 days')),
                        ':target_snapshot_id' => $snapId,
                    ]);
                    $sollIstCampId = (int) $pdo->lastInsertId();
                    $stats['campaigns']++;

                    // Reconciled Items einfügen
                    $stmtInsertSollIstItem = $pdo->prepare("
                        INSERT INTO `irm_certification_items` (
                            `campaign_id`, `user_entitlement_id`, `decision`, `comment`,
                            `delta_status`, `snapshot_item_id`, `target_user_identifier`,
                            `target_entitlement_identifier`, `target_account_name`,
                            `user_id`, `entitlement_id`
                        ) VALUES (
                            :cid, :ueid, 'pending', NULL,
                            :delta, :snap_item_id, :user_ident, :ent_ident, :acc_name,
                            :uid, :eid
                        )
                    ");

                    // 1. Unberechtigt: requester mit SAP_FI_POST
                    $stmtInsertSollIstItem->execute([
                        ':cid'          => $sollIstCampId,
                        ':ueid'         => null,
                        ':delta'        => 'unauthorized',
                        ':snap_item_id' => $snapItem2,
                        ':user_ident'   => 'requester',
                        ':ent_ident'    => 'SAP_FI_POST',
                        ':acc_name'     => $requesterAccName,
                        ':uid'          => $requesterId,
                        ':eid'          => $fiPostId,
                    ]);
                    $stats['campaign_items']++;

                    // 2. Verwaist: ex_consultant_extern
                    $stmtInsertSollIstItem->execute([
                        ':cid'          => $sollIstCampId,
                        ':ueid'         => null,
                        ':delta'        => 'orphan',
                        ':snap_item_id' => $snapItem3,
                        ':user_ident'   => 'ex_consultant_extern',
                        ':ent_ident'    => 'SAP_FI_POST',
                        ':acc_name'     => $orphanAccName,
                        ':uid'          => null,
                        ':eid'          => $fiPostId,
                    ]);
                    $stats['campaign_items']++;

                    // 3. Konform: teamlead mit SAP_FI_APPROVE
                    $stmtInsertSollIstItem->execute([
                        ':cid'          => $sollIstCampId,
                        ':ueid'         => $userEntMap[$teamleadId . '_SAP_FI_APPROVE'] ?? null,
                        ':delta'        => 'conform',
                        ':snap_item_id' => $snapItem1,
                        ':user_ident'   => 'teamlead',
                        ':ent_ident'    => 'SAP_FI_APPROVE',
                        ':acc_name'     => $teamleadAccName,
                        ':uid'          => $teamleadId,
                        ':eid'          => $fiApprId,
                    ]);
                    $stats['campaign_items']++;

                    // 4. Konform: revisor mit SAP_FI_DISPLAY
                    $stmtInsertSollIstItem->execute([
                        ':cid'          => $sollIstCampId,
                        ':ueid'         => $userEntMap[$revisorId . '_SAP_FI_DISPLAY'] ?? null,
                        ':delta'        => 'conform',
                        ':snap_item_id' => $snapItem4,
                        ':user_ident'   => 'revisor',
                        ':ent_ident'    => 'SAP_FI_DISPLAY',
                        ':acc_name'     => $revisorAccName,
                        ':uid'          => $revisorId,
                        ':eid'          => $fiDispId,
                    ]);
                    $stats['campaign_items']++;
                }
            }
        }
        $log($isEn
            ? "  [OK] Target system imports, templates, and target-actual recertification synchronized."
            : "  [OK] Zielsystem-Importe, Vorlagen und Soll-Ist Rezertifizierung erfolgreich synchronisiert.");

        // --------------------------------------------------------------------
        // 9. Vorbereiteter ServiceAnker-System-Konnektor idempotent mit CI-SW-002 verknüpfen (inaktiv, F-124)
        // --------------------------------------------------------------------
        try {
            $serviceAnkerCiId = isset($ciMap['CI-SW-002']) ? (int) $ciMap['CI-SW-002'] : 0;
            if ($serviceAnkerCiId <= 0) {
                $stmtFindSaCi = $pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :num LIMIT 1");
                $stmtFindSaCi->execute([':num' => 'CI-SW-002']);
                $serviceAnkerCiId = (int) ($stmtFindSaCi->fetchColumn() ?: 0);
            }

            if ($serviceAnkerCiId > 0) {
                $stmtFindConn = $pdo->prepare("
                    SELECT `id`, `ci_id`
                    FROM `irm_provisioning_connectors`
                    WHERE `connector_type` = 'internal_serviceanker'
                    ORDER BY `is_system` DESC, `id` ASC
                    LIMIT 1
                ");
                $stmtFindConn->execute();
                $sysConn = $stmtFindConn->fetch(PDO::FETCH_ASSOC);

                if (is_array($sysConn)) {
                    if (empty($sysConn['ci_id'])) {
                        $stmtBindConn = $pdo->prepare("
                            UPDATE `irm_provisioning_connectors`
                            SET `ci_id` = :ci_id, `updated_at` = CURRENT_TIMESTAMP
                            WHERE `id` = :id AND `ci_id` IS NULL
                        ");
                        $stmtBindConn->execute([
                            ':ci_id' => $serviceAnkerCiId,
                            ':id'    => (int) $sysConn['id'],
                        ]);
                    }
                } else {
                    $stmtInsConn = $pdo->prepare("
                        INSERT INTO `irm_provisioning_connectors`
                            (`name`, `connector_type`, `ci_id`, `target_url`, `http_method`, `auth_type`, `auth_header_name`, `auth_secret_encrypted`, `timeout_seconds`, `is_active`, `is_system`, `created_at`, `updated_at`)
                        VALUES
                            (:name, 'internal_serviceanker', :ci_id, 'internal://serviceanker', 'INTERNAL', 'none', NULL, NULL, 10, 0, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ");
                    $stmtInsConn->execute([
                        ':name'  => $isEn ? 'ServiceAnker (Built-in)' : 'ServiceAnker (Integriert)',
                        ':ci_id' => $serviceAnkerCiId,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Tolerant gegenüber älteren Test-Schemas ohne Migration 104
        }

        return $stats;
    }
}
