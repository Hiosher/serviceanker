<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Normalisiert SQL-Abfragen transparent für MySQL, Microsoft SQL Server und PostgreSQL.
 */
final class QueryNormalizer
{
    public static function normalize(string $sql, string $driver): string
    {
        $driver = strtolower($driver);
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }

        // 1. Dialekt-spezifisches Identifier-Quoting (SA-AUD-M15: String-Literale '...' bleiben unangetastet)
        if ($driver === 'pgsql' || $driver === 'sqlsrv') {
            $sql = self::replaceBackticksOutsideStringLiterals($sql);
        }

        // 2. Datums- & Zeitfunktionen
        if ($driver === 'sqlsrv') {
            $sql = preg_replace('/\bUTC_TIMESTAMP\(\)/i', 'SYSUTCDATETIME()', $sql);
            $sql = preg_replace('/\bNOW\(\)/i', 'GETUTCDATE()', $sql);
            $sql = preg_replace('/\bCURRENT_DATE\(\)/i', 'CAST(GETUTCDATE() AS DATE)', $sql);
            $sql = preg_replace('/\bCAST\s*\((.+?)\s+AS\s+UNSIGNED\s*\)/i', 'TRY_CAST($1 AS BIGINT)', $sql);
            $sql = preg_replace('/\bCAST\s*\(([^()]+)\s+AS\s+CHAR\s*\)/i', 'CAST($1 AS NVARCHAR(MAX))', $sql);
        } elseif ($driver === 'pgsql') {
            $sql = preg_replace('/\bUTC_TIMESTAMP\(\)/i', "(NOW() AT TIME ZONE 'UTC')", $sql);
            $sql = preg_replace('/\bCURRENT_DATE\(\)/i', 'CURRENT_DATE', $sql);
            $sql = preg_replace('/\bCAST\s*\((.+?)\s+AS\s+UNSIGNED\s*\)/i', 'CAST($1 AS BIGINT)', $sql);
            $sql = preg_replace('/\bCAST\s*\(([^()]+)\s+AS\s+CHAR\s*\)/i', 'CAST($1 AS TEXT)', $sql);
        } elseif ($driver === 'sqlite') {
            $sql = preg_replace('/\bUTC_TIMESTAMP\(\)/i', "datetime('now')", $sql);
            $sql = preg_replace('/\bCURRENT_DATE\(\)/i', "DATE('now')", $sql);
            $sql = preg_replace('/\bCAST\s*\((.+?)\s+AS\s+UNSIGNED\s*\)/i', 'CAST($1 AS INTEGER)', $sql);
            $sql = preg_replace('/\bCAST\s*\(([^()]+)\s+AS\s+CHAR\s*\)/i', 'CAST($1 AS TEXT)', $sql);
        }

        // 3. Pagination-Normalisierung
        if ($driver === 'sqlsrv') {
            // SA-AUD-M15: DML-Abfragen (UPDATE/DELETE/INSERT) mit LIMIT niemals still entgrenzen (Fail-Closed)
            if (
                preg_match('/\bLIMIT\s+(\d+|:[a-zA-Z0-9_]+)\b/i', $sql) === 1
                && preg_match('/^\s*(?:UPDATE|DELETE|INSERT)\b/i', $sql) === 1
            ) {
                throw new \LogicException(
                    'DML-Abfragen (UPDATE/DELETE/INSERT) mit LIMIT sind unter sqlsrv nicht portabel und werden zum Schutz vor unbegrenzten Tabellenmutationen abgewiesen.'
                );
            }

            // LIMIT x OFFSET y -> OFFSET y ROWS FETCH NEXT x ROWS ONLY
            if (preg_match('/\bLIMIT\s+(\d+|:[a-zA-Z0-9_]+)\s+OFFSET\s+(\d+|:[a-zA-Z0-9_]+)\b/i', $sql, $m)) {
                $sql = preg_replace(
                    '/\bLIMIT\s+(\d+|:[a-zA-Z0-9_]+)\s+OFFSET\s+(\d+|:[a-zA-Z0-9_]+)\b/i',
                    'OFFSET $2 ROWS FETCH NEXT $1 ROWS ONLY',
                    $sql
                );
            }
            // Reine LIMIT x ohne OFFSET
            elseif (preg_match('/\bLIMIT\s+(\d+|:[a-zA-Z0-9_]+)\b/i', $sql, $m)) {
                if (preg_match('/\bORDER\s+BY\b/i', $sql)) {
                    $sql = preg_replace(
                        '/\bLIMIT\s+(\d+|:[a-zA-Z0-9_]+)\b/i',
                        'OFFSET 0 ROWS FETCH NEXT $1 ROWS ONLY',
                        $sql
                    );
                } else {
                    if (preg_match('/^\s*SELECT\s+(DISTINCT\s+)?/i', $sql) !== 1) {
                        throw new \LogicException(
                            'LIMIT ohne ORDER BY kann unter sqlsrv ausschließlich auf SELECT-Abfragen in TOP (N) übersetzt werden.'
                        );
                    }
                    // Falls kein ORDER BY vorhanden ist, T-SQL SELECT TOP einsetzen
                    $sql = preg_replace('/\bLIMIT\s+(\d+|:[a-zA-Z0-9_]+)\b/i', '', $sql);
                    $limitVal = $m[1];
                    $sql = preg_replace('/^\s*SELECT\s+(DISTINCT\s+)?/i', 'SELECT $1TOP (' . $limitVal . ') ', $sql);
                }
            }
        } elseif ($driver === 'mysql' || $driver === 'sqlite') {
            // ANSI: OFFSET x ROWS FETCH NEXT y ROWS ONLY -> LIMIT y OFFSET x
            if (preg_match('/\bOFFSET\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+FETCH\s+NEXT\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+ONLY\b/i', $sql, $m)) {
                $sql = preg_replace(
                    '/\bOFFSET\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+FETCH\s+NEXT\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+ONLY\b/i',
                    'LIMIT $2 OFFSET $1',
                    $sql
                );
            }
            // ANSI: FETCH NEXT y ROWS ONLY -> LIMIT y
            elseif (preg_match('/\bFETCH\s+NEXT\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+ONLY\b/i', $sql, $m)) {
                $sql = preg_replace(
                    '/\bFETCH\s+NEXT\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+ONLY\b/i',
                    'LIMIT $1',
                    $sql
                );
            }
        }

        return $sql;
    }

    /**
     * Wandelt MySQL-Backtick-Bezeichner `` `col` `` ausschließlich außerhalb einfach
     * gequoteter SQL-String-Literale (`'...'` inkl. `''`-Escapes) in ANSI-Quotes `"col"` um (SA-AUD-M15).
     */
    private static function replaceBackticksOutsideStringLiterals(string $sql): string
    {
        return preg_replace_callback(
            "/'(?:''|[^'])*'|`([a-zA-Z0-9_]+)`/",
            static function (array $m): string {
                if (isset($m[1]) && $m[1] !== '') {
                    return '"' . $m[1] . '"';
                }
                return $m[0];
            },
            $sql
        ) ?? $sql;
    }
}
