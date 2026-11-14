<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\GlobalSearchResponseDto;
use App\DTOs\GlobalSearchResultItemDto;
use App\Enums\SystemModule;
use PDO;
use Throwable;

/**
 * Domänen-Service für die globale, modulübergreifende Schnellsuche (Command Palette / Spotlight, F-020).
 *
 * Verantwortlichkeiten & Sicherheitsgrenzen:
 * - Durchsucht nur aktivierte Systemmodule (`SystemModule`) und prüft vor jeder Teilabfrage die
 *   RBAC-Berechtigungen des aufrufenden Benutzers.
 * - Erzwingt bei Endanwendern (`requester` bzw. nur `ticket.view.own`) eine strikte Mandanten-/Eigentümerfilterung
 *   (`creator_id = :user_id`), sodass fremde Tickets niemals über Suchvorschläge offengelegt werden.
 */
final readonly class GlobalSearchService
{
    public function __construct(
        private PDO $pdo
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

        // 1. Tickets
        if ($this->isModuleActive(SystemModule::TICKETING)) {
            $ticketItems = $this->searchTickets($cleanQuery, $userId, $roleSlug, $userPermissions);
            if (!empty($ticketItems)) {
                $resultsByCategory['Tickets'] = $ticketItems;
                $totalCount += count($ticketItems);
            }
        }

        // 2. CMDB Assets
        if ($this->isModuleActive(SystemModule::CMDB) && $this->hasCmdbAccess($roleSlug, $userPermissions)) {
            $cmdbItems = $this->searchCmdb($cleanQuery);
            if (!empty($cmdbItems)) {
                $resultsByCategory['CMDB Assets'] = $cmdbItems;
                $totalCount += count($cmdbItems);
            }
        }

        // 3. Knowledge Base
        if ($this->isModuleActive(SystemModule::KNOWLEDGE_BASE)) {
            $kbItems = $this->searchKb($cleanQuery);
            if (!empty($kbItems)) {
                $resultsByCategory['Wissensdatenbank'] = $kbItems;
                $totalCount += count($kbItems);
            }
        }

        // 4. Benutzer & Kontakte
        if ($this->hasUserAccess($roleSlug, $userPermissions)) {
            $userItems = $this->searchUsers($cleanQuery, $roleSlug);
            if (!empty($userItems)) {
                $resultsByCategory['Benutzer & Kontakte'] = $userItems;
                $totalCount += count($userItems);
            }
        }

        // 5. Enterprise Changes
        if ($this->isModuleActive(SystemModule::CHANGE_MANAGEMENT) && $this->hasChangeAccess($roleSlug, $userPermissions)) {
            $changeItems = $this->searchChanges($cleanQuery);
            if (!empty($changeItems)) {
                $resultsByCategory['Changes'] = $changeItems;
                $totalCount += count($changeItems);
            }
        }

        // 6. Problem Management
        if ($this->isModuleActive(SystemModule::PROBLEM_MANAGEMENT) && $this->hasProblemAccess($roleSlug, $userPermissions)) {
            $problemItems = $this->searchProblems($cleanQuery);
            if (!empty($problemItems)) {
                $resultsByCategory['Problems'] = $problemItems;
                $totalCount += count($problemItems);
            }
        }

        return new GlobalSearchResponseDto(
            query: $cleanQuery,
            totalCount: $totalCount,
            resultsByCategory: $resultsByCategory
        );
    }

    /**
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchTickets(string $query, int $userId, string $roleSlug, array $userPermissions): array
    {
        try {
            $likeQuery = '%' . $query . '%';
            $numQuery = ltrim($query, '#');

            $onlyOwn = ($roleSlug === 'requester')
                || (in_array('ticket.view.own', $userPermissions, true) && !in_array('ticket.view.all', $userPermissions, true) && !in_array($roleSlug, ['admin', 'teamlead', 'agent', 'revisor'], true));

            $sql = "
                SELECT t.id, t.ticket_number, t.title, t.status, t.ticket_type,
                       u.first_name AS creator_first_name, u.last_name AS creator_last_name
                FROM tickets t
                LEFT JOIN users u ON u.id = t.creator_id
                WHERE (t.ticket_number LIKE :q OR t.title LIKE :q OR t.ticket_number LIKE :num_q)
            ";

            if ($onlyOwn) {
                $sql .= " AND t.creator_id = :user_id";
            }

            $sql .= " ORDER BY t.id DESC LIMIT 5";

            $stmt = $this->pdo->prepare($sql);
            $params = [
                ':q' => $likeQuery,
                ':num_q' => '%' . $numQuery . '%',
            ];
            if ($onlyOwn) {
                $params[':user_id'] = $userId;
            }

            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $num = (string) ($row['ticket_number'] ?: ('#' . $row['id']));
                $title = (string) ($row['title'] ?? '');
                $status = (string) ($row['status'] ?? 'new');
                $type = (string) ($row['ticket_type'] ?? 'incident');
                $creator = trim(($row['creator_first_name'] ?? '') . ' ' . ($row['creator_last_name'] ?? ''));

                $subtitleParts = [];
                $subtitleParts[] = 'Status: ' . $status;
                $subtitleParts[] = 'Typ: ' . $type;
                if ($creator !== '') {
                    $subtitleParts[] = 'Melder: ' . $creator;
                }

                $items[] = new GlobalSearchResultItemDto(
                    category: 'Tickets',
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
            $likeQuery = '%' . $query . '%';

            $stmt = $this->pdo->prepare("
                SELECT ci.id, ci.ci_number, ci.asset_tag, ci.name, ci.type, ci.status, ci.ip_address
                FROM configuration_items ci
                WHERE (ci.name LIKE :q OR ci.ci_number LIKE :q OR ci.asset_tag LIKE :q OR ci.ip_address LIKE :q)
                ORDER BY ci.id DESC
                LIMIT 5
            ");
            $stmt->execute([':q' => $likeQuery]);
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

                $subtitleParts = ['Typ: ' . $type];
                if ($ip !== null) {
                    $subtitleParts[] = 'IP: ' . $ip;
                }
                $subtitleParts[] = 'Status: ' . $status;

                $items[] = new GlobalSearchResultItemDto(
                    category: 'CMDB Assets',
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
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchKb(string $query): array
    {
        try {
            $likeQuery = '%' . $query . '%';

            $stmt = $this->pdo->prepare("
                SELECT kb.id, kb.title, kb.category
                FROM kb_articles kb
                WHERE kb.is_published = 1 AND (kb.title LIKE :q OR kb.keywords LIKE :q)
                ORDER BY kb.id DESC
                LIMIT 5
            ");
            $stmt->execute([':q' => $likeQuery]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $items[] = new GlobalSearchResultItemDto(
                    category: 'Wissensdatenbank',
                    title: (string) $row['title'],
                    subtitle: 'Kategorie: ' . (string) ($row['category'] ?? 'Allgemein'),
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
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchUsers(string $query, string $roleSlug): array
    {
        try {
            $likeQuery = '%' . $query . '%';

            $stmt = $this->pdo->prepare("
                SELECT u.id, u.first_name, u.last_name, u.email, u.username, r.slug AS role_slug, r.name AS role_name
                FROM users u
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE u.is_active = 1 AND (u.first_name LIKE :q OR u.last_name LIKE :q OR u.email LIKE :q OR u.username LIKE :q)
                ORDER BY u.id ASC
                LIMIT 5
            ");
            $stmt->execute([':q' => $likeQuery]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                $email = (string) ($row['email'] ?? '');
                $roleLabel = (string) ($row['role_name'] ?? $row['role_slug'] ?? 'Benutzer');

                $url = ($roleSlug === 'admin')
                    ? '/admin/users/' . $row['id'] . '/edit'
                    : 'mailto:' . $email;

                $items[] = new GlobalSearchResultItemDto(
                    category: 'Benutzer & Kontakte',
                    title: $name !== '' ? $name : $email,
                    subtitle: 'E-Mail: ' . $email . ' | Rolle: ' . $roleLabel,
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
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchChanges(string $query): array
    {
        try {
            $likeQuery = '%' . $query . '%';

            $stmt = $this->pdo->prepare("
                SELECT c.id, c.change_number, c.title, c.current_phase, c.change_type
                FROM changes c
                WHERE (c.change_number LIKE :q OR c.title LIKE :q)
                ORDER BY c.id DESC
                LIMIT 5
            ");
            $stmt->execute([':q' => $likeQuery]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $num = (string) ($row['change_number'] ?? ('CHG#' . $row['id']));
                $phase = (string) ($row['current_phase'] ?? 'draft');
                $type = (string) ($row['change_type'] ?? 'standard');

                $items[] = new GlobalSearchResultItemDto(
                    category: 'Changes',
                    title: $num . ' – ' . (string) ($row['title'] ?? ''),
                    subtitle: 'Phase: ' . $phase . ' | Typ: ' . $type,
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
     * @return list<GlobalSearchResultItemDto>
     */
    private function searchProblems(string $query): array
    {
        try {
            $likeQuery = '%' . $query . '%';

            $stmt = $this->pdo->prepare("
                SELECT p.id, p.problem_number, p.title, p.status, p.priority
                FROM problems p
                WHERE (p.problem_number LIKE :q OR p.title LIKE :q)
                ORDER BY p.id DESC
                LIMIT 5
            ");
            $stmt->execute([':q' => $likeQuery]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $items = [];
            foreach ($rows as $row) {
                $num = (string) ($row['problem_number'] ?? ('PRB#' . $row['id']));
                $status = (string) ($row['status'] ?? 'draft');
                $prio = (string) ($row['priority'] ?? 'p3_medium');

                $items[] = new GlobalSearchResultItemDto(
                    category: 'Problems',
                    title: $num . ' – ' . (string) ($row['title'] ?? ''),
                    subtitle: 'Status: ' . $status . ' | Prio: ' . $prio,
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

    private function isModuleActive(SystemModule $module): bool
    {
        if (function_exists('is_module_enabled')) {
            return is_module_enabled($module);
        }
        return true;
    }

    private function hasCmdbAccess(string $roleSlug, array $userPermissions): bool
    {
        return in_array('cmdb.view', $userPermissions, true)
            || in_array($roleSlug, ['admin', 'agent', 'teamlead', 'revisor'], true);
    }

    private function hasUserAccess(string $roleSlug, array $userPermissions): bool
    {
        return in_array('user.view', $userPermissions, true)
            || in_array($roleSlug, ['admin', 'agent', 'teamlead', 'revisor', 'requester', 'approver'], true);
    }

    private function hasChangeAccess(string $roleSlug, array $userPermissions): bool
    {
        return in_array('change.view', $userPermissions, true)
            || in_array($roleSlug, ['admin', 'teamlead', 'agent', 'revisor'], true);
    }

    private function hasProblemAccess(string $roleSlug, array $userPermissions): bool
    {
        return in_array('problem.view', $userPermissions, true)
            || in_array($roleSlug, ['admin', 'teamlead', 'agent', 'revisor'], true);
    }
}
