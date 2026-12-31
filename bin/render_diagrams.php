#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * ServiceAnker – CLI Batch Diagram Renderer (F-131)
 *
 * Rendert Mermaid-Diagrammblöcke in einem einzigen PHP-Prozess über
 * `App\Core\NativeDiagramRenderer` in kompaktes, lokalisiertes Inline-SVG.
 * Wird vom MkDocs-Staging-Skript (`website/prepare_docs.py`) für serviceanker.org genutzt.
 *
 * Eingabe (STDIN, JSON, max. 5 MiB):
 *   {"locale": "de", "items": [{"id": "0", "code": "flowchart LR\n...", "locale": "de"}]}
 *
 * Ausgabe (STDOUT, JSON):
 *   {"results": {"0": {"html": "<div class=\"native-diagram-card\">...</div>", "renderedAsSvg": true}}}
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);
\App\Core\LocaleRegistry::setBaseDir($rootDir . '/lang');

const MAX_STDIN_BYTES = 5 * 1024 * 1024;
const MAX_BATCH_ITEMS = 500;

$stdin = fopen('php://stdin', 'rb');
if ($stdin === false) {
    fwrite(STDERR, "[FEHLER] STDIN konnte nicht geöffnet werden." . PHP_EOL);
    exit(1);
}

$raw = stream_get_contents($stdin, MAX_STDIN_BYTES + 1);
fclose($stdin);

if ($raw === false) {
    fwrite(STDERR, "[FEHLER] STDIN konnte nicht gelesen werden." . PHP_EOL);
    exit(1);
}
if (strlen($raw) > MAX_STDIN_BYTES) {
    fwrite(STDERR, "[FEHLER] Eingabe überschreitet das zulässige Limit von 5 MiB." . PHP_EOL);
    exit(1);
}
if (trim($raw) === '') {
    fwrite(STDERR, "[FEHLER] Leere JSON-Eingabe auf STDIN erwartet." . PHP_EOL);
    exit(1);
}

try {
    $payload = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
} catch (\JsonException $e) {
    fwrite(STDERR, "[FEHLER] Ungültiges JSON auf STDIN: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

if (!is_array($payload) || !isset($payload['items']) || !is_array($payload['items'])) {
    fwrite(STDERR, "[FEHLER] JSON-Payload muss ein Array-Feld 'items' enthalten." . PHP_EOL);
    exit(1);
}

$items = $payload['items'];
if (count($items) > MAX_BATCH_ITEMS) {
    fwrite(STDERR, "[FEHLER] Maximal " . MAX_BATCH_ITEMS . " Diagramme pro Batch-Aufruf zulässig." . PHP_EOL);
    exit(1);
}

$defaultLocale = is_string($payload['locale'] ?? null) && $payload['locale'] !== ''
    ? $payload['locale']
    : 'de';

$results = [];
foreach ($items as $idx => $item) {
    if (!is_array($item) || !isset($item['id'], $item['code']) || !is_string($item['id']) || $item['id'] === '' || !is_string($item['code'])) {
        fwrite(STDERR, "[FEHLER] Ungültiges Diagramm-Element an Index {$idx} ('id' und 'code' erforderlich)." . PHP_EOL);
        exit(1);
    }

    $itemLocale = is_string($item['locale'] ?? null) && $item['locale'] !== ''
        ? $item['locale']
        : $defaultLocale;

    $html = \App\Core\NativeDiagramRenderer::render($item['code'], $itemLocale);
    $renderedAsSvg = str_contains($html, '<svg') && !str_contains($html, 'native-diagram-source');

    $results[$item['id']] = [
        'html'          => $html,
        'renderedAsSvg' => $renderedAsSvg,
    ];
}

try {
    echo json_encode(['results' => $results], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (\JsonException $e) {
    fwrite(STDERR, "[FEHLER] JSON-Serialisierung fehlgeschlagen: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

exit(0);
