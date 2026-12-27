<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Translator;
use App\DTOs\QuickLinkCreateDto;
use App\DTOs\QuickLinkUpdateDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Models\UserQuickLink;
use App\Repositories\UserQuickLinkRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für persönliche Schnellzugriffe (Quick-Links) in der Seitennavigation.
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Begrenzt die Anzahl auf maximal 8 Quick-Links pro Benutzer, validiert Icons gegen eine Whitelist (`ALLOWED_ICONS`)
 *   und lässt als Ziel-URLs ausschließlich interne Pfade (`/`) oder `http(s)://`-Links zu (Schutz vor `javascript:`-XSS).
 */
final readonly class UserQuickLinkService
{
    public const MAX_QUICK_LINKS_PER_USER = 8;

    public const ALLOWED_ICONS = [
        'bookmark', 'ticket', 'server', 'book-open', 'users', 'git-pull-request',
        'alert-triangle', 'shield', 'folder', 'grid', 'calendar', 'file-text',
        'plus', 'settings', 'help-circle', 'activity', 'clipboard', 'database',
        'layers', 'clock', 'check-circle', 'star',
    ];

    public function __construct(
        private UserQuickLinkRepository $repository,
        private AuditLoggerService $auditLogger,
        private PDO $pdo,
    ) {}

    /**
     * @return list<UserQuickLink>
     */
    public function getQuickLinks(int $userId): array
    {
        return $this->repository->findByUserId($userId);
    }

    public function createQuickLink(QuickLinkCreateDto $dto, int $actorUserId): UserQuickLink
    {
        $this->validateData($dto->title, $dto->url, $dto->icon);

        $currentCount = $this->repository->countByUserId($dto->userId);
        if ($currentCount >= self::MAX_QUICK_LINKS_PER_USER) {
            throw new ValidationException(Translator::trans('common.quick_links.max_reached', ['max' => self::MAX_QUICK_LINKS_PER_USER]));
        }

        $existing = $this->repository->findByUserAndUrl($dto->userId, $dto->url);
        if ($existing !== null) {
            throw new ValidationException(Translator::trans('common.quick_links.already_pinned'));
        }

        $cleanDto = new QuickLinkCreateDto(
            userId: $dto->userId,
            title: trim($dto->title),
            url: $this->sanitizeUrl($dto->url),
            icon: in_array($dto->icon, self::ALLOWED_ICONS, true) ? $dto->icon : 'bookmark',
            sortOrder: $dto->sortOrder > 0 ? $dto->sortOrder : $currentCount
        );

        $this->pdo->beginTransaction();
        try {
            $link = $this->repository->create($cleanDto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'user_quick_link',
                entityId: $link->id,
                action: 'user_quick_link_created',
                oldValues: null,
                newValues: $link->toArray()
            ));

            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return $link;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateQuickLink(QuickLinkUpdateDto $dto, int $actorUserId): UserQuickLink
    {
        $existing = $this->repository->findById($dto->id);
        if ($existing === null || $existing->userId !== $dto->userId) {
            throw new ValidationException(Translator::trans('common.quick_links.not_found'));
        }

        $this->validateData($dto->title, $dto->url, $dto->icon);

        $cleanDto = new QuickLinkUpdateDto(
            id: $dto->id,
            userId: $dto->userId,
            title: trim($dto->title),
            url: $this->sanitizeUrl($dto->url),
            icon: in_array($dto->icon, self::ALLOWED_ICONS, true) ? $dto->icon : 'bookmark',
            sortOrder: $dto->sortOrder
        );

        $this->pdo->beginTransaction();
        try {
            $updated = $this->repository->update($cleanDto);
            if ($updated === null) {
                throw new ValidationException(Translator::trans('common.quick_links.update_failed'));
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'user_quick_link',
                entityId: $updated->id,
                action: 'user_quick_link_updated',
                oldValues: $existing->toArray(),
                newValues: $updated->toArray()
            ));

            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return $updated;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteQuickLink(int $id, int $userId, int $actorUserId): bool
    {
        $existing = $this->repository->findById($id);
        if ($existing === null || $existing->userId !== $userId) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $deleted = $this->repository->delete($id, $userId);

            if ($deleted) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType: 'user_quick_link',
                    entityId: $id,
                    action: 'user_quick_link_deleted',
                    oldValues: $existing->toArray(),
                    newValues: null
                ));
            }

            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return $deleted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param int $userId
     * @param list<int> $orderedIds
     */
    public function reorderQuickLinks(int $userId, array $orderedIds, int $actorUserId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->repository->updateSortOrders($userId, $orderedIds);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'user_quick_link',
                entityId: $userId,
                action: 'user_quick_links_reordered',
                oldValues: null,
                newValues: ['ordered_ids' => $orderedIds]
            ));

            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function validateData(string $title, string $url, string $icon): void
    {
        $trimmedTitle = trim($title);
        if ($trimmedTitle === '') {
            throw new ValidationException(Translator::trans('common.quick_links.name_required'));
        }

        $titleLength = function_exists('mb_strlen') ? mb_strlen($trimmedTitle) : strlen($trimmedTitle);
        if ($titleLength > 60) {
            throw new ValidationException(Translator::trans('common.quick_links.name_too_long'));
        }

        $trimmedUrl = trim($url);
        if ($trimmedUrl === '') {
            throw new ValidationException(Translator::trans('common.quick_links.url_required'));
        }

        if (
            !str_starts_with($trimmedUrl, '/')
            || str_starts_with($trimmedUrl, '//')
            || str_starts_with($trimmedUrl, '/\\')
            || str_starts_with(strtolower($trimmedUrl), '/%5c')
            || preg_match('/[\x00-\x1F\x7F]/', $trimmedUrl) === 1
        ) {
            throw new ValidationException(Translator::trans('common.quick_links.url_relative'));
        }

        if (str_contains($trimmedUrl, '<') || str_contains($trimmedUrl, '>') || str_contains($trimmedUrl, '"')) {
            throw new ValidationException(Translator::trans('common.quick_links.url_invalid'));
        }
    }

    private function sanitizeUrl(string $url): string
    {
        $clean = trim($url);
        if (!str_starts_with($clean, '/')) {
            $clean = '/' . ltrim($clean, '/');
        }
        return $clean;
    }
}
