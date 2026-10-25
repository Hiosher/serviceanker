<?php
declare(strict_types=1);

/**
 * ServiceAnker – Autonomer Test Runner
 *
 * Findet und führt alle Test-Suiten unter tests/Unit/*Test.php aus.
 */

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);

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
    require_once $file;

    if (!class_exists($className)) {
        continue;
    }

    try {
        $testInstance = new $className();
        if (method_exists($testInstance, 'runAll')) {
            $testInstance->runAll();
            $passed++;
        }
    } catch (\Throwable $e) {
        $failed++;
        echo "[FAILED] $className: " . $e->getMessage() . PHP_EOL;
        echo "  In: " . $e->getFile() . ":" . $e->getLine() . PHP_EOL;
    }
}

$duration = round(microtime(true) - $start, 3);
echo PHP_EOL . "=========================================================" . PHP_EOL;
echo " Tests abgeschlossen in {$duration}s" . PHP_EOL;
echo " Erfolgreich: $passed | Fehlgeschlagen: $failed" . PHP_EOL;
echo "=========================================================" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
