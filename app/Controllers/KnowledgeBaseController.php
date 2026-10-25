<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $onlyPublic = ($roleSlug === 'requester');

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
            'articles'        => $articles,
            'selectedCategory'=> $category,
            'search'          => $search,
            'canManageKb'     => Session::hasPermission('ticket.work') || Session::hasPermission('system.settings'),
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
            Session::flash('error', 'Wissensdatenbank-Artikel nicht gefunden.');
            Response::redirect('/kb');
            return;
        }

        if (!$article->isPublic && $roleSlug === 'requester') {
            Session::flash('error', 'Dieser Artikel ist nur für interne IT-Mitarbeiter sichtbar.');
            Response::redirect('/kb');
            return;
        }

        View::render('kb/show', [
            'article' => $article,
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
            Session::flash('success', "Artikel '{$article->title}' wurde veröffentlicht.");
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
                'data'    => ['message' => 'Feedback erfasst.'],
                'error'   => null,
            ]);
            return;
        }

        Session::flash('success', 'Vielen Dank für Ihre Rückmeldung!');
        Response::redirect("/kb/{$id}");
    }

    /**
     * Bindet das Benutzer-Handbuch direkt in die Wissensdatenbank (/kb) ein.
     */
    public function userManual(Request $request): void
    {
        $manualPath = dirname(__DIR__, 2) . '/docs/USER_MANUAL.md';
        if (!file_exists($manualPath)) {
            Session::flash('error', 'Benutzer-Handbuch konnte nicht gefunden werden.');
            Response::redirect('/kb');
            return;
        }

        $rawMarkdown = (string) file_get_contents($manualPath);
        $htmlContent = \App\Core\MarkdownHelper::render($rawMarkdown);

        View::render('kb/manual', [
            'title'       => 'Benutzer-Handbuch (User Manual)',
            'manualType'  => 'user',
            'htmlContent' => $htmlContent,
            'rawMarkdown' => $rawMarkdown,
        ]);
    }

    /**
     * Bindet das Administrator-Handbuch direkt in die Wissensdatenbank (/kb) ein.
     * Erfordert administrative Berechtigungen (system.settings oder Rolle admin).
     */
    public function adminManual(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if (!Session::hasPermission('system.settings') && $roleSlug !== 'admin') {
            Session::flash('error', 'Zugriff verweigert: Das Administrator-Handbuch erfordert Administrationsrechte.');
            Response::redirect('/kb');
            return;
        }

        $manualPath = dirname(__DIR__, 2) . '/docs/ADMIN_MANUAL.md';
        if (!file_exists($manualPath)) {
            Session::flash('error', 'Administrator-Handbuch konnte nicht gefunden werden.');
            Response::redirect('/kb');
            return;
        }

        $rawMarkdown = (string) file_get_contents($manualPath);
        $htmlContent = \App\Core\MarkdownHelper::render($rawMarkdown);

        View::render('kb/manual', [
            'title'       => 'Administrator-Handbuch (Admin Manual)',
            'manualType'  => 'admin',
            'htmlContent' => $htmlContent,
            'rawMarkdown' => $rawMarkdown,
        ]);
    }
}

