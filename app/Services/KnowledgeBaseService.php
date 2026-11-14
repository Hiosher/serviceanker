<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateKbArticleDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\KbArticle;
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
                    'title'     => $dto->title,
                    'category'  => $dto->category,
                    'keywords'  => $dto->keywords,
                    'is_public' => $dto->isPublic,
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
    public function getAllArticles(?string $category = null, bool $onlyPublic = true): array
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

        $sql .= " ORDER BY kb.helpful_count DESC, kb.view_count DESC, kb.created_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $articles = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $articles[] = KbArticle::fromDatabaseRow($row);
        }

        return $articles;
    }

    /**
     * Ticket Deflection: Sucht asynchron nach passenden Artikeln basierend auf Titel/Problem.
     *
     * @return list<array{id: int, title: string, slug: string, category: string, snippet: string}>
     */
    public function findDeflectionSuggestions(string $titleOrQuery, int $limit = 5): array
    {
        $query = trim($titleOrQuery);
        if (strlen($query) < 3) {
            return [];
        }

        // Keywords extrahieren für Suchabfrage
        $words = preg_split('/\s+/', $query);
        if (!$words) {
            return [];
        }

        $conditions = [];
        $params = [':limit' => $limit];

        foreach (array_slice($words, 0, 5) as $i => $word) {
            $cleanWord = trim($word, " \t\n\r\0\x0B,.-;:_!?\"'");
            if (strlen($cleanWord) >= 3) {
                $conditions[] = "(kb.title LIKE :wt{$i} OR kb.content LIKE :wc{$i})";
                $searchTerm = '%' . $cleanWord . '%';
                $params[":wt{$i}"] = $searchTerm;
                $params[":wc{$i}"] = $searchTerm;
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
