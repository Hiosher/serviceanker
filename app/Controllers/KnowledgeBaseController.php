<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateKbArticleDto;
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
        $onlyPublic = !Session::hasPermission('ticket.work')
            && !Session::hasPermission('kb.manage')
            && !Session::hasPermission('system.settings');

        if ($search !== '') {
            $suggestions = $this->kbService->findDeflectionSuggestions($search, 20);
            $articles = [];
            foreach ($suggestions as $s) {
                $art = $this->kbService->getArticleById($s['id'], false);
                if ($art !== null) {
                    $articles[] = $art;
                }
            }
        } else {
            $articles = $this->kbService->getAllArticles($category !== '' ? $category : null, $onlyPublic);
        }

        View::render('kb/index', [
            'pageTitle'        => Translator::trans('kb.page_title'),
            'articles'        => $articles,
            'selectedCategory'=> $category,
            'search'          => $search,
            'canManageKb'     => !Session::isReadOnlyRevisor() && (Session::hasPermission('kb.manage') || Session::hasPermission('ticket.work')),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $slugOrId = $id;
        $roleSlug = (string) Session::get('role_slug', 'requester');

        $article = is_numeric($slugOrId)
            ? $this->kbService->getArticleById((int) $slugOrId)
            : $this->kbService->getArticleBySlug((string) $slugOrId);

        if ($article === null) {
            Session::flash('error', Translator::trans('kb.messages.not_found'));
            Response::redirect('/kb');
            return;
        }

        $canViewInternal = Session::hasPermission('ticket.work')
            || Session::hasPermission('kb.manage')
            || Session::hasPermission('system.settings');
        if (!$article->isPublic && !$canViewInternal) {
            Session::flash('error', Translator::trans('kb.messages.internal_only'));
            Response::redirect('/kb');
            return;
        }

        View::render('kb/show', [
            'pageTitle' => Translator::trans('kb.show_page_title', ['title' => $article->title]),
            'article'   => $article,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $dto = new CreateKbArticleDto(
                title:     trim((string) $request->input('title', '')),
                category:  trim((string) $request->input('category', 'Allgemein')),
                content:   trim((string) $request->input('content', '')),
                solution:  trim((string) $request->input('solution', '')) ?: null,
                isPublic:  (bool) $request->input('is_public', 1),
                authorId:  $userId,
                keywords:  trim((string) $request->input('keywords', '')) ?: null,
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

