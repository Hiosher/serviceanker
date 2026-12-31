<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateKbArticleDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateKbArticleDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\KnowledgeBaseService;

final readonly class KnowledgeBaseController
{
    public function __construct(
        private KnowledgeBaseService $kbService,
    ) {}

    public function index(Request $request): void
    {
        $category = trim((string) $request->input('category', ''));
        $search   = trim((string) $request->input('q', ''));
        $onlyPublic = !Session::isReadOnlyRevisor()
            && !Session::hasPermission('ticket.work')
            && !Session::hasPermission('kb.manage')
            && !Session::hasPermission('system.settings');

        if ($search !== '') {
            $totalArticles = $this->kbService->countSearchArticles(
                query:      $search,
                category:   $category !== '' ? $category : null,
                onlyPublic: $onlyPublic,
            );
            $pagination = PaginationDto::fromRequest(
                request:           $request,
                totalItems:        $totalArticles,
                basePath:          '/kb',
                queryParams:       ['q' => $search, 'category' => $category],
                fullscreenEnabled: false,
            );
            $articles = $this->kbService->searchArticles(
                query:      $search,
                category:   $category !== '' ? $category : null,
                onlyPublic: $onlyPublic,
                limit:      $pagination->limit(),
                offset:     $pagination->offset(),
            );
        } else {
            $totalArticles = $this->kbService->countArticles($category !== '' ? $category : null, $onlyPublic);
            $pagination = PaginationDto::fromRequest(
                request:           $request,
                totalItems:        $totalArticles,
                basePath:          '/kb',
                queryParams:       ['category' => $category],
                fullscreenEnabled: false,
            );
            $articles = $this->kbService->getAllArticles(
                $category !== '' ? $category : null,
                $onlyPublic,
                $pagination->limit(),
                $pagination->offset(),
            );
        }

        View::render('kb/index', [
            'pageTitle'        => Translator::trans('kb.page_title'),
            'articles'         => $articles,
            'totalArticles'    => $totalArticles,
            'pagination'       => $pagination,
            'selectedCategory' => $category,
            'search'           => $search,
            'canManageKb'      => !Session::isReadOnlyRevisor() && (Session::hasPermission('kb.manage') || Session::hasPermission('ticket.work')),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $slugOrId = $id;

        // SA-L09: Erst ohne view_count-Inkrement laden, Autorisierung prüfen und einheitlich 'not_found' melden (kein Oracle)
        $article = is_numeric($slugOrId)
            ? $this->kbService->getArticleById((int) $slugOrId, false)
            : $this->kbService->getArticleBySlug((string) $slugOrId, false);

        $canViewInternal = Session::isReadOnlyRevisor()
            || Session::hasPermission('ticket.work')
            || Session::hasPermission('kb.manage')
            || Session::hasPermission('system.settings');
        if ($article === null || (!$article->isPublic && !$canViewInternal)) {
            Session::flash('error', Translator::trans('kb.messages.not_found'));
            Response::redirect('/kb');
            return;
        }

        $article = $this->kbService->getArticleById($article->id, true) ?? $article;

        View::render('kb/show', [
            'pageTitle'   => Translator::trans('kb.show_page_title', ['title' => $article->title]),
            'article'     => $article,
            'canManageKb' => !Session::isReadOnlyRevisor() && (Session::hasPermission('kb.manage') || Session::hasPermission('ticket.work')),
        ]);
    }

    public function edit(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $article = $this->kbService->getArticleById((int) $id, false);
        if ($article === null) {
            Session::flash('error', Translator::trans('kb.messages.not_found'));
            Response::redirect('/kb');
            return;
        }

        View::render('kb/edit', [
            'pageTitle' => Translator::trans('kb.edit_page_title', ['title' => $article->title]),
            'article'   => $article,
        ]);
    }

    public function update(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $articleId = (int) $id;
        $userId    = (int) Session::get('user_id', 0);

        try {
            $dto = new UpdateKbArticleDto(
                articleId:   $articleId,
                title:       trim((string) $request->input('title', '')),
                category:    trim((string) $request->input('category', 'Allgemein')),
                content:     trim((string) $request->input('content', '')),
                solution:    trim((string) $request->input('solution', '')) ?: null,
                isPublic:    (bool) $request->input('is_public', 1),
                actorUserId: $userId,
                keywords:    trim((string) $request->input('keywords', '')) ?: null,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            $updated = $this->kbService->updateArticle($dto);
            Session::flash('success', Translator::trans('kb.messages.updated', ['title' => $updated->title]));
            Response::redirect('/kb/' . $updated->slug);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/kb/' . $articleId . '/edit');
        } catch (NotFoundException $e) {
            Session::flash('error', Translator::trans('kb.messages.not_found'));
            Response::redirect('/kb');
        }
    }

    public function delete(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $articleId = (int) $id;
        $userId    = (int) Session::get('user_id', 0);

        try {
            $this->kbService->deleteArticle($articleId, $userId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('kb.messages.deleted'));
        } catch (NotFoundException) {
            Session::flash('error', Translator::trans('kb.messages.not_found'));
        }

        Response::redirect('/kb');
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $dto = new CreateKbArticleDto(
                title:      trim((string) $request->input('title', '')),
                category:   trim((string) $request->input('category', 'Allgemein')),
                content:    trim((string) $request->input('content', '')),
                solution:   trim((string) $request->input('solution', '')) ?: null,
                isPublic:   (bool) $request->input('is_public', 1),
                authorId:   $userId,
                keywords:   trim((string) $request->input('keywords', '')) ?: null,
                aiAssisted: filter_var($request->input('ai_assisted', false), FILTER_VALIDATE_BOOL),
            );

            $article = $this->kbService->createArticle($dto);
            Session::flash('success', Translator::trans('kb.messages.published', ['title' => $article->title]));
            Response::redirect("/kb/{$article->slug}");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/kb');
        }
    }

    public function helpful(Request $request, string $id): void
    {
        $id = (int) $id;
        // SA-AUD-L06: Sichtbarkeits- & Existenzprüfung analog show() vor incrementHelpful() (kein Oracle für interne Artikel)
        $article = $this->kbService->getArticleById($id, false);
        $canViewInternal = Session::isReadOnlyRevisor()
            || Session::hasPermission('ticket.work')
            || Session::hasPermission('kb.manage')
            || Session::hasPermission('system.settings');
        if ($article === null || (!$article->isPublic && !$canViewInternal)) {
            if ($request->expectsJson() || $request->isAjax()) {
                Response::json([
                    'success' => false,
                    'data'    => null,
                    'error'   => Translator::trans('kb.messages.not_found'),
                ], 404);
                return;
            }
            Session::flash('error', Translator::trans('kb.messages.not_found'));
            Response::redirect('/kb');
            return;
        }

        $this->kbService->incrementHelpful($id);

        if ($request->expectsJson() || $request->isAjax()) {
            Response::json([
                'success' => true,
                'data'    => ['message' => Translator::trans('kb.messages.feedback_recorded')],
                'error'   => null,
            ]);
            return;
        }

        Session::flash('success', Translator::trans('kb.messages.feedback_thanks'));
        Response::redirect("/kb/{$id}");
    }

    /**
     * Bindet das Benutzer-Handbuch ein (Redirect auf das einheitliche Dokumentations-Center).
     */
    public function userManual(Request $request): void
    {
        Response::redirect('/documentation/user?doc=USER_MANUAL.md');
    }

    /**
     * Bindet das Administrator-Handbuch ein (Redirect auf das einheitliche Dokumentations-Center).
     * Erfordert administrative Berechtigungen (system.settings oder Rolle admin/revisor).
     */
    public function adminManual(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if (!Session::hasPermission('system.settings') && $roleSlug !== 'admin' && !Session::isReadOnlyRevisor()) {
            Session::flash('error', Translator::trans('kb.messages.admin_manual_denied'));
            Response::redirect('/documentation/user');
            return;
        }

        Response::redirect('/documentation/admin?doc=ADMIN_MANUAL.md');
    }
}

