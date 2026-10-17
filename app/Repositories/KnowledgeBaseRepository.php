<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CreateKbArticleDto;
use App\Models\KbArticle;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class KnowledgeBaseRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?KbArticle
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
        return is_array($row) ? KbArticle::fromDatabaseRow($row) : null;
    }

    public function findBySlug(string $slug): ?KbArticle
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
        return is_array($row) ? KbArticle::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<KbArticle>
     */
    public function findAll(?string $category = null, bool $onlyPublic = true): array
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

    public function insert(CreateKbArticleDto $dto, string $slug, DateTimeImmutable $createdAt): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `kb_articles`
                (`title`, `slug`, `category`, `keywords`, `content`, `solution`, `is_public`, `author_id`, `created_at`, `updated_at`)
            VALUES
                (:title, :slug, :category, :keywords, :content, :solution, :is_public, :author_id, :created_at, :updated_at)
        ");

        $formattedDate = $createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt->execute([
            ':title'      => $dto->title,
            ':slug'       => $slug,
            ':category'   => $dto->category,
            ':keywords'   => $dto->keywords !== null && trim($dto->keywords) !== '' ? trim($dto->keywords) : null,
            ':content'    => $dto->content,
            ':solution'   => $dto->solution,
            ':is_public'  => $dto->isPublic ? 1 : 0,
            ':author_id'  => $dto->authorId,
            ':created_at' => $formattedDate,
            ':updated_at' => $formattedDate,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function slugExists(string $slug): bool
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `kb_articles` WHERE `slug` = :slug LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        return (bool) $stmt->fetch();
    }

    public function incrementViews(int $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `kb_articles`
            SET `view_count` = `view_count` + 1
            WHERE `id` = :id
        ");
        $stmt->execute([':id' => $id]);
    }

    public function incrementHelpful(int $id): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `kb_articles`
            SET `helpful_count` = `helpful_count` + 1
            WHERE `id` = :id
        ");
        $stmt->execute([':id' => $id]);
    }

    /**
     * Hybride Volltext- & Schlagwortsuche mit Treffer-Scoring für Deflection.
     *
     * @param list<string> $keywords
     * @return list<array{
     *     article: KbArticle,
     *     score: float,
     *     matched_keywords: list<string>
     * }>
     */
    public function searchWithKeywords(
        string $query,
        array $keywords = [],
        int $limit = 5,
        bool $onlyPublic = true
    ): array {
        $cleanQuery = trim($query);
        $tokens = [];

        if ($this->strLen($cleanQuery) >= 3) {
            $words = preg_split('/\s+/', $cleanQuery) ?: [];
            foreach ($words as $w) {
                $cw = trim($w, " \t\n\r\0\x0B,.-;:_!?\"'");
                if ($this->strLen($cw) >= 3) {
                    $tokens[] = $this->strLower($cw);
                }
            }
        }

        foreach ($keywords as $kw) {
            $ckw = $this->strLower(trim($kw));
            if ($this->strLen($ckw) >= 2 && !in_array($ckw, $tokens, true)) {
                $tokens[] = $ckw;
            }
        }

        if (empty($tokens)) {
            return [];
        }

        // Alle aktiven (und ggf. öffentlichen) Artikel laden und im Speicher scoren
        // Dadurch portable Funktionalität sowohl auf MySQL FULLTEXT als auch mit Prepared Statements/Mock PDO
        $sql = "
            SELECT kb.*, u.first_name, u.last_name
            FROM `kb_articles` kb
            LEFT JOIN `users` u ON kb.author_id = u.id
            WHERE 1=1
        ";
        if ($onlyPublic) {
            $sql .= " AND kb.is_public = 1";
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();

        $scored = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $article = KbArticle::fromDatabaseRow($row);
            $score = 0.0;
            $matched = [];

            $titleLower    = $this->strLower($article->title);
            $contentLower  = $this->strLower($article->content);
            $solutionLower = $this->strLower($article->solution ?? '');
            $keywordsLower = $this->strLower($article->keywords ?? '');

            foreach ($tokens as $token) {
                $tokenMatched = false;

                // Match in Keywords hat die höchste Gewichtung
                if ($keywordsLower !== '' && str_contains($keywordsLower, $token)) {
                    $score += 4.0;
                    $tokenMatched = true;
                }

                // Match im Titel
                if (str_contains($titleLower, $token)) {
                    $score += 3.0;
                    $tokenMatched = true;
                }

                // Match in der Lösung
                if ($solutionLower !== '' && str_contains($solutionLower, $token)) {
                    $score += 2.0;
                    $tokenMatched = true;
                }

                // Match im Problem/Content
                if (str_contains($contentLower, $token)) {
                    $score += 1.0;
                    $tokenMatched = true;
                }

                if ($tokenMatched) {
                    $matched[] = $token;
                }
            }

            if ($score > 0.0) {
                // Zusätzlicher kleiner Boost für hilfreich bewertete Artikel
                $score += min(2.0, $article->helpfulCount * 0.2);

                $scored[] = [
                    'article'          => $article,
                    'score'            => $score,
                    'matched_keywords' => array_values(array_unique($matched)),
                ];
            }
        }

        // Nach Relevanz-Score DESC sortieren
        usort($scored, static function (array $a, array $b): int {
            if ($b['score'] === $a['score']) {
                return $b['article']->helpfulCount <=> $a['article']->helpfulCount;
            }
            return $b['score'] <=> $a['score'] ? -1 : 1;
        });

        return array_slice($scored, 0, $limit);
    }

    private function strLower(string $str): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($str) : strtolower($str);
    }

    private function strLen(string $str): int
    {
        return function_exists('mb_strlen') ? mb_strlen($str) : strlen($str);
    }
}
