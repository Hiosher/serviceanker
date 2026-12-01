<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Zentrale CLI-Ausführungsprüfung (Shared-Webhosting & Web-SAPI-Schutz).
 *
 * Erlaubt native CLI-SAPIs (`cli`, `phpdbg`) sowie auf Shared-Webhosting-Systemen
 * (z. B. Strato/1&1) über SSH/Cron genutzte `cgi`/`cgi-fcgi`-Binaries, sofern
 * keinerlei HTTP-/CGI-Request-Umgebungsvariablen gesetzt sind. Web-SAPIs
 * (`apache2handler`, `fpm-fcgi`, `litespeed`, `cli-server`) und HTTP-getriggerte
 * CGI-Aufrufe werden strikt mit HTTP 403 abgewiesen.
 */
final class CliGuard
{
    private const NATIVE_CLI_SAPIS = ['cli', 'phpdbg'];
    private const SHELL_CAPABLE_CGI_SAPIS = ['cgi', 'cgi-fcgi'];

    /**
     * CGI-/HTTP-Umgebungsvariablen, die auf einen Webserver-Request hinweisen.
     */
    private const WEB_REQUEST_INDICATORS = [
        'REMOTE_ADDR',
        'REQUEST_METHOD',
        'HTTP_HOST',
        'SERVER_PROTOCOL',
        'REQUEST_URI',
        'GATEWAY_INTERFACE',
        'SERVER_SOFTWARE',
    ];

    /**
     * @param array<string, mixed>|null $server
     */
    public static function isCliExecution(?string $sapi = null, ?array $server = null): bool
    {
        $resolvedSapi = strtolower($sapi ?? PHP_SAPI);
        if (in_array($resolvedSapi, self::NATIVE_CLI_SAPIS, true)) {
            return true;
        }

        if (!in_array($resolvedSapi, self::SHELL_CAPABLE_CGI_SAPIS, true)) {
            return false;
        }

        $env = $server ?? $_SERVER;
        foreach (self::WEB_REQUEST_INDICATORS as $indicator) {
            if (isset($env[$indicator]) && $env[$indicator] !== '') {
                return false;
            }
        }

        return true;
    }

    public static function assertCli(): void
    {
        if (!self::isCliExecution()) {
            http_response_code(403);
            exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
        }
    }
}
