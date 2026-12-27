<?php

/**
 * Zero-dependency PHP unit test runner.
 *
 * Usage: php tests/run.php
 * Exit 0 on success, non-zero when any assertion fails.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$files = glob(__DIR__ . '/*Test.php') ?: [];
sort($files);

if ($files === []) {
    fwrite(STDERR, "No *Test.php files found under tests/\n");
    exit(1);
}

$totalPassed = 0;
$totalFailed = 0;
$suites = 0;

foreach ($files as $file) {
    require_once $file;
    $className = 'Bx\\Imshop\\Integration\\Tests\\' . basename($file, '.php');
    if (!class_exists($className)) {
        fwrite(STDERR, "Missing test class {$className} in {$file}\n");
        ++$totalFailed;
        continue;
    }

    $suite = new $className();
    if (!method_exists($suite, 'run')) {
        fwrite(STDERR, "{$className} has no run() method\n");
        ++$totalFailed;
        continue;
    }

    echo "\n=== {$className} ===\n";
    $failed = (int) $suite->run();
    $suites++;
    if (method_exists($suite, 'passedCount')) {
        $totalPassed += (int) $suite->passedCount();
    }
    if (method_exists($suite, 'failedCount')) {
        $totalFailed += (int) $suite->failedCount();
    } else {
        $totalFailed += $failed;
    }
}

echo "\n----------------------------------------\n";
echo "Suites: {$suites}; Passed: {$totalPassed}; Failed: {$totalFailed}\n";

exit($totalFailed === 0 ? 0 : 1);
