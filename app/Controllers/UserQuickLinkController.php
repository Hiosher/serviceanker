<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\QuickLinkCreateDto;
use App\DTOs\QuickLinkUpdateDto;
use App\Exceptions\ValidationException;
use App\Services\UserQuickLinkService;
use Throwable;

final readonly class UserQuickLinkController
{
    public function __construct(
        private UserQuickLinkService $quickLinkService
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $links = $this->quickLinkService->getQuickLinks($userId);
        Response::jsonSuccess([
            'quick_links' => array_map(static fn($link) => $link->toArray(), $links),
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $title = (string) ($request->input('title') ?? '');
        $url = (string) ($request->input('url') ?? '');
        $icon = (string) ($request->input('icon') ?? 'bookmark');

        try {
            $dto = new QuickLinkCreateDto(
                userId: $userId,
                title: $title,
                url: $url,
                icon: $icon,
            );

            $link = $this->quickLinkService->createQuickLink($dto, $userId);
            Response::jsonSuccess([
                'quick_link' => $link->toArray(),
            ], 201);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('portal.messages.quick_link_create_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function update(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $id = (int) ($request->param('id') ?? $request->input('id') ?? 0);
        $title = (string) ($request->input('title') ?? '');
        $url = (string) ($request->input('url') ?? '');
        $icon = (string) ($request->input('icon') ?? 'bookmark');
        $sortOrder = (int) ($request->input('sort_order') ?? 0);

        try {
            $dto = new QuickLinkUpdateDto(
                id: $id,
                userId: $userId,
                title: $title,
                url: $url,
                icon: $icon,
                sortOrder: $sortOrder,
            );

            $updated = $this->quickLinkService->updateQuickLink($dto, $userId);
            Response::jsonSuccess([
                'quick_link' => $updated->toArray(),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('portal.messages.quick_link_update_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function destroy(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $id = (int) ($request->param('id') ?? $request->input('id') ?? 0);

        try {
            $deleted = $this->quickLinkService->deleteQuickLink($id, $userId, $userId);
            if (!$deleted) {
                Response::jsonError(Translator::trans('portal.messages.quick_link_not_found'), 404);
                return;
            }

            Response::jsonSuccess([]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('portal.messages.quick_link_delete_error', ['message' => $e->getMessage()]), 500);
        }
    }

    public function reorder(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('portal.messages.unauthenticated'), 401);
            return;
        }

        $orderedIds = $request->input('ordered_ids', []);
        if (!is_array($orderedIds)) {
            Response::jsonError(Translator::trans('portal.messages.quick_link_invalid_order'), 422);
            return;
        }

        $intIds = array_map(static fn($v) => (int) $v, $orderedIds);

        try {
            $this->quickLinkService->reorderQuickLinks($userId, $intIds, $userId);
            Response::jsonSuccess([]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('portal.messages.quick_link_reorder_error', ['message' => $e->getMessage()]), 500);
        }
    }
}

