#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Load Test Runner for Reactive PHP Framework
 * 
 * This script provides a convenient way to run load tests with various configurations
 * and automatically handles Windows-specific optimizations.
 */

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

// Autoload dependencies
$autoloadPaths = [
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../autoload.php'
];

$autoloaded = false;
foreach ($autoloadPaths as $autoloadPath) {
    if (file_exists($autoloadPath)) {
        require_once $autoloadPath;
        $autoloaded = true;
        break;
    }
}

if (!$autoloaded) {
    fwrite(STDERR, "Error: Could not find autoload.php. Please run 'composer install'.\n");
    exit(1);
}

class LoadTestCommand extends Command
{
    protected static $defaultName = 'load-test';
    
    private bool $isWindows;
    private array $config;
    
    public function __construct()
    {
        parent::__construct();
        $this->isWindows = PHP_OS_FAMILY === 'Windows';
        $this->config = require __DIR__ . '/../tests/Load/load-test-config.php';
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Run load tests for the Reactive PHP Framework')
            ->setHelp('This command runs comprehensive load tests to verify concurrent connection handling')
            ->addOption('run', 'r', InputOption::VALUE_NONE, 'Run all load tests')
            ->addOption('individual', 'i', InputOption::VALUE_NONE, 'Run individual test selection')
            ->addOption('benchmark', 'b', InputOption::VALUE_NONE, 'Run performance benchmark')
            ->addOption('quick', null, InputOption::VALUE_NONE, 'Run quick validation tests')
            ->addOption('analyze', 'a', InputOption::VALUE_OPTIONAL, 'Analyze results from file', null)
            ->addOption('connections', 'c', InputOption::VALUE_OPTIONAL, 'Override target connections', null)
            ->addOption('timeout', 't', InputOption::VALUE_OPTIONAL, 'Override test timeout', null)
            ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Output results to file', null)
            ->addArgument('test', InputArgument::OPTIONAL, 'Specific test to run', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $io->title('Reactive PHP Framework - Load Test Runner');
        
        // Display system information
        $this->displaySystemInfo($io);
        
        // Handle different modes
        if ($input->getOption('analyze')) {
            return $this->analyzeResults($input, $output, $io);
        }
        
        if ($input->getOption('quick')) {
            return $this->runQuickTests($input, $output, $io);
        }
        
        if ($input->getOption('benchmark')) {
            return $this->runBenchmark($input, $output, $io);
        }
        
        if ($input->getOption('individual')) {
            return $this->runIndividualTests($input, $output, $io);
        }
        
        if ($input->getOption('run')) {
            return $this->runAllTests($input, $output, $io);
        }
        
        // Show help if no options provided
        $io->section('Available Options');
        $io->listing([
            '--run (-r): Run all load tests',
            '--individual (-i): Select individual tests to run',
            '--benchmark (-b): Run performance benchmark',
            '--quick (-q): Run quick validation tests',
            '--analyze (-a): Analyze results from file',
            '--connections (-c): Override target connections',
            '--timeout (-t): Override test timeout',
            '--output (-o): Output results to file'
        ]);
        
        return Command::SUCCESS;
    }
    
    private function displaySystemInfo(SymfonyStyle $io): void
    {
        $io->section('System Information');
        
        $info = [
            'Operating System' => PHP_OS_FAMILY . ' (' . php_uname('s') . ' ' . php_uname('r') . ')',
            'PHP Version' => PHP_VERSION,
            'Memory Limit' => ini_get('memory_limit'),
            'Max Execution Time' => ini_get('max_execution_time') . 's',
            'Available Memory' => $this->formatBytes(memory_get_usage(true)),
            'CPU Cores' => $this->getCpuCores(),
        ];
        
        if ($this->isWindows) {
            $info['Windows Optimizations'] = $this->checkWindowsOptimizations() ? 'Applied' : 'Not Applied';
        }
        
        $io->definitionList(...array_map(fn($k, $v) => [$k, $v], array_keys($info), $info));
        
        if ($this->isWindows && !$this->checkWindowsOptimizations()) {
            $io->warning('For best performance on Windows, run: bin/optimize-windows-for-load-tests.ps1');
        }
    }
    
    private function runAllTests(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Running All Load Tests');
        
        $tests = [
            'testThousandConcurrentConnections' => '1000+ Concurrent Connections',
            'testConnectionPoolScaling' => 'Connection Pool Scaling',
            'testResourceMonitoringUnderLoad' => 'Resource Monitoring Under Load',
            'testLoadBalancerPerformance' => 'Load Balancer Performance',
            'testMessageThroughputUnderLoad' => 'Message Throughput Under Load',
            'testConnectionStabilityOverTime' => 'Connection Stability Over Time',
        ];
        
        $results = [];
        $totalTests = count($tests);
        $passedTests = 0;
        
        foreach ($tests as $testMethod => $testName) {
            $io->text("Running: $testName");
            
            $result = $this->runSingleTest($testMethod, $input);
            $results[$testMethod] = $result;
            
            if ($result['success']) {
                $passedTests++;
                $io->success("✓ $testName - PASSED");
            } else {
                $io->error("✗ $testName - FAILED: {$result['error']}");
            }
        }
        
        // Display summary
        $io->section('Test Results Summary');
        $io->text("Passed: $passedTests/$totalTests tests");
        
        if ($passedTests === $totalTests) {
            $io->success('All load tests passed!');
            return Command::SUCCESS;
        } else {
            $io->error('Some load tests failed. Check the output above for details.');
            return Command::FAILURE;
        }
    }
    
    private function runQuickTests(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Running Quick Validation Tests');
        
        // Run simple load test first
        $io->text('Running basic functionality test...');
        $result = $this->runPhpUnitTest('Tests\\Load\\SimpleLoadTest::testBasicFunctionality');
        
        if (!$result['success']) {
            $io->error('Basic functionality test failed: ' . $result['error']);
            return Command::FAILURE;
        }
        
        $io->success('✓ Basic functionality test passed');
        
        // Run simple connection test
        $io->text('Running simple connection test...');
        $result = $this->runPhpUnitTest('Tests\\Load\\SimpleLoadTest::testSimpleConnection');
        
        if (!$result['success']) {
            $io->error('Simple connection test failed: ' . $result['error']);
            return Command::FAILURE;
        }
        
        $io->success('✓ Simple connection test passed');
        $io->success('Quick validation tests completed successfully!');
        
        return Command::SUCCESS;
    }
    
    private function runBenchmark(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Running Performance Benchmark');
        
        $io->text('This will run performance tests with varying connection counts...');
        $io->text('Expected duration: 5-10 minutes');
        
        if (!$io->confirm('Continue with benchmark?', true)) {
            return Command::SUCCESS;
        }
        
        $result = $this->runSingleTest('testPerformanceBenchmark', $input);
        
        if ($result['success']) {
            $io->success('Performance benchmark completed successfully!');
            return Command::SUCCESS;
        } else {
            $io->error('Performance benchmark failed: ' . $result['error']);
            return Command::FAILURE;
        }
    }
    
    private function runIndividualTests(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Individual Test Selection');
        
        $tests = [
            'testThousandConcurrentConnections' => '1000+ Concurrent Connections Test',
            'testConnectionPoolScaling' => 'Connection Pool Scaling Test',
            'testResourceMonitoringUnderLoad' => 'Resource Monitoring Under Load Test',
            'testLoadBalancerPerformance' => 'Load Balancer Performance Test',
            'testMessageThroughputUnderLoad' => 'Message Throughput Under Load Test',
            'testConnectionStabilityOverTime' => 'Connection Stability Over Time Test',
            'testPerformanceBenchmark' => 'Performance Benchmark Test',
        ];
        
        $choices = array_values($tests);
        $selectedTest = $io->choice('Select a test to run:', $choices);
        
        $testMethod = array_search($selectedTest, $tests);
        
        $io->text("Running: $selectedTest");
        
        $result = $this->runSingleTest($testMethod, $input);
        
        if ($result['success']) {
            $io->success("✓ $selectedTest - PASSED");
            return Command::SUCCESS;
        } else {
            $io->error("✗ $selectedTest - FAILED: {$result['error']}");
            return Command::FAILURE;
        }
    }
    
    private function runSingleTest(string $testMethod, InputInterface $input): array
    {
        $testClass = 'Tests\\Load\\ConcurrentConnectionTest';
        $command = $this->buildPhpUnitCommand($testClass . '::' . $testMethod, $input);
        
        $output = [];
        $returnCode = 0;
        
        exec($command . ' 2>&1', $output, $returnCode);
        
        return [
            'success' => $returnCode === 0,
            'output' => implode("\n", $output),
            'error' => $returnCode !== 0 ? implode("\n", $output) : null,
        ];
    }
    
    private function runPhpUnitTest(string $test): array
    {
        $command = $this->buildPhpUnitCommand($test);
        
        $output = [];
        $returnCode = 0;
        
        exec($command . ' 2>&1', $output, $returnCode);
        
        return [
            'success' => $returnCode === 0,
            'output' => implode("\n", $output),
            'error' => $returnCode !== 0 ? implode("\n", $output) : null,
        ];
    }
    
    private function buildPhpUnitCommand(string $test, ?InputInterface $input = null): string
    {
        $phpUnit = $this->isWindows ? 'vendor\\bin\\phpunit.bat' : 'vendor/bin/phpunit';
        
        $command = "php -d memory_limit=1G $phpUnit";
        
        // Add test-specific options
        if ($input) {
            if ($connections = $input->getOption('connections')) {
                $command .= " -d connections=$connections";
            }
            
            if ($timeout = $input->getOption('timeout')) {
                $command .= " -d timeout=$timeout";
            }
        }
        
        $command .= " $test";
        
        return $command;
    }
    
    private function analyzeResults(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $resultsFile = $input->getOption('analyze');
        
        if (!$resultsFile || !file_exists($resultsFile)) {
            $io->error('Results file not found or not specified');
            return Command::FAILURE;
        }
        
        $io->section('Analyzing Load Test Results');
        
        $results = json_decode(file_get_contents($resultsFile), true);
        
        if (!$results) {
            $io->error('Invalid results file format');
            return Command::FAILURE;
        }
        
        // Display analysis
        $this->displayResultsAnalysis($results, $io);
        
        return Command::SUCCESS;
    }
    
    private function displayResultsAnalysis(array $results, SymfonyStyle $io): void
    {
        $io->text('Results analysis would be displayed here...');
        // TODO: Implement detailed results analysis
    }
    
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    private function getCpuCores(): int
    {
        if ($this->isWindows) {
            $output = shell_exec('wmic cpu get NumberOfCores /value');
            if ($output && preg_match('/NumberOfCores=(\d+)/', $output, $matches)) {
                return (int) $matches[1];
            }
        } else {
            $output = shell_exec('nproc');
            if ($output) {
                return (int) trim($output);
            }
        }
        
        return 1;
    }
    
    private function checkWindowsOptimizations(): bool
    {
        if (!$this->isWindows) {
            return true;
        }
        
        // Check if Windows optimizations have been applied
        // This is a simplified check - in reality you'd check registry settings, etc.
        return file_exists(__DIR__ . '/../.windows-optimized');
    }
}

// Create and run the application
$application = new Application('Load Test Runner', '1.0.0');
$application->add(new LoadTestCommand());
$application->setDefaultCommand('load-test', true);
$application->run();