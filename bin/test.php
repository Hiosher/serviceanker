<?php
declare(strict_types=1);

/**
 * ServiceAnker – Autonomer Test Runner
 *
 * Findet und führt alle Test-Suiten unter tests/Unit/*Test.php isoliert aus.
 */

require_once dirname(__DIR__) . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
    putenv('APP_ENV=testing');
    $_ENV['APP_ENV'] = 'testing';
}

$rootDir = dirname(__DIR__);
$testFiles = glob($rootDir . '/tests/Unit/*Test.php');

if ($testFiles === false || empty($testFiles)) {
    echo "Keine Unit-Tests gefunden." . PHP_EOL;
    exit(0);
}

$passed = 0;
$failed = 0;
$start = microtime(true);

echo "=========================================================" . PHP_EOL;
echo " ServiceAnker – Test Suite Runner                        " . PHP_EOL;
echo " Gefundene Test-Suiten: " . count($testFiles) . PHP_EOL;
echo "=========================================================" . PHP_EOL . PHP_EOL;

foreach ($testFiles as $file) {
    $className = 'Tests\\Unit\\' . basename($file, '.php');
    $phpCode = sprintf(
        "require '%s'; \$c = '%s'; if (class_exists(\$c)) { \$t = new \$c(); if (method_exists(\$t, 'runAll')) { \$t->runAll(); } }",
        addslashes($file),
        addslashes($className)
    );

    $cmd = 'php -r ' . escapeshellarg($phpCode);

    $output = [];
    $exitCode = 0;
    exec($cmd . ' 2>&1', $output, $exitCode);

    if ($exitCode === 0) {
        $passed++;
        $lastLine = end($output) ?: 'OK';
        echo "[OK] " . basename($file) . " -> " . $lastLine . PHP_EOL;
    } else {
        $failed++;
        echo "[FAILED] " . basename($file) . " (Exit Code $exitCode)" . PHP_EOL;
        echo "  " . implode(PHP_EOL . "  ", array_slice($output, -4)) . PHP_EOL;
    }
}

$duration = round(microtime(true) - $start, 3);
echo PHP_EOL . "=========================================================" . PHP_EOL;
echo " Tests abgeschlossen in {$duration}s" . PHP_EOL;
echo " Erfolgreich: $passed | Fehlgeschlagen: $failed" . PHP_EOL;
echo "=========================================================" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
