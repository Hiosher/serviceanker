<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Translator;
use App\DTOs\GlobalSearchResponseDto;
use App\DTOs\GlobalSearchResultItemDto;
use App\Enums\SystemModule;
use App\Repositories\ServiceCenterRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für die globale, modulübergreifende Schnellsuche (Command Palette / Spotlight, F-020 / F-040).
 *
 * Verantwortlichkeiten & Sicherheitsgrenzen:
 * - Durchsucht nur aktivierte Systemmodule (`SystemModule`) und prüft vor jeder Teilabfrage strikt
 *   die RBAC-Berechtigungen des aufrufenden Benutzers (ohne pauschale Rollen-Bypässe außerhalb von `admin`).
 * - Erzwingt ohne `ticket.view.all` eine strikte Eigentümerfilterung (`requester_id = :user_id`) und
 *   schützt vertrauliche Service-Center bei Tickets, Changes und Problems vor unberechtigten Bearbeitern.
 * - Nutzt durchgängig eindeutige Parameter-Platzhalter (`:q1`, `:q2`, ...), da `Database` native Prepared
 *   Statements (`PDO::ATTR_EMULATE_PREPARES => false`) erzwingt und Mehrfachbindung eines Parameters scheitert.
 */
final readonly class GlobalSearchService
{
    public function __construct(
        private PDO $pdo,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?\App\Repositories\MajorIncidentRepository $majorIncidentRepository = null,
        private ?AppProcurementAccessService $procurementAccessService = null,
    ) {}

    /**
     * @param string $query
     * @param int $userId
     * @param string $roleSlug
     * @param list<string> $userPermissions
     * @return GlobalSearchResponseDto
     */
    public function search(
        string $query,
        int $userId,
        string $roleSlug,
        array $userPermissions = []
    ): GlobalSearchResponseDto {
        $cleanQuery = trim($query);
        $queryLength = function_exists('mb_strlen') ? mb_strlen($cleanQuery) : strlen($cleanQuery);
        if ($queryLength < 2) {
            return new GlobalSearchResponseDto(query: $cleanQuery, totalCount: 0, resultsByCategory: []);
        }

        $resultsByCategory = [];
        $totalCount = 0;

        $ticketingActive = $this->isModuleActive(SystemModule::TICKETING);

        // 1. Tickets (Incidents & Service Requests; Changes werden separat unter „Changes“ aufgeführt)
        if ($ticketingActive && $this->hasTicketAccess($roleSlug, $userPermissions)) {
            $ticketItems = $this->searchTickets($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($ticketItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_tickets')] = $ticketItems;
                $totalCount += count($ticketItems);
            }
        }

        // 2. CMDB Assets
        if ($this->isModuleActive(SystemModule::CMDB) && $this->hasCmdbAccess($roleSlug, $userPermissions)) {
            $cmdbItems = $this->searchCmdb($cleanQuery);
            if (!empty($cmdbItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_cmdb')] = $cmdbItems;
                $totalCount += count($cmdbItems);
            }
        }

        // 3. Knowledge Base
        if ($this->isModuleActive(SystemModule::KNOWLEDGE_BASE) && $this->hasKbAccess($roleSlug, $userPermissions)) {
            $kbItems = $this->searchKb($cleanQuery, $roleSlug, $userPermissions);
            if (!empty($kbItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_kb')] = $kbItems;
                $totalCount += count($kbItems);
            }
        }

        // 4. Benutzer & Kontakte
        if ($this->hasUserAccess($roleSlug, $userPermissions)) {
            $userItems = $this->searchUsers($cleanQuery, $roleSlug, $userPermissions);
            if (!empty($userItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_users')] = $userItems;
                $totalCount += count($userItems);
            }
        }

        // 5. Enterprise Changes
        if ($this->isModuleActive(SystemModule::CHANGE_MANAGEMENT) && $this->hasChangeAccess($roleSlug, $userPermissions)) {
            $changeItems = $this->searchChanges($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($changeItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_changes')] = $changeItems;
                $totalCount += count($changeItems);
            }
        }

        // 6. Problem Management
        if ($this->isModuleActive(SystemModule::PROBLEM_MANAGEMENT) && $this->hasProblemAccess($roleSlug, $userPermissions)) {
            $problemItems = $this->searchProblems($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($problemItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_problems')] = $problemItems;
                $totalCount += count($problemItems);
            }
        }

        // 7. Major Incident Management (MIM)
        if ($this->isModuleActive(SystemModule::MAJOR_INCIDENTS) && $this->hasMajorIncidentAccess($userId, $roleSlug, $userPermissions)) {
            $majorItems = $this->searchMajorIncidents($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($majorItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_major_inc')] = $majorItems;
                $totalCount += count($majorItems);
            }
        }

        // 8. Service-Katalog (im Modul Ticketing)
        if ($ticketingActive && $this->hasServiceCatalogAccess($roleSlug, $userPermissions)) {
            $catalogItems = $this->searchServiceCatalog($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($catalogItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_catalog')] = $catalogItems;
                $totalCount += count($catalogItems);
            }
        }

        // 9. Anwendungsbeschaffung
        if ($this->isModuleActive(SystemModule::APP_PROCUREMENT) && $this->hasProcurementAccess($roleSlug, $userPermissions)) {
            $procurementItems = $this->searchProcurement($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($procurementItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_procurement')] = $procurementItems;
                $totalCount += count($procurementItems);
            }
        }

        $contractAndLicenseActive = $this->isModuleActive(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT);

        // 10. IT-Verträge (Vertrags- & Lizenzmanagement)
        if ($contractAndLicenseActive && $this->hasContractAccess($roleSlug, $userPermissions)) {
            $contractItems = $this->searchContracts($cleanQuery);
            if (!empty($contractItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_contracts')] = $contractItems;
                $totalCount += count($contractItems);
            }
        }

        // 11. Software-Lizenzen (SAM)
        if ($contractAndLicenseActive && $this->hasLicenseAccess($roleSlug, $userPermissions)) {
            $licenseItems = $this->searchLicenses($cleanQuery);
            if (!empty($licenseItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_licenses')] = $licenseItems;
                $totalCount += count($licenseItems);
            }
        }

        // 12. Identity & Rechte (IRM)
        if ($this->isModuleActive(SystemModule::IRM) && $this->hasIrmSearchAccess($roleSlug, $userPermissions)) {
            $irmItems = $this->searchIrm($cleanQuery, $roleSlug, $userPermissions);
            if (!empty($irmItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_irm')] = $irmItems;
                $totalCount += count($irmItems);
            }
        }

        // 13. Systemstatus (Überwachte Services)
        if ($this->isModuleActive(SystemModule::STATUS_PAGE)) {
            $statusItems = $this->searchStatusServices($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($statusItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_status')] = $statusItems;
                $totalCount += count($statusItems);
            }
        }

        // 14. Schwachstellenmanagement (Findings, Advisories & Kampagnen, F-084)
        if ($this->isModuleActive(SystemModule::VULNERABILITY_MANAGEMENT) && $this->hasVulnerabilityAccess($roleSlug, $userPermissions)) {
            $vulnItems = $this->searchVulnerabilities($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($vulnItems)) {
                $resultsByCategory[Translator::trans('portal.global_search.cat_vulnerabilities')] = $vulnItems;
                $totalCount += count($vulnItems);
            }
        }

        return new GlobalSearchResponseDto(
            query: $cleanQuery,
            totalCount: $totalCount,
            resultsByCategory: $resultsByCategory
        );
    }

    /**
     * @param list<string> $userPermissions
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchTickets(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        try {
            $lowerQuery = $this->toLower($query);
            $likeQuery = '%' . $this->escapeLike($lowerQuery) . '%';
            $numQuery = ltrim($query, '#');
            $lowerNumQuery = $this->toLower($numQuery);
            $numericTicketId = ($numQuery !== '' && ctype_digit($numQuery) && (int) $numQuery > 0)
                ? (int) $numQuery
                : null;

            $canViewAll = ($roleSlug === 'admin') || in_array('ticket.view.all', $userPermissions, true);
            $onlyOwn = !$canViewAll;

            $hasGlobalCenterView = in_array($roleSlug, ['admin', 'revisor'], true)
                || in_array('service_center.view_all', $userPermissions, true);
            $needsCenterScope = !$onlyOwn && !$hasGlobalCenterView && $this->serviceCenterRepository !== null;

            $aliasMatchCond = "LOWER(tna_m.alias_number) LIKE :alias_match_q ESCAPE '!'";
            $aliasWhereCond = "LOWER(tna_s.alias_number) LIKE :alias_q ESCAPE '!'";
            $params = [
                ':alias_match_q' => $likeQuery,
                ':q1'            => $likeQuery,
                ':q2'            => $likeQuery,
                ':q3'            => $likeQuery,
                ':alias_q'       => $likeQuery,
            ];

            if ($numQuery !== '' && $numQuery !== $query) {
                $numLike = '%' . $this->escapeLike($lowerNumQuery) . '%';
                $aliasMatchCond = "(" . $aliasMatchCond . " OR LOWER(tna_m.alias_number) LIKE :alias_match_num_q ESCAPE '!')";
                $aliasWhereCond = "(" . $aliasWhereCond . " OR LOWER(tna_s.alias_number) LIKE :alias_num_q ESCAPE '!')";
                $params[':alias_match_num_q'] = $numLike;
                $params[':alias_num_q']       = $numLike;
            }

            // `type` und `requester_id` sind die realen Spalten in `tickets`; die Aliase sichern Abwärtskompatibilität.
            // F-117: Historische Ticketnummern-Aliase in derselben Query mit auflösen (Multi-DBMS-portabel ohne Extra-Roundtrip).
            $sql = "
                SELECT t.id, t.ticket_number, t.title, t.status, t.type AS ticket_type,
                       u.first_name AS creator_first_name, u.last_name AS creator_last_name,
                       (
                           SELECT MAX(tna_m.alias_number)
                           FROM ticket_number_aliases tna_m
                           WHERE tna_m.ticket_id = t.id
                             AND {$aliasMatchCond}
                       ) AS matched_alias_number
                FROM tickets t
                LEFT JOIN users u ON u.id = t.requester_id
            ";
            if ($needsCenterScope) {
                $sql .= " LEFT JOIN service_centers sc ON sc.id = t.service_center_id";
            }

            // Ausschließlich Incidents und Service Requests: Changes/Problems gehören zu eigenen Modulen & Zugriffsrechten.
            $sql .= "
                WHERE t.type IN ('incident', 'service_request')
                  AND (
                      LOWER(t.ticket_number) LIKE :q1 ESCAPE '!'
                      OR LOWER(t.title) LIKE :q2 ESCAPE '!'
                      OR LOWER(t.description) LIKE :q3 ESCAPE '!'
                      OR EXISTS (
                          SELECT 1
                          FROM ticket_number_aliases tna_s
                          WHERE tna_s.ticket_id = t.id
                            AND {$aliasWhereCond}
                      )
            ";

            if ($numQuery !== '' && $numQuery !== $query) {
                $sql .= " OR LOWER(t.ticket_number) LIKE :num_q ESCAPE '!'";
                $params[':num_q'] = '%' . $this->escapeLike($lowerNumQuery) . '%';
            }

            if ($numericTicketId !== null) {
                $sql .= " OR t.id = :ticket_id";
                $params[':ticket_id'] = $numericTicketId;
            }
            $sql .= " )";

            if ($onlyOwn) {
                $sql .= " AND t.requester_id = :user_id";
                $params[':user_id'] = $userId;
            } elseif ($needsCenterScope) {
                $centers = $this->serviceCenterRepository->findCentersForUser($userId);
                $allowedCenterIds = array_values(array_unique(array_map(static fn($c): int => $c->id, $centers)));
                $params[':self_user_id'] = $userId;
                if ($allowedCenterIds !== []) {
                    $scPlaceholders = [];
                    foreach ($allowedCenterIds as $idx => $scId) {
                        $ph = ':sc_' . $idx;
                        $scPlaceholders[] = $ph;
                        $params[$ph] = $scId;
                    }
                    $sql .= " AND (t.requester_id = :self_user_id OR sc.is_confidential = 0 OR sc.is_confidential IS NULL OR t.service_center_id IN (" . implode(', ', $scPlaceholders) . "))";
                } else {
                    $sql .= " AND (t.requester_id = :self_user_id OR sc.is_confidential = 0 OR sc.is_confidential IS NULL)";
                }
            }

            $sql .= " ORDER BY t.id DESC LIMIT 5";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $num = (string) ($row['ticket_number'] ?: ('#' . $row['id']));
                $title = (string) ($row['title'] ?? '');
                $status = (string) ($row['status'] ?? 'new');
                $type = (string) ($row['ticket_type'] ?? $row['type'] ?? 'incident');
                $creator = trim(($row['creator_first_name'] ?? '') . ' ' . ($row['creator_last_name'] ?? ''));
                $matchedAlias = isset($row['matched_alias_number']) && is_string($row['matched_alias_number'])
                    ? trim($row['matched_alias_number'])
                    : '';

                $subtitleParts = [];
                if ($matchedAlias !== '' && strcasecmp($matchedAlias, $num) !== 0) {
                    $subtitleParts[] = Translator::trans('portal.global_search.sub_previous_number', ['number' => $matchedAlias]);
                }
                $subtitleParts[] = Translator::trans('portal.global_search.sub_status', ['value' => $status]);
                $subtitleParts[] = Translator::trans('portal.global_search.sub_type', ['value' => $type]);
                if ($creator !== '') {
                    $subtitleParts[] = Translator::trans('portal.global_search.sub_requester', ['value' => $creator]);
                }

                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_tickets'),
                    title: $num . ' – ' . $title,
                    subtitle: implode(' | ', $subtitleParts),
                    url: '/tickets/' . $row['id'],
                    badge: $status,
                    icon: 'ticket'
                );
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchCmdb(string $query): array
    {
        try {
            $likeQuery = '%' . $this->escapeLike($this->toLower($query)) . '%';

            $stmt = $this->pdo->prepare("
                SELECT ci.id, ci.ci_number, ci.asset_tag, ci.name, ci.type, ci.status, ci.ip_address
                FROM configuration_items ci
                WHERE (
                    LOWER(ci.name) LIKE :q1 ESCAPE '!'
                    OR LOWER(ci.ci_number) LIKE :q2 ESCAPE '!'
                    OR LOWER(ci.asset_tag) LIKE :q3 ESCAPE '!'
                    OR LOWER(ci.ip_address) LIKE :q4 ESCAPE '!'
                    OR LOWER(ci.location) LIKE :q5 ESCAPE '!'
                    OR LOWER(ci.barcode_data) LIKE :q6 ESCAPE '!'
                )
                ORDER BY ci.id DESC
                LIMIT 5
            ");
            $stmt->execute([
                ':q1' => $likeQuery,
                ':q2' => $likeQuery,
                ':q3' => $likeQuery,
                ':q4' => $likeQuery,
                ':q5' => $likeQuery,
                ':q6' => $likeQuery,
            ]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $name = (string) ($row['name'] ?? '');
                $ciNum = (string) ($row['ci_number'] ?? '');
                $assetTag = !empty($row['asset_tag']) ? (string) $row['asset_tag'] : null;
                $type = (string) ($row['type'] ?? 'CI');
                $status = (string) ($row['status'] ?? 'operational');
                $ip = !empty($row['ip_address']) ? (string) $row['ip_address'] : null;

                $displayTitle = $name;
                if ($assetTag !== null) {
                    $displayTitle .= ' (' . $assetTag . ')';
                } elseif ($ciNum !== '') {
                    $displayTitle .= ' [' . $ciNum . ']';
                }

                $subtitleParts = [Translator::trans('portal.global_search.sub_type', ['value' => $type])];
                if ($ip !== null) {
                    $subtitleParts[] = Translator::trans('portal.global_search.sub_ip', ['value' => $ip]);
                }
                $subtitleParts[] = Translator::trans('portal.global_search.sub_status', ['value' => $status]);

                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_cmdb'),
                    title: $displayTitle,
                    subtitle: implode(' | ', $subtitleParts),
                    url: '/cmdb/' . $row['id'],
                    badge: $status,
                    icon: 'server'
                );
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param list<string> $userPermissions
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchKb(string $query, string $roleSlug, array $userPermissions): array
    {
        try {
            $likeQuery = '%' . $this->escapeLike($this->toLower($query)) . '%';
            $canSeeInternal = ($roleSlug === 'admin')
                || ($roleSlug === 'revisor')
                || in_array('kb.manage', $userPermissions, true)
                || in_array('ticket.work', $userPermissions, true);
            $onlyPublic = !$canSeeInternal;

            $sql = "
                SELECT kb.id, kb.title, kb.category
                FROM kb_articles kb
                WHERE 1 = 1
            ";
            if ($onlyPublic) {
                $sql .= " AND kb.is_public = 1";
            }
            $sql .= "
                  AND (
                      LOWER(kb.title) LIKE :q1 ESCAPE '!'
                      OR LOWER(kb.keywords) LIKE :q2 ESCAPE '!'
                      OR LOWER(kb.category) LIKE :q3 ESCAPE '!'
                      OR LOWER(kb.content) LIKE :q4 ESCAPE '!'
                      OR LOWER(kb.solution) LIKE :q5 ESCAPE '!'
                  )
                ORDER BY kb.id DESC
                LIMIT 5
            ";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':q1' => $likeQuery,
                ':q2' => $likeQuery,
                ':q3' => $likeQuery,
                ':q4' => $likeQuery,
                ':q5' => $likeQuery,
            ]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_kb'),
                    title: (string) $row['title'],
                    subtitle: Translator::trans('portal.global_search.sub_category', ['value' => (string) ($row['category'] ?? Translator::trans('portal.global_search.sub_general'))]),
                    url: '/kb/' . $row['id'],
                    badge: 'KB',
                    icon: 'book-open'
                );
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param list<string> $userPermissions
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchUsers(string $query, string $roleSlug, array $userPermissions): array
    {
        try {
            $lowerQuery = $this->toLower($query);
            $likeQuery = '%' . $this->escapeLike($lowerQuery) . '%';
            $tokens = preg_split('/\s+/', $lowerQuery, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $sql = "
                SELECT u.id, u.first_name, u.last_name, u.email, u.username, r.slug AS role_slug, r.name AS role_name
                FROM users u
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE u.is_active = 1
                  AND u.is_anonymized = 0
                  AND (
                      LOWER(u.first_name) LIKE :q1 ESCAPE '!'
                      OR LOWER(u.last_name) LIKE :q2 ESCAPE '!'
                      OR LOWER(u.email) LIKE :q3 ESCAPE '!'
                      OR LOWER(u.username) LIKE :q4 ESCAPE '!'
            ";
            $params = [
                ':q1' => $likeQuery,
                ':q2' => $likeQuery,
                ':q3' => $likeQuery,
                ':q4' => $likeQuery,
            ];

            // Mehrwort-Suche ("Vorname Nachname") ohne dialektabhängiges CONCAT
            if (count($tokens) >= 2) {
                $p1 = '%' . $this->escapeLike($tokens[0]) . '%';
                $p2 = '%' . $this->escapeLike($tokens[1]) . '%';
                $sql .= " OR (LOWER(u.first_name) LIKE :fn1 ESCAPE '!' AND LOWER(u.last_name) LIKE :ln1 ESCAPE '!')"
                    . " OR (LOWER(u.first_name) LIKE :fn2 ESCAPE '!' AND LOWER(u.last_name) LIKE :ln2 ESCAPE '!')";
                $params[':fn1'] = $p1;
                $params[':ln1'] = $p2;
                $params[':fn2'] = $p2;
                $params[':ln2'] = $p1;
            }

            $sql .= " ) ORDER BY u.id ASC LIMIT 5";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $canManageUsers = ($roleSlug === 'admin') || in_array('user.manage', $userPermissions, true);

            $items = [];
            foreach ($rows as $row) {
                $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                $email = (string) ($row['email'] ?? '');
                $roleLabel = (string) ($row['role_name'] ?? $row['role_slug'] ?? Translator::trans('portal.global_search.sub_user_fallback'));

                $url = $canManageUsers
                    ? '/admin/users/' . $row['id'] . '/edit'
                    : 'mailto:' . $email;

                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_users'),
                    title: $name !== '' ? $name : $email,
                    subtitle: Translator::trans('portal.global_search.sub_email_role', ['email' => $email, 'role' => $roleLabel]),
                    url: $url,
                    badge: (string) ($row['role_slug'] ?? 'user'),
                    icon: 'users'
                );
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param list<string> $userPermissions
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchChanges(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        try {
            $lowerQuery = $this->toLower($query);
            $likeQuery = '%' . $this->escapeLike($lowerQuery) . '%';
            $numQuery = ltrim($query, '#');
            $lowerNumQuery = $this->toLower($numQuery);
            $numericTicketId = ($numQuery !== '' && ctype_digit($numQuery) && (int) $numQuery > 0)
                ? (int) $numQuery
                : null;

            $hasGlobalCenterView = in_array($roleSlug, ['admin', 'revisor'], true)
                || in_array('service_center.view_all', $userPermissions, true);
            $needsCenterScope = !$hasGlobalCenterView && $this->serviceCenterRepository !== null;

            // Eigenständige Changes aus Tabelle changes (F-071), geöffnet unter /changes/{id}.
            $sql = "
                SELECT c.id, c.change_number, c.title,
                       c.change_phase, c.change_category
                FROM changes c
            ";
            if ($needsCenterScope) {
                $sql .= " LEFT JOIN service_centers sc ON sc.id = c.service_center_id";
            }
            $sql .= "
                WHERE (
                      LOWER(c.change_number) LIKE :q1 ESCAPE '!'
                      OR LOWER(c.title) LIKE :q2 ESCAPE '!'
                      OR LOWER(c.description) LIKE :q3 ESCAPE '!'
            ";
            $params = [
                ':q1' => $likeQuery,
                ':q2' => $likeQuery,
                ':q3' => $likeQuery,
            ];

            if ($numQuery !== '' && $numQuery !== $query) {
                $sql .= " OR LOWER(c.change_number) LIKE :num_q ESCAPE '!'";
                $params[':num_q'] = '%' . $this->escapeLike($lowerNumQuery) . '%';
            }

            if ($numericTicketId !== null) {
                $sql .= " OR c.id = :change_id";
                $params[':change_id'] = $numericTicketId;
            }
            $sql .= " )";

            if ($needsCenterScope) {
                $centers = $this->serviceCenterRepository->findCentersForUser($userId);
                $allowedCenterIds = array_values(array_unique(array_map(static fn($c): int => $c->id, $centers)));
                $params[':self_user_id'] = $userId;
                if ($allowedCenterIds !== []) {
                    $scPlaceholders = [];
                    foreach ($allowedCenterIds as $idx => $scId) {
                        $ph = ':sc_' . $idx;
                        $scPlaceholders[] = $ph;
                        $params[$ph] = $scId;
                    }
                    $sql .= " AND (c.requester_id = :self_user_id OR sc.is_confidential = 0 OR sc.is_confidential IS NULL OR c.service_center_id IN (" . implode(', ', $scPlaceholders) . "))";
                } else {
                    $sql .= " AND (c.requester_id = :self_user_id OR sc.is_confidential = 0 OR sc.is_confidential IS NULL)";
                }
            }

            $sql .= " ORDER BY c.id DESC LIMIT 5";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $num = (string) ($row['change_number'] ?: ('CHG#' . $row['id']));
                $phase = (string) ($row['change_phase'] ?? 'submitted');
                $category = (string) ($row['change_category'] ?? 'update');

                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_changes'),
                    title: $num . ' – ' . (string) ($row['title'] ?? ''),
                    subtitle: Translator::trans('portal.global_search.sub_phase_kind', ['phase' => $phase, 'kind' => $category]),
                    url: '/changes/' . $row['id'],
                    badge: $phase,
                    icon: 'git-pull-request'
                );
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param list<string> $userPermissions
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchProblems(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        try {
            $lowerQuery = $this->toLower($query);
            $likeQuery = '%' . $this->escapeLike($lowerQuery) . '%';
            $numQuery = ltrim($query, '#');
            $lowerNumQuery = $this->toLower($numQuery);
            $numericProblemId = ($numQuery !== '' && ctype_digit($numQuery) && (int) $numQuery > 0)
                ? (int) $numQuery
                : null;

            $hasGlobalCenterView = in_array($roleSlug, ['admin', 'revisor'], true)
                || in_array('service_center.view_all', $userPermissions, true);
            $needsCenterScope = !$hasGlobalCenterView && $this->serviceCenterRepository !== null;

            $sql = "
                SELECT p.id, p.problem_number, p.title, p.status, p.priority
                FROM problems p
            ";
            if ($needsCenterScope) {
                $sql .= " LEFT JOIN service_centers sc ON sc.id = p.service_center_id";
            }
            $sql .= "
                WHERE (
                    LOWER(p.problem_number) LIKE :q1 ESCAPE '!'
                    OR LOWER(p.title) LIKE :q2 ESCAPE '!'
                    OR LOWER(p.description) LIKE :q3 ESCAPE '!'
            ";
            $params = [
                ':q1' => $likeQuery,
                ':q2' => $likeQuery,
                ':q3' => $likeQuery,
            ];

            if ($numQuery !== '' && $numQuery !== $query) {
                $sql .= " OR LOWER(p.problem_number) LIKE :num_q ESCAPE '!'";
                $params[':num_q'] = '%' . $this->escapeLike($lowerNumQuery) . '%';
            }

            if ($numericProblemId !== null) {
                $sql .= " OR p.id = :problem_id";
                $params[':problem_id'] = $numericProblemId;
            }
            $sql .= " )";

            if ($needsCenterScope) {
                $centers = $this->serviceCenterRepository->findCentersForUser($userId);
                $allowedCenterIds = array_values(array_unique(array_map(static fn($c): int => $c->id, $centers)));
                $params[':self_user_id'] = $userId;
                if ($allowedCenterIds !== []) {
                    $scPlaceholders = [];
                    foreach ($allowedCenterIds as $idx => $scId) {
                        $ph = ':sc_' . $idx;
                        $scPlaceholders[] = $ph;
                        $params[$ph] = $scId;
                    }
                    $sql .= " AND (p.created_by_user_id = :self_user_id OR sc.is_confidential = 0 OR sc.is_confidential IS NULL OR p.service_center_id IN (" . implode(', ', $scPlaceholders) . "))";
                } else {
                    $sql .= " AND (p.created_by_user_id = :self_user_id OR sc.is_confidential = 0 OR sc.is_confidential IS NULL)";
                }
            }

            $sql .= " ORDER BY p.id DESC LIMIT 5";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $num = (string) ($row['problem_number'] ?? ('PRB#' . $row['id']));
                $status = (string) ($row['status'] ?? 'draft');
                $prio = (string) ($row['priority'] ?? 'p3_medium');

                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_problems'),
                    title: $num . ' – ' . (string) ($row['title'] ?? ''),
                    subtitle: Translator::trans('portal.global_search.sub_status_prio', ['status' => $status, 'prio' => $prio]),
                    url: '/problems/' . $row['id'],
                    badge: $status,
                    icon: 'alert-triangle'
                );
            }

            return $items;
        } catch (Throwable) {
            return [];
        }
    }

    private function toLower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * Maskiert LIKE-Wildcards portabel über MySQL/MariaDB, PostgreSQL und MS SQL Server (LOW-06).
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    private function isModuleActive(SystemModule $module): bool
    {
        if ($this->moduleService !== null) {
            return $this->moduleService->isEnabled($module);
        }
        if (function_exists('is_module_enabled')) {
            return is_module_enabled($module);
        }
        return true;
    }

    private function hasTicketAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('ticket.view.all', $userPermissions, true)
            || in_array('ticket.view.own', $userPermissions, true);
    }

    private function hasCmdbAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('cmdb.view', $userPermissions, true);
    }

    private function hasKbAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('kb.view', $userPermissions, true)
            || in_array('kb.manage', $userPermissions, true);
    }

    private function hasUserAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('user.view', $userPermissions, true);
    }

    private function hasChangeAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('change.view', $userPermissions, true);
    }

    private function hasProblemAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('problem.view', $userPermissions, true);
    }

    // =========================================================================
    // Erweiterte Modulsuche (MIM, Service-Katalog, Beschaffung, SAM, IRM, Status)
    // =========================================================================

    private function searchMajorIncidents(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $numericId = $this->parsePositiveIntQuery($query);
        $hasGlobalMim = ($roleSlug === 'admin') || in_array('major_incident.view', $userPermissions, true);

        $matchParts = [
            "LOWER(t.ticket_number) LIKE :mim_q1 ESCAPE '!'",
            "LOWER(t.title) LIKE :mim_q2 ESCAPE '!'",
            "LOWER(COALESCE(mi.current_status, '')) LIKE :mim_q3 ESCAPE '!'",
        ];
        $params = [
            ':mim_q1' => $like,
            ':mim_q2' => $like,
            ':mim_q3' => $like,
        ];

        if ($numericId !== null) {
            $matchParts[] = 'mi.id = :mim_num_id';
            $matchParts[] = 't.id = :mim_t_id';
            $params[':mim_num_id'] = $numericId;
            $params[':mim_t_id'] = $numericId;
        }

        $whereParts = ['(' . implode(' OR ', $matchParts) . ')'];

        if (!$hasGlobalMim) {
            // Eingeschränkte Responder dürfen ausschließlich aktiv zugewiesene War-Rooms sehen.
            $whereParts[] = 'EXISTS (SELECT 1 FROM major_incident_responders mir WHERE mir.major_incident_id = mi.id AND mir.user_id = :mim_resp_uid)';
            $params[':mim_resp_uid'] = $userId;
        } elseif (!$this->canViewAllServiceCenters($roleSlug, $userPermissions)) {
            $extraOr = [
                't.requester_id = :mim_self_uid',
                'EXISTS (SELECT 1 FROM major_incident_responders mir2 WHERE mir2.major_incident_id = mi.id AND mir2.user_id = :mim_resp_uid2)',
            ];
            $params[':mim_self_uid'] = $userId;
            $params[':mim_resp_uid2'] = $userId;
            $this->appendConfidentialCenterCondition($whereParts, $params, 't.service_center_id', $userId, 'mim_sc', $extraOr);
        }

        $sql = 'SELECT mi.id, mi.current_status, t.ticket_number, t.title, t.priority '
            . 'FROM major_incidents mi '
            . 'INNER JOIN tickets t ON t.id = mi.ticket_id '
            . 'LEFT JOIN service_centers sc ON sc.id = t.service_center_id '
            . 'WHERE ' . implode(' AND ', $whereParts) . ' '
            . 'ORDER BY mi.id DESC '
            . 'LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $prefix = !empty($row['ticket_number']) ? (string) $row['ticket_number'] : ('MIM#' . (int) $row['id']);
            $priority = !empty($row['priority']) ? Translator::trans('portal.global_search.sub_mim_priority', ['priority' => strtoupper((string) $row['priority'])]) : '';
            $results[] = new GlobalSearchResultItemDto(
                category: Translator::trans('portal.global_search.cat_major_inc'),
                title: $prefix . ': ' . (string) $row['title'],
                subtitle: Translator::trans('portal.global_search.sub_mim_war_room') . $priority,
                url: '/major-incidents/' . (int) $row['id'] . '/war-room',
                badge: strtoupper((string) ($row['current_status'] ?? Translator::trans('portal.global_search.badge_active_upper'))),
                icon: 'zap',
            );
        }

        return $results;
    }

    private function searchServiceCatalog(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $canViewInternal = ($roleSlug === 'admin')
            || in_array('template.view', $userPermissions, true)
            || in_array('template.manage', $userPermissions, true);

        $whereParts = [
            "sci.template_type = 'service_request'",
            'sci.is_active = 1',
            '('
            . 'LOWER(sci.name) LIKE :sci_q1 ESCAPE \'!\' '
            . "OR LOWER(COALESCE(sci.category, '')) LIKE :sci_q2 ESCAPE '!' "
            . "OR LOWER(COALESCE(sci.description, '')) LIKE :sci_q3 ESCAPE '!' "
            . "OR LOWER(COALESCE(sci.keywords, '')) LIKE :sci_q4 ESCAPE '!' "
            . "OR LOWER(COALESCE(sci.slug, '')) LIKE :sci_q5 ESCAPE '!'"
            . ')',
        ];
        if (!$canViewInternal) {
            $whereParts[] = 'sci.is_public = 1';
        }

        $params = [
            ':sci_q1' => $like,
            ':sci_q2' => $like,
            ':sci_q3' => $like,
            ':sci_q4' => $like,
            ':sci_q5' => $like,
        ];

        $hasGlobalCenterView = ($roleSlug === 'admin') || in_array('service_center.view_all', $userPermissions, true);
        if (!$hasGlobalCenterView) {
            $this->appendConfidentialCenterCondition($whereParts, $params, 'sci.default_service_center_id', $userId, 'sci_sc');
        }

        $sql = 'SELECT sci.id, sci.name, sci.category, sci.description '
            . 'FROM service_catalog_items sci '
            . 'LEFT JOIN service_centers sc ON sc.id = sci.default_service_center_id '
            . 'WHERE ' . implode(' AND ', $whereParts) . ' '
            . 'ORDER BY sci.name ASC '
            . 'LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $cat = !empty($row['category']) ? (string) $row['category'] : Translator::trans('portal.global_search.sub_service_request');
            $desc = $this->truncateSearchSubtitle((string) ($row['description'] ?? ''), 55);
            $subtitle = $desc !== '' ? ($cat . ' • ' . $desc) : $cat;

            $results[] = new GlobalSearchResultItemDto(
                category: Translator::trans('portal.global_search.cat_catalog'),
                title: (string) $row['name'],
                subtitle: $subtitle,
                url: '/tickets/create-request?catalog_item_id=' . (int) $row['id'],
                badge: Translator::trans('portal.global_search.badge_catalog'),
                icon: 'grid',
            );
        }

        return $results;
    }

    private function searchProcurement(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $numericId = $this->parsePositiveIntQuery($query);
        $canViewAll = $this->canViewAllProcurement($roleSlug, $userPermissions);

        $matchParts = [
            "LOWER(r.request_number) LIKE :proc_q1 ESCAPE '!'",
            "LOWER(r.title) LIKE :proc_q2 ESCAPE '!'",
            "LOWER(r.application_name) LIKE :proc_q3 ESCAPE '!'",
            "LOWER(COALESCE(r.vendor_name, '')) LIKE :proc_q4 ESCAPE '!'",
        ];
        $params = [
            ':proc_q1' => $like,
            ':proc_q2' => $like,
            ':proc_q3' => $like,
            ':proc_q4' => $like,
        ];

        if ($numericId !== null) {
            $matchParts[] = 'r.id = :proc_num_id';
            $params[':proc_num_id'] = $numericId;
        }

        $whereParts = ['(' . implode(' OR ', $matchParts) . ')'];

        if (!$canViewAll) {
            $gateClause   = $this->buildProcurementGateSearchClause($userId, $roleSlug, $userPermissions);
            $gateOverride = "(r.status <> 'draft' AND " . $gateClause['sql'] . ')';

            // Endanwender ohne Gesamtsicht sehen eigene Anträge sowie eingereichte Akten mit zugewiesenem Prüf-Gate.
            $whereParts[] = '(r.requester_user_id = :proc_own_uid OR ' . $gateOverride . ')';
            $params[':proc_own_uid'] = $userId;
            $params = array_merge($params, $gateClause['params']);
        } else {
            // SA-H17: Private fremde Entwürfe nur für Antragsteller, Admin oder procurement.manage sichtbar
            if ($roleSlug !== 'admin' && !in_array('procurement.manage', $userPermissions, true)) {
                $whereParts[] = "(r.status <> 'draft' OR r.requester_user_id = :proc_draft_uid)";
                $params[':proc_draft_uid'] = $userId;
            }
            if (!$this->canViewAllServiceCenters($roleSlug, $userPermissions)) {
                $gateClause   = $this->buildProcurementGateSearchClause($userId, $roleSlug, $userPermissions);
                $gateOverride = "(r.status <> 'draft' AND " . $gateClause['sql'] . ')';

                $params[':proc_self_uid'] = $userId;
                $params = array_merge($params, $gateClause['params']);
                $this->appendConfidentialCenterCondition($whereParts, $params, 'r.service_center_id', $userId, 'proc_sc', ['r.requester_user_id = :proc_self_uid', $gateOverride]);
            }
        }

        $sql = 'SELECT r.id, r.request_number, r.title, r.application_name, r.vendor_name, r.deployment_model, r.status '
            . 'FROM app_procurement_requests r '
            . 'LEFT JOIN service_centers sc ON sc.id = r.service_center_id '
            . 'WHERE ' . implode(' AND ', $whereParts) . ' '
            . 'ORDER BY r.id DESC '
            . 'LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $titleText = !empty($row['title']) ? (string) $row['title'] : (string) ($row['application_name'] ?? '');
            $prefix = !empty($row['request_number']) ? (string) $row['request_number'] : ('#' . (int) $row['id']);
            $meta = array_values(array_filter([
                (string) ($row['application_name'] ?? ''),
                (string) ($row['vendor_name'] ?? ''),
                (string) ($row['deployment_model'] ?? ''),
            ], static fn(string $v): bool => trim($v) !== ''));

            $results[] = new GlobalSearchResultItemDto(
                category: Translator::trans('portal.global_search.cat_procurement'),
                title: $prefix . ': ' . $titleText,
                subtitle: !empty($meta) ? implode(' • ', $meta) : Translator::trans('portal.global_search.sub_procurement'),
                url: '/app-procurement/' . (int) $row['id'],
                badge: $this->translateProcurementStatus((string) ($row['status'] ?? '')),
                icon: 'layers',
            );
        }

        return $results;
    }

    /**
     * Erzeugt das Gate-Zugriffs-Prädikat für die Beschaffungssuche.
     * Nutzt bei injiziertem AppProcurementAccessService den vollständigen Kontext (inkl. IRM-Stellen & Stellvertreter)
     * und ansonsten eine einzelne Multi-DBMS-portable SQL-EXISTS-Abfrage ohne Zusatz-Queries.
     *
     * @param list<string> $userPermissions
     * @return array{sql: string, params: array<string, mixed>}
     */
    private function buildProcurementGateSearchClause(int $userId, string $roleSlug, array $userPermissions): array
    {
        if ($this->procurementAccessService !== null) {
            $ctx = $this->procurementAccessService->buildContext($userId, $roleSlug, $userPermissions);
            return $this->procurementAccessService->buildGateAccessSqlClause($ctx, 'g_gs', 'r', 'gsp', onlyActionable: false);
        }

        $params = [
            ':gsp_u'        => (string) $userId,
            ':gsp_req_v'    => (string) $userId,
            ':gsp_req_i'    => $userId,
            ':gsp_role'     => strtolower(trim($roleSlug)),
            ':gsp_role_uid' => $userId,
        ];

        $isGlobalCenterViewer = strtolower(trim($roleSlug)) === 'admin'
            || in_array('service_center.view_all', $userPermissions, true);

        $roleCond = "(g_gs.assignee_type = 'role' AND (LOWER(g_gs.assignee_value) = :gsp_role OR EXISTS ("
            . 'SELECT 1 FROM users u_gs '
            . 'INNER JOIN roles ro_gs ON ro_gs.id = u_gs.role_id '
            . 'WHERE u_gs.id = :gsp_role_uid '
            . 'AND (LOWER(ro_gs.slug) = LOWER(g_gs.assignee_value) OR LOWER(ro_gs.base_role) = LOWER(g_gs.assignee_value))'
            . '))';
        if (!$isGlobalCenterViewer) {
            $params[':gsp_conf_uid'] = $userId;
            $roleCond .= ' AND (r.service_center_id IS NULL'
                . ' OR NOT EXISTS (SELECT 1 FROM service_centers sc_gsp WHERE sc_gsp.id = r.service_center_id AND sc_gsp.is_confidential = 1)'
                . ' OR EXISTS (SELECT 1 FROM service_center_users scu_gsp WHERE scu_gsp.service_center_id = r.service_center_id AND scu_gsp.user_id = :gsp_conf_uid))';
        }
        $roleCond .= ')';

        $conditions = [
            "(g_gs.assignee_type = 'user' AND g_gs.assignee_value = :gsp_u)",
            "(g_gs.assignee_type = 'requester' AND (g_gs.assignee_value = :gsp_req_v OR r.requester_user_id = :gsp_req_i))",
            $roleCond,
        ];

        if ($this->serviceCenterRepository !== null && $userId > 0) {
            try {
                $scIds = [];
                foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $center) {
                    $cid = match (true) {
                        is_int($center) || is_string($center) => (int) $center,
                        is_array($center) && isset($center['id']) => (int) $center['id'],
                        is_object($center) && isset($center->id) => (int) $center->id,
                        default => 0,
                    };
                    if ($cid > 0) {
                        $scIds[$cid] = $cid;
                    }
                }
                if ($scIds !== []) {
                    $scPlaceholders = [];
                    foreach (array_values($scIds) as $idx => $cid) {
                        $pKey = ':gsp_sc_' . $idx;
                        $params[$pKey] = (string) $cid;
                        $scPlaceholders[] = $pKey;
                    }
                    $conditions[] = "(g_gs.assignee_type = 'service_center' AND g_gs.assignee_value IN (" . implode(', ', $scPlaceholders) . '))';
                }
            } catch (Throwable) {
                // Ignorieren bei fehlender Service-Center-Verbindung
            }
        }

        $sql = 'EXISTS ('
            . 'SELECT 1 FROM app_procurement_gate_instances g_gs '
            . 'WHERE g_gs.procurement_id = r.id '
            . "AND g_gs.status <> 'skipped_by_condition' "
            . 'AND (' . implode(' OR ', $conditions) . ')'
            . ')';

        return ['sql' => $sql, 'params' => $params];
    }

    private function searchContracts(string $query): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $numericId = $this->parsePositiveIntQuery($query);

        $matchParts = [
            "LOWER(c.contract_number) LIKE :ctr_q1 ESCAPE '!'",
            "LOWER(c.title) LIKE :ctr_q2 ESCAPE '!'",
            "LOWER(COALESCE(c.vendor_name, '')) LIKE :ctr_q3 ESCAPE '!'",
            "LOWER(COALESCE(c.cost_center, '')) LIKE :ctr_q4 ESCAPE '!'",
            "LOWER(COALESCE(c.contract_type, '')) LIKE :ctr_q5 ESCAPE '!'",
        ];
        $params = [
            ':ctr_q1' => $like,
            ':ctr_q2' => $like,
            ':ctr_q3' => $like,
            ':ctr_q4' => $like,
            ':ctr_q5' => $like,
        ];

        if ($numericId !== null) {
            $matchParts[] = 'c.id = :ctr_num_id';
            $params[':ctr_num_id'] = $numericId;
        }

        $sql = 'SELECT c.id, c.contract_number, c.title, c.contract_type, c.vendor_name, c.cost_center, c.status '
            . 'FROM contracts c '
            . 'WHERE ' . implode(' OR ', $matchParts) . ' '
            . 'ORDER BY c.id DESC '
            . 'LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $prefix = !empty($row['contract_number']) ? (string) $row['contract_number'] : ('CTR#' . (int) $row['id']);
            $meta = array_values(array_filter([
                (string) ($row['vendor_name'] ?? ''),
                (string) ($row['contract_type'] ?? ''),
                (string) ($row['cost_center'] ?? ''),
            ], static fn(string $v): bool => trim($v) !== ''));

            $results[] = new GlobalSearchResultItemDto(
                category: Translator::trans('portal.global_search.cat_contracts'),
                title: $prefix . ': ' . (string) $row['title'],
                subtitle: !empty($meta) ? implode(' • ', $meta) : Translator::trans('portal.global_search.sub_contract'),
                url: '/contracts/' . (int) $row['id'],
                badge: $this->translateContractStatus((string) ($row['status'] ?? '')),
                icon: 'file-text',
            );
        }

        return $results;
    }

    private function searchLicenses(string $query): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $numericId = $this->parsePositiveIntQuery($query);

        $matchParts = [
            "LOWER(sl.name) LIKE :lic_q1 ESCAPE '!'",
            "LOWER(COALESCE(sl.publisher, '')) LIKE :lic_q2 ESCAPE '!'",
            "LOWER(COALESCE(sl.license_model, '')) LIKE :lic_q3 ESCAPE '!'",
        ];
        $params = [
            ':lic_q1' => $like,
            ':lic_q2' => $like,
            ':lic_q3' => $like,
        ];

        if ($numericId !== null) {
            $matchParts[] = 'sl.id = :lic_num_id';
            $params[':lic_num_id'] = $numericId;
        }

        $sql = 'SELECT sl.id, sl.name, sl.publisher, sl.license_model, sl.total_quantity, sl.expiry_date '
            . 'FROM software_licenses sl '
            . 'WHERE ' . implode(' OR ', $matchParts) . ' '
            . 'ORDER BY sl.id DESC '
            . 'LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $meta = array_values(array_filter([
                (string) ($row['publisher'] ?? ''),
                (string) ($row['license_model'] ?? ''),
                !empty($row['expiry_date']) ? Translator::trans('portal.global_search.sub_expiry', ['date' => (string) $row['expiry_date']]) : '',
            ], static fn(string $v): bool => trim($v) !== ''));

            $seatBadge = isset($row['total_quantity']) && $row['total_quantity'] !== ''
                ? Translator::trans('portal.global_search.badge_seats', ['count' => (int) $row['total_quantity']])
                : Translator::trans('portal.global_search.badge_license');

            $results[] = new GlobalSearchResultItemDto(
                category: Translator::trans('portal.global_search.cat_licenses'),
                title: (string) $row['name'],
                subtitle: !empty($meta) ? implode(' • ', $meta) : Translator::trans('portal.global_search.sub_license_pool'),
                url: '/licenses/' . (int) $row['id'],
                badge: $seatBadge,
                icon: 'package',
            );
        }

        return $results;
    }

    private function searchIrm(string $query, string $roleSlug, array $userPermissions): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $numericId = $this->parsePositiveIntQuery($query);
        $results = [];

        if ($this->hasIrmPositionAccess($roleSlug, $userPermissions)) {
            $posMatchParts = [
                "LOWER(op.name) LIKE :pos_q1 ESCAPE '!'",
                "LOWER(COALESCE(op.code, '')) LIKE :pos_q2 ESCAPE '!'",
                "LOWER(COALESCE(op.department, '')) LIKE :pos_q3 ESCAPE '!'",
            ];
            $posParams = [
                ':pos_q1' => $like,
                ':pos_q2' => $like,
                ':pos_q3' => $like,
            ];
            if ($numericId !== null) {
                $posMatchParts[] = 'op.id = :pos_num_id';
                $posParams[':pos_num_id'] = $numericId;
            }

            $posSql = 'SELECT op.id, op.name, op.code, op.department '
                . 'FROM org_positions op '
                . 'WHERE op.is_active = 1 AND (' . implode(' OR ', $posMatchParts) . ') '
                . 'ORDER BY op.name ASC '
                . 'LIMIT 5';

            $posStmt = $this->pdo->prepare($posSql);
            $posStmt->execute($posParams);
            foreach ($posStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $meta = array_values(array_filter([
                    (string) ($row['code'] ?? ''),
                    (string) ($row['department'] ?? ''),
                ], static fn(string $v): bool => trim($v) !== ''));

                $results[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_irm'),
                    title: (string) $row['name'],
                    subtitle: !empty($meta) ? implode(' • ', $meta) : Translator::trans('portal.global_search.sub_org_position'),
                    url: '/irm/positions/' . (int) $row['id'],
                    badge: Translator::trans('portal.global_search.badge_position'),
                    icon: 'shield',
                );
            }
        }

        if ($this->hasIrmCertificationAccess($roleSlug, $userPermissions) && count($results) < 5) {
            $certMatchParts = [
                "LOWER(icc.name) LIKE :cert_q1 ESCAPE '!'",
                "LOWER(COALESCE(icc.status, '')) LIKE :cert_q2 ESCAPE '!'",
            ];
            $certParams = [
                ':cert_q1' => $like,
                ':cert_q2' => $like,
            ];
            if ($numericId !== null) {
                $certMatchParts[] = 'icc.id = :cert_num_id';
                $certParams[':cert_num_id'] = $numericId;
            }

            $whereClause = '(' . implode(' OR ', $certMatchParts) . ')';
            // SA-AUD-M12: Reguläre Reviewer (ohne irm.audit.view/irm.admin/admin) sehen nur eigene bzw. vertretene Kampagnen
            $hasGlobalCertView = $roleSlug === 'admin'
                || in_array('irm.audit.view', $userPermissions, true)
                || in_array('irm.admin', $userPermissions, true);
            if (!$hasGlobalCertView) {
                $certParams[':cert_rev_uid'] = $userId;
                $certParams[':cert_dep_uid'] = $userId;
                $whereClause .= ' AND EXISTS ('
                    . 'SELECT 1 FROM irm_certification_items ici_gs '
                    . 'WHERE ici_gs.campaign_id = icc.id '
                    . 'AND (ici_gs.reviewer_id = :cert_rev_uid '
                    . 'OR EXISTS ('
                    . 'SELECT 1 FROM user_deputies ud_gs '
                    . 'INNER JOIN users u_princ_gs ON u_princ_gs.id = ud_gs.user_id '
                    . 'WHERE ud_gs.user_id = ici_gs.reviewer_id '
                    . 'AND ud_gs.deputy_user_id = :cert_dep_uid '
                    . 'AND ud_gs.is_active = 1 '
                    . 'AND u_princ_gs.is_active = 1 '
                    . 'AND u_princ_gs.is_anonymized = 0'
                    . ')))';
            }

            $certSql = 'SELECT icc.id, icc.name, icc.status, icc.deadline '
                . 'FROM irm_certification_campaigns icc '
                . 'WHERE ' . $whereClause . ' '
                . 'ORDER BY icc.id DESC '
                . 'LIMIT 5';

            $certStmt = $this->pdo->prepare($certSql);
            $certStmt->execute($certParams);
            foreach ($certStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $subtitle = Translator::trans('portal.global_search.sub_access_review');
                if (!empty($row['status']) || !empty($row['deadline'])) {
                    $parts = array_values(array_filter([
                        !empty($row['status']) ? Translator::trans('portal.global_search.sub_status', ['value' => (string) $row['status']]) : '',
                        !empty($row['deadline']) ? Translator::trans('portal.global_search.sub_deadline', ['date' => (string) $row['deadline']]) : '',
                    ]));
                    $subtitle = implode(' • ', $parts);
                }

                $results[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_irm'),
                    title: (string) $row['name'],
                    subtitle: $subtitle,
                    url: '/irm/certification/' . (int) $row['id'],
                    badge: Translator::trans('portal.global_search.badge_recert'),
                    icon: 'shield',
                );
            }
        }

        return array_slice($results, 0, 5);
    }

    private function searchStatusServices(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $like = '%' . $this->escapeLike($this->toLowerSearch($stripped)) . '%';
        $canViewHidden = ($roleSlug === 'admin')
            || in_array('service_status.view', $userPermissions, true)
            || in_array('service_status.manage', $userPermissions, true);

        $whereParts = [
            '('
            . 'LOWER(ms.name) LIKE :sts_q1 ESCAPE \'!\' '
            . "OR LOWER(COALESCE(ms.description, '')) LIKE :sts_q2 ESCAPE '!' "
            . "OR LOWER(COALESCE(ms.current_status, '')) LIKE :sts_q3 ESCAPE '!'"
            . ')',
        ];
        if (!$canViewHidden) {
            $whereParts[] = 'ms.is_visible_public = 1';
        }

        $params = [
            ':sts_q1' => $like,
            ':sts_q2' => $like,
            ':sts_q3' => $like,
        ];

        $hasGlobalCenterView = ($roleSlug === 'admin') || in_array('service_center.view_all', $userPermissions, true);
        if (!$hasGlobalCenterView) {
            $this->appendConfidentialCenterCondition($whereParts, $params, 'ms.service_center_id', $userId, 'sts_sc');
        }

        $sql = 'SELECT ms.id, ms.name, ms.description, ms.current_status, ms.is_visible_public '
            . 'FROM monitored_services ms '
            . 'LEFT JOIN service_centers sc ON sc.id = ms.service_center_id '
            . 'WHERE ' . implode(' AND ', $whereParts) . ' '
            . 'ORDER BY ms.name ASC '
            . 'LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $desc = $this->truncateSearchSubtitle((string) ($row['description'] ?? ''), 70);
            $isHiddenService = ((int) ($row['is_visible_public'] ?? 1)) === 0;
            $targetUrl = ($isHiddenService && $canViewHidden) ? '/admin/services' : '/status';

            $results[] = new GlobalSearchResultItemDto(
                category: Translator::trans('portal.global_search.cat_status'),
                title: (string) $row['name'],
                subtitle: $desc !== '' ? $desc : Translator::trans('portal.global_search.sub_monitored_svc'),
                url: $targetUrl,
                badge: $this->translateMonitoredServiceStatus((string) ($row['current_status'] ?? 'operational')),
                icon: 'activity',
            );
        }

        return $results;
    }

    private function hasMajorIncidentAccess(int $userId, string $roleSlug, array $userPermissions): bool
    {
        if ($roleSlug === 'admin' || in_array('major_incident.view', $userPermissions, true)) {
            return true;
        }

        return $this->majorIncidentRepository !== null
            && $this->majorIncidentRepository->isUserResponderInAnyMajorIncident($userId);
    }

    private function hasServiceCatalogAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('ticket.create', $userPermissions, true);
    }

    private function canViewAllProcurement(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('procurement.view.all', $userPermissions, true)
            || in_array('procurement.manage', $userPermissions, true);
    }

    private function hasProcurementAccess(string $roleSlug, array $userPermissions): bool
    {
        return $this->canViewAllProcurement($roleSlug, $userPermissions)
            || in_array('procurement.gate.decide', $userPermissions, true)
            || in_array('procurement.create', $userPermissions, true)
            || in_array('procurement.pdf.export', $userPermissions, true)
            || in_array('procurement.reporting', $userPermissions, true)
            || in_array('procurement.clarification.request', $userPermissions, true);
    }

    private function hasContractAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('contract.view', $userPermissions, true);
    }

    private function hasLicenseAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('license.view', $userPermissions, true);
    }

    private function hasIrmPositionAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('irm.positions.manage', $userPermissions, true)
            || in_array('irm.audit.view', $userPermissions, true)
            || in_array('irm.admin', $userPermissions, true)
            || in_array('system.settings', $userPermissions, true);
    }

    private function hasIrmCertificationAccess(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('irm.certification.review', $userPermissions, true)
            || in_array('irm.audit.view', $userPermissions, true)
            || in_array('irm.admin', $userPermissions, true);
    }

    private function hasIrmSearchAccess(string $roleSlug, array $userPermissions): bool
    {
        return $this->hasIrmPositionAccess($roleSlug, $userPermissions)
            || $this->hasIrmCertificationAccess($roleSlug, $userPermissions);
    }

    private function canViewAllServiceCenters(string $roleSlug, array $userPermissions): bool
    {
        return $roleSlug === 'admin'
            || in_array('service_center.view_all', $userPermissions, true);
    }

    /**
     * Verhindert das Auslesen vertraulicher Service-Center-Einträge ohne explizite Bereichszuordnung.
     *
     * @param list<string> $whereParts
     * @param array<string, mixed> $params
     * @param list<string> $extraOrConditions
     */
    private function appendConfidentialCenterCondition(
        array &$whereParts,
        array &$params,
        string $centerColumn,
        int $userId,
        string $paramPrefix,
        array $extraOrConditions = []
    ): void {
        $orClauses = array_merge(['sc.is_confidential IS NULL', 'sc.is_confidential = 0'], $extraOrConditions);

        if ($this->serviceCenterRepository !== null) {
            $centerIds = [];
            foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $center) {
                $cid = match (true) {
                    is_int($center) || is_string($center) => (int) $center,
                    is_array($center) && isset($center['id']) => (int) $center['id'],
                    is_object($center) && isset($center->id) => (int) $center->id,
                    default => 0,
                };
                if ($cid > 0) {
                    $centerIds[$cid] = $cid;
                }
            }

            if (!empty($centerIds)) {
                $inPlaceholders = [];
                $idx = 0;
                foreach (array_values($centerIds) as $cid) {
                    $key = ':' . $paramPrefix . '_' . $idx;
                    $inPlaceholders[] = $key;
                    $params[$key] = $cid;
                    $idx++;
                }
                $orClauses[] = $centerColumn . ' IN (' . implode(', ', $inPlaceholders) . ')';
            }
        }

        $whereParts[] = '(' . implode(' OR ', $orClauses) . ')';
    }

    private function parsePositiveIntQuery(string $query): ?int
    {
        if (preg_match('/^#?(\d+)$/', trim($query), $matches) === 1) {
            $val = (int) $matches[1];
            return $val > 0 ? $val : null;
        }

        return null;
    }

    private function toLowerSearch(string $value): string
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower($value, 'UTF-8')
            : strtolower($value);
    }

    private function truncateSearchSubtitle(string $text, int $maxLength): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
        if ($clean === '') {
            return '';
        }

        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($clean, 'UTF-8') > $maxLength) {
                return mb_substr($clean, 0, max(1, $maxLength - 3), 'UTF-8') . '...';
            }

            return $clean;
        }

        if (strlen($clean) > $maxLength) {
            return substr($clean, 0, max(1, $maxLength - 3)) . '...';
        }

        return $clean;
    }

    private function translateProcurementStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'draft'                    => Translator::trans('portal.global_search.proc_status_draft'),
            'submitted'                => Translator::trans('portal.global_search.proc_status_submitted'),
            'in_review'                => Translator::trans('portal.global_search.proc_status_in_review'),
            'clarification_requested'  => Translator::trans('portal.global_search.proc_status_clarification'),
            'approved'                 => Translator::trans('portal.global_search.proc_status_approved'),
            'approved_with_conditions' => Translator::trans('portal.global_search.proc_status_conditions'),
            'rejected'                 => Translator::trans('portal.global_search.proc_status_rejected'),
            'transitioned'             => Translator::trans('portal.global_search.proc_status_transitioned'),
            'cancelled'                => Translator::trans('portal.global_search.proc_status_cancelled'),
            default                    => $status !== '' ? strtoupper($status) : Translator::trans('portal.global_search.proc_status_default'),
        };
    }

    private function translateContractStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'active'      => Translator::trans('portal.global_search.contract_status_active'),
            'terminating' => Translator::trans('portal.global_search.contract_status_terminating'),
            'expired'     => Translator::trans('portal.global_search.contract_status_expired'),
            'cancelled'   => Translator::trans('portal.global_search.contract_status_cancelled'),
            default       => $status !== '' ? strtoupper($status) : Translator::trans('portal.global_search.contract_status_default'),
        };
    }

    private function translateMonitoredServiceStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'operational'            => Translator::trans('portal.global_search.service_status_operational'),
            'degraded'               => Translator::trans('portal.global_search.service_status_degraded'),
            'outage', 'major_outage' => Translator::trans('portal.global_search.service_status_outage'),
            'maintenance'            => Translator::trans('portal.global_search.service_status_maintenance'),
            default                  => $status !== '' ? strtoupper($status) : Translator::trans('portal.global_search.service_status_default'),
        };
    }

    /**
     * @param list<string> $userPermissions
     */
    private function hasVulnerabilityAccess(string $roleSlug, array $userPermissions): bool
    {
        return in_array($roleSlug, ['admin', 'revisor'], true)
            || in_array('vulnerability.view', $userPermissions, true)
            || in_array('vulnerability.view_own_assets', $userPermissions, true)
            || in_array('vulnerability.view_all', $userPermissions, true)
            || in_array('vulnerability.triage', $userPermissions, true);
    }

    /**
     * Durchsucht Schwachstellen-Findings (streng isoliert nach Service-Center/CI-Eigentum),
     * zentrale Advisories (CVE/CERT-Bund) sowie Patch-Kampagnen (F-084).
     *
     * @param list<string> $userPermissions
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchVulnerabilities(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        $stripped = trim(ltrim($query, '#'));
        if ($stripped === '') {
            return [];
        }

        $items = [];
        $like = '%' . $this->escapeLike($this->toLower($query)) . '%';

        try {
            $accessService = new VulnerabilityAccessService(
                $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo),
                new \App\Repositories\CmdbRepository($this->pdo)
            );
            $allowedSc = $accessService->resolveAllowedServiceCenterIds($userId, $roleSlug, $userPermissions);
            $ownedCis = $accessService->resolveOwnedCiIdsForScope($userId, $roleSlug, $userPermissions);

            // 1. Findings (mit Mandanten-/Vertraulichkeits-Isolation)
            $findingWhere = [
                "(LOWER(f.finding_number) LIKE :vf1 ESCAPE '!' OR LOWER(f.title) LIKE :vf2 ESCAPE '!' OR LOWER(COALESCE(f.host_identifier, '')) LIKE :vf3 ESCAPE '!' OR LOWER(COALESCE(a.cve_id, '')) LIKE :vf4 ESCAPE '!' OR LOWER(a.advisory_key) LIKE :vf5 ESCAPE '!')",
            ];
            $findingParams = [
                ':vf1' => $like,
                ':vf2' => $like,
                ':vf3' => $like,
                ':vf4' => $like,
                ':vf5' => $like,
            ];

            if ($allowedSc !== null) {
                $scopeParts = [];
                if ($allowedSc !== []) {
                    $scPh = [];
                    foreach (array_values($allowedSc) as $idx => $scId) {
                        $k = ':vsc_' . $idx;
                        $scPh[] = $k;
                        $findingParams[$k] = $scId;
                    }
                    $scopeParts[] = 'f.service_center_id IN (' . implode(', ', $scPh) . ')';
                }
                if ($ownedCis !== []) {
                    $ciPh = [];
                    foreach (array_values($ownedCis) as $idx => $ciId) {
                        $k = ':vci_' . $idx;
                        $ciPh[] = $k;
                        $findingParams[$k] = $ciId;
                    }
                    $scopeParts[] = '(f.ci_id IN (' . implode(', ', $ciPh) . ') AND (sc.is_confidential = 0 OR sc.is_confidential IS NULL))';
                }
                $findingWhere[] = $scopeParts !== [] ? '(' . implode(' OR ', $scopeParts) . ')' : '1 = 0';
            }

            $stmt = $this->pdo->prepare("
                SELECT f.id, f.finding_number, f.title, f.effective_risk, f.status, a.cve_id, a.advisory_key
                FROM vulnerability_findings f
                INNER JOIN vulnerability_advisories a ON a.id = f.advisory_id
                LEFT JOIN service_centers sc ON sc.id = f.service_center_id
                WHERE " . implode(' AND ', $findingWhere) . "
                ORDER BY f.risk_score DESC, f.id DESC
                LIMIT 5
            ");
            $stmt->execute($findingParams);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_vulnerabilities'),
                    title:    (string) $row['finding_number'] . ' – ' . (string) $row['title'],
                    subtitle: (string) ($row['cve_id'] ?: $row['advisory_key']) . ' | ' . strtoupper((string) $row['effective_risk']),
                    url:      '/vulnerabilities/findings/' . (int) $row['id'],
                    badge:    (string) $row['status'],
                    icon:     'shield-check'
                );
            }

            // 2. Zentrale Advisories (global lesbar für Nutzer mit vulnerability.view / triage / view_all)
            $canSeeAdvisories = in_array($roleSlug, ['admin', 'revisor'], true)
                || in_array('vulnerability.view', $userPermissions, true)
                || in_array('vulnerability.view_all', $userPermissions, true)
                || in_array('vulnerability.triage', $userPermissions, true);

            if ($canSeeAdvisories) {
                $advStmt = $this->pdo->prepare("
                    SELECT id, advisory_key, cve_id, title, base_severity, triage_status
                    FROM vulnerability_advisories
                    WHERE LOWER(advisory_key) LIKE :va1 ESCAPE '!'
                       OR LOWER(COALESCE(cve_id, '')) LIKE :va2 ESCAPE '!'
                       OR LOWER(title) LIKE :va3 ESCAPE '!'
                    ORDER BY is_kev DESC, id DESC
                    LIMIT 5
                ");
                $advStmt->execute([':va1' => $like, ':va2' => $like, ':va3' => $like]);
                foreach ($advStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $items[] = new GlobalSearchResultItemDto(
                        category: Translator::trans('portal.global_search.cat_vulnerabilities'),
                        title:    (string) $row['advisory_key'] . ' – ' . (string) $row['title'],
                        subtitle: Translator::trans('portal.global_search.sub_advisory_severity', ['severity' => strtoupper((string) $row['base_severity'])]),
                        url:      '/vulnerabilities/advisories/' . (int) $row['id'],
                        badge:    (string) $row['triage_status'],
                        icon:     'globe'
                    );
                }
            }

            // 3. Patch-Kampagnen (Service-Center-isoliert)
            $campWhere = ["(LOWER(c.campaign_number) LIKE :vc1 ESCAPE '!' OR LOWER(c.title) LIKE :vc2 ESCAPE '!')"];
            $campParams = [':vc1' => $like, ':vc2' => $like];
            if ($allowedSc !== null) {
                if ($allowedSc === []) {
                    $campWhere[] = '1 = 0';
                } else {
                    $ph = [];
                    foreach (array_values($allowedSc) as $idx => $scId) {
                        $k = ':vcsc_' . $idx;
                        $ph[] = $k;
                        $campParams[$k] = $scId;
                    }
                    $campWhere[] = 'c.service_center_id IN (' . implode(', ', $ph) . ')';
                }
            }
            $campStmt = $this->pdo->prepare("
                SELECT c.id, c.campaign_number, c.title, c.status
                FROM vulnerability_campaigns c
                WHERE " . implode(' AND ', $campWhere) . "
                ORDER BY c.id DESC
                LIMIT 5
            ");
            $campStmt->execute($campParams);
            foreach ($campStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $items[] = new GlobalSearchResultItemDto(
                    category: Translator::trans('portal.global_search.cat_vulnerabilities'),
                    title:    (string) $row['campaign_number'] . ' – ' . (string) $row['title'],
                    subtitle: Translator::trans('portal.global_search.sub_status', ['value' => (string) $row['status']]),
                    url:      '/vulnerabilities/campaigns/' . (int) $row['id'],
                    badge:    (string) $row['status'],
                    icon:     'layers'
                );
            }
        } catch (Throwable) {
            return [];
        }

        return $items;
    }
}
