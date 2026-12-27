<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateKbArticleDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateKbArticleDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\KbArticle;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für die Wissensdatenbank (Knowledge Base) und Ticket-Deflection (F-009).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verwaltet Fachartikel inkl. kollisionsfreier Slug-Generierung und liefert Keyword-basierte
 *   Lösungsvorschläge zur Selbsthilfe vor der Ticket-Erstellung.
 * - Alle Schreiboperationen erfolgen atomar mit Audit-Trail-Historisierung (Architekturregel 5 & 7).
 */
final readonly class KnowledgeBaseService
{
    public function __construct(
        private PDO $pdo,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

    public function createArticle(CreateKbArticleDto $dto): KbArticle
    {
        if (trim($dto->title) === '') {
            throw new ValidationException('Der Titel des Wissensdatenbank-Artikels darf nicht leer sein.');
        }

        if (trim($dto->content) === '') {
            throw new ValidationException('Der Inhalt des Artikels darf nicht leer sein.');
        }

        $slug = $this->generateSlug($dto->title);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `kb_articles`
                    (`title`, `slug`, `category`, `keywords`, `content`, `solution`, `is_public`, `author_id`, `created_at`, `updated_at`)
                VALUES
                    (:title, :slug, :category, :keywords, :content, :solution, :is_public, :author_id, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $stmt->execute([
                ':title'     => $dto->title,
                ':slug'      => $slug,
                ':category'  => $dto->category,
                ':keywords'  => $dto->keywords !== null && trim($dto->keywords) !== '' ? trim($dto->keywords) : null,
                ':content'   => $dto->content,
                ':solution'  => $dto->solution,
                ':is_public' => $dto->isPublic ? 1 : 0,
                ':author_id' => $dto->authorId,
            ]);

            $articleId = (int) $this->pdo->lastInsertId();

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->authorId,
                entityType:  'kb_article',
                entityId:    $articleId,
                action:      'kb_article_created',
                oldValues:   null,
                newValues:   [
                    'title'       => $dto->title,
                    'category'    => $dto->category,
                    'keywords'    => $dto->keywords,
                    'is_public'   => $dto->isPublic,
                    'ai_assisted' => $dto->aiAssisted,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $article = $this->getArticleById($articleId, false);
            if ($article === null) {
                throw new NotFoundException("Neu erstellter Artikel {$articleId} nicht gefunden.");
            }

            return $article;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getArticleById(int $id, bool $incrementViews = true): ?KbArticle
    {
        $stmt = $this->pdo->prepare("
            SELECT kb.*, u.first_name, u.last_name
            FROM `kb_articles` kb
            LEFT JOIN `users` u ON kb.author_id = u.id
            WHERE kb.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        if ($incrementViews) {
            $this->pdo->prepare("UPDATE `kb_articles` SET `view_count` = `view_count` + 1 WHERE `id` = :id")
                ->execute([':id' => $id]);
            $row['view_count'] = (int) $row['view_count'] + 1;
        }

        return KbArticle::fromDatabaseRow($row);
    }

    public function getArticleBySlug(string $slug, bool $incrementViews = true): ?KbArticle
    {
        $stmt = $this->pdo->prepare("
            SELECT kb.*, u.first_name, u.last_name
            FROM `kb_articles` kb
            LEFT JOIN `users` u ON kb.author_id = u.id
            WHERE kb.slug = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        if ($incrementViews) {
            $this->pdo->prepare("UPDATE `kb_articles` SET `view_count` = `view_count` + 1 WHERE `id` = :id")
                ->execute([':id' => (int) $row['id']]);
            $row['view_count'] = (int) $row['view_count'] + 1;
        }

        return KbArticle::fromDatabaseRow($row);
    }

    /**
     * @return list<KbArticle>
     */
    public function getAllArticles(?string $category = null, bool $onlyPublic = true, ?int $limit = null, int $offset = 0): array
    {
        $sql = "
            SELECT kb.*, u.first_name, u.last_name
            FROM `kb_articles` kb
            LEFT JOIN `users` u ON kb.author_id = u.id
            WHERE 1=1
        ";
        $params = [];

        if ($onlyPublic) {
            $sql .= " AND kb.is_public = 1";
        }

        if ($category !== null && trim($category) !== '') {
            $sql .= " AND kb.category = :category";
            $params[':category'] = $category;
        }

        $sql .= " ORDER BY kb.helpful_count DESC, kb.view_count DESC, kb.created_at DESC, kb.id DESC";
        if ($limit !== null) {
            $safeLimit = max(1, min(500, $limit));
            $safeOffset = max(0, $offset);
            $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $articles = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $articles[] = KbArticle::fromDatabaseRow($row);
        }

        return $articles;
    }

    public function countArticles(?string $category = null, bool $onlyPublic = true): int
    {
        $sql = "SELECT COUNT(*) FROM `kb_articles` kb WHERE 1=1";
        $params = [];

        if ($onlyPublic) {
            $sql .= " AND kb.is_public = 1";
        }

        if ($category !== null && trim($category) !== '') {
            $sql .= " AND kb.category = :category";
            $params[':category'] = $category;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Portierbare Volltext- und Schlagwortsuche für die Wissensdatenbank (F-093 / F-101).
     * Unterstützt Kategorie-Filter, interne Runbooks (bei $onlyPublic = false),
     * Kurzbegriffe ab 2 Zeichen (z. B. AD, IP, 2FA) sowie Suche über Titel, Inhalt, Lösung und Schlagwörter.
     *
     * @return list<KbArticle>
     */
    public function searchArticles(
        string $query,
        ?string $category = null,
        bool $onlyPublic = true,
        int $limit = 50,
        int $offset = 0,
    ): array {
        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return $this->getAllArticles($category, $onlyPublic, $limit, $offset);
        }

        $built = $this->buildSearchWhereClause($cleanQuery, $category, $onlyPublic);
        if ($built === null) {
            return [];
        }

        $safeLimit = max(1, min(200, $limit));
        $safeOffset = max(0, $offset);
        $sql = "
            SELECT kb.*, u.first_name, u.last_name
            FROM `kb_articles` kb
            LEFT JOIN `users` u ON kb.author_id = u.id
            WHERE {$built['where']}
            ORDER BY kb.helpful_count DESC, kb.view_count DESC, kb.created_at DESC, kb.id DESC
            LIMIT {$safeLimit} OFFSET {$safeOffset}
        ";

        $stmt = $this->pdo->prepare($sql);
        foreach ($built['params'] as $k => $v) {
            $stmt->bindValue($k, (string) $v, PDO::PARAM_STR);
        }
        $stmt->execute();

        $articles = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $articles[] = KbArticle::fromDatabaseRow($row);
        }

        return $articles;
    }

    public function countSearchArticles(string $query, ?string $category = null, bool $onlyPublic = true): int
    {
        $cleanQuery = trim($query);
        if ($cleanQuery === '') {
            return $this->countArticles($category, $onlyPublic);
        }

        $built = $this->buildSearchWhereClause($cleanQuery, $category, $onlyPublic);
        if ($built === null) {
            return 0;
        }

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `kb_articles` kb WHERE {$built['where']}");
        foreach ($built['params'] as $k => $v) {
            $stmt->bindValue($k, (string) $v, PDO::PARAM_STR);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array{where: string, params: array<string, string>}|null
     */
    private function buildSearchWhereClause(string $cleanQuery, ?string $category, bool $onlyPublic): ?array
    {
        $words = preg_split('/\s+/', $cleanQuery) ?: [];
        $tokens = [];
        foreach (array_slice($words, 0, 6) as $word) {
            $cleanWord = trim($word, " \t\n\r\0\x0B,.-;:_!?\"'");
            $len = function_exists('mb_strlen') ? mb_strlen($cleanWord) : strlen($cleanWord);
            if ($len >= 2) {
                $tokens[] = $cleanWord;
            }
        }

        if ($tokens === []) {
            $len = function_exists('mb_strlen') ? mb_strlen($cleanQuery) : strlen($cleanQuery);
            if ($len >= 2) {
                $tokens[] = $cleanQuery;
            } else {
                return null;
            }
        }

        $where = '1=1';
        $params = [];

        if ($onlyPublic) {
            $where .= ' AND kb.is_public = 1';
        }
        if ($category !== null && trim($category) !== '') {
            $where .= ' AND kb.category = :category';
            $params[':category'] = trim($category);
        }

        $tokenClauses = [];
        foreach ($tokens as $i => $tok) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $tok);
            $likeVal = '%' . $escaped . '%';
            $tokenClauses[] = "(kb.title LIKE :qt{$i} ESCAPE '!' OR kb.content LIKE :qc{$i} ESCAPE '!' OR kb.solution LIKE :qs{$i} ESCAPE '!' OR kb.keywords LIKE :qk{$i} ESCAPE '!')";
            $params[":qt{$i}"] = $likeVal;
            $params[":qc{$i}"] = $likeVal;
            $params[":qs{$i}"] = $likeVal;
            $params[":qk{$i}"] = $likeVal;
        }
        $where .= ' AND (' . implode(' AND ', $tokenClauses) . ')';

        return ['where' => $where, 'params' => $params];
    }

    public function updateArticle(UpdateKbArticleDto $dto): KbArticle
    {
        if (trim($dto->title) === '') {
            throw new ValidationException('Der Titel des Wissensdatenbank-Artikels darf nicht leer sein.');
        }
        if (trim($dto->content) === '') {
            throw new ValidationException('Der Inhalt des Artikels darf nicht leer sein.');
        }

        $existing = $this->getArticleById($dto->articleId, false);
        if ($existing === null) {
            throw new NotFoundException("Wissensdatenbank-Artikel #{$dto->articleId} nicht gefunden.");
        }

        $nowUtc = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $cleanKeywords = $dto->keywords !== null && trim($dto->keywords) !== '' ? trim($dto->keywords) : null;
        $cleanSolution = $dto->solution !== null && trim($dto->solution) !== '' ? trim($dto->solution) : null;

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `kb_articles`
                SET `title` = :title,
                    `category` = :category,
                    `keywords` = :keywords,
                    `content` = :content,
                    `solution` = :solution,
                    `is_public` = :is_public,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':title'      => trim($dto->title),
                ':category'   => trim($dto->category) !== '' ? trim($dto->category) : 'Allgemein',
                ':keywords'   => $cleanKeywords,
                ':content'    => trim($dto->content),
                ':solution'   => $cleanSolution,
                ':is_public'  => $dto->isPublic ? 1 : 0,
                ':updated_at' => $nowUtc,
                ':id'         => $dto->articleId,
            ]);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'kb_article',
                entityId:    $dto->articleId,
                action:      'kb_article_updated',
                oldValues:   [
                    'title'     => $existing->title,
                    'category'  => $existing->category,
                    'keywords'  => $existing->keywords,
                    'is_public' => $existing->isPublic,
                ],
                newValues:   [
                    'title'     => trim($dto->title),
                    'category'  => trim($dto->category) !== '' ? trim($dto->category) : 'Allgemein',
                    'keywords'  => $cleanKeywords,
                    'is_public' => $dto->isPublic,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();

            return $this->getArticleById($dto->articleId, false) ?? $existing;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteArticle(int $articleId, int $actorUserId, string $ipAddress = '127.0.0.1', string $userAgent = 'Web'): void
    {
        $existing = $this->getArticleById($articleId, false);
        if ($existing === null) {
            throw new NotFoundException("Wissensdatenbank-Artikel #{$articleId} nicht gefunden.");
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("DELETE FROM `kb_articles` WHERE `id` = :id");
            $stmt->execute([':id' => $articleId]);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'kb_article',
                entityId:    $articleId,
                action:      'kb_article_deleted',
                oldValues:   [
                    'title'     => $existing->title,
                    'slug'      => $existing->slug,
                    'category'  => $existing->category,
                    'is_public' => $existing->isPublic,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ticket Deflection: Sucht asynchron nach passenden Artikeln basierend auf Titel/Problem.
     *
     * @return list<array{id: int, title: string, slug: string, category: string, snippet: string}>
     */
    public function findDeflectionSuggestions(string $titleOrQuery, int $limit = 5): array
    {
        $query = trim($titleOrQuery);
        $qLen = function_exists('mb_strlen') ? mb_strlen($query) : strlen($query);
        if ($qLen < 3) {
            return [];
        }

        // Keywords extrahieren für Suchabfrage (auch 2-Zeichen-Kürzel wie AD, IP, 2FA)
        $words = preg_split('/\s+/', $query);
        if (!$words) {
            return [];
        }

        $conditions = [];
        $params = [':limit' => $limit];

        foreach (array_slice($words, 0, 5) as $i => $word) {
            $cleanWord = trim($word, " \t\n\r\0\x0B,.-;:_!?\"'");
            $wLen = function_exists('mb_strlen') ? mb_strlen($cleanWord) : strlen($cleanWord);
            if ($wLen >= 2) {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanWord);
                $conditions[] = "(kb.title LIKE :wt{$i} ESCAPE '!' OR kb.content LIKE :wc{$i} ESCAPE '!' OR kb.solution LIKE :ws{$i} ESCAPE '!' OR kb.keywords LIKE :wk{$i} ESCAPE '!')";
                $searchTerm = '%' . $escaped . '%';
                $params[":wt{$i}"] = $searchTerm;
                $params[":wc{$i}"] = $searchTerm;
                $params[":ws{$i}"] = $searchTerm;
                $params[":wk{$i}"] = $searchTerm;
            }
        }

        if (empty($conditions)) {
            return [];
        }

        $whereClause = implode(' OR ', $conditions);

        $stmt = $this->pdo->prepare("
            SELECT kb.id, kb.title, kb.slug, kb.category, kb.content, kb.solution
            FROM `kb_articles` kb
            WHERE kb.is_public = 1 AND ({$whereClause})
            ORDER BY kb.helpful_count DESC, kb.view_count DESC
            LIMIT :limit
        ");

        foreach ($params as $k => $v) {
            if ($k === ':limit') {
                $stmt->bindValue($k, (int) $v, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($k, (string) $v, PDO::PARAM_STR);
            }
        }

        $stmt->execute();

        $suggestions = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $content = (string) ($row['solution'] ?: $row['content']);
            $snippet = substr(strip_tags($content), 0, 160) . '...';

            $suggestions[] = [
                'id'       => (int) $row['id'],
                'title'    => (string) $row['title'],
                'slug'     => (string) $row['slug'],
                'category' => (string) $row['category'],
                'snippet'  => $snippet,
            ];
        }

        return $suggestions;
    }

    public function incrementHelpful(int $articleId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `kb_articles`
            SET `helpful_count` = `helpful_count` + 1
            WHERE `id` = :id
        ");
        $stmt->execute([':id' => $articleId]);
    }

    private function generateSlug(string $title): string
    {
        $slug = strtolower(trim($title));
        $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug);
        $slug = trim((string) $slug, '-');

        // Eindeutigkeit sicherstellen
        $base = $slug ?: 'article';
        $unique = $base;
        $counter = 1;

        while (true) {
            $stmt = $this->pdo->prepare("SELECT id FROM `kb_articles` WHERE `slug` = :slug LIMIT 1");
            $stmt->execute([':slug' => $unique]);
            if (!$stmt->fetch()) {
                return $unique;
            }
            $unique = $base . '-' . (++$counter);
        }
    }
}
