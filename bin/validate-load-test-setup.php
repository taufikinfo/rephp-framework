#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Load Test Setup Validator
 * 
 * This script validates that all load testing components are properly configured
 * and working correctly.
 */

echo "Reactive PHP Framework - Load Test Setup Validator\n";
echo "==================================================\n\n";

$isWindows = PHP_OS_FAMILY === 'Windows';
$errors = [];
$warnings = [];
$passed = 0;
$total = 0;

function checkItem(string $description, bool $condition, string $errorMsg = '', string $warningMsg = ''): void {
    global $errors, $warnings, $passed, $total;
    
    $total++;
    
    if ($condition) {
        echo "✓ $description\n";
        $passed++;
    } else {
        echo "✗ $description\n";
        if ($errorMsg) {
            $errors[] = $errorMsg;
        }
        if ($warningMsg) {
            $warnings[] = $warningMsg;
        }
    }
}

// Check PHP version and configuration
echo "Checking PHP Configuration:\n";
echo "----------------------------\n";

checkItem(
    "PHP version >= 8.1",
    version_compare(PHP_VERSION, '8.1.0', '>='),
    "PHP 8.1+ is required for the framework"
);

$memoryLimit = ini_get('memory_limit');
$memoryBytes = $memoryLimit === '-1' ? PHP_INT_MAX : parseMemoryLimit($memoryLimit);
checkItem(
    "Memory limit >= 512MB (current: $memoryLimit)",
    $memoryBytes >= 512 * 1024 * 1024,
    "Increase PHP memory limit for load testing",
    "Consider increasing memory limit to 1G for better performance"
);

checkItem(
    "Max execution time sufficient (current: " . ini_get('max_execution_time') . "s)",
    ini_get('max_execution_time') == 0 || ini_get('max_execution_time') >= 300,
    "Increase max_execution_time for load tests"
);

echo "\n";

// Check required files and dependencies
echo "Checking Dependencies:\n";
echo "----------------------\n";

checkItem(
    "Composer autoloader exists",
    file_exists('vendor/autoload.php'),
    "Run 'composer install' to install dependencies"
);

checkItem(
    "PHPUnit available",
    file_exists($isWindows ? 'vendor\\bin\\phpunit.bat' : 'vendor/bin/phpunit'),
    "PHPUnit is required for running load tests"
);

checkItem(
    "Load test configuration exists",
    file_exists('tests/Load/load-test-config.php'),
    "Load test configuration file is missing"
);

checkItem(
    "Performance thresholds file exists",
    file_exists('tests/Load/performance-thresholds.json'),
    "Performance thresholds file is missing"
);

echo "\n";

// Check core framework files
echo "Checking Framework Components:\n";
echo "------------------------------\n";

$coreFiles = [
    'src/Core/ConnectionPool.php' => 'Connection pooling component',
    'src/Core/LoadBalancer.php' => 'Load balancer component',
    'src/Core/SystemResourceMonitor.php' => 'Resource monitoring component',
    'src/Core/ScalableWebSocketServer.php' => 'Scalable WebSocket server',
];

foreach ($coreFiles as $file => $description) {
    checkItem(
        "$description exists",
        file_exists($file),
        "Core component missing: $file"
    );
}

echo "\n";

// Check load test files
echo "Checking Load Test Components:\n";
echo "------------------------------\n";

$testFiles = [
    'tests/Load/ConcurrentConnectionTest.php' => 'Concurrent connection tests',
    'tests/Load/SimpleLoadTest.php' => 'Simple load tests',
    'bin/run-load-tests.php' => 'Load test runner',
    'bin/analyze-load-results.php' => 'Results analyzer',
];

foreach ($testFiles as $file => $description) {
    checkItem(
        "$description exists",
        file_exists($file),
        "Load test component missing: $file"
    );
}

echo "\n";

// Check Windows-specific components
if ($isWindows) {
    echo "Checking Windows-Specific Components:\n";
    echo "------------------------------------\n";
    
    checkItem(
        "Windows batch runner exists",
        file_exists('bin/run-load-tests.bat'),
        "Windows batch runner is missing"
    );
    
    checkItem(
        "PowerShell runner exists",
        file_exists('bin/run-load-tests.ps1'),
        "PowerShell runner is missing"
    );
    
    checkItem(
        "Windows optimization script exists",
        file_exists('bin/optimize-windows-for-load-tests.ps1'),
        "Windows optimization script is missing"
    );
    
    checkItem(
        "Windows optimizations applied",
        file_exists('.windows-optimized'),
        "",
        "Run bin/optimize-windows-for-load-tests.ps1 -Apply for better performance"
    );
    
    echo "\n";
}

// Test basic functionality
echo "Testing Basic Functionality:\n";
echo "----------------------------\n";

// Test JSON encoding/decoding
$testData = ['test' => 'data', 'number' => 123];
$json = json_encode($testData);
$decoded = json_decode($json, true);
checkItem(
    "JSON encoding/decoding works",
    $decoded === $testData,
    "JSON functionality is not working properly"
);

// Test memory allocation
try {
    $largeArray = array_fill(0, 10000, 'test');
    checkItem(
        "Memory allocation works (10K elements)",
        count($largeArray) === 10000,
        "Memory allocation issues detected"
    );
    unset($largeArray);
} catch (Throwable $e) {
    checkItem(
        "Memory allocation works",
        false,
        "Memory allocation failed: " . $e->getMessage()
    );
}

// Test microtime precision
$start = microtime(true);
usleep(1000); // 1ms
$end = microtime(true);
$duration = $end - $start;
checkItem(
    "High-precision timing works",
    $duration > 0.0005 && $duration < 0.1,
    "Timing precision issues detected"
);

echo "\n";

// Test CLI tools
echo "Testing CLI Tools:\n";
echo "------------------\n";

// Test load test runner help
ob_start();
$exitCode = 0;
try {
    system('php bin/run-load-tests.php --help 2>&1', $exitCode);
} catch (Throwable $e) {
    $exitCode = 1;
}
$output = ob_get_clean();

checkItem(
    "Load test runner responds to --help",
    $exitCode === 0 && strpos($output, 'load-test') !== false,
    "Load test runner is not working properly"
);

// Test results analyzer help
ob_start();
$exitCode = 0;
try {
    system('php bin/analyze-load-results.php --help 2>&1', $exitCode);
} catch (Throwable $e) {
    $exitCode = 1;
}
$output = ob_get_clean();

checkItem(
    "Results analyzer responds to --help",
    $exitCode === 0 && strpos($output, 'analyze') !== false,
    "Results analyzer is not working properly"
);

echo "\n";

// Display summary
echo "Validation Summary:\n";
echo "==================\n";

$successRate = $total > 0 ? ($passed / $total) * 100 : 0;

echo "Passed: $passed/$total (" . round($successRate, 1) . "%)\n";

if (!empty($errors)) {
    echo "\nErrors Found:\n";
    foreach ($errors as $i => $error) {
        echo ($i + 1) . ". $error\n";
    }
}

if (!empty($warnings)) {
    echo "\nWarnings:\n";
    foreach ($warnings as $i => $warning) {
        echo ($i + 1) . ". $warning\n";
    }
}

echo "\n";

if ($successRate >= 90) {
    echo "✓ Load testing setup is ready!\n";
    echo "\nNext steps:\n";
    echo "1. Run quick validation: php bin/run-load-tests.php --quick\n";
    echo "2. Run full load tests: php bin/run-load-tests.php --run\n";
    echo "3. Analyze results: php bin/analyze-load-results.php results.json\n";
    
    if ($isWindows && !file_exists('.windows-optimized')) {
        echo "\nFor optimal performance on Windows:\n";
        echo "Run: bin/optimize-windows-for-load-tests.ps1 -Apply (as Administrator)\n";
    }
    
    exit(0);
} elseif ($successRate >= 70) {
    echo "⚠ Load testing setup has some issues but may work with reduced performance.\n";
    echo "Please address the errors above for optimal performance.\n";
    exit(1);
} else {
    echo "✗ Load testing setup has critical issues and may not work properly.\n";
    echo "Please address the errors above before running load tests.\n";
    exit(2);
}

function parseMemoryLimit(string $limit): int
{
    if ($limit === '-1') {
        return PHP_INT_MAX;
    }

    $limit = trim($limit);
    $last = strtolower($limit[strlen($limit) - 1]);
    $value = (int) $limit;

    switch ($last) {
        case 'g':
            $value *= 1024;
            // fall through
        case 'm':
            $value *= 1024;
            // fall through
        case 'k':
            $value *= 1024;
    }

    return $value;
}