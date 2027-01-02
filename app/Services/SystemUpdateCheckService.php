<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AppVersion;
use App\Core\Database;
use App\Core\DemoMode;
use App\Core\Env;
use App\Core\Session;
use App\Core\Translator;
use App\Core\UrlSafetyValidator;
use App\DTOs\SystemUpdateComponentDto;
use App\DTOs\SystemUpdateReportDto;
use App\Enums\SystemUpdateStatus;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * Service für lokale Docker-Container-Drift-Erkennung und explizite Online-Update-Prüfung (F-137).
 *
 * Architektur & Sicherheits-Invarianten (`.agents/rules/security_guidelines.md`):
 * - **Kein automatisches Phone-Home:** `getStatusSnapshot()` löst niemals ausgehende
 *   Netzwerkverbindungen aus, sondern vergleicht laufende Versionen gegen lokale
 *   `Dockerfile`-/`docker-compose.yml`-Pins sowie optional gegen den letzten lokalen Cache
 *   (`storage/cache/system_update_check.json`).
 * - **SSRF- & TLS-Härtung:** `checkForUpdates()` fragt ausschließlich feste HTTPS-Allowlist-Hosts
 *   (`api.github.com`, `www.php.net`, `hub.docker.com`) über `UrlSafetyValidator` (inkl. DNS-Pinning,
 *   `applyOptionalCorporateProxy()` und `execCurlBounded()` mit 256-KiB-Limit und kurzen Timeouts) ab.
 * - **Kein Bare-Metal-Fehlalarm:** Laufzeit-vs.-`Dockerfile`/`docker-compose.yml`-Drift
 *   (`REBUILD_REQUIRED`) wird nur im erkannten Container-Betrieb ausgewertet; 4-stellige
 *   MySQL-Hotfix-Tags (z. B. `8.4.13.1`) werden gegen `SELECT VERSION()` (`8.4.13`) über
 *   die 3-Segment-Engine-Version normalisiert, während Upstream-Prüfungen exakt Tag + `@sha256` vergleichen.
 * - **Symlink-sicherer Atomar-Cache:** Der JSON-Cache enthält ausschließlich öffentliche Upstream-Metadaten
 *   und wird über Symlink-Prüfung (`!is_link`), `realpath()`-Containment und atomares `rename()` geschrieben.
 */
final class SystemUpdateCheckService
{
    private const CACHE_RELATIVE_PATH = 'storage/cache/system_update_check.json';
    private const MAX_RESPONSE_BYTES  = 262144; // 256 KiB
    private const CONNECT_TIMEOUT_SEC = 4;
    private const TOTAL_TIMEOUT_SEC   = 6;

    /** @var list<string> Strikt erlaubte Ziel-Hosts für ausgehende Update-Abfragen */
    private const ALLOWED_API_HOSTS = [
        'api.github.com',
        'www.php.net',
        'hub.docker.com',
    ];

    /** @var list<string> Erlaubte Präfixe für in der UI verlinkte Release-/Registry-URLs */
    private const ALLOWED_RELEASE_URL_PREFIXES = [
        'https://github.com/Hiosher/serviceanker/',
        'https://www.php.net/',
        'https://hub.docker.com/',
    ];

    /** @var list<string> Explizite Dev-/Test-Positivliste analog zu SystemHealthService, Crypto & Dockerfile */
    private const DEV_ENVIRONMENTS = ['local', 'dev', 'development', 'testing'];

    private string $basePath;

    /** @var null|callable(string, list<string>): array{http_code: int, body: string} */
    private $httpFetcher;

    /**
     * @param null|callable(string, list<string>): array{http_code: int, body: string} $httpFetcher
     */
    public function __construct(
        ?string $basePath = null,
        ?callable $httpFetcher = null,
        private ?bool $isDockerOverride = null,
        private ?string $phpVersionOverride = null,
        private ?string $appVersionOverride = null,
        private ?string $appEnvOverride = null,
        private ?bool $demoModeOverride = null,
        private ?bool $readOnlyRevisorOverride = null,
    ) {
        $this->basePath = rtrim($basePath ?? dirname(__DIR__, 2), '/\\');
        $this->httpFetcher = $httpFetcher;
    }

    // =========================================================================
    // 1. ÖFFENTLICHE API: OFFLINE-SNAPSHOT & EXPLIZITE ONLINE-PRÜFUNG
    // =========================================================================

    /**
     * Liefert die sofortige Offline-Auswertung (laufende Versionen, lokale Docker-Pins
     * und Neubewertung gegen den zuletzt gespeicherten Online-Cache – ohne Netzwerkzugriff).
     *
     * @param array<string, mixed>|null $databaseInfo
     */
    public function getStatusSnapshot(?array $databaseInfo = null): SystemUpdateReportDto
    {
        $cached = $this->readUpstreamCache();
        $upstream = is_array($cached['upstream'] ?? null) ? $cached['upstream'] : [];
        $checkedAt = is_string($cached['checked_at'] ?? null) && $cached['checked_at'] !== ''
            ? $cached['checked_at']
            : null;

        return $this->buildReport(
            databaseInfo:   $databaseInfo,
            upstreamData:   $upstream,
            hasOnlineCheck: $checkedAt !== null,
            fromCache:      $checkedAt !== null,
            checkedAt:      $checkedAt,
        );
    }

    /**
     * Führt eine explizite, SSRF-/TLS-gehärtete Online-Prüfung gegen GitHub Releases,
     * `php.net` und Docker Hub durch und aktualisiert den lokalen JSON-Cache.
     *
     * @param array<string, mixed>|null $databaseInfo
     */
    public function checkForUpdates(?array $databaseInfo = null): SystemUpdateReportDto
    {
        $isDocker = $this->detectDockerEnvironment();
        $pins = $this->parseLocalDockerPins();
        $runningPhp = $this->getRunningPhpVersion();
        $phpBranch = $this->extractMinorBranch($runningPhp)
            ?? (is_string($pins['php']['branch'] ?? null) ? $pins['php']['branch'] : '8.4');

        $upstream = [
            'serviceanker' => $this->fetchServiceAnkerUpstream(),
            'php'          => $this->fetchPhpUpstream($phpBranch, $isDocker ? ($pins['php'] ?? null) : null),
            'database'     => $this->fetchDatabaseUpstream($databaseInfo, $pins['mysql'] ?? null, $isDocker),
        ];

        if ($isDocker && ($pins['mailpit'] ?? null) !== null) {
            $upstream['mailpit'] = $this->fetchMailpitUpstream();
        }

        $checkedAt = gmdate('Y-m-d\TH:i:s\Z');
        $this->writeUpstreamCache($checkedAt, $upstream);

        return $this->buildReport(
            databaseInfo:   $databaseInfo,
            upstreamData:   $upstream,
            hasOnlineCheck: true,
            fromCache:      false,
            checkedAt:      $checkedAt,
        );
    }

    // =========================================================================
    // 2. UMGEBUNGSERKENNUNG & PARSING LOKALER DOCKER-PINS
    // =========================================================================

    public function detectDockerEnvironment(): bool
    {
        if ($this->isDockerOverride !== null) {
            return $this->isDockerOverride;
        }

        if (@is_file('/.dockerenv') || @is_file('/run/.containerenv')) {
            return true;
        }

        $containerRole = trim((string) Env::get('CONTAINER_ROLE', ''));
        if ($containerRole !== '') {
            return true;
        }

        if (@is_readable('/proc/1/cgroup')) {
            $cgroup = @file_get_contents('/proc/1/cgroup');
            if (is_string($cgroup) && preg_match('/docker|containerd|kubepods|podman/i', $cgroup) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Liest gepinnte Basis-Images aus `Dockerfile` und `docker-compose.yml` ohne externe Werkzeuge.
     *
     * @return array{
     *     php: ?array{image: string, repository: string, tag: string, version: ?string, branch: ?string, variant: ?string, floating_tag: ?string, digest: ?string},
     *     mysql: ?array{image: string, repository: string, tag: string, version: ?string, branch: ?string, digest: ?string},
     *     mailpit: ?array{image: string, repository: string, tag: string, version: ?string, digest: ?string}
     * }
     */
    public function parseLocalDockerPins(): array
    {
        $pins = [
            'php'     => null,
            'mysql'   => null,
            'mailpit' => null,
        ];

        $dockerfilePath = $this->basePath . '/Dockerfile';
        if (is_file($dockerfilePath) && is_readable($dockerfilePath)) {
            $dockerfile = (string) @file_get_contents($dockerfilePath, false, null, 0, self::MAX_RESPONSE_BYTES);
            $rawPhpImage = null;
            if (preg_match('/^\s*ARG\s+PHP_BASE_IMAGE=([^\s#]+)/m', $dockerfile, $m) === 1) {
                $rawPhpImage = trim($m[1], "\"'");
            } elseif (preg_match('/^\s*FROM\s+(?!\$\{)([^\s#]+)/m', $dockerfile, $m) === 1) {
                $rawPhpImage = trim($m[1], "\"'");
            }

            if ($rawPhpImage !== null && $rawPhpImage !== '') {
                $parsed = $this->parseImageReference($rawPhpImage);
                if ($parsed !== null && $parsed['repository'] === 'php') {
                    $variant = null;
                    $floatingTag = null;
                    if (
                        $parsed['branch'] !== null
                        && preg_match('/^v?\d+\.\d+(?:\.\d+)*(-[a-z0-9._-]+)$/i', $parsed['tag'], $vm) === 1
                    ) {
                        $variant = ltrim($vm[1], '-');
                        $candidate = $parsed['branch'] . '-' . $variant;
                        if (preg_match('/^\d+\.\d+-[a-z0-9._-]+$/i', $candidate) === 1) {
                            $floatingTag = $candidate;
                        }
                    } elseif ($parsed['branch'] !== null && preg_match('/^\d+\.\d+$/', $parsed['tag']) === 1) {
                        $floatingTag = $parsed['branch'];
                    }

                    $pins['php'] = [
                        'image'        => $parsed['image'],
                        'repository'   => $parsed['repository'],
                        'tag'          => $parsed['tag'],
                        'version'      => $parsed['version'],
                        'branch'       => $parsed['branch'],
                        'variant'      => $variant,
                        'floating_tag' => $floatingTag,
                        'digest'       => $parsed['digest'],
                    ];
                }
            }
        }

        $composePath = $this->basePath . '/docker-compose.yml';
        if (is_file($composePath) && is_readable($composePath)) {
            $compose = (string) @file_get_contents($composePath, false, null, 0, self::MAX_RESPONSE_BYTES);

            if (preg_match('/^\s*image:\s*(mysql:[^\s#]+)/m', $compose, $m) === 1) {
                $parsed = $this->parseImageReference(trim($m[1], "\"'"));
                if ($parsed !== null) {
                    $pins['mysql'] = [
                        'image'      => $parsed['image'],
                        'repository' => $parsed['repository'],
                        'tag'        => $parsed['tag'],
                        'version'    => $parsed['version'],
                        'branch'     => $parsed['branch'],
                        'digest'     => $parsed['digest'],
                    ];
                }
            }

            if (preg_match('/^\s*image:\s*(axllent\/mailpit:[^\s#]+)/m', $compose, $m) === 1) {
                $parsed = $this->parseImageReference(trim($m[1], "\"'"));
                if ($parsed !== null) {
                    $pins['mailpit'] = [
                        'image'      => $parsed['image'],
                        'repository' => $parsed['repository'],
                        'tag'        => $parsed['tag'],
                        'version'    => $parsed['version'],
                        'digest'     => $parsed['digest'],
                    ];
                }
            }
        }

        return $pins;
    }

    /**
     * @return ?array{image: string, repository: string, tag: string, version: ?string, branch: ?string, digest: ?string}
     */
    private function parseImageReference(string $ref): ?array
    {
        $ref = trim($ref);
        if ($ref === '') {
            return null;
        }

        $digest = null;
        if (str_contains($ref, '@')) {
            [$imagePart, $digestPart] = explode('@', $ref, 2);
            if (preg_match('/^sha256:[a-f0-9]{64}$/', $digestPart) === 1) {
                $digest = $digestPart;
            }
        } else {
            $imagePart = $ref;
        }

        $colonPos = strrpos($imagePart, ':');
        if ($colonPos === false) {
            return null;
        }

        $repository = substr($imagePart, 0, $colonPos);
        $tag = substr($imagePart, $colonPos + 1);
        if ($repository === '' || $tag === '') {
            return null;
        }

        $version = $this->normalizeNumericVersion($tag);
        $branch = $version !== null ? $this->extractMinorBranch($version) : null;

        return [
            'image'      => $imagePart,
            'repository' => $repository,
            'tag'        => $tag,
            'version'    => $version,
            'branch'     => $branch,
            'digest'     => $digest,
        ];
    }

    // =========================================================================
    // 3. BEWERTUNG & REPORT-AUFBAU
    // =========================================================================

    /**
     * @param array<string, mixed>|null $databaseInfo
     * @param array<string, mixed> $upstreamData
     */
    private function buildReport(
        ?array $databaseInfo,
        array $upstreamData,
        bool $hasOnlineCheck,
        bool $fromCache,
        ?string $checkedAt
    ): SystemUpdateReportDto {
        $isDocker = $this->detectDockerEnvironment();
        $isProdCompose = $isDocker
            && !$this->isDevelopmentEnvironment()
            && is_file($this->basePath . '/docker-compose.prod.yml');
        $composePrefix = $isProdCompose
            ? 'docker compose -f docker-compose.yml -f docker-compose.prod.yml'
            : 'docker compose';

        $pins = $this->parseLocalDockerPins();

        $components = [
            $this->evaluateServiceAnkerComponent(
                is_array($upstreamData['serviceanker'] ?? null) ? $upstreamData['serviceanker'] : null,
                $isDocker,
                $composePrefix,
                $hasOnlineCheck
            ),
            $this->evaluatePhpComponent(
                $pins['php'] ?? null,
                is_array($upstreamData['php'] ?? null) ? $upstreamData['php'] : null,
                $isDocker,
                $composePrefix,
                $hasOnlineCheck
            ),
            $this->evaluateDatabaseComponent(
                $databaseInfo,
                $pins['mysql'] ?? null,
                is_array($upstreamData['database'] ?? null) ? $upstreamData['database'] : null,
                $isDocker,
                $composePrefix,
                $hasOnlineCheck
            ),
        ];

        if ($isDocker && ($pins['mailpit'] ?? null) !== null) {
            $components[] = $this->evaluateMailpitComponent(
                $pins['mailpit'],
                is_array($upstreamData['mailpit'] ?? null) ? $upstreamData['mailpit'] : null,
                $isDocker,
                $hasOnlineCheck
            );
        }

        $updatesAvailable = 0;
        $rebuildRequired = 0;
        $optionalUpdates = 0;
        $unreachable = 0;
        $recommendedCommands = [];
        $seenCommands = [];

        foreach ($components as $component) {
            if ($component->status === SystemUpdateStatus::UNREACHABLE) {
                $unreachable++;
            }

            if ($component->isOptionalDevTool) {
                if ($component->status->isActionable()) {
                    $optionalUpdates++;
                }
            } else {
                if ($component->status === SystemUpdateStatus::REBUILD_REQUIRED) {
                    $rebuildRequired++;
                } elseif (
                    $component->status === SystemUpdateStatus::UPDATE_AVAILABLE
                    || $component->status === SystemUpdateStatus::IMAGE_REBUILD_AVAILABLE
                ) {
                    $updatesAvailable++;
                }
            }

            if ($component->status->isActionable() && $component->updateCommand !== null && $component->updateCommand !== '') {
                if (!isset($seenCommands[$component->updateCommand])) {
                    $seenCommands[$component->updateCommand] = true;
                    $recommendedCommands[] = [
                        'label'   => $component->label,
                        'command' => $component->updateCommand,
                        'note'    => $component->note ?? '',
                    ];
                }
            }
        }

        $overallStatus = 'ok';
        if ($rebuildRequired > 0) {
            $overallStatus = 'warning';
            $overallLabel = Translator::trans('admin_settings.system.update_overall_rebuild', [
                'count' => $rebuildRequired,
            ]);
        } elseif ($updatesAvailable > 0) {
            $overallStatus = 'warning';
            $overallLabel = Translator::trans('admin_settings.system.update_overall_updates', [
                'count' => $updatesAvailable,
            ]);
        } elseif (!$hasOnlineCheck) {
            $overallStatus = 'info';
            $overallLabel = Translator::trans('admin_settings.system.update_overall_unchecked');
        } elseif ($unreachable > 0) {
            $overallStatus = 'info';
            $overallLabel = Translator::trans('admin_settings.system.update_overall_partial');
        } else {
            $overallLabel = Translator::trans('admin_settings.system.update_overall_ok');
        }

        return new SystemUpdateReportDto(
            isDocker:                 $isDocker,
            isProductionCompose:      $isProdCompose,
            runtimeMode:              $isDocker ? 'docker' : 'bare_metal',
            overallStatus:            $overallStatus,
            overallLabel:             $overallLabel,
            hasOnlineCheck:           $hasOnlineCheck,
            fromCache:                $fromCache,
            onlineCheckedAt:          $checkedAt,
            updatesAvailableCount:    $updatesAvailable,
            rebuildRequiredCount:     $rebuildRequired,
            optionalUpdatesCount:     $optionalUpdates,
            unreachableCount:         $unreachable,
            onlineCheckAllowed:       !$this->isDemoModeEnabled() && !$this->isReadOnlyRevisor(),
            corporateProxyConfigured: trim((string) Env::get('OUTBOUND_HTTP_PROXY', '')) !== '',
            components:               $components,
            recommendedCommands:      $recommendedCommands,
        );
    }

    /**
     * @param array<string, mixed>|null $upstream
     */
    private function evaluateServiceAnkerComponent(
        ?array $upstream,
        bool $isDocker,
        string $composePrefix,
        bool $hasOnlineCheck
    ): SystemUpdateComponentDto {
        $running = $this->getRunningAppVersion();
        $latestVersion = is_string($upstream['latest_version'] ?? null) ? $upstream['latest_version'] : null;
        $latestTag = is_string($upstream['latest_tag'] ?? null) ? $upstream['latest_tag'] : null;
        $publishedAt = is_string($upstream['published_at'] ?? null) ? $upstream['published_at'] : null;
        $releaseUrl = $this->sanitizeReleaseUrl(is_string($upstream['release_url'] ?? null) ? $upstream['release_url'] : null);
        $error = is_string($upstream['error'] ?? null) ? $upstream['error'] : null;

        $status = SystemUpdateStatus::UNCHECKED;
        $note = null;
        $updateCmd = null;

        if ($hasOnlineCheck) {
            if ($error !== null || $latestVersion === null) {
                $status = SystemUpdateStatus::UNREACHABLE;
                $note = $error ?? Translator::trans('admin_settings.system.update_err_unreachable');
            } elseif ($this->compareNumericVersions($running, $latestVersion) < 0) {
                $status = SystemUpdateStatus::UPDATE_AVAILABLE;
                $note = Translator::trans('admin_settings.system.update_note_app_available', [
                    'running' => $running,
                    'latest'  => $latestVersion,
                ]);
                $updateCmd = $isDocker
                    ? "git pull && {$composePrefix} up -d --build"
                    : 'git pull && php cli/migrate.php && php cli/seed.php --core-only';
            } else {
                $status = SystemUpdateStatus::UP_TO_DATE;
            }
        }

        return new SystemUpdateComponentDto(
            key:            'serviceanker',
            label:          Translator::trans('admin_settings.system.update_comp_serviceanker'),
            category:       'application',
            status:         $status,
            runningVersion: $running,
            latestVersion:  $latestVersion,
            latestTag:      $latestTag,
            publishedAt:    $publishedAt,
            releaseUrl:     $releaseUrl,
            sourceLabel:    'GitHub Releases',
            note:           $note,
            updateCommand:  $updateCmd,
        );
    }

    /**
     * @param array<string, mixed>|null $pin
     * @param array<string, mixed>|null $upstream
     */
    private function evaluatePhpComponent(
        ?array $pin,
        ?array $upstream,
        bool $isDocker,
        string $composePrefix,
        bool $hasOnlineCheck
    ): SystemUpdateComponentDto {
        $running = $this->getRunningPhpVersion();
        $pinnedImage = is_string($pin['image'] ?? null) ? $pin['image'] : null;
        $pinnedVersion = is_string($pin['version'] ?? null) ? $pin['version'] : null;
        $pinnedDigest = is_string($pin['digest'] ?? null) ? $pin['digest'] : null;

        $latestVersion = is_string($upstream['latest_version'] ?? null) ? $upstream['latest_version'] : null;
        $latestTag = is_string($upstream['latest_tag'] ?? null) ? $upstream['latest_tag'] : null;
        $latestDigest = is_string($upstream['latest_digest'] ?? null) ? $upstream['latest_digest'] : null;
        $publishedAt = is_string($upstream['published_at'] ?? null) ? $upstream['published_at'] : null;
        $releaseUrl = $this->sanitizeReleaseUrl(is_string($upstream['release_url'] ?? null) ? $upstream['release_url'] : null);
        $error = is_string($upstream['error'] ?? null) ? $upstream['error'] : null;

        // Container-Drift: Nur im Docker-Betrieb ist das Dockerfile für die laufende PHP-Runtime verbindlich
        $runtimeDrift = $isDocker
            && $pinnedVersion !== null
            && $this->compareNumericVersions($running, $pinnedVersion) < 0;

        $digestDrift = $pinnedDigest !== null
            && $latestDigest !== null
            && $pinnedDigest !== $latestDigest;

        $status = SystemUpdateStatus::UNCHECKED;
        $note = null;
        $updateCmd = null;

        if ($runtimeDrift) {
            $status = SystemUpdateStatus::REBUILD_REQUIRED;
            $note = Translator::trans('admin_settings.system.update_note_php_rebuild', [
                'running' => $running,
                'pinned'  => (string) $pinnedVersion,
            ]);
            $updateCmd = "{$composePrefix} build --pull app worker && {$composePrefix} up -d";
        } elseif ($hasOnlineCheck) {
            if ($error !== null && $latestVersion === null && $latestDigest === null) {
                $status = SystemUpdateStatus::UNREACHABLE;
                $note = $error;
            } elseif (
                $latestVersion !== null
                && (
                    $this->compareNumericVersions($running, $latestVersion) < 0
                    || ($isDocker && $pinnedVersion !== null && $this->compareNumericVersions($pinnedVersion, $latestVersion) < 0)
                )
            ) {
                $status = SystemUpdateStatus::UPDATE_AVAILABLE;
                $note = Translator::trans(
                    $isDocker ? 'admin_settings.system.update_note_php_docker_available' : 'admin_settings.system.update_note_php_baremetal_available',
                    [
                        'running' => $running,
                        'latest'  => $latestVersion,
                    ]
                );
                if ($isDocker) {
                    $updateCmd = "{$composePrefix} build --pull app worker && {$composePrefix} up -d";
                }
            } elseif ($isDocker && $digestDrift) {
                $status = SystemUpdateStatus::IMAGE_REBUILD_AVAILABLE;
                $note = Translator::trans('admin_settings.system.update_note_php_digest_drift', [
                    'image' => (string) ($pinnedImage ?? 'php'),
                ]);
                $updateCmd = "{$composePrefix} build --pull app worker && {$composePrefix} up -d";
            } elseif ($latestVersion !== null || $latestDigest !== null) {
                $status = SystemUpdateStatus::UP_TO_DATE;
            } else {
                $status = SystemUpdateStatus::UNREACHABLE;
                $note = Translator::trans('admin_settings.system.update_err_unreachable');
            }
        }

        $sourceLabel = ($isDocker && $pinnedImage !== null)
            ? 'php.net + Docker Hub'
            : 'php.net';

        return new SystemUpdateComponentDto(
            key:            'php',
            label:          Translator::trans($isDocker ? 'admin_settings.system.update_comp_php_docker' : 'admin_settings.system.update_comp_php'),
            category:       'runtime',
            status:         $status,
            runningVersion: $running,
            pinnedImage:    $isDocker ? $pinnedImage : null,
            pinnedVersion:  $isDocker ? $pinnedVersion : null,
            pinnedDigest:   $isDocker ? $pinnedDigest : null,
            latestVersion:  $latestVersion,
            latestTag:      $latestTag,
            latestDigest:   $isDocker ? $latestDigest : null,
            publishedAt:    $publishedAt,
            releaseUrl:     $releaseUrl,
            sourceLabel:    $sourceLabel,
            note:           $note,
            updateCommand:  $updateCmd,
            runtimeDrift:   $runtimeDrift,
            digestDrift:    $isDocker && $digestDrift,
        );
    }

    /**
     * @param array<string, mixed>|null $databaseInfo
     * @param array<string, mixed>|null $mysqlPin
     * @param array<string, mixed>|null $upstream
     */
    private function evaluateDatabaseComponent(
        ?array $databaseInfo,
        ?array $mysqlPin,
        ?array $upstream,
        bool $isDocker,
        string $composePrefix,
        bool $hasOnlineCheck
    ): SystemUpdateComponentDto {
        $engine = $this->resolveDatabaseEngineMeta($databaseInfo);
        $running = $engine['version'];
        $isMysqlEngine = $engine['engine'] === 'mysql';
        $isLocalDockerMysql = $isDocker && $isMysqlEngine && $mysqlPin !== null;

        $pinnedImage = $isLocalDockerMysql ? ($mysqlPin['image'] ?? null) : null;
        $pinnedVersion = $isLocalDockerMysql ? ($mysqlPin['version'] ?? null) : null;
        $pinnedDigest = $isLocalDockerMysql ? ($mysqlPin['digest'] ?? null) : null;

        $latestVersion = is_string($upstream['latest_version'] ?? null) ? $upstream['latest_version'] : null;
        $latestTag = is_string($upstream['latest_tag'] ?? null) ? $upstream['latest_tag'] : null;
        $latestDigest = is_string($upstream['latest_digest'] ?? null) ? $upstream['latest_digest'] : null;
        $publishedAt = is_string($upstream['published_at'] ?? null) ? $upstream['published_at'] : null;
        $releaseUrl = $this->sanitizeReleaseUrl(is_string($upstream['release_url'] ?? null) ? $upstream['release_url'] : null);
        $error = is_string($upstream['error'] ?? null) ? $upstream['error'] : null;

        if ($engine['engine'] === 'sqlsrv' || $engine['engine'] === 'sqlite') {
            return new SystemUpdateComponentDto(
                key:            'database',
                label:          $engine['label'],
                category:       'database',
                status:         SystemUpdateStatus::MANUAL,
                runningVersion: $running,
                sourceLabel:    $engine['engine'] === 'sqlsrv' ? 'Microsoft SQL Server' : 'SQLite',
                note:           Translator::trans(
                    $engine['engine'] === 'sqlsrv'
                        ? 'admin_settings.system.update_note_db_manual_sqlsrv'
                        : 'admin_settings.system.update_note_db_manual_sqlite'
                ),
            );
        }

        // MySQL 4-Segment-Normalisierung (z. B. Pin `8.4.13.1` vs. laufendes `SELECT VERSION()` = `8.4.13`):
        // Nur wenn die 3-stellige Engine-Version hinter dem Pin zurückliegt (z. B. 8.4.4 < 8.4.13),
        // liegt ein echter lokaler Container-Drift vor.
        $runtimeDrift = false;
        if ($isLocalDockerMysql && $running !== null && $pinnedVersion !== null) {
            $running3 = $this->truncateToThreeSegments($running);
            $pinned3 = $this->truncateToThreeSegments($pinnedVersion);
            if ($running3 !== null && $pinned3 !== null && $this->compareNumericVersions($running3, $pinned3) < 0) {
                $runtimeDrift = true;
            }
        }

        $digestDrift = $isLocalDockerMysql
            && $pinnedDigest !== null
            && $latestDigest !== null
            && $pinnedDigest !== $latestDigest;

        $status = SystemUpdateStatus::UNCHECKED;
        $note = null;
        $updateCmd = null;

        if ($runtimeDrift) {
            $status = SystemUpdateStatus::REBUILD_REQUIRED;
            $note = Translator::trans('admin_settings.system.update_note_db_rebuild', [
                'running' => (string) $running,
                'pinned'  => (string) $pinnedVersion,
            ]);
            $updateCmd = "{$composePrefix} --profile local-db pull db && {$composePrefix} --profile local-db up -d db";
        } elseif ($hasOnlineCheck) {
            if ($error !== null && $latestVersion === null && $latestDigest === null) {
                $status = SystemUpdateStatus::UNREACHABLE;
                $note = $error;
            } else {
                $versionOutdated = false;
                if ($latestVersion !== null) {
                    if ($isLocalDockerMysql && $pinnedVersion !== null) {
                        if ($this->compareNumericVersions($pinnedVersion, $latestVersion) < 0) {
                            $versionOutdated = true;
                        }
                    }
                    if (!$versionOutdated && $running !== null) {
                        $cmpRunning = $isMysqlEngine ? ($this->truncateToThreeSegments($running) ?? $running) : $running;
                        $cmpLatest = $isMysqlEngine ? ($this->truncateToThreeSegments($latestVersion) ?? $latestVersion) : $latestVersion;
                        if ($this->compareNumericVersions($cmpRunning, $cmpLatest) < 0) {
                            $versionOutdated = true;
                        }
                    }
                }

                if ($versionOutdated) {
                    $status = SystemUpdateStatus::UPDATE_AVAILABLE;
                    $note = Translator::trans(
                        $isLocalDockerMysql ? 'admin_settings.system.update_note_db_docker_available' : 'admin_settings.system.update_note_db_available',
                        [
                            'engine'  => $engine['label'],
                            'running' => (string) ($running ?? '–'),
                            'latest'  => (string) $latestVersion,
                        ]
                    );
                    if ($isLocalDockerMysql) {
                        $updateCmd = "{$composePrefix} --profile local-db pull db && {$composePrefix} --profile local-db up -d db";
                    }
                } elseif ($digestDrift) {
                    $status = SystemUpdateStatus::IMAGE_REBUILD_AVAILABLE;
                    $note = Translator::trans('admin_settings.system.update_note_db_digest_drift', [
                        'image' => (string) $pinnedImage,
                    ]);
                    $updateCmd = "{$composePrefix} --profile local-db pull db && {$composePrefix} --profile local-db up -d db";
                } elseif ($latestVersion !== null || $latestDigest !== null) {
                    $status = SystemUpdateStatus::UP_TO_DATE;
                } else {
                    $status = SystemUpdateStatus::UNREACHABLE;
                    $note = Translator::trans('admin_settings.system.update_err_unreachable');
                }
            }
        }

        return new SystemUpdateComponentDto(
            key:            'database',
            label:          $engine['label'],
            category:       'database',
            status:         $status,
            runningVersion: $running,
            pinnedImage:    $pinnedImage,
            pinnedVersion:  $pinnedVersion,
            pinnedDigest:   $pinnedDigest,
            latestVersion:  $latestVersion,
            latestTag:      $latestTag,
            latestDigest:   $isLocalDockerMysql ? $latestDigest : null,
            publishedAt:    $publishedAt,
            releaseUrl:     $releaseUrl,
            sourceLabel:    'Docker Hub',
            note:           $note,
            updateCommand:  $updateCmd,
            runtimeDrift:   $runtimeDrift,
            digestDrift:    $digestDrift,
        );
    }

    /**
     * @param array<string, mixed> $pin
     * @param array<string, mixed>|null $upstream
     */
    private function evaluateMailpitComponent(
        array $pin,
        ?array $upstream,
        bool $isDocker,
        bool $hasOnlineCheck
    ): SystemUpdateComponentDto {
        $pinnedImage = is_string($pin['image'] ?? null) ? $pin['image'] : null;
        $pinnedVersion = is_string($pin['version'] ?? null) ? $pin['version'] : null;
        $pinnedDigest = is_string($pin['digest'] ?? null) ? $pin['digest'] : null;

        $latestVersion = is_string($upstream['latest_version'] ?? null) ? $upstream['latest_version'] : null;
        $latestTag = is_string($upstream['latest_tag'] ?? null) ? $upstream['latest_tag'] : null;
        $latestDigest = is_string($upstream['latest_digest'] ?? null) ? $upstream['latest_digest'] : null;
        $publishedAt = is_string($upstream['published_at'] ?? null) ? $upstream['published_at'] : null;
        $releaseUrl = $this->sanitizeReleaseUrl(is_string($upstream['release_url'] ?? null) ? $upstream['release_url'] : null);
        $error = is_string($upstream['error'] ?? null) ? $upstream['error'] : null;

        $digestDrift = $pinnedDigest !== null
            && $latestDigest !== null
            && $pinnedDigest !== $latestDigest;

        $status = SystemUpdateStatus::UNCHECKED;
        $note = null;
        $updateCmd = null;

        if ($hasOnlineCheck) {
            if ($error !== null && $latestVersion === null && $latestDigest === null) {
                $status = SystemUpdateStatus::UNREACHABLE;
                $note = $error;
            } elseif (
                $pinnedVersion !== null
                && $latestVersion !== null
                && $this->compareNumericVersions($pinnedVersion, $latestVersion) < 0
            ) {
                $status = SystemUpdateStatus::UPDATE_AVAILABLE;
                $note = Translator::trans('admin_settings.system.update_note_mailpit_available', [
                    'pinned' => (string) ($pin['tag'] ?? $pinnedVersion),
                    'latest' => (string) ($latestTag ?? $latestVersion),
                ]);
                if ($isDocker) {
                    $updateCmd = 'docker compose --profile dev pull mailpit && docker compose --profile dev up -d mailpit';
                }
            } elseif ($digestDrift) {
                $status = SystemUpdateStatus::IMAGE_REBUILD_AVAILABLE;
                $note = Translator::trans('admin_settings.system.update_note_mailpit_digest_drift');
                if ($isDocker) {
                    $updateCmd = 'docker compose --profile dev pull mailpit && docker compose --profile dev up -d mailpit';
                }
            } elseif ($latestVersion !== null || $latestDigest !== null) {
                $status = SystemUpdateStatus::UP_TO_DATE;
            } else {
                $status = SystemUpdateStatus::UNREACHABLE;
                $note = Translator::trans('admin_settings.system.update_err_unreachable');
            }
        }

        return new SystemUpdateComponentDto(
            key:               'mailpit',
            label:             Translator::trans('admin_settings.system.update_comp_mailpit'),
            category:          'dev_tool',
            status:            $status,
            runningVersion:    null,
            pinnedImage:       $pinnedImage,
            pinnedVersion:     $pinnedVersion,
            pinnedDigest:      $pinnedDigest,
            latestVersion:     $latestVersion,
            latestTag:         $latestTag,
            latestDigest:      $latestDigest,
            publishedAt:       $publishedAt,
            releaseUrl:        $releaseUrl,
            sourceLabel:       'Docker Hub (Dev)',
            note:              $note,
            updateCommand:     $updateCmd,
            runtimeDrift:      false,
            digestDrift:       $digestDrift,
            isOptionalDevTool: true,
        );
    }

    // =========================================================================
    // 4. ONLINE-UPSTREAM-ABRUFE (STRIKTE HOST-ALLOWLIST & SSRF-SCHUTZ)
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function fetchServiceAnkerUpstream(): array
    {
        try {
            $data = $this->fetchJson(
                'https://api.github.com/repos/Hiosher/serviceanker/releases/latest',
                [
                    'Accept: application/vnd.github+json',
                    'X-GitHub-Api-Version: 2022-11-28',
                ]
            );

            $tagName = is_string($data['tag_name'] ?? null) ? trim($data['tag_name']) : '';
            $version = $this->normalizeNumericVersion($tagName);
            if ($version === null) {
                return ['error' => Translator::trans('admin_settings.system.update_err_invalid_response')];
            }

            return [
                'latest_version' => $version,
                'latest_tag'     => $tagName,
                'published_at'   => $this->normalizeDate(is_string($data['published_at'] ?? null) ? $data['published_at'] : null),
                'release_url'    => $this->sanitizeReleaseUrl(is_string($data['html_url'] ?? null) ? $data['html_url'] : null)
                    ?? 'https://github.com/Hiosher/serviceanker/releases',
            ];
        } catch (Throwable $e) {
            error_log('[SystemUpdateCheckService] GitHub-Abruf fehlgeschlagen: ' . $e->getMessage());
            return ['error' => Translator::trans('admin_settings.system.update_err_unreachable')];
        }
    }

    /**
     * @param array<string, mixed>|null $phpPin
     * @return array<string, mixed>
     */
    private function fetchPhpUpstream(string $branch, ?array $phpPin): array
    {
        $result = [
            'release_url' => 'https://www.php.net/downloads.php',
        ];
        $anySuccess = false;

        if (preg_match('/^\d+\.\d+$/', $branch) === 1) {
            try {
                $phpData = $this->fetchJson('https://www.php.net/releases/index.php?json&version=' . $branch);
                $ver = is_string($phpData['version'] ?? null) ? $this->normalizeNumericVersion($phpData['version']) : null;
                if ($ver !== null) {
                    $result['latest_version'] = $ver;
                    $result['latest_tag'] = $ver;
                    $result['published_at'] = $this->normalizeDate(is_string($phpData['date'] ?? null) ? $phpData['date'] : null);
                    $major = explode('.', $branch)[0];
                    $result['release_url'] = "https://www.php.net/ChangeLog-{$major}.php#PHP_{$branch}";
                    $anySuccess = true;
                }
            } catch (Throwable $e) {
                error_log('[SystemUpdateCheckService] php.net-Abruf fehlgeschlagen: ' . $e->getMessage());
            }
        }

        $floatingTag = is_string($phpPin['floating_tag'] ?? null) ? $phpPin['floating_tag'] : null;
        if ($floatingTag !== null && preg_match('/^\d+\.\d+(?:-[a-z0-9._-]+)?$/i', $floatingTag) === 1) {
            try {
                $hubData = $this->fetchJson('https://hub.docker.com/v2/repositories/library/php/tags/' . rawurlencode($floatingTag));
                $digest = is_string($hubData['digest'] ?? null) ? trim($hubData['digest']) : '';
                if (preg_match('/^sha256:[a-f0-9]{64}$/', $digest) === 1) {
                    $result['latest_digest'] = $digest;
                    $pushedAt = $this->normalizeDate(is_string($hubData['tag_last_pushed'] ?? null) ? $hubData['tag_last_pushed'] : null);
                    if ($pushedAt !== null) {
                        $result['published_at'] = $pushedAt;
                    }
                    $variant = is_string($phpPin['variant'] ?? null) ? $phpPin['variant'] : null;
                    if (is_string($result['latest_version'] ?? null) && $variant !== null && $variant !== '') {
                        $result['latest_tag'] = $result['latest_version'] . '-' . $variant;
                    } else {
                        $result['latest_tag'] = $floatingTag;
                    }
                    $anySuccess = true;
                }
            } catch (Throwable $e) {
                error_log('[SystemUpdateCheckService] Docker-Hub-PHP-Abruf fehlgeschlagen: ' . $e->getMessage());
            }
        }

        if (!$anySuccess) {
            $result['error'] = Translator::trans('admin_settings.system.update_err_unreachable');
        }

        return $result;
    }

    /**
     * @param array<string, mixed>|null $databaseInfo
     * @param array<string, mixed>|null $mysqlPin
     * @return array<string, mixed>
     */
    private function fetchDatabaseUpstream(?array $databaseInfo, ?array $mysqlPin, bool $isDocker): array
    {
        $engine = $this->resolveDatabaseEngineMeta($databaseInfo);

        if ($engine['engine'] === 'sqlsrv' || $engine['engine'] === 'sqlite') {
            return ['manual' => true];
        }

        try {
            if ($engine['engine'] === 'mysql') {
                $branch = ($isDocker && is_string($mysqlPin['branch'] ?? null))
                    ? $mysqlPin['branch']
                    : ($engine['branch'] ?? '8.4');
                if (preg_match('/^\d+\.\d+$/', $branch) !== 1) {
                    $branch = '8.4';
                }

                $data = $this->fetchJson(
                    'https://hub.docker.com/v2/repositories/library/mysql/tags?name=' . rawurlencode($branch) . '&page_size=25'
                );
                $results = is_array($data['results'] ?? null) ? $data['results'] : [];

                $floatingDigest = null;
                $floatingPushed = null;
                foreach ($results as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    if (($entry['name'] ?? '') === $branch) {
                        $d = is_string($entry['digest'] ?? null) ? trim($entry['digest']) : '';
                        if (preg_match('/^sha256:[a-f0-9]{64}$/', $d) === 1) {
                            $floatingDigest = $d;
                            $floatingPushed = $this->normalizeDate(is_string($entry['tag_last_pushed'] ?? null) ? $entry['tag_last_pushed'] : null);
                        }
                        break;
                    }
                }

                $bestTag = null;
                $bestVersion = null;
                $bestDigest = $floatingDigest;
                $bestPushed = $floatingPushed;
                $quotedBranch = preg_quote($branch, '/');

                foreach ($results as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
                    if (preg_match('/^' . $quotedBranch . '\.\d+(?:\.\d+)?$/', $name) !== 1) {
                        continue;
                    }
                    $entryDigest = is_string($entry['digest'] ?? null) ? trim($entry['digest']) : '';
                    if ($floatingDigest !== null && $entryDigest !== $floatingDigest) {
                        continue;
                    }
                    if ($bestVersion === null || $this->compareNumericVersions($name, $bestVersion) > 0) {
                        $bestVersion = $name;
                        $bestTag = $name;
                        if ($bestDigest === null && preg_match('/^sha256:[a-f0-9]{64}$/', $entryDigest) === 1) {
                            $bestDigest = $entryDigest;
                        }
                        $entryPushed = $this->normalizeDate(is_string($entry['tag_last_pushed'] ?? null) ? $entry['tag_last_pushed'] : null);
                        if ($entryPushed !== null) {
                            $bestPushed = $entryPushed;
                        }
                    }
                }

                if ($bestVersion === null && $bestDigest === null) {
                    return ['error' => Translator::trans('admin_settings.system.update_err_invalid_response')];
                }

                return [
                    'latest_version' => $bestVersion ?? $branch,
                    'latest_tag'     => $bestTag ?? $branch,
                    'latest_digest'  => $bestDigest,
                    'published_at'   => $bestPushed,
                    'release_url'    => 'https://hub.docker.com/_/mysql',
                ];
            }

            if ($engine['engine'] === 'mariadb') {
                $branch = $engine['branch'] ?? '11.4';
                if (preg_match('/^\d+\.\d+$/', $branch) !== 1) {
                    return ['error' => Translator::trans('admin_settings.system.update_err_invalid_response')];
                }

                $data = $this->fetchJson(
                    'https://hub.docker.com/v2/repositories/library/mariadb/tags?name=' . rawurlencode($branch . '.') . '&page_size=25'
                );
                return $this->pickHighestNumericDockerTag(
                    is_array($data['results'] ?? null) ? $data['results'] : [],
                    '/^' . preg_quote($branch, '/') . '\.\d+$/',
                    'https://hub.docker.com/_/mariadb'
                );
            }

            if ($engine['engine'] === 'pgsql') {
                $major = $engine['major'] ?? '16';
                if (preg_match('/^\d{1,2}$/', $major) !== 1) {
                    return ['error' => Translator::trans('admin_settings.system.update_err_invalid_response')];
                }

                $data = $this->fetchJson(
                    'https://hub.docker.com/v2/repositories/library/postgres/tags?name=' . rawurlencode($major . '.') . '&page_size=25'
                );
                return $this->pickHighestNumericDockerTag(
                    is_array($data['results'] ?? null) ? $data['results'] : [],
                    '/^' . preg_quote($major, '/') . '\.\d+$/',
                    'https://hub.docker.com/_/postgres'
                );
            }
        } catch (Throwable $e) {
            error_log('[SystemUpdateCheckService] Datenbank-Upstream-Abruf fehlgeschlagen: ' . $e->getMessage());
            return ['error' => Translator::trans('admin_settings.system.update_err_unreachable')];
        }

        return ['error' => Translator::trans('admin_settings.system.update_err_unreachable')];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchMailpitUpstream(): array
    {
        try {
            $data = $this->fetchJson('https://hub.docker.com/v2/repositories/axllent/mailpit/tags?page_size=15');
            $results = is_array($data['results'] ?? null) ? $data['results'] : [];

            $latestDigest = null;
            $latestPushed = null;
            foreach ($results as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if (($entry['name'] ?? '') === 'latest') {
                    $d = is_string($entry['digest'] ?? null) ? trim($entry['digest']) : '';
                    if (preg_match('/^sha256:[a-f0-9]{64}$/', $d) === 1) {
                        $latestDigest = $d;
                        $latestPushed = $this->normalizeDate(is_string($entry['tag_last_pushed'] ?? null) ? $entry['tag_last_pushed'] : null);
                    }
                    break;
                }
            }

            $bestTag = null;
            $bestVersion = null;
            $bestPushed = $latestPushed;

            foreach ($results as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
                if (preg_match('/^v(\d+\.\d+\.\d+)$/', $name, $vm) !== 1) {
                    continue;
                }
                $entryDigest = is_string($entry['digest'] ?? null) ? trim($entry['digest']) : '';
                if ($latestDigest !== null && $entryDigest !== $latestDigest) {
                    continue;
                }
                if ($bestVersion === null || $this->compareNumericVersions($vm[1], $bestVersion) > 0) {
                    $bestVersion = $vm[1];
                    $bestTag = $name;
                    if ($latestDigest === null && preg_match('/^sha256:[a-f0-9]{64}$/', $entryDigest) === 1) {
                        $latestDigest = $entryDigest;
                    }
                    $entryPushed = $this->normalizeDate(is_string($entry['tag_last_pushed'] ?? null) ? $entry['tag_last_pushed'] : null);
                    if ($entryPushed !== null) {
                        $bestPushed = $entryPushed;
                    }
                }
            }

            if ($bestVersion === null && $latestDigest === null) {
                return ['error' => Translator::trans('admin_settings.system.update_err_invalid_response')];
            }

            return [
                'latest_version' => $bestVersion,
                'latest_tag'     => $bestTag ?? 'latest',
                'latest_digest'  => $latestDigest,
                'published_at'   => $bestPushed,
                'release_url'    => 'https://hub.docker.com/r/axllent/mailpit',
            ];
        } catch (Throwable $e) {
            error_log('[SystemUpdateCheckService] Docker-Hub-Mailpit-Abruf fehlgeschlagen: ' . $e->getMessage());
            return ['error' => Translator::trans('admin_settings.system.update_err_unreachable')];
        }
    }

    /**
     * @param list<mixed> $results
     * @return array<string, mixed>
     */
    private function pickHighestNumericDockerTag(array $results, string $pattern, string $releaseUrl): array
    {
        $bestVersion = null;
        $bestDigest = null;
        $bestPushed = null;

        foreach ($results as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            if (preg_match($pattern, $name) !== 1) {
                continue;
            }
            if ($bestVersion === null || $this->compareNumericVersions($name, $bestVersion) > 0) {
                $bestVersion = $name;
                $d = is_string($entry['digest'] ?? null) ? trim($entry['digest']) : '';
                $bestDigest = preg_match('/^sha256:[a-f0-9]{64}$/', $d) === 1 ? $d : null;
                $bestPushed = $this->normalizeDate(is_string($entry['tag_last_pushed'] ?? null) ? $entry['tag_last_pushed'] : null);
            }
        }

        if ($bestVersion === null) {
            return ['error' => Translator::trans('admin_settings.system.update_err_invalid_response')];
        }

        return [
            'latest_version' => $bestVersion,
            'latest_tag'     => $bestVersion,
            'latest_digest'  => $bestDigest,
            'published_at'   => $bestPushed,
            'release_url'    => $releaseUrl,
        ];
    }

    /**
     * Führt einen strikt gegen die Host-Allowlist und `UrlSafetyValidator` abgesicherten HTTPS-JSON-Abruf aus.
     *
     * @param list<string> $extraHeaders
     * @return array<string, mixed>
     */
    private function fetchJson(string $url, array $extraHeaders = []): array
    {
        $parsed = parse_url($url);
        if (!is_array($parsed) || strtolower((string) ($parsed['scheme'] ?? '')) !== 'https') {
            throw new RuntimeException('Unzulässiges Protokoll für Update-Prüfung.');
        }

        $host = rtrim(strtolower((string) ($parsed['host'] ?? '')), '.');
        if (!in_array($host, self::ALLOWED_API_HOSTS, true)) {
            throw new RuntimeException('Ziel-Host ist nicht in der Update-Prüfungs-Allowlist enthalten.');
        }

        $headers = UrlSafetyValidator::assertSafeHttpHeaders(array_merge([
            'Accept: application/json',
        ], $extraHeaders));

        if ($this->httpFetcher !== null) {
            $response = ($this->httpFetcher)($url, $headers);
        } else {
            $response = $this->executeHardenedCurlGet($url, $headers);
        }

        if (($response['http_code'] ?? 0) < 200 || ($response['http_code'] ?? 0) >= 300) {
            throw new RuntimeException('HTTP-Status ' . (int) ($response['http_code'] ?? 0));
        }

        try {
            $decoded = json_decode((string) ($response['body'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Ungültige JSON-Antwort: ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('JSON-Antwort hat kein erwartetes Objektformat.');
        }

        return $decoded;
    }

    /**
     * @param list<string> $headers
     * @return array{http_code: int, body: string}
     */
    private function executeHardenedCurlGet(string $url, array $headers): array
    {
        $parsedProbe = parse_url(trim($url));
        $probeHost = is_array($parsedProbe) ? rtrim(strtolower(trim((string) ($parsedProbe['host'] ?? ''), '[]')), '.') : '';
        $usesProxy = $probeHost !== '' && UrlSafetyValidator::willUseCorporateProxy($probeHost, true);

        $validated = UrlSafetyValidator::assertSafeOutgoingUrl(
            url:                  $url,
            allowPrivate:         false,
            resolveDns:           true,
            contextLabel:         'System-Update-Prüfung',
            requireDnsResolution: !$usesProxy
        );

        $ch = curl_init($validated['url']);
        if ($ch === false) {
            throw new RuntimeException('cURL konnte nicht initialisiert werden.');
        }

        try {
            UrlSafetyValidator::applyCurlOptions($ch, $validated['host'], $validated['port'], $validated['resolved_ips']);
            UrlSafetyValidator::applyOptionalCorporateProxy($ch, $validated['host'], true);

            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT_SEC);
            curl_setopt($ch, CURLOPT_TIMEOUT, self::TOTAL_TIMEOUT_SEC);
            curl_setopt($ch, CURLOPT_USERAGENT, 'ServiceAnker/' . $this->getRunningAppVersion());
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

            $result = UrlSafetyValidator::execCurlBounded($ch, self::MAX_RESPONSE_BYTES);
            if ($result['body'] === false || $result['errno'] !== 0) {
                throw new RuntimeException($result['error'] !== '' ? $result['error'] : 'Netzwerkfehler');
            }

            return [
                'http_code' => $result['http_code'],
                'body'      => (string) $result['body'],
            ];
        } finally {
            curl_close($ch);
        }
    }

    // =========================================================================
    // 5. SYMLINK-SICHERER CACHE & HILFSFUNKTIONEN
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function readUpstreamCache(): array
    {
        $cachePath = $this->basePath . '/' . self::CACHE_RELATIVE_PATH;
        $cacheDir = dirname($cachePath);

        if (is_link($cacheDir) || is_link($cachePath) || !is_file($cachePath) || !is_readable($cachePath)) {
            return [];
        }

        $realDir = realpath($cacheDir);
        $realFile = realpath($cachePath);
        if ($realDir === false || $realFile === false || !str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR)) {
            return [];
        }

        $raw = @file_get_contents($realFile, false, null, 0, self::MAX_RESPONSE_BYTES);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (JsonException) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $upstream
     */
    private function writeUpstreamCache(string $checkedAt, array $upstream): void
    {
        $cachePath = $this->basePath . '/' . self::CACHE_RELATIVE_PATH;
        $cacheDir = dirname($cachePath);

        if (is_link($cacheDir) || is_link($cachePath)) {
            return;
        }

        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0750, true) && !is_dir($cacheDir)) {
            return;
        }

        $realDir = realpath($cacheDir);
        if ($realDir === false || !is_writable($realDir)) {
            return;
        }

        $payload = json_encode([
            'checked_at' => $checkedAt,
            'upstream'   => $upstream,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (!is_string($payload)) {
            return;
        }

        // Atomares Schreiben ohne Symlink-TOCTOU
        $tmpPath = $realDir . '/.system_update_check_' . bin2hex(random_bytes(8)) . '.tmp';
        $oldUmask = umask(0077);
        try {
            $fh = @fopen($tmpPath, 'xb');
            if ($fh === false) {
                return;
            }
            try {
                fwrite($fh, $payload);
            } finally {
                fclose($fh);
            }
            @chmod($tmpPath, 0640);

            if (is_link($cachePath)) {
                @unlink($tmpPath);
                return;
            }
            if (!@rename($tmpPath, $realDir . '/' . basename($cachePath))) {
                @unlink($tmpPath);
            }
        } finally {
            umask($oldUmask);
        }
    }

    /**
     * @param array<string, mixed>|null $databaseInfo
     * @return array{engine: string, label: string, version: ?string, branch: ?string, major: ?string}
     */
    private function resolveDatabaseEngineMeta(?array $databaseInfo): array
    {
        $rawVersion = is_string($databaseInfo['raw_version'] ?? null) ? $databaseInfo['raw_version'] : '';
        $cleanVersion = is_string($databaseInfo['version'] ?? null) ? $databaseInfo['version'] : null;
        $isMariaDb = !empty($databaseInfo['is_mariadb']) || stripos($rawVersion, 'mariadb') !== false;
        $explicitDriver = is_string($databaseInfo['driver'] ?? null) && $databaseInfo['driver'] !== ''
            ? strtolower(trim($databaseInfo['driver']))
            : null;

        if ($explicitDriver === 'sqlsrv' || stripos($rawVersion, 'Microsoft SQL Server') !== false) {
            return [
                'engine'  => 'sqlsrv',
                'label'   => Translator::trans('admin_settings.system.update_comp_db_sqlsrv'),
                'version' => $this->normalizeNumericVersion($rawVersion) ?? ($cleanVersion ?: 'MS-SQL'),
                'branch'  => null,
                'major'   => null,
            ];
        }

        if ($explicitDriver === 'pgsql' || stripos($rawVersion, 'PostgreSQL') !== false) {
            $pgVersion = null;
            if (preg_match('/PostgreSQL\s+(\d+(?:\.\d+)*)/i', $rawVersion, $m) === 1) {
                $pgVersion = $m[1];
            } else {
                $pgVersion = $this->normalizeNumericVersion((string) $cleanVersion);
            }
            $major = $pgVersion !== null ? explode('.', $pgVersion)[0] : null;
            return [
                'engine'  => 'pgsql',
                'label'   => Translator::trans('admin_settings.system.update_comp_db_pgsql'),
                'version' => $pgVersion,
                'branch'  => $pgVersion !== null ? $this->extractMinorBranch($pgVersion) : null,
                'major'   => $major,
            ];
        }

        if ($isMariaDb) {
            $mariaVer = $this->normalizeNumericVersion($cleanVersion ?? $rawVersion);
            return [
                'engine'  => 'mariadb',
                'label'   => Translator::trans('admin_settings.system.update_comp_db_mariadb'),
                'version' => $mariaVer,
                'branch'  => $mariaVer !== null ? $this->extractMinorBranch($mariaVer) : null,
                'major'   => $mariaVer !== null ? explode('.', $mariaVer)[0] : null,
            ];
        }

        if ($explicitDriver === 'sqlite') {
            return [
                'engine'  => 'sqlite',
                'label'   => Translator::trans('admin_settings.system.update_comp_db_sqlite'),
                'version' => $cleanVersion,
                'branch'  => null,
                'major'   => null,
            ];
        }

        if ($explicitDriver === null && $rawVersion === '' && $cleanVersion === null) {
            try {
                $fallbackDriver = strtolower(Database::getDriver());
            } catch (Throwable) {
                $fallbackDriver = 'mysql';
            }
            if ($fallbackDriver === 'sqlsrv') {
                return [
                    'engine'  => 'sqlsrv',
                    'label'   => Translator::trans('admin_settings.system.update_comp_db_sqlsrv'),
                    'version' => 'MS-SQL',
                    'branch'  => null,
                    'major'   => null,
                ];
            }
            if ($fallbackDriver === 'pgsql') {
                return [
                    'engine'  => 'pgsql',
                    'label'   => Translator::trans('admin_settings.system.update_comp_db_pgsql'),
                    'version' => null,
                    'branch'  => null,
                    'major'   => null,
                ];
            }
            if ($fallbackDriver === 'sqlite') {
                return [
                    'engine'  => 'sqlite',
                    'label'   => Translator::trans('admin_settings.system.update_comp_db_sqlite'),
                    'version' => null,
                    'branch'  => null,
                    'major'   => null,
                ];
            }
        }

        $mysqlVer = $this->normalizeNumericVersion($cleanVersion ?? $rawVersion);
        return [
            'engine'  => 'mysql',
            'label'   => Translator::trans('admin_settings.system.update_comp_db_mysql'),
            'version' => $mysqlVer,
            'branch'  => $mysqlVer !== null ? $this->extractMinorBranch($mysqlVer) : null,
            'major'   => $mysqlVer !== null ? explode('.', $mysqlVer)[0] : null,
        ];
    }

    public function compareNumericVersions(string $a, string $b): int
    {
        $normA = $this->normalizeNumericVersion($a);
        $normB = $this->normalizeNumericVersion($b);
        if ($normA === null || $normB === null) {
            return strcmp($a, $b);
        }

        $partsA = array_map('intval', explode('.', $normA));
        $partsB = array_map('intval', explode('.', $normB));
        $len = max(count($partsA), count($partsB));

        for ($i = 0; $i < $len; $i++) {
            $va = $partsA[$i] ?? 0;
            $vb = $partsB[$i] ?? 0;
            if ($va !== $vb) {
                return $va <=> $vb;
            }
        }

        return 0;
    }

    private function normalizeNumericVersion(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^v?(\d+\.\d+(?:\.\d+){0,2})/', $raw, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/\b(\d+\.\d+(?:\.\d+){0,2})\b/', $raw, $m) === 1) {
            return $m[1];
        }
        return null;
    }

    private function extractMinorBranch(string $version): ?string
    {
        if (preg_match('/^v?(\d+\.\d+)/', trim($version), $m) === 1) {
            return $m[1];
        }
        return null;
    }

    private function truncateToThreeSegments(string $version): ?string
    {
        $norm = $this->normalizeNumericVersion($version);
        if ($norm === null) {
            return null;
        }
        $parts = explode('.', $norm);
        return implode('.', array_slice($parts, 0, 3));
    }

    private function normalizeDate(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return null;
        }
        return gmdate('Y-m-d', $ts);
    }

    private function sanitizeReleaseUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '' || strpbrk($trimmed, "\r\n\0") !== false) {
            return null;
        }
        foreach (self::ALLOWED_RELEASE_URL_PREFIXES as $prefix) {
            if (str_starts_with($trimmed, $prefix)) {
                return $trimmed;
            }
        }
        return null;
    }

    private function getRunningPhpVersion(): string
    {
        return $this->phpVersionOverride ?? PHP_VERSION;
    }

    private function getRunningAppVersion(): string
    {
        return $this->appVersionOverride ?? AppVersion::current($this->basePath);
    }

    private function isDevelopmentEnvironment(): bool
    {
        $rawEnv = $this->appEnvOverride ?? (string) Env::get('APP_ENV', 'production');
        return in_array(strtolower(trim($rawEnv)), self::DEV_ENVIRONMENTS, true);
    }

    private function isDemoModeEnabled(): bool
    {
        return $this->demoModeOverride ?? DemoMode::isEnabled();
    }

    private function isReadOnlyRevisor(): bool
    {
        return $this->readOnlyRevisorOverride ?? Session::isReadOnlyRevisor();
    }
}
