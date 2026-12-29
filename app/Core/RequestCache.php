<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use WeakMap;

/**
 * Request-lokaler, PDO-Verbindungs-gebundener In-Memory-Cache (F-123).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Strikte Request-Lebensdauer (kein Cross-Request-Caching im PHP-Prozess): Verhindert veraltete
 *   Berechtigungs- oder Konfigurationszustände über HTTP-Requests hinweg.
 * - Bindung an die konkrete PDO-Instanz via `WeakMap<PDO, array<string, mixed>>`:
 *   Garantiert vollständige Isolation zwischen verschiedenen DB-Verbindungen (inkl. paralleler
 *   SQLite-Testinstanzen) ohne Memory-Leaks und ohne `spl_object_id()`-Wiederverwendungsrisiko.
 * - `AuthMiddleware` führt weiterhin zwingend einen fail-closed Live-DB-Sync aus und legt das
 *   Ergebnis ausschließlich zur Vermeidung doppelter Abfragen innerhalb desselben Requests ab.
 */
final class RequestCache
{
    /** @var WeakMap<PDO, array<string, mixed>>|null */
    private static ?WeakMap $store = null;

    /**
     * @return WeakMap<PDO, array<string, mixed>>
     */
    private static function store(): WeakMap
    {
        if (self::$store === null) {
            /** @var WeakMap<PDO, array<string, mixed>> $map */
            $map = new WeakMap();
            self::$store = $map;
        }

        return self::$store;
    }

    public static function has(PDO $pdo, string $key): bool
    {
        $store = self::store();
        if (!isset($store[$pdo])) {
            return false;
        }

        return array_key_exists($key, $store[$pdo]);
    }

    public static function get(PDO $pdo, string $key, mixed $default = null): mixed
    {
        $store = self::store();
        if (!isset($store[$pdo]) || !array_key_exists($key, $store[$pdo])) {
            return $default;
        }

        return $store[$pdo][$key];
    }

    public static function set(PDO $pdo, string $key, mixed $value): void
    {
        $store = self::store();
        $bucket = $store[$pdo] ?? [];
        $bucket[$key] = $value;
        $store[$pdo] = $bucket;
    }

    /**
     * Liefert einen gecachten Wert oder berechnet und speichert ihn einmalig für diese PDO-Instanz.
     *
     * @template T
     * @param callable(): T $resolver
     * @return T
     */
    public static function remember(PDO $pdo, string $key, callable $resolver): mixed
    {
        if (self::has($pdo, $key)) {
            /** @var T $cached */
            $cached = self::get($pdo, $key);
            return $cached;
        }

        $value = $resolver();
        self::set($pdo, $key, $value);
        return $value;
    }

    public static function forget(PDO $pdo, string $key): void
    {
        $store = self::store();
        if (!isset($store[$pdo])) {
            return;
        }

        $bucket = $store[$pdo];
        if (array_key_exists($key, $bucket)) {
            unset($bucket[$key]);
            $store[$pdo] = $bucket;
        }
    }

    public static function forgetPrefix(PDO $pdo, string $prefix): void
    {
        $store = self::store();
        if (!isset($store[$pdo])) {
            return;
        }

        $bucket = $store[$pdo];
        $changed = false;
        foreach (array_keys($bucket) as $k) {
            if (str_starts_with((string) $k, $prefix)) {
                unset($bucket[$k]);
                $changed = true;
            }
        }

        if ($changed) {
            $store[$pdo] = $bucket;
        }
    }

    public static function clear(?PDO $pdo = null): void
    {
        if ($pdo === null) {
            self::$store = null;
            return;
        }

        $store = self::store();
        if (isset($store[$pdo])) {
            unset($store[$pdo]);
        }
    }
}
