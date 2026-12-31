<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\Request;

/**
 * Einheitliches, unveränderliches Paginierungs-DTO für alle Tabellen- und Listenansichten (F-101, F-102, F-121).
 *
 * Härtet Seitennummer, Seitengröße (Allowlist bzw. geklemmter Auto-Viewport-Modus), Vollbild-Schlüssel
 * und Zielpfad (Open-Redirect-Schutz), berechnet Offset/Grenzen/Ellipsis-Seitenzahlen und erhält aktive Filterparameter.
 */
final readonly class PaginationDto
{
    public const DEFAULT_PER_PAGE = 25;
    public const DEFAULT_PER_PAGE_OPTIONS = [25, 50, 100];
    public const VIEWPORT_ROWS_COOKIE = 'sa_vp_rows';
    public const VIEWPORT_ROWS_QUERY_PARAM = 'vp_rows';
    public const DEFAULT_AUTO_MIN_PER_PAGE = 5;
    public const DEFAULT_AUTO_MAX_PER_PAGE = 100;
    public const AUTO_VALUE = 'auto';

    /**
     * @param array<string, mixed> $queryParams
     * @param list<int> $allowedPerPages
     */
    public function __construct(
        public int $page,
        public int $perPage,
        public int $totalItems,
        public string $basePath,
        public array $queryParams = [],
        public int $defaultPerPage = self::DEFAULT_PER_PAGE,
        public array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        public string $pageParam = 'page',
        public string $perPageParam = 'per_page',
        public ?string $fragment = null,
        public bool $autoModeEnabled = false,
        public bool $isAutoActive = false,
        public string $viewportKey = '',
        public int $autoMinPerPage = self::DEFAULT_AUTO_MIN_PER_PAGE,
        public int $autoMaxPerPage = self::DEFAULT_AUTO_MAX_PER_PAGE,
        public bool $fullscreenEnabled = true,
    ) {}

    /**
     * Parst ein kompaktes, nicht-sensibles UI-Cookie (`sa_vp_rows`, Format `key:rows,key2:rows2`) fail-safe.
     * Keine Serialisierung, strikte Längen-, Schlüssel- und Zahlenvalidierung.
     */
    public static function parseViewportRowsCookie(?string $cookieValue, string $viewportKey): ?int
    {
        $cleanKey = self::sanitizeViewportKey($viewportKey);
        if ($cleanKey === '' || $cookieValue === null) {
            return null;
        }

        $trimmed = trim($cookieValue);
        if ($trimmed === '' || strlen($trimmed) > 1024) {
            return null;
        }

        $parts = array_slice(explode(',', $trimmed), 0, 32);
        foreach ($parts as $part) {
            $entry = trim($part);
            if ($entry === '' || !str_contains($entry, ':')) {
                continue;
            }
            [$key, $valStr] = explode(':', $entry, 2);
            if (trim($key) !== $cleanKey) {
                continue;
            }
            $cleanVal = trim($valStr);
            if (preg_match('/^\d{1,3}$/', $cleanVal) !== 1) {
                return null;
            }
            $parsed = (int) $cleanVal;
            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }

    /**
     * Löst Seitengröße und Auto-Status aus Query-Parametern und Viewport-Cookie auf.
     *
     * Priorität:
     * 1. Explizites `per_page=auto` (falls Auto erlaubt) → Auto-Zeilenanzahl aus `vp_rows`/Cookie/Default.
     * 2. Explizites `per_page` aus Allowlist (`25|50|100`) → fester Modus (`isAutoActive = false`).
     * 3. Kein (oder ungültiges) `per_page` → bei aktiviertem Auto-Modus ist `Auto` Standard, sonst `defaultPerPage`.
     *
     * @param list<int> $allowedPerPages
     * @return array{perPage: int, isAutoActive: bool}
     */
    public static function resolvePerPageSelection(
        Request $request,
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
        array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        string $param = 'per_page',
        bool $autoModeEnabled = false,
        string $viewportKey = '',
        int $autoMinPerPage = self::DEFAULT_AUTO_MIN_PER_PAGE,
        int $autoMaxPerPage = self::DEFAULT_AUTO_MAX_PER_PAGE,
    ): array {
        $safeDefault = max(1, $defaultPerPage);
        $allowed = self::normalizeAllowedPerPages($allowedPerPages, $safeDefault);
        $cleanKey = self::sanitizeViewportKey($viewportKey);
        $effectiveAuto = $autoModeEnabled && $cleanKey !== '';
        $minAuto = max(1, min($autoMinPerPage, 500));
        $maxAuto = max($minAuto, min($autoMaxPerPage, 500));

        $raw = $request->input($param, null);
        if ($raw !== null && is_scalar($raw) && trim((string) $raw) !== '') {
            $rawStr = strtolower(trim((string) $raw));
            if ($effectiveAuto && $rawStr === self::AUTO_VALUE) {
                return [
                    'perPage'      => self::resolveAutoPerPage($request, $cleanKey, $safeDefault, $minAuto, $maxAuto),
                    'isAutoActive' => true,
                ];
            }

            if (preg_match('/^\d{1,4}$/', $rawStr) === 1) {
                $intVal = (int) $rawStr;
                if (in_array($intVal, $allowed, true)) {
                    return [
                        'perPage'      => $intVal,
                        'isAutoActive' => false,
                    ];
                }
            }
        }

        if ($effectiveAuto) {
            return [
                'perPage'      => self::resolveAutoPerPage($request, $cleanKey, $safeDefault, $minAuto, $maxAuto),
                'isAutoActive' => true,
            ];
        }

        return [
            'perPage'      => $safeDefault,
            'isAutoActive' => false,
        ];
    }

    /**
     * Liest und validiert `per_page` gegen die zulässige Allowlist (oder den geklemmten Auto-Modus).
     *
     * @param list<int> $allowedPerPages
     */
    public static function resolvePerPage(
        Request $request,
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
        array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        string $param = 'per_page',
        bool $autoModeEnabled = false,
        string $viewportKey = '',
        int $autoMinPerPage = self::DEFAULT_AUTO_MIN_PER_PAGE,
        int $autoMaxPerPage = self::DEFAULT_AUTO_MAX_PER_PAGE,
    ): int {
        return self::resolvePerPageSelection(
            request:         $request,
            defaultPerPage:  $defaultPerPage,
            allowedPerPages: $allowedPerPages,
            param:           $param,
            autoModeEnabled: $autoModeEnabled,
            viewportKey:     $viewportKey,
            autoMinPerPage:  $autoMinPerPage,
            autoMaxPerPage:  $autoMaxPerPage,
        )['perPage'];
    }

    /**
     * Liest eine 1-basierte Seitennummer aus dem Request (>= 1).
     */
    public static function resolvePage(Request $request, string $param = 'page'): int
    {
        return max(1, (int) $request->input($param, 1));
    }

    /**
     * Erzeugt ein vollständig geklemmtes PaginationDto direkt aus einem HTTP-Request.
     *
     * @param array<string, mixed> $queryParams
     * @param list<int> $allowedPerPages
     */
    public static function fromRequest(
        Request $request,
        int $totalItems,
        string $basePath,
        array $queryParams = [],
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
        array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        string $pageParam = 'page',
        string $perPageParam = 'per_page',
        ?string $fragment = null,
        bool $autoModeEnabled = false,
        string $viewportKey = '',
        int $autoMinPerPage = self::DEFAULT_AUTO_MIN_PER_PAGE,
        int $autoMaxPerPage = self::DEFAULT_AUTO_MAX_PER_PAGE,
        bool $fullscreenEnabled = true,
    ): self {
        $selection = self::resolvePerPageSelection(
            request:         $request,
            defaultPerPage:  $defaultPerPage,
            allowedPerPages: $allowedPerPages,
            param:           $perPageParam,
            autoModeEnabled: $autoModeEnabled,
            viewportKey:     $viewportKey,
            autoMinPerPage:  $autoMinPerPage,
            autoMaxPerPage:  $autoMaxPerPage,
        );
        $requestedPage = self::resolvePage($request, $pageParam);

        return self::create(
            requestedPage:     $requestedPage,
            perPage:           $selection['perPage'],
            totalItems:        $totalItems,
            basePath:          $basePath,
            queryParams:       $queryParams,
            defaultPerPage:    $defaultPerPage,
            allowedPerPages:   $allowedPerPages,
            pageParam:         $pageParam,
            perPageParam:      $perPageParam,
            fragment:          $fragment,
            autoModeEnabled:   $autoModeEnabled,
            isAutoActive:      $selection['isAutoActive'],
            viewportKey:       $viewportKey,
            autoMinPerPage:    $autoMinPerPage,
            autoMaxPerPage:    $autoMaxPerPage,
            fullscreenEnabled: $fullscreenEnabled,
        );
    }

    /**
     * Erzeugt ein geklemmtes PaginationDto aus expliziten Zahlenwerten.
     *
     * @param array<string, mixed> $queryParams
     * @param list<int> $allowedPerPages
     */
    public static function create(
        int $requestedPage,
        int $perPage,
        int $totalItems,
        string $basePath,
        array $queryParams = [],
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
        array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        string $pageParam = 'page',
        string $perPageParam = 'per_page',
        ?string $fragment = null,
        bool $autoModeEnabled = false,
        bool $isAutoActive = false,
        string $viewportKey = '',
        int $autoMinPerPage = self::DEFAULT_AUTO_MIN_PER_PAGE,
        int $autoMaxPerPage = self::DEFAULT_AUTO_MAX_PER_PAGE,
        bool $fullscreenEnabled = true,
    ): self {
        $safeDefault = max(1, $defaultPerPage);
        $allowed = self::normalizeAllowedPerPages($allowedPerPages, $safeDefault);
        $cleanKey = self::sanitizeViewportKey($viewportKey);
        $effectiveAutoEnabled = $autoModeEnabled && $cleanKey !== '';
        $effectiveAutoActive = $effectiveAutoEnabled && $isAutoActive;
        $minAuto = max(1, min($autoMinPerPage, 500));
        $maxAuto = max($minAuto, min($autoMaxPerPage, 500));

        if ($effectiveAutoActive) {
            $safePerPage = max($minAuto, min($perPage, $maxAuto));
        } else {
            $safePerPage = in_array($perPage, $allowed, true) ? $perPage : $safeDefault;
        }

        $safeTotal = max(0, $totalItems);
        $totalPages = max(1, (int) ceil($safeTotal / $safePerPage));
        $clampedPage = max(1, min($requestedPage, $totalPages));

        $cleanPageParam = self::sanitizeParamName($pageParam, 'page');
        $cleanPerPageParam = self::sanitizeParamName($perPageParam, 'per_page');
        $cleanQuery = self::cleanQueryParams($queryParams, $cleanPageParam, $cleanPerPageParam);
        $safeBasePath = self::sanitizeBasePath($basePath);
        $safeFragment = self::sanitizeFragment($fragment);

        return new self(
            page:              $clampedPage,
            perPage:           $safePerPage,
            totalItems:        $safeTotal,
            basePath:          $safeBasePath,
            queryParams:       $cleanQuery,
            defaultPerPage:    $safeDefault,
            allowedPerPages:   $allowed,
            pageParam:         $cleanPageParam,
            perPageParam:      $cleanPerPageParam,
            fragment:          $safeFragment,
            autoModeEnabled:   $effectiveAutoEnabled,
            isAutoActive:      $effectiveAutoActive,
            viewportKey:       $cleanKey,
            autoMinPerPage:    $minAuto,
            autoMaxPerPage:    $maxAuto,
            fullscreenEnabled: $fullscreenEnabled,
        );
    }

    /**
     * Paginiert eine bereits im Speicher (z. B. nach komplexer ACL-/Mandantenprüfung) gefilterte Liste.
     *
     * @template T
     * @param array<int, T> $allItems
     * @param array<string, mixed> $queryParams
     * @param list<int> $allowedPerPages
     * @return array{items: list<T>, pagination: self}
     */
    public static function paginateArray(
        array $allItems,
        Request $request,
        string $basePath,
        array $queryParams = [],
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
        array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        string $pageParam = 'page',
        string $perPageParam = 'per_page',
        ?string $fragment = null,
        bool $autoModeEnabled = false,
        string $viewportKey = '',
        int $autoMinPerPage = self::DEFAULT_AUTO_MIN_PER_PAGE,
        int $autoMaxPerPage = self::DEFAULT_AUTO_MAX_PER_PAGE,
        bool $fullscreenEnabled = true,
    ): array {
        $values = array_values($allItems);
        $pagination = self::fromRequest(
            request:           $request,
            totalItems:        count($values),
            basePath:          $basePath,
            queryParams:       $queryParams,
            defaultPerPage:    $defaultPerPage,
            allowedPerPages:   $allowedPerPages,
            pageParam:         $pageParam,
            perPageParam:      $perPageParam,
            fragment:          $fragment,
            autoModeEnabled:   $autoModeEnabled,
            viewportKey:       $viewportKey,
            autoMinPerPage:    $autoMinPerPage,
            autoMaxPerPage:    $autoMaxPerPage,
            fullscreenEnabled: $fullscreenEnabled,
        );

        /** @var list<T> $slice */
        $slice = array_slice($values, $pagination->offset(), $pagination->limit());

        return [
            'items'      => $slice,
            'pagination' => $pagination,
        ];
    }

    public function totalPages(): int
    {
        return max(1, (int) ceil($this->totalItems / max(1, $this->perPage)));
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function limit(): int
    {
        return $this->perPage;
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->totalPages();
    }

    public function shouldShowBar(): bool
    {
        return $this->totalItems > 0;
    }

    /**
     * Gibt an, ob ein verstecktes `per_page`-Feld in Filter-Formularen mitgeführt werden muss.
     * Im Auto-Modus nur bei expliziter manueller Übersteuerung (auch wenn perPage === defaultPerPage).
     */
    public function shouldPersistPerPageInForm(): bool
    {
        if ($this->autoModeEnabled) {
            return !$this->isAutoActive;
        }

        return $this->perPage !== $this->defaultPerPage;
    }

    /**
     * Liefert einen stabilen, strikt sanitizierten Tabellenschlüssel für den Vollbildmodus (F-121).
     */
    public function fullscreenKey(): string
    {
        if ($this->viewportKey !== '') {
            return $this->viewportKey;
        }

        if ($this->fragment !== null && $this->fragment !== '') {
            $cleanFragment = self::sanitizeFullscreenKey($this->fragment);
            if ($cleanFragment !== '') {
                return $cleanFragment;
            }
        }

        $pathSlug = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($this->basePath)), '_');
        if ($pathSlug === '') {
            $pathSlug = 'table';
        }

        $key = $this->pageParam !== 'page'
            ? $pathSlug . '_' . strtolower($this->pageParam)
            : $pathSlug;

        $resolved = self::sanitizeFullscreenKey($key);
        return $resolved !== '' ? $resolved : 'table';
    }

    /**
     * Liefert die deklarativen `data-*`-Metadaten für die Viewport-Tabellen-Card (`table_viewport.js`).
     *
     * @return array<string, string>
     */
    public function viewportAttributes(int $estimatedRowHeight = 48): array
    {
        if (!$this->autoModeEnabled || $this->viewportKey === '') {
            return [];
        }

        $safeRowHeight = max(28, min($estimatedRowHeight, 120));

        return [
            'data-table-viewport'    => 'true',
            'data-vp-key'            => $this->viewportKey,
            'data-vp-auto'           => $this->isAutoActive ? '1' : '0',
            'data-vp-page'           => (string) $this->page,
            'data-vp-per-page'       => (string) $this->perPage,
            'data-vp-total'          => (string) $this->totalItems,
            'data-vp-min'            => (string) $this->autoMinPerPage,
            'data-vp-max'            => (string) $this->autoMaxPerPage,
            'data-vp-page-param'     => $this->pageParam,
            'data-vp-per-page-param' => $this->perPageParam,
            'data-vp-est-row-height' => (string) $safeRowHeight,
        ];
    }

    public function rangeStart(): int
    {
        if ($this->totalItems <= 0) {
            return 0;
        }

        return $this->offset() + 1;
    }

    public function rangeEnd(?int $currentPageItemCount = null): int
    {
        if ($this->totalItems <= 0) {
            return 0;
        }

        if ($currentPageItemCount !== null) {
            if ($currentPageItemCount <= 0) {
                return $this->rangeStart();
            }
            return min($this->totalItems, $this->offset() + $currentPageItemCount);
        }

        return min($this->totalItems, $this->offset() + $this->perPage);
    }

    /**
     * Erzeugt eine kompakte Liste aus Seitenzahlen und `null` als Auslassungszeichen (Ellipsis).
     *
     * @return list<int|null>
     */
    public function pageNumbers(int $siblings = 1): array
    {
        $total = $this->totalPages();
        if ($total <= 1) {
            return [1];
        }

        $safeSiblings = max(0, $siblings);
        // Bei wenigen Seiten alle Nummern direkt anzeigen, um unnötige Ellipsen zu vermeiden
        if ($total <= (5 + ($safeSiblings * 2))) {
            return range(1, $total);
        }

        $windowStart = max(2, $this->page - $safeSiblings);
        $windowEnd = min($total - 1, $this->page + $safeSiblings);

        $pages = [1];

        if ($windowStart > 2) {
            if ($windowStart === 3) {
                $pages[] = 2;
            } else {
                $pages[] = null;
            }
        }

        for ($p = $windowStart; $p <= $windowEnd; $p++) {
            $pages[] = $p;
        }

        if ($windowEnd < $total - 1) {
            if ($windowEnd === $total - 2) {
                $pages[] = $total - 1;
            } else {
                $pages[] = null;
            }
        }

        $pages[] = $total;

        return $pages;
    }

    /**
     * Baut die relative Ziel-URL für eine bestimmte Zielseite unter Erhalt aktiver Filter & Seitengröße.
     */
    public function urlForPage(int $targetPage): string
    {
        $safeTarget = max(1, min($targetPage, $this->totalPages()));
        $params = $this->queryParams;

        if ($this->autoModeEnabled) {
            if (!$this->isAutoActive) {
                $params[$this->perPageParam] = $this->perPage;
            }
        } elseif ($this->perPage !== $this->defaultPerPage) {
            $params[$this->perPageParam] = $this->perPage;
        }

        if ($safeTarget > 1) {
            $params[$this->pageParam] = $safeTarget;
        }

        return $this->buildUrl($params);
    }

    /**
     * Baut die relative Ziel-URL für einen festen Seitengrößen-Wechsel (setzt die Seite stets auf 1 zurück).
     */
    public function urlForPerPage(int $targetPerPage): string
    {
        $safeTarget = in_array($targetPerPage, $this->allowedPerPages, true)
            ? $targetPerPage
            : $this->defaultPerPage;

        $params = $this->queryParams;
        if ($this->autoModeEnabled || $safeTarget !== $this->defaultPerPage) {
            $params[$this->perPageParam] = $safeTarget;
        }

        return $this->buildUrl($params);
    }

    /**
     * Baut die relative Ziel-URL zur Aktivierung des dynamischen Auto-Modus (Standard, Seite 1, Filtererhalt).
     */
    public function urlForAuto(): string
    {
        return $this->buildUrl($this->queryParams);
    }

    private static function resolveAutoPerPage(
        Request $request,
        string $cleanViewportKey,
        int $defaultPerPage,
        int $minAuto,
        int $maxAuto,
    ): int {
        $rawQueryRows = $request->query(self::VIEWPORT_ROWS_QUERY_PARAM, null);
        if ($rawQueryRows !== null && is_scalar($rawQueryRows)) {
            $trimmed = trim((string) $rawQueryRows);
            if (preg_match('/^\d{1,3}$/', $trimmed) === 1) {
                $parsed = (int) $trimmed;
                if ($parsed > 0) {
                    return max($minAuto, min($parsed, $maxAuto));
                }
            }
        }

        $cookieRows = self::parseViewportRowsCookie(
            $request->cookie(self::VIEWPORT_ROWS_COOKIE),
            $cleanViewportKey,
        );
        if ($cookieRows !== null) {
            return max($minAuto, min($cookieRows, $maxAuto));
        }

        return max($minAuto, min($defaultPerPage, $maxAuto));
    }

    /**
     * @param array<string, mixed> $params
     */
    private function buildUrl(array $params): string
    {
        $url = $this->basePath;
        if ($params !== []) {
            $qs = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            if ($qs !== '') {
                $url .= '?' . $qs;
            }
        }
        if ($this->fragment !== null) {
            $url .= '#' . $this->fragment;
        }

        return $url;
    }

    /**
     * @param list<int> $allowedPerPages
     * @return list<int>
     */
    private static function normalizeAllowedPerPages(array $allowedPerPages, int $defaultPerPage): array
    {
        $clean = [];
        foreach ($allowedPerPages as $val) {
            $intVal = (int) $val;
            if ($intVal > 0 && $intVal <= 500) {
                $clean[$intVal] = $intVal;
            }
        }
        $clean[$defaultPerPage] = $defaultPerPage;
        ksort($clean);

        return array_values($clean);
    }

    /**
     * @param array<string, mixed> $queryParams
     * @return array<string, mixed>
     */
    private static function cleanQueryParams(array $queryParams, string $pageParam, string $perPageParam): array
    {
        $clean = [];
        foreach ($queryParams as $key => $value) {
            $keyStr = (string) $key;
            if (
                $keyStr === ''
                || $keyStr === $pageParam
                || $keyStr === $perPageParam
                || $keyStr === self::VIEWPORT_ROWS_QUERY_PARAM
            ) {
                continue;
            }
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (is_bool($value)) {
                $clean[$keyStr] = $value ? '1' : '0';
                continue;
            }
            if (is_scalar($value)) {
                $clean[$keyStr] = (string) $value;
                continue;
            }
            if (is_array($value)) {
                $nested = [];
                foreach ($value as $item) {
                    if (is_scalar($item) && (string) $item !== '') {
                        $nested[] = (string) $item;
                    }
                }
                if ($nested !== []) {
                    $clean[$keyStr] = $nested;
                }
            }
        }

        return $clean;
    }

    private static function sanitizeBasePath(string $basePath): string
    {
        $trimmed = trim($basePath);
        $lower = strtolower($trimmed);
        if (
            $trimmed === ''
            || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1
            || str_contains($trimmed, '://')
            || str_starts_with($trimmed, '//')
            || str_starts_with($trimmed, '/\\')
            || str_starts_with($lower, '/%5c')
        ) {
            return '/';
        }

        $pathOnly = parse_url($trimmed, PHP_URL_PATH);
        if (!is_string($pathOnly) || $pathOnly === '') {
            return '/';
        }

        return str_starts_with($pathOnly, '/') ? $pathOnly : '/' . $pathOnly;
    }

    private static function sanitizeParamName(string $name, string $fallback): string
    {
        return preg_match('/^[a-zA-Z0-9_]+$/', $name) === 1 ? $name : $fallback;
    }

    private static function sanitizeViewportKey(string $viewportKey): string
    {
        $clean = strtolower(trim($viewportKey));
        if ($clean === '' || preg_match('/^[a-z0-9_]{1,32}$/', $clean) !== 1) {
            return '';
        }

        return $clean;
    }

    /**
     * Normalisiert einen beliebigen Tabellenschlüssel auf einen strikt sicheren Vollbild-Key (`^[a-z0-9_-]{1,64}$`).
     * Wird zentral sowohl für paginierte Tabellen (F-121) als auch für Stufe-2-Fußleisten (F-129) genutzt.
     */
    public static function sanitizeFullscreenKey(string $key): string
    {
        $clean = strtolower(trim($key));
        $clean = (string) preg_replace('/[^a-z0-9_-]+/', '_', $clean);
        $clean = trim($clean, '_-');
        if (strlen($clean) > 64) {
            $clean = substr($clean, 0, 64);
        }

        return preg_match('/^[a-z0-9_-]{1,64}$/', $clean) === 1 ? $clean : '';
    }

    private static function sanitizeFragment(?string $fragment): ?string
    {
        if ($fragment === null) {
            return null;
        }
        $clean = ltrim(trim($fragment), '#');
        if ($clean === '' || preg_match('/^[a-zA-Z0-9_-]+$/', $clean) !== 1) {
            return null;
        }

        return $clean;
    }
}
