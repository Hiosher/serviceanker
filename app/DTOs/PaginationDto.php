<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\Request;

/**
 * Einheitliches, unveränderliches Paginierungs-DTO für alle Tabellen- und Listenansichten (F-101).
 *
 * Härtet Seitennummer, Seitengröße (Allowlist) und Zielpfad (Open-Redirect-Schutz),
 * berechnet Offset/Grenzen/Ellipsis-Seitenzahlen und erhält aktive Filterparameter konsistent.
 */
final readonly class PaginationDto
{
    public const DEFAULT_PER_PAGE = 25;
    public const DEFAULT_PER_PAGE_OPTIONS = [25, 50, 100];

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
    ) {}

    /**
     * Liest und validiert `per_page` gegen die zulässige Allowlist.
     *
     * @param list<int> $allowedPerPages
     */
    public static function resolvePerPage(
        Request $request,
        int $defaultPerPage = self::DEFAULT_PER_PAGE,
        array $allowedPerPages = self::DEFAULT_PER_PAGE_OPTIONS,
        string $param = 'per_page',
    ): int {
        $allowed = self::normalizeAllowedPerPages($allowedPerPages, $defaultPerPage);
        $raw = (int) $request->input($param, $defaultPerPage);

        return in_array($raw, $allowed, true) ? $raw : $defaultPerPage;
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
    ): self {
        $perPage = self::resolvePerPage($request, $defaultPerPage, $allowedPerPages, $perPageParam);
        $requestedPage = self::resolvePage($request, $pageParam);

        return self::create(
            requestedPage:   $requestedPage,
            perPage:         $perPage,
            totalItems:      $totalItems,
            basePath:        $basePath,
            queryParams:     $queryParams,
            defaultPerPage:  $defaultPerPage,
            allowedPerPages: $allowedPerPages,
            pageParam:       $pageParam,
            perPageParam:    $perPageParam,
            fragment:        $fragment,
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
    ): self {
        $safeDefault = max(1, $defaultPerPage);
        $allowed = self::normalizeAllowedPerPages($allowedPerPages, $safeDefault);
        $safePerPage = in_array($perPage, $allowed, true) ? $perPage : $safeDefault;
        $safeTotal = max(0, $totalItems);
        $totalPages = max(1, (int) ceil($safeTotal / $safePerPage));
        $clampedPage = max(1, min($requestedPage, $totalPages));

        $cleanPageParam = self::sanitizeParamName($pageParam, 'page');
        $cleanPerPageParam = self::sanitizeParamName($perPageParam, 'per_page');
        $cleanQuery = self::cleanQueryParams($queryParams, $cleanPageParam, $cleanPerPageParam);
        $safeBasePath = self::sanitizeBasePath($basePath);
        $safeFragment = self::sanitizeFragment($fragment);

        return new self(
            page:            $clampedPage,
            perPage:         $safePerPage,
            totalItems:      $safeTotal,
            basePath:        $safeBasePath,
            queryParams:     $cleanQuery,
            defaultPerPage:  $safeDefault,
            allowedPerPages: $allowed,
            pageParam:       $cleanPageParam,
            perPageParam:    $cleanPerPageParam,
            fragment:        $safeFragment,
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
    ): array {
        $values = array_values($allItems);
        $pagination = self::fromRequest(
            request:         $request,
            totalItems:      count($values),
            basePath:        $basePath,
            queryParams:     $queryParams,
            defaultPerPage:  $defaultPerPage,
            allowedPerPages: $allowedPerPages,
            pageParam:       $pageParam,
            perPageParam:    $perPageParam,
            fragment:        $fragment,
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

        if ($this->perPage !== $this->defaultPerPage) {
            $params[$this->perPageParam] = $this->perPage;
        }
        if ($safeTarget > 1) {
            $params[$this->pageParam] = $safeTarget;
        }

        return $this->buildUrl($params);
    }

    /**
     * Baut die relative Ziel-URL für einen Seitengrößen-Wechsel (setzt die Seite stets auf 1 zurück).
     */
    public function urlForPerPage(int $targetPerPage): string
    {
        $safeTarget = in_array($targetPerPage, $this->allowedPerPages, true)
            ? $targetPerPage
            : $this->defaultPerPage;

        $params = $this->queryParams;
        if ($safeTarget !== $this->defaultPerPage) {
            $params[$this->perPageParam] = $safeTarget;
        }

        return $this->buildUrl($params);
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
            if ($keyStr === '' || $keyStr === $pageParam || $keyStr === $perPageParam) {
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
