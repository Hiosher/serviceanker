<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCategoryDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\TicketCategory;
use App\Repositories\TicketCategoryRepository;
use PDO;
use Throwable;

/**
 * Zentraler Domänen-Service für Ticket- und Wissenskategorien (F-044).
 * Verwaltet n:m Verknüpfungen mit Service-Centern, Scopes und Revisionssicherheit.
 */
class CategoryService
{
    public function __construct(
        protected PDO $pdo,
        protected TicketCategoryRepository $categoryRepository,
        protected ?AuditLoggerService $auditLogger = null
    ) {}

    public function getCategory(int $id): ?TicketCategory
    {
        return $this->categoryRepository->findById($id);
    }

    public function getCategoryBySlug(string $slug): ?TicketCategory
    {
        return $this->categoryRepository->findBySlug($slug);
    }

    /**
     * @return list<TicketCategory>
     */
    public function listCategories(
        ?int $serviceCenterId = null,
        ?string $scope = null,
        ?string $search = null,
        bool $onlyActive = false
    ): array {
        return $this->categoryRepository->findAll(
            serviceCenterId: $serviceCenterId,
            scope: $scope,
            searchQuery: $search,
            onlyActive: $onlyActive
        );
    }

    /**
     * Liefert alle für ein bestimmtes Service-Center verfügbaren Kategorien
     * (eigene verknüpfte + globale Kategorien).
     *
     * @return list<TicketCategory>
     */
    public function getCategoriesForServiceCenter(
        ?int $serviceCenterId,
        ?string $scope = null,
        bool $onlyActive = true
    ): array {
        return $this->categoryRepository->findForServiceCenter(
            serviceCenterId: $serviceCenterId,
            scope: $scope,
            onlyActive: $onlyActive
        );
    }

    public function createCategory(SaveCategoryDto $dto, ?int $actorUserId = null): TicketCategory
    {
        $validatedDto = $this->validateAndNormalize($dto, null);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $id = $this->categoryRepository->insert($validatedDto);
            $category = $this->categoryRepository->findById($id);

            if ($category === null) {
                throw new NotFoundException('Kategorie konnte nach Erstellung nicht geladen werden.');
            }

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'category',
                    entityId:    $id,
                    action:      'category_created',
                    oldValues:   null,
                    newValues:   $category->toArray(),
                ));
            }

            if ($ownTx) {
                $this->pdo->commit();
            }

            return $category;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCategory(int $id, SaveCategoryDto $dto, ?int $actorUserId = null): TicketCategory
    {
        $existing = $this->categoryRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException("Kategorie mit der ID {$id} wurde nicht gefunden.");
        }

        $validatedDto = $this->validateAndNormalize($dto, $id);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->categoryRepository->update($id, $validatedDto);
            $updated = $this->categoryRepository->findById($id);

            if ($updated === null) {
                throw new NotFoundException("Kategorie mit der ID {$id} konnte nach Aktualisierung nicht geladen werden.");
            }

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'category',
                    entityId:    $id,
                    action:      'category_updated',
                    oldValues:   $existing->toArray(),
                    newValues:   $updated->toArray(),
                ));
            }

            if ($ownTx) {
                $this->pdo->commit();
            }

            return $updated;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleActive(int $id, ?int $actorUserId = null): bool
    {
        $existing = $this->categoryRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException("Kategorie mit der ID {$id} wurde nicht gefunden.");
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $success = $this->categoryRepository->toggleActive($id);
            $updated = $this->categoryRepository->findById($id);

            if ($success && $this->auditLogger !== null && $updated !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'category',
                    entityId:    $id,
                    action:      'category_status_toggled',
                    oldValues:   ['is_active' => $existing->isActive],
                    newValues:   ['is_active' => $updated->isActive],
                ));
            }

            if ($ownTx) {
                $this->pdo->commit();
            }

            return $success;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteCategory(int $id, ?int $actorUserId = null): bool
    {
        $existing = $this->categoryRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException("Kategorie mit der ID {$id} wurde nicht gefunden.");
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $oldValues = $existing->toArray();
            $deleted = $this->categoryRepository->delete($id);

            if ($deleted && $this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'category',
                    entityId:    $id,
                    action:      'category_deleted',
                    oldValues:   $oldValues,
                    newValues:   null,
                ));
            }

            if ($ownTx) {
                $this->pdo->commit();
            }

            return $deleted;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    protected function validateAndNormalize(SaveCategoryDto $dto, ?int $currentId): SaveCategoryDto
    {
        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Name der Kategorie darf nicht leer sein.');
        }

        $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($nameLen > 100) {
            throw new ValidationException('Der Name der Kategorie darf maximal 100 Zeichen lang sein.');
        }

        $slug = trim($dto->slug);
        if ($slug === '') {
            $slug = $this->generateSlug($name);
        } else {
            $slug = $this->generateSlug($slug);
        }

        if ($slug === '') {
            throw new ValidationException('Der technische Schlüssel (Slug) der Kategorie ist ungültig.');
        }

        $slugLen = function_exists('mb_strlen') ? mb_strlen($slug) : strlen($slug);
        if ($slugLen > 100) {
            throw new ValidationException('Der Slug darf maximal 100 Zeichen lang sein.');
        }

        $existingWithSlug = $this->categoryRepository->findBySlug($slug, $currentId);
        if ($existingWithSlug !== null) {
            throw new ValidationException("Der Slug '{$slug}' wird bereits von einer anderen Kategorie verwendet.");
        }

        if (!$dto->isGlobal && empty($dto->serviceCenterIds)) {
            throw new ValidationException('Eine nicht-globale Kategorie muss mindestens einem Service-Center zugewiesen werden.');
        }

        $sanitizedServiceCenterIds = array_values(array_unique(array_filter(
            array_map('intval', $dto->serviceCenterIds),
            static fn (int $id): bool => $id > 0
        )));

        $icon = trim($dto->icon) !== '' ? trim($dto->icon) : 'folder';
        $color = trim($dto->color) !== '' ? trim($dto->color) : 'slate';

        return new SaveCategoryDto(
            name: $name,
            slug: $slug,
            description: $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            icon: $icon,
            color: $color,
            isGlobal: $dto->isGlobal,
            appliesToTickets: $dto->appliesToTickets,
            appliesToKb: $dto->appliesToKb,
            isActive: $dto->isActive,
            sortOrder: $dto->sortOrder,
            serviceCenterIds: $dto->isGlobal ? [] : $sanitizedServiceCenterIds,
        );
    }

    protected function generateSlug(string $text): string
    {
        $text = trim($text);
        $text = str_replace(
            ['ä', 'ö', 'ü', 'ß', 'Ä', 'Ö', 'Ü', '&', '/', '+'],
            ['ae', 'oe', 'ue', 'ss', 'ae', 'oe', 'ue', 'and', '-', '-'],
            $text
        );
        $text = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
        $text = preg_replace('/[^a-z0-9_-]+/u', '-', $text) ?? '';
        return trim($text, '-');
    }
}
