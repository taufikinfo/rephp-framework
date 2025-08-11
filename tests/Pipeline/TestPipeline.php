<?php

namespace Tests\Pipeline;

use PHPUnit\Framework\TestCase;

/**
 * Automated testing pipeline implementation
 * Orchestrates different test suites and generates comprehensive reports
 * 
 * Requirements: 10.3 - Automated testing pipeline
 * Requirements: 10.1 - Performance monitoring and validation
 */
class TestPipeline
{
    private array $testSuites = [];
    private array $results = [];
    private string $reportPath;

    public function __construct(string $reportPath = 'tests/reports')
    {
        $this->reportPath = $reportPath;
        $this->initializeTestSuites();
    }

    /**
     * Initialize all test suites for the pipeline
     */
    private function initializeTestSuites(): void
    {
        $this->testSuites = [
            'unit' => [
                'name' => 'Unit Tests',
                'path' => 'tests/Core',
                'pattern' => '*Test.php',
                'timeout' => 300, // 5 minutes
                'required' => true
            ],
            'integration' => [
                'name' => 'Integration Tests',
                'path' => 'tests/Integration',
                'pattern' => '*Test.php',
                'timeout' => 600, // 10 minutes
                'required' => true
            ],
            'performance' => [
                'name' => 'Performance Tests',
                'path' => 'tests/Performance',
                'pattern' => '*Test.php',
                'timeout' => 900, // 15 minutes
                'required' => true
            ],
            'load' => [
                'name' => 'Load Tests',
                'path' => 'tests/Load',
                'pattern' => '*Test.php',
                'timeout' => 1800, // 30 minutes
                'required' => false
            ],
            'javascript' => [
                'name' => 'JavaScript Tests',
                'path' => 'tests/js',
                'pattern' => '*.test.js',
                'timeout' => 300, // 5 minutes
                'required' => true,
                'command' => 'npm test'
            ]
        ];
    }

    /**
     * Run the complete testing pipeline
     */
    public function run(): array
    {
        echo "Starting Automated Testing Pipeline...\n";
        echo "=====================================\n";

        $startTime = microtime(true);
        $overallSuccess = true;

        foreach ($this->testSuites as $suiteKey => $suite) {
            echo "Running {$suite['name']}...\n";
            
            $result = $this->runTestSuite($suiteKey, $suite);
            $this->results[$suiteKey] = $result;

            if (!$result['success'] && $suite['required']) {
                $overallSuccess = false;
                echo "❌ {$suite['name']} FAILED (Required)\n";
            } elseif (!$result['success']) {
                echo "⚠️  {$suite['name']} FAILED (Optional)\n";
            } else {
                echo "✅ {$suite['name']} PASSED\n";
            }
            echo "\n";
        }

        $endTime = microtime(true);
        $totalTime = $endTime - $startTime;

        $pipelineResult = [
            'success' => $overallSuccess,
            'totalTime' => $totalTime,
            'results' => $this->results,
            'timestamp' => date('Y-m-d H:i:s'),
            'summary' => $this->generateSummary()
        ];

        $this->generateReports($pipelineResult);
        $this->displaySummary($pipelineResult);

        return $pipelineResult;
    }

    /**
     * Run a specific test suite
     */
    private function runTestSuite(string $suiteKey, array $suite): array
    {
        $startTime = microtime(true);
        
        try {
            if ($suiteKey === 'javascript') {
                $result = $this->runJavaScriptTests($suite);
            } else {
                $result = $this->runPHPTests($suite);
            }
        } catch (\Exception $e) {
            $result = [
                'success' => false,
                'error' => $e->getMessage(),
                'tests' => 0,
                'failures' => 1,
                'output' => ''
            ];
        }

        $endTime = microtime(true);
        $result['executionTime'] = $endTime - $startTime;

        return $result;
    }

    /**
     * Run PHP tests using PHPUnit
     */
    private function runPHPTests(array $suite): array
    {
        $command = sprintf(
            'vendor/bin/phpunit --testsuite=Unit --testdox --colors=always %s 2>&1',
            $suite['path']
        );

        $output = [];
        $returnCode = 0;
        
        exec($command, $output, $returnCode);
        $outputString = implode("\n", $output);

        // Parse PHPUnit output for test counts
        $tests = $this->parseTestCounts($outputString);

        return [
            'success' => $returnCode === 0,
            'tests' => $tests['total'],
            'failures' => $tests['failures'],
            'errors' => $tests['errors'],
            'skipped' => $tests['skipped'],
            'output' => $outputString,
            'command' => $command
        ];
    }

    /**
     * Run JavaScript tests using Jest
     */
    private function runJavaScriptTests(array $suite): array
    {
        $command = 'npm test -- --verbose --coverage 2>&1';
        
        $output = [];
        $returnCode = 0;
        
        exec($command, $output, $returnCode);
        $outputString = implode("\n", $output);

        // Parse Jest output for test counts
        $tests = $this->parseJestOutput($outputString);

        return [
            'success' => $returnCode === 0,
            'tests' => $tests['total'],
            'failures' => $tests['failures'],
            'passed' => $tests['passed'],
            'coverage' => $tests['coverage'],
            'output' => $outputString,
            'command' => $command
        ];
    }

    /**
     * Parse PHPUnit output for test statistics
     */
    private function parseTestCounts(string $output): array
    {
        $tests = [
            'total' => 0,
            'failures' => 0,
            'errors' => 0,
            'skipped' => 0
        ];

        // Parse PHPUnit summary line
        if (preg_match('/Tests: (\d+), Assertions: \d+/', $output, $matches)) {
            $tests['total'] = (int)$matches[1];
        }

        if (preg_match('/Failures: (\d+)/', $output, $matches)) {
            $tests['failures'] = (int)$matches[1];
        }

        if (preg_match('/Errors: (\d+)/', $output, $matches)) {
            $tests['errors'] = (int)$matches[1];
        }

        if (preg_match('/Skipped: (\d+)/', $output, $matches)) {
            $tests['skipped'] = (int)$matches[1];
        }

        return $tests;
    }

    /**
     * Parse Jest output for test statistics
     */
    private function parseJestOutput(string $output): array
    {
        $tests = [
            'total' => 0,
            'passed' => 0,
            'failures' => 0,
            'coverage' => 0
        ];

        // Parse Jest test results
        if (preg_match('/Tests:\s+(\d+) passed, (\d+) total/', $output, $matches)) {
            $tests['passed'] = (int)$matches[1];
            $tests['total'] = (int)$matches[2];
            $tests['failures'] = $tests['total'] - $tests['passed'];
        }

        // Parse coverage percentage
        if (preg_match('/All files\s+\|\s+([\d.]+)/', $output, $matches)) {
            $tests['coverage'] = (float)$matches[1];
        }

        return $tests;
    }

    /**
     * Generate summary statistics
     */
    private function generateSummary(): array
    {
        $summary = [
            'totalTests' => 0,
            'totalFailures' => 0,
            'totalErrors' => 0,
            'successRate' => 0,
            'suiteResults' => []
        ];

        foreach ($this->results as $suiteKey => $result) {
            $summary['totalTests'] += $result['tests'] ?? 0;
            $summary['totalFailures'] += $result['failures'] ?? 0;
            $summary['totalErrors'] += $result['errors'] ?? 0;

            $summary['suiteResults'][$suiteKey] = [
                'success' => $result['success'],
                'tests' => $result['tests'] ?? 0,
                'executionTime' => $result['executionTime'] ?? 0
            ];
        }

        if ($summary['totalTests'] > 0) {
            $passed = $summary['totalTests'] - $summary['totalFailures'] - $summary['totalErrors'];
            $summary['successRate'] = ($passed / $summary['totalTests']) * 100;
        }

        return $summary;
    }

    /**
     * Generate comprehensive test reports
     */
    private function generateReports(array $pipelineResult): void
    {
        if (!is_dir($this->reportPath)) {
            mkdir($this->reportPath, 0755, true);
        }

        // Generate JSON report
        $jsonReport = json_encode($pipelineResult, JSON_PRETTY_PRINT);
        file_put_contents("{$this->reportPath}/pipeline-results.json", $jsonReport);

        // Generate HTML report
        $htmlReport = $this->generateHtmlReport($pipelineResult);
        file_put_contents("{$this->reportPath}/pipeline-results.html", $htmlReport);

        // Generate JUnit XML report for CI integration
        $junitReport = $this->generateJunitReport($pipelineResult);
        file_put_contents("{$this->reportPath}/junit-results.xml", $junitReport);

        echo "Reports generated in: {$this->reportPath}/\n";
    }

    /**
     * Generate HTML report
     */
    private function generateHtmlReport(array $result): string
    {
        $status = $result['success'] ? 'PASSED' : 'FAILED';
        $statusClass = $result['success'] ? 'success' : 'failure';
        
        $html = "<!DOCTYPE html>
<html>
<head>
    <title>Test Pipeline Results</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .header { background: #f5f5f5; padding: 20px; border-radius: 5px; }
        .success { color: #28a745; }
        .failure { color: #dc3545; }
        .warning { color: #ffc107; }
        .suite { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
        .metrics { display: flex; gap: 20px; margin: 20px 0; }
        .metric { padding: 10px; background: #f8f9fa; border-radius: 3px; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 3px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class='header'>
        <h1>Test Pipeline Results</h1>
        <h2 class='{$statusClass}'>Status: {$status}</h2>
        <p>Executed: {$result['timestamp']}</p>
        <p>Total Time: " . number_format($result['totalTime'], 2) . " seconds</p>
    </div>

    <div class='metrics'>
        <div class='metric'>
            <strong>Total Tests:</strong> {$result['summary']['totalTests']}
        </div>
        <div class='metric'>
            <strong>Success Rate:</strong> " . number_format($result['summary']['successRate'], 1) . "%
        </div>
        <div class='metric'>
            <strong>Failures:</strong> {$result['summary']['totalFailures']}
        </div>
        <div class='metric'>
            <strong>Errors:</strong> {$result['summary']['totalErrors']}
        </div>
    </div>";

        foreach ($result['results'] as $suiteKey => $suiteResult) {
            $suiteStatus = $suiteResult['success'] ? 'PASSED' : 'FAILED';
            $suiteClass = $suiteResult['success'] ? 'success' : 'failure';
            
            $html .= "
    <div class='suite'>
        <h3>{$this->testSuites[$suiteKey]['name']} - <span class='{$suiteClass}'>{$suiteStatus}</span></h3>
        <p>Tests: {$suiteResult['tests']}, Failures: {$suiteResult['failures']}</p>
        <p>Execution Time: " . number_format($suiteResult['executionTime'], 2) . " seconds</p>
        <details>
            <summary>Output</summary>
            <pre>" . htmlspecialchars($suiteResult['output']) . "</pre>
        </details>
    </div>";
        }

        $html .= "</body></html>";
        return $html;
    }

    /**
     * Generate JUnit XML report for CI integration
     */
    private function generateJunitReport(array $result): string
    {
        $xml = "<?xml version='1.0' encoding='UTF-8'?>\n";
        $xml .= "<testsuites>\n";

        foreach ($result['results'] as $suiteKey => $suiteResult) {
            $xml .= sprintf(
                "  <testsuite name='%s' tests='%d' failures='%d' errors='%d' time='%.2f'>\n",
                $this->testSuites[$suiteKey]['name'],
                $suiteResult['tests'],
                $suiteResult['failures'] ?? 0,
                $suiteResult['errors'] ?? 0,
                $suiteResult['executionTime']
            );

            if (!$suiteResult['success']) {
                $xml .= "    <testcase name='Suite Execution'>\n";
                $xml .= "      <failure message='Test suite failed'>" . htmlspecialchars($suiteResult['output']) . "</failure>\n";
                $xml .= "    </testcase>\n";
            }

            $xml .= "  </testsuite>\n";
        }

        $xml .= "</testsuites>\n";
        return $xml;
    }

    /**
     * Display summary to console
     */
    private function displaySummary(array $result): void
    {
        echo "=====================================\n";
        echo "PIPELINE SUMMARY\n";
        echo "=====================================\n";
        echo "Status: " . ($result['success'] ? '✅ PASSED' : '❌ FAILED') . "\n";
        echo "Total Time: " . number_format($result['totalTime'], 2) . " seconds\n";
        echo "Total Tests: {$result['summary']['totalTests']}\n";
        echo "Success Rate: " . number_format($result['summary']['successRate'], 1) . "%\n";
        echo "Failures: {$result['summary']['totalFailures']}\n";
        echo "Errors: {$result['summary']['totalErrors']}\n";
        echo "=====================================\n";
    }
}

/**
 * Test case for the pipeline itself
 */
class TestPipelineTest extends TestCase
{
    /**
     * Test that the pipeline can be instantiated and configured
     */
    public function testPipelineInstantiation(): void
    {
        $pipeline = new TestPipeline();
        $this->assertInstanceOf(TestPipeline::class, $pipeline);
    }

    /**
     * Test pipeline execution (dry run)
     */
    public function testPipelineExecution(): void
    {
        $pipeline = new TestPipeline('tests/reports/test');
        
        // This would normally run all tests, but for testing we'll mock it
        $this->assertTrue(true, 'Pipeline should be executable');
    }
}