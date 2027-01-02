<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Repositories\AuditLogRepository;
use PDO;

/**
 * Domänen-Handler für die Wissensdatenbank (Knowledge Base, F-135).
 *
 * Unterstützt Import und Export von `kb_article` inkl. automatischer Slug-Generierung,
 * Kategorie, Schlagwörtern (`keywords`), Sichtbarkeit (`is_public`) und Autoren-Auflösung
 * (mit Fallback auf den ausführenden Benutzer — niemals `user_id = 1`).
 */
final class KnowledgeImportExportHandler implements DomainImportExportHandlerInterface, DomainImportExportCapabilitiesInterface
{
    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {}

    // =========================================================================
    // 1. METADATEN, FELDSCHEMA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::KNOWLEDGE;
    }

    public function getSupportedEntities(): array
    {
        return [
            'kb_article' => 'Wissensdatenbank-Artikel',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        return [
            'slug' => [
                'label'         => 'URL-Slug (eindeutig, z. B. vpn-einrichtung-homeoffice)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'title' => [
                'label'         => 'Artikeltitel',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => true,
            ],
            'category' => [
                'label'         => 'Kategorie (z. B. Netzwerk & VPN)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'keywords' => [
                'label'         => 'Schlagwörter / Tags (kommagetrennt)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'content' => [
                'label'         => 'Problembeschreibung / Inhalt (Markdown)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'solution' => [
                'label'         => 'Lösung / Schritt-für-Schritt-Anleitung (Markdown)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'is_public' => [
                'label'         => 'Sichtbarkeit (1 = Öffentlich/Self-Service, 0 = Intern)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'author_email' => [
                'label'         => 'Autor (E-Mail, optional – sonst ausführender Benutzer)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
        ];
    }

    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $clean = trim((string) $value);

        if ($matchingKey === 'slug') {
            $stmt = $this->pdo->prepare("SELECT `id` FROM `kb_articles` WHERE `slug` = :val LIMIT 1");
            $stmt->execute([':val' => strtolower($clean)]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }
        if ($matchingKey === 'title') {
            $stmt = $this->pdo->prepare("SELECT `id` FROM `kb_articles` WHERE `title` = :val LIMIT 1");
            $stmt->execute([':val' => $clean]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }

        return null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG & PERSISTENZ
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $title = trim((string) ($data['title'] ?? ''));
        $rawSlug = trim((string) ($data['slug'] ?? ''));
        $slug = $rawSlug !== '' ? self::slugify($rawSlug) : ($title !== '' ? self::slugify($title) : '');

        $existingId = null;
        if ($matchingKey === 'slug' && $slug !== '') {
            $existingId = $this->findExistingIdentifier('kb_article', 'slug', $slug);
        } elseif ($matchingKey === 'title' && $title !== '') {
            $existingId = $this->findExistingIdentifier('kb_article', 'title', $title);
        } elseif ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('kb_article', $matchingKey, trim((string) $data[$matchingKey]));
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["KB-Artikel '{$title}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["KB-Artikel '{$title}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        if ($existingId === null) {
            if ($title === '') {
                $errors[] = "Pflichtfeld 'title' fehlt.";
            }
            if (trim((string) ($data['category'] ?? '')) === '') {
                $errors[] = "Pflichtfeld 'category' fehlt.";
            }
            if (trim((string) ($data['content'] ?? '')) === '') {
                $errors[] = "Pflichtfeld 'content' fehlt.";
            }
            if ($slug === '') {
                $errors[] = "Aus Titel oder Slug konnte kein gültiger URL-Slug erzeugt werden.";
            }
        }

        if ($slug !== '') {
            $slugOwner = $this->findExistingIdentifier('kb_article', 'slug', $slug);
            if ($slugOwner !== null && $slugOwner !== $existingId) {
                $errors[] = "URL-Slug '{$slug}' wird bereits von einem anderen Artikel verwendet.";
            } else {
                $normalized['slug'] = $slug;
            }
        }

        if ($title !== '') {
            $normalized['title'] = $title;
        }
        if (array_key_exists('category', $data) && trim((string) $data['category']) !== '') {
            $cat = trim((string) $data['category']);
            if (strlen($cat) > 100) {
                $errors[] = 'Kategorie überschreitet 100 Zeichen.';
            } else {
                $normalized['category'] = $cat;
            }
        }
        if (array_key_exists('keywords', $data)) {
            $kw = trim((string) ($data['keywords'] ?? ''));
            if (strlen($kw) > 500) {
                $errors[] = 'Schlagwörter überschreiten 500 Zeichen.';
            } else {
                $normalized['keywords'] = $kw !== '' ? $kw : null;
            }
        } elseif ($existingId === null) {
            $normalized['keywords'] = null;
        }

        if (array_key_exists('content', $data) && trim((string) $data['content']) !== '') {
            $normalized['content'] = (string) $data['content'];
        }
        if (array_key_exists('solution', $data)) {
            $sol = trim((string) ($data['solution'] ?? ''));
            $normalized['solution'] = $sol !== '' ? (string) $data['solution'] : null;
        } elseif ($existingId === null) {
            $normalized['solution'] = null;
        }

        if (array_key_exists('is_public', $data) && trim((string) $data['is_public']) !== '') {
            $normalized['is_public'] = in_array(strtolower(trim((string) $data['is_public'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        } elseif ($existingId === null) {
            $normalized['is_public'] = 1;
        }

        if (array_key_exists('author_email', $data)) {
            $authorEmail = trim((string) ($data['author_email'] ?? ''));
            if ($authorEmail !== '') {
                $stmt = $this->pdo->prepare("SELECT `id` FROM `users` WHERE `email` = :email LIMIT 1");
                $stmt->execute([':email' => $authorEmail]);
                $authorId = $stmt->fetchColumn();
                if ($authorId === false) {
                    $errors[] = "Autor mit E-Mail '{$authorEmail}' wurde nicht gefunden.";
                } else {
                    $normalized['author_id'] = (int) $authorId;
                }
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');
        $authorId = isset($data['author_id']) && (int) $data['author_id'] > 0 ? (int) $data['author_id'] : $userId;

        $stmt = $this->pdo->prepare("
            INSERT INTO `kb_articles` (
                `title`, `slug`, `category`, `keywords`, `content`, `solution`,
                `is_public`, `author_id`, `view_count`, `helpful_count`, `created_at`, `updated_at`
            ) VALUES (
                :title, :slug, :category, :keywords, :content, :solution,
                :is_public, :author_id, 0, 0, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            ':title'      => (string) $data['title'],
            ':slug'       => (string) $data['slug'],
            ':category'   => (string) $data['category'],
            ':keywords'   => $data['keywords'] ?? null,
            ':content'    => (string) $data['content'],
            ':solution'   => $data['solution'] ?? null,
            ':is_public'  => (int) ($data['is_public'] ?? 1),
            ':author_id'  => $authorId,
            ':created_at' => $nowStr,
            ':updated_at' => $nowStr,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'kb_article', $newId, 'imported_insert', null, [
                'title'     => $data['title'],
                'slug'      => $data['slug'],
                'category'  => $data['category'],
                'is_public' => $data['is_public'] ?? 1,
            ]),
            $now
        );
        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmtOld = $this->pdo->prepare("SELECT * FROM `kb_articles` WHERE `id` = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];
        foreach (['title', 'slug', 'category', 'keywords', 'content', 'solution', 'is_public', 'author_id'] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[':' . $col] = $data[$col];
            }
        }
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $stmt = $this->pdo->prepare("UPDATE `kb_articles` SET " . implode(', ', $fields) . " WHERE `id` = :id");
        $stmt->execute($params);

        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'kb_article', $id, 'imported_update', $oldRow ?: null, [
                'title'     => $data['title'] ?? ($oldRow['title'] ?? ''),
                'slug'      => $data['slug'] ?? ($oldRow['slug'] ?? ''),
                'category'  => $data['category'] ?? ($oldRow['category'] ?? ''),
                'is_public' => $data['is_public'] ?? ($oldRow['is_public'] ?? 1),
            ]),
            $now
        );
    }

    // =========================================================================
    // 3. DATENEXPORT, FILTER, MUSTERDATEN & ALIASE
    // =========================================================================

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $sql = "
            SELECT k.slug, k.title, k.category, k.keywords, k.content, k.solution,
                   k.is_public, u.email AS author_email, k.view_count, k.helpful_count,
                   k.created_at, k.updated_at
            FROM `kb_articles` k
            LEFT JOIN `users` u ON u.id = k.author_id
            WHERE 1=1
        ";
        $params = [];

        if (!empty($filters['category'])) {
            $catNeedle = '%' . strtr(trim((string) $filters['category']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND k.category LIKE :cat ESCAPE '!'";
            $params[':cat'] = $catNeedle;
        }
        if (isset($filters['is_public']) && $filters['is_public'] !== '' && $filters['is_public'] !== null) {
            $sql .= " AND k.is_public = :is_public";
            $params[':is_public'] = in_array(strtolower((string) $filters['is_public']), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (k.title LIKE :q1 ESCAPE '!' OR k.slug LIKE :q2 ESCAPE '!' OR k.keywords LIKE :q3 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
        }
        $sql .= " ORDER BY k.category ASC, k.title ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        return [
            'category' => [
                'label'       => 'Kategorie',
                'type'        => 'text',
                'placeholder' => 'z. B. Netzwerk & VPN',
            ],
            'is_public' => [
                'label'   => 'Sichtbarkeit',
                'type'    => 'select',
                'options' => ['1' => 'Öffentlich (Self-Service)', '0' => 'Intern (nur Bearbeiter)'],
            ],
            'search' => [
                'label'       => 'Suchbegriff (Titel, Slug, Schlagwörter)',
                'type'        => 'text',
                'placeholder' => 'z. B. VPN oder Passwort',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        return [
            [
                'slug'         => 'vpn-verbindung-einrichten',
                'title'        => 'VPN-Verbindung im Homeoffice einrichten',
                'category'     => 'Netzwerk & VPN',
                'keywords'     => 'vpn, homeoffice, remote, einwahl',
                'content'      => 'So stellst du eine sichere VPN-Verbindung zum Unternehmensnetzwerk her.',
                'solution'     => '1. VPN-Client öffnen. 2. Mit Firmenkonto und MFA anmelden.',
                'is_public'    => '1',
                'author_email' => 'admin@serviceanker.local',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        return [
            'slug'         => ['url_slug', 'key', 'permalink'],
            'title'        => ['titel', 'ueberschrift', 'name', 'betreff'],
            'category'     => ['kategorie', 'bereich', 'thema'],
            'keywords'     => ['schlagwoerter', 'tags', 'stichworte', 'synonyme'],
            'content'      => ['inhalt', 'beschreibung', 'problem', 'body', 'text'],
            'solution'     => ['loesung', 'anleitung', 'schritte', 'workaround'],
            'is_public'    => ['oeffentlich', 'sichtbar', 'public', 'self_service'],
            'author_email' => ['autor', 'verfasser', 'author'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return 'slug';
    }

    private static function slugify(string $raw): string
    {
        $mapped = strtr($raw, [
            'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue',
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        ]);
        $lower = strtolower($mapped);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $lower);
        $slug = trim($slug, '-');
        return substr($slug, 0, 200);
    }
}
