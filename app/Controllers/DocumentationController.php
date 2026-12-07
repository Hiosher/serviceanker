<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\Core\MarkdownHelper;
use App\Services\DocumentationVisibilityService;

/**
 * Zentrales Dokumentations-Center für alle System- und Benutzerdokumentationen.
 *
 * Bietet getrennte, rollenbasierte Routen:
 * - /documentation (Zentrale Weiche / Smart Redirect)
 * - /documentation/admin (Master-, Architektur- und Feature-Dokumente für Admins und Revisoren)
 * - /documentation/user (Rollengefilterte Dokumente für Melder, Fach- und Bearbeiterrollen)
 */
final class DocumentationController
{
    private ?DocumentationVisibilityService $visibilityService = null;

    public function __construct(?DocumentationVisibilityService $visibilityService = null)
    {
        $this->visibilityService = $visibilityService;
    }

    private function visibilityService(): DocumentationVisibilityService
    {
        return $this->visibilityService ??= new DocumentationVisibilityService();
    }

    /**
     * Alle 16 Benutzer-Modulhandbücher (Anwendungs-Basis + 15 Systemmodule).
     *
     * @var list<string>
     */
    private const ALL_MODULE_USER_DOCS = DocumentationVisibilityService::ALL_MODULE_USER_DOCS;

    /**
     * Alle 16 Admin-Modulhandbücher (Anwendungs-Basis + 15 Systemmodule).
     *
     * @var list<string>
     */
    private const ALL_MODULE_ADMIN_DOCS = DocumentationVisibilityService::ALL_MODULE_ADMIN_DOCS;

    /**
     * Erlaubte Dokumente pro Benutzerrolle (Whitelist).
     * Rollen mit system.settings oder 'admin' haben unbeschränkten Vollzugriff.
     *
     * @var array<string, list<string>>
     */
    private const ROLE_ALLOWED_DOCS = DocumentationVisibilityService::ROLE_ALLOWED_DOCS;

    /**
     * Zentrale Einstiegsweiche (/documentation).
     * Leitet Administratoren und Revisoren auf /documentation/admin, alle anderen auf /documentation/user weiter.
     */
    public function index(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasAdminAccess = Session::hasPermission('system.settings') || in_array($roleSlug, ['admin', 'revisor'], true);

        $docParam = $request->query('doc');
        $querySuffix = $docParam !== null ? '?doc=' . urlencode((string) $docParam) : '';

        if ($hasAdminAccess) {
            Response::redirect('/documentation/admin' . $querySuffix);
            return;
        }

        Response::redirect('/documentation/user' . $querySuffix);
    }

    /**
     * Administratives Dokumentations-Center (/documentation/admin).
     * Vollzugriff für Admins, rollenbezogener Prüfungszugriff für Revisoren.
     */
    public function admin(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasAdminAccess = Session::hasPermission('system.settings') || in_array($roleSlug, ['admin', 'revisor'], true);

        if (!$hasAdminAccess) {
            Session::flash('error', Translator::trans('common.documentation.admin_access_denied'));
            Response::redirect('/documentation/user');
            return;
        }

        $defaultDoc = ($roleSlug === 'revisor' && !Session::hasPermission('system.settings')) ? 'ADMIN_MANUAL.md' : 'TECHNICAL_DOCUMENTATION.md';
        $requestedDoc = (string) $request->query('doc', $defaultDoc);

        $this->renderDocumentationCenter(
            request: $request,
            requestedDoc: $requestedDoc,
            defaultDoc: $defaultDoc,
            docBasePath: '/documentation/admin',
            roleSlug: $roleSlug,
            isAdminArea: true
        );
    }

    /**
     * Benutzer- und Bearbeiter-Dokumentations-Center (/documentation/user).
     * Zugänglich für alle angemeldeten Benutzer mit rollenbasierter Katalogfilterung.
     */
    public function user(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $defaultDoc = 'USER_MANUAL.md';
        $requestedDoc = (string) $request->query('doc', '');

        $this->renderDocumentationCenter(
            request: $request,
            requestedDoc: $requestedDoc,
            defaultDoc: $defaultDoc,
            docBasePath: '/documentation/user',
            roleSlug: $roleSlug,
            isAdminArea: false
        );
    }

    /**
     * Kompatibilitäts-Redirect von /admin/documentation auf /documentation/admin.
     */
    public function adminRedirect(Request $request): void
    {
        $doc = $request->query('doc');
        $suffix = $doc !== null ? '?doc=' . urlencode((string) $doc) : '';
        Response::redirect('/documentation/admin' . $suffix);
    }

    /**
     * Kompatibilitäts-Redirect von /kb/manual/user auf /documentation/user?doc=USER_MANUAL.md.
     */
    public function userManualRedirect(Request $request): void
    {
        Response::redirect('/documentation/user?doc=USER_MANUAL.md');
    }

    /**
     * Kompatibilitäts-Redirect von /kb/manual/admin auf /documentation/admin?doc=ADMIN_MANUAL.md.
     */
    public function adminManualRedirect(Request $request): void
    {
        Response::redirect('/documentation/admin?doc=ADMIN_MANUAL.md');
    }

    /**
     * Rendert das Dokumentations-Center für den gegebenen Kontext.
     */
    private function renderDocumentationCenter(
        Request $request,
        string $requestedDoc,
        string $defaultDoc,
        string $docBasePath,
        string $roleSlug,
        bool $isAdminArea
    ): void {
        $allowedDocs = $this->getAllowedDocsForRole($roleSlug);

        // Leerzustand, wenn für diese Rolle aktuell kein einziges Dokument freigegeben ist (F-067)
        if ($allowedDocs !== null && $allowedDocs === []) {
            View::render('admin/settings/documentation', [
                'pageTitle'        => Translator::trans('common.documentation.center_page_title'),
                'htmlContent'      => '',
                'rawMarkdown'      => '',
                'docSize'          => 0,
                'docCatalog'       => [
                    'master'               => [],
                    'user_manuals'         => [],
                    'module_user_manuals'  => [],
                    'module_admin_manuals' => [],
                    'architecture'         => [],
                    'features'             => [],
                ],
                'selectedDoc'      => '',
                'selectedDocTitle' => Translator::trans('common.documentation.center_title'),
                'docBasePath'      => $docBasePath,
                'isAdminArea'      => $isAdminArea,
                'roleSlug'         => $roleSlug,
                'counterpartDoc'   => null,
                'isEmptyState'     => true,
            ]);
            return;
        }

        // Effektives Standarddokument bestimmen (Fallback auf das erste sichtbare Dokument, falls USER_MANUAL.md ausgeblendet ist)
        $effectiveDefaultDoc = $defaultDoc;
        if ($allowedDocs !== null && !in_array($effectiveDefaultDoc, $allowedDocs, true)) {
            $effectiveDefaultDoc = $allowedDocs[0];
        }

        if ($requestedDoc === '') {
            $requestedDoc = $effectiveDefaultDoc;
        }

        // Prüfung: Darf diese Rolle das angeforderte Dokument sehen?
        if ($allowedDocs !== null && !in_array($requestedDoc, $allowedDocs, true)) {
            if ($requestedDoc !== $defaultDoc) {
                Session::flash('error', Translator::trans('common.documentation.doc_forbidden', ['doc' => $requestedDoc]));
            }
            Response::redirect($docBasePath . '?doc=' . urlencode($effectiveDefaultDoc));
            return;
        }

        $docsDir = realpath(dirname(__DIR__, 2) . '/docs');
        if ($docsDir === false) {
            Session::flash('error', Translator::trans('common.documentation.dir_load_error'));
            Response::redirect('/kb');
            return;
        }

        [$selectedDoc, $targetPath, $rawMarkdown, $selectedDocTitle] = $this->resolveDocPath($docsDir, $requestedDoc, $effectiveDefaultDoc);

        if (!file_exists($targetPath)) {
            Session::flash('error', Translator::trans('common.documentation.doc_not_found'));
            Response::redirect($docBasePath . '?doc=' . urlencode($effectiveDefaultDoc));
            return;
        }

        // Benutzerhandbuch im Anwenderbereich dynamisch nach aktivierten & freigegebenen Modulen filtern
        if ($selectedDoc === 'USER_MANUAL.md' && !$isAdminArea) {
            $rawMarkdown = $this->filterUserManualByEnabledModules($rawMarkdown);
        }

        // Dynamische Link-Transformation: Alle .md-Links werden auf $docBasePath ausgerichtet
        $htmlContent = MarkdownHelper::render($rawMarkdown, $docBasePath, $selectedDoc);
        $docCatalog = $this->getFilteredCatalog($docsDir, $allowedDocs);
        $counterpartDoc = $this->resolveCounterpartDoc($selectedDoc, $allowedDocs);

        View::render('admin/settings/documentation', [
            'pageTitle'        => Translator::trans('common.documentation.doc_page_title', ['title' => $selectedDocTitle]),
            'htmlContent'      => $htmlContent,
            'rawMarkdown'      => $rawMarkdown,
            'docSize'          => strlen($rawMarkdown),
            'docCatalog'       => $docCatalog,
            'selectedDoc'      => $selectedDoc,
            'selectedDocTitle' => $selectedDocTitle,
            'docBasePath'      => $docBasePath,
            'isAdminArea'      => $isAdminArea,
            'roleSlug'         => $roleSlug,
            'counterpartDoc'   => $counterpartDoc,
            'isEmptyState'     => false,
        ]);
    }

    /**
     * Ermittelt das korrespondierende Partner-Handbuch (Benutzer <-> Administration) für dasselbe Modul,
     * sofern der aktuelle Benutzer (Admin / Revisor) Zugriff darauf hat.
     *
     * @param list<string>|null $allowedDocs
     * @return array{path: string, label: string, basePath: string}|null
     */
    private function resolveCounterpartDoc(string $selectedDoc, ?array $allowedDocs): ?array
    {
        if (str_starts_with($selectedDoc, 'modules/user/')) {
            $candidate = 'modules/admin/' . substr($selectedDoc, strlen('modules/user/'));
            if ($allowedDocs === null || in_array($candidate, $allowedDocs, true)) {
                return [
                    'path'     => $candidate,
                    'label'    => Translator::trans('common.documentation.to_admin_manual'),
                    'basePath' => '/documentation/admin',
                ];
            }
        } elseif (str_starts_with($selectedDoc, 'modules/admin/')) {
            $candidate = 'modules/user/' . substr($selectedDoc, strlen('modules/admin/'));
            if ($allowedDocs === null || in_array($candidate, $allowedDocs, true)) {
                return [
                    'path'     => $candidate,
                    'label'    => Translator::trans('common.documentation.to_user_manual'),
                    'basePath' => '/documentation/admin',
                ];
            }
        }

        return null;
    }

    /**
     * Ermittelt die Liste erlaubter Dokumente für eine Rolle.
     * Gibt null zurück, wenn voller Zugriff (Admin) besteht.
     * Filtert bei Nicht-Admin-/Nicht-Revisor-Rollen deaktivierte Systemmodule dynamisch aus.
     *
     * @return list<string>|null
     */
    private function getAllowedDocsForRole(string $roleSlug): ?array
    {
        return $this->visibilityService()->getAllowedDocsForRole(
            $roleSlug,
            Session::hasPermission('system.settings')
        );
    }

    /**
     * Filtert den Dokumentenkatalog anhand der für die Rolle erlaubten Whitelist.
     *
     * @param list<string>|null $allowedDocs
     * @return array<string, array<int, array{path: string, filename: string, title: string, size: int}>>
     */
    private function getFilteredCatalog(string $docsDir, ?array $allowedDocs): array
    {
        $masterDocs = [
            'USER_MANUAL.md',
            'ADMIN_MANUAL.md',
            'TECHNICAL_DOCUMENTATION.md',
            'PERMISSIONS.md',
            'roadmap.md',
        ];

        $userManualDocs = [
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/03_approver_guide.md',
            'user_manual/04_itil_specialist_guide.md',
        ];

        $architectureDocs = [
            'hardening.md',
            'architecture_decisions.md',
            'specifications_v3.md',
            'gui_guidelines.md',
            'ai_guidelines.md',
            'FolderTree.md',
        ];

        $catalog = [
            'master'               => [],
            'user_manuals'         => [],
            'module_user_manuals'  => [],
            'module_admin_manuals' => [],
            'architecture'         => [],
            'features'             => [],
        ];

        foreach ($masterDocs as $file) {
            if ($allowedDocs !== null && !in_array($file, $allowedDocs, true)) {
                continue;
            }
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['master'][] = [
                    'path'     => $file,
                    'filename' => $file,
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
            }
        }

        foreach ($userManualDocs as $file) {
            if ($allowedDocs !== null && !in_array($file, $allowedDocs, true)) {
                continue;
            }
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['user_manuals'][] = [
                    'path'     => $file,
                    'filename' => basename($file),
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
            }
        }

        foreach (self::ALL_MODULE_USER_DOCS as $file) {
            if ($allowedDocs !== null && !in_array($file, $allowedDocs, true)) {
                continue;
            }
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['module_user_manuals'][] = [
                    'path'     => $file,
                    'filename' => basename($file),
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
            }
        }

        foreach (self::ALL_MODULE_ADMIN_DOCS as $file) {
            if ($allowedDocs !== null && !in_array($file, $allowedDocs, true)) {
                continue;
            }
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['module_admin_manuals'][] = [
                    'path'     => $file,
                    'filename' => basename($file),
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
            }
        }

        foreach ($architectureDocs as $file) {
            if ($allowedDocs !== null && !in_array($file, $allowedDocs, true)) {
                continue;
            }
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['architecture'][] = [
                    'path'     => $file,
                    'filename' => $file,
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
            }
        }

        // Features sind nur für Vollzugriff (Admin) sichtbar
        if ($allowedDocs === null) {
            $featureFiles = glob($docsDir . '/features/*.md') ?: [];
            sort($featureFiles);
            foreach ($featureFiles as $filePath) {
                $filename = basename($filePath);
                if ($filename === '_template.md') {
                    continue;
                }
                $relPath = 'features/' . $filename;
                $catalog['features'][] = [
                    'path'     => $relPath,
                    'filename' => $filename,
                    'title'    => $this->extractDocTitle($filePath),
                    'size'     => filesize($filePath) ?: 0,
                ];
            }
        }

        return $catalog;
    }

    private function extractDocTitle(string $filepath): string
    {
        $content = (string) @file_get_contents($filepath);
        if (preg_match('/^#\s+(.+)$/m', $content, $m)) {
            $title = trim(strip_tags($m[1]));
            return preg_replace('/^ServiceAnker\s*–\s*/u', '', $title) ?: $title;
        }
        return basename($filepath, '.md');
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function resolveDocPath(string $docsDir, string $requestedDoc, string $defaultDoc): array
    {
        $cleanDoc = str_replace(["\0", '..'], '', trim($requestedDoc));
        if ($cleanDoc === '') {
            $cleanDoc = $defaultDoc;
        }

        $targetPath = $docsDir . '/' . ltrim($cleanDoc, '/');
        $realTarget = realpath($targetPath);

        if ($realTarget === false || !str_starts_with($realTarget, $docsDir . DIRECTORY_SEPARATOR) || !str_ends_with($realTarget, '.md')) {
            $realTarget = $docsDir . '/' . $defaultDoc;
            $cleanDoc = $defaultDoc;
        }

        $content = file_exists($realTarget) ? (string) file_get_contents($realTarget) : '';
        $title = $this->extractDocTitle($realTarget);

        return [$cleanDoc, $realTarget, $content, $title];
    }

    /**
     * Filtert das Benutzer-Handbuch dynamisch nach den im System aktivierten und durch Administratoren
     * für Benutzer freigegebenen Modulen (F-067).
     * Abschnitte und Inhaltsverzeichniseinträge deaktivierter oder ausgeblendeter Module werden entfernt.
     */
    private function filterUserManualByEnabledModules(string $markdown): string
    {
        $moduleFilters = [
            \App\Enums\SystemModule::CHANGE_MANAGEMENT->value => [
                'headers' => [
                    '## 5. Enterprise Change Management (ECM)',
                    '### 4.2 Change Advisory Board (CAB): Änderungen freigeben',
                ],
                'toc' => [
                    '/^5\. \[.*?\n/m',
                    '/^[ \t]*- 5\.[0-9]+ \[.*?\n/m',
                    '/^[ \t]*- 4\.2 \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::PROBLEM_MANAGEMENT->value => [
                'headers' => [
                    '## 6. Problem Management & Ursachenanalyse (RCA / KEDB)',
                ],
                'toc' => [
                    '/^6\. \[.*?\n/m',
                    '/^[ \t]*- 6\.[0-9]+ \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::MAJOR_INCIDENTS->value => [
                'headers' => [
                    '## 7. Major Incident Management (MIM) & Live-War-Room (F-033)',
                ],
                'toc' => [
                    '/^7\. \[.*?\n/m',
                    '/^[ \t]*- 7\.[0-9]+ \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::CANNED_RESPONSES_MACROS->value => [
                'headers' => [
                    '### 7.5 Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros in der Ticketbearbeitung (F-032)',
                ],
                'toc' => [
                    '/^[ \t]*- 7\.5 \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::CMDB->value => [
                'headers' => [
                    '## 8. CMDB & Asset-Verwaltung im Alltag',
                ],
                'toc' => [
                    '/^8\. \[.*?\n/m',
                    '/^[ \t]*- 8\.[0-9]+ \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT->value => [
                'headers' => [
                    '## 10.3 IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM, F-035)',
                ],
                'toc' => [
                    '/^[ \t]*- 10\.3(?:\.[0-9]+)? \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::IRM->value => [
                'headers' => [
                    '### 2.10 Neue Berechtigungen beantragen (IRM)',
                    '### 4.3 Rezertifizierung von Berechtigungen (IRM Kampagnen)',
                ],
                'toc' => [
                    '/^[ \t]*- 2\.10 \[.*?\n/m',
                    '/^[ \t]*- 4\.3 \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::STATUS_PAGE->value => [
                'headers' => [
                    '### 2.9 Statusseite bei Systemstörungen prüfen',
                ],
                'toc' => [
                    '/^[ \t]*- 2\.9 \[.*?\n/m',
                ],
            ],
            \App\Enums\SystemModule::REPORTING_CSAT->value => [
                'headers' => [
                    '### 2.7 Zufriedenheitsbewertung abgeben (CSAT)',
                ],
                'toc' => [
                    '/^[ \t]*- 2\.7 \[.*?\n/m',
                ],
            ],
        ];

        // 1. Inhaltsverzeichnis (TOC) gezielt filtern
        $tocPos = strpos($markdown, '## Inhaltsverzeichnis');
        if ($tocPos !== false) {
            $tocEnd = strpos($markdown, "\n---", $tocPos);
            if ($tocEnd !== false) {
                $tocBlock = substr($markdown, $tocPos, $tocEnd - $tocPos);

                foreach ($moduleFilters as $module => $config) {
                    if (!$this->visibilityService()->isModuleUserManualVisible($module)) {
                        foreach ($config['toc'] as $tocPattern) {
                            $tocBlock = preg_replace($tocPattern, '', $tocBlock) ?? $tocBlock;
                        }
                    }
                }

                $markdown = substr($markdown, 0, $tocPos) . $tocBlock . substr($markdown, $tocEnd);
            }
        }

        // 2. Fließtext-Abschnitte deaktivierter oder ausgeblendeter Module entfernen
        foreach ($moduleFilters as $module => $config) {
            if (!$this->visibilityService()->isModuleUserManualVisible($module)) {
                foreach ($config['headers'] as $header) {
                    $pos = strpos($markdown, $header);
                    if ($pos === false) {
                        continue;
                    }

                    $level = strspn($header, '#');
                    $nextHeaderPattern = $level <= 2
                        ? "/\n## [0-9]/"
                        : "/\n### [0-9]|\n## [0-9]/";

                    $matched = preg_match($nextHeaderPattern, $markdown, $matches, PREG_OFFSET_CAPTURE, $pos + strlen($header));
                    $end = $matched ? $matches[0][1] : strlen($markdown);

                    $markdown = substr($markdown, 0, $pos) . substr($markdown, $end);
                }
            }
        }

        return $markdown;
    }
}

