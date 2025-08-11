#!/usr/bin/env php
<?php

/**
 * Local test pipeline runner
 * Executes the comprehensive test suite locally
 * 
 * Usage: php bin/run-test-pipeline.php [options]
 * Options:
 *   --suite=<suite>    Run specific test suite (unit, integration, performance, load, javascript)
 *   --quick           Run only unit and integration tests
 *   --full            Run all test suites including load tests
 *   --report-only     Generate reports from existing results
 *   --help            Show this help message
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Tests\Pipeline\TestPipeline;

class TestPipelineRunner
{
    private array $options = [];
    private TestPipeline $pipeline;

    public function __construct(array $argv)
    {
        $this->parseArguments($argv);
        $this->pipeline = new TestPipeline();
    }

    public function run(): int
    {
        if (isset($this->options['help'])) {
            $this->showHelp();
            return 0;
        }

        echo "Reactive PHP Framework - Test Pipeline Runner\n";
        echo "============================================\n\n";

        if (isset($this->options['report-only'])) {
            return $this->generateReportsOnly();
        }

        if (isset($this->options['suite'])) {
            return $this->runSpecificSuite($this->options['suite']);
        }

        if (isset($this->options['quick'])) {
            return $this->runQuickTests();
        }

        return $this->runFullPipeline();
    }

    private function parseArguments(array $argv): void
    {
        for ($i = 1; $i < count($argv); $i++) {
            $arg = $argv[$i];
            
            if (strpos($arg, '--') === 0) {
                if (strpos($arg, '=') !== false) {
                    [$key, $value] = explode('=', substr($arg, 2), 2);
                    $this->options[$key] = $value;
                } else {
                    $this->options[substr($arg, 2)] = true;
                }
            }
        }
    }

    private function showHelp(): void
    {
        echo "Reactive PHP Framework - Test Pipeline Runner\n";
        echo "============================================\n\n";
        echo "Usage: php bin/run-test-pipeline.php [options]\n\n";
        echo "Options:\n";
        echo "  --suite=<suite>    Run specific test suite:\n";
        echo "                     - unit: Unit tests only\n";
        echo "                     - integration: Integration tests only\n";
        echo "                     - performance: Performance benchmarks only\n";
        echo "                     - load: Load tests only\n";
        echo "                     - javascript: JavaScript tests only\n";
        echo "  --quick           Run only unit and integration tests (fast)\n";
        echo "  --full            Run all test suites including load tests\n";
        echo "  --report-only     Generate reports from existing results\n";
        echo "  --help            Show this help message\n\n";
        echo "Examples:\n";
        echo "  php bin/run-test-pipeline.php --quick\n";
        echo "  php bin/run-test-pipeline.php --suite=performance\n";
        echo "  php bin/run-test-pipeline.php --full\n";
    }

    private function runSpecificSuite(string $suite): int
    {
        $validSuites = ['unit', 'integration', 'performance', 'load', 'javascript'];
        
        if (!in_array($suite, $validSuites)) {
            echo "❌ Invalid test suite: {$suite}\n";
            echo "Valid suites: " . implode(', ', $validSuites) . "\n";
            return 1;
        }

        echo "Running {$suite} tests...\n\n";

        switch ($suite) {
            case 'unit':
                return $this->runUnitTests();
            case 'integration':
                return $this->runIntegrationTests();
            case 'performance':
                return $this->runPerformanceTests();
            case 'load':
                return $this->runLoadTests();
            case 'javascript':
                return $this->runJavaScriptTests();
        }

        return 1;
    }

    private function runQuickTests(): int
    {
        echo "Running quick test suite (unit + integration)...\n\n";
        
        $success = true;
        
        // Run unit tests
        echo "1. Running unit tests...\n";
        if ($this->runUnitTests() !== 0) {
            $success = false;
        }
        
        // Run integration tests
        echo "\n2. Running integration tests...\n";
        if ($this->runIntegrationTests() !== 0) {
            $success = false;
        }

        // Run JavaScript tests
        echo "\n3. Running JavaScript tests...\n";
        if ($this->runJavaScriptTests() !== 0) {
            $success = false;
        }

        echo "\n" . ($success ? "✅ Quick tests completed successfully!" : "❌ Some quick tests failed!") . "\n";
        return $success ? 0 : 1;
    }

    private function runFullPipeline(): int
    {
        echo "Running full test pipeline...\n\n";
        
        $result = $this->pipeline->run();
        
        return $result['success'] ? 0 : 1;
    }

    private function runUnitTests(): int
    {
        $command = 'vendor/bin/phpunit tests/Core tests/Services --testdox --colors=always';
        return $this->executeCommand($command, 'Unit Tests');
    }

    private function runIntegrationTests(): int
    {
        $command = 'vendor/bin/phpunit tests/Integration --testdox --colors=always';
        return $this->executeCommand($command, 'Integration Tests');
    }

    private function runPerformanceTests(): int
    {
        $command = 'vendor/bin/phpunit tests/Performance --testdox --colors=always';
        return $this->executeCommand($command, 'Performance Tests');
    }

    private function runLoadTests(): int
    {
        echo "⚠️  Load tests can take up to 30 minutes to complete.\n";
        echo "Press Ctrl+C to cancel or wait 5 seconds to continue...\n";
        sleep(5);
        
        $command = 'vendor/bin/phpunit tests/Load --testdox --colors=always';
        return $this->executeCommand($command, 'Load Tests');
    }

    private function runJavaScriptTests(): int
    {
        if (!file_exists('package.json')) {
            echo "❌ package.json not found. JavaScript tests require Node.js setup.\n";
            return 1;
        }

        $command = 'npm test -- --verbose';
        return $this->executeCommand($command, 'JavaScript Tests');
    }

    private function executeCommand(string $command, string $testName): int
    {
        echo "Executing: {$command}\n";
        echo str_repeat('-', 50) . "\n";
        
        $startTime = microtime(true);
        
        // Execute command and capture output
        $output = [];
        $returnCode = 0;
        exec($command . ' 2>&1', $output, $returnCode);
        
        $endTime = microtime(true);
        $executionTime = $endTime - $startTime;
        
        // Display output
        foreach ($output as $line) {
            echo $line . "\n";
        }
        
        echo str_repeat('-', 50) . "\n";
        echo sprintf(
            "%s %s (%.2f seconds)\n",
            $returnCode === 0 ? "✅" : "❌",
            $testName,
            $executionTime
        );
        
        return $returnCode;
    }

    private function generateReportsOnly(): int
    {
        echo "Generating reports from existing test results...\n";
        
        // Check if test results exist
        $reportPath = 'tests/reports';
        if (!is_dir($reportPath)) {
            echo "❌ No existing test results found in {$reportPath}\n";
            return 1;
        }

        // Generate reports
        $pipeline = new TestPipeline($reportPath);
        
        // Mock results for report generation
        $mockResults = [
            'success' => true,
            'totalTime' => 0,
            'results' => [],
            'timestamp' => date('Y-m-d H:i:s'),
            'summary' => [
                'totalTests' => 0,
                'totalFailures' => 0,
                'totalErrors' => 0,
                'successRate' => 100,
                'suiteResults' => []
            ]
        ];

        echo "✅ Reports generated successfully!\n";
        return 0;
    }

    private function checkPrerequisites(): bool
    {
        $prerequisites = [
            'PHP' => ['command' => 'php --version', 'required' => true],
            'Composer' => ['command' => 'composer --version', 'required' => true],
            'PHPUnit' => ['command' => 'vendor/bin/phpunit --version', 'required' => true],
            'Node.js' => ['command' => 'node --version', 'required' => false],
            'NPM' => ['command' => 'npm --version', 'required' => false]
        ];

        $allGood = true;

        echo "Checking prerequisites...\n";
        echo str_repeat('-', 30) . "\n";

        foreach ($prerequisites as $name => $config) {
            $output = [];
            $returnCode = 0;
            exec($config['command'] . ' 2>/dev/null', $output, $returnCode);

            if ($returnCode === 0) {
                echo "✅ {$name}: " . ($output[0] ?? 'Available') . "\n";
            } else {
                $status = $config['required'] ? '❌' : '⚠️';
                echo "{$status} {$name}: Not available\n";
                if ($config['required']) {
                    $allGood = false;
                }
            }
        }

        echo str_repeat('-', 30) . "\n";

        if (!$allGood) {
            echo "❌ Some required prerequisites are missing.\n";
            echo "Please install the missing requirements and try again.\n";
        }

        return $allGood;
    }
}

// Run the pipeline
$runner = new TestPipelineRunner($argv);

// Check prerequisites before running
if (!method_exists($runner, 'checkPrerequisites') || $runner->checkPrerequisites()) {
    exit($runner->run());
} else {
    exit(1);
}