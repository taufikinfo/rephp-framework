<?php

declare(strict_types=1);

namespace Rephp\Core\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Load test command for the CLI
 */
class LoadTestCommand extends Command
{
    protected static $defaultName = 'load-test';
    protected static $defaultDescription = 'Run load tests for concurrent connection handling';

    private bool $isWindows;

    public function __construct()
    {
        parent::__construct();
        $this->isWindows = PHP_OS_FAMILY === 'Windows';
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Run load tests for concurrent connection handling')
            ->setHelp('This command runs comprehensive load tests to verify the framework can handle 1000+ concurrent connections')
            ->addOption('type', 't', InputOption::VALUE_OPTIONAL, 'Type of test to run (all, quick, benchmark, individual)', 'all')
            ->addOption('connections', 'c', InputOption::VALUE_OPTIONAL, 'Number of concurrent connections to test', null)
            ->addOption('timeout', null, InputOption::VALUE_OPTIONAL, 'Test timeout in seconds', null)
            ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Output results to file', null)
            ->addOption('analyze', 'a', InputOption::VALUE_OPTIONAL, 'Analyze results from file', null)
            ->addArgument('test', InputArgument::OPTIONAL, 'Specific test method to run', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Reactive PHP Framework - Load Testing');

        // Display system information
        $this->displaySystemInfo($io);

        $type = $input->getOption('type');
        $connections = $input->getOption('connections');
        $timeout = $input->getOption('timeout');
        $outputFile = $input->getOption('output');
        $analyzeFile = $input->getOption('analyze');
        $specificTest = $input->getArgument('test');

        // Handle analysis mode
        if ($analyzeFile) {
            return $this->analyzeResults($analyzeFile, $io);
        }

        // Check prerequisites
        if (!$this->checkPrerequisites($io)) {
            return Command::FAILURE;
        }

        // Build and execute load test command
        $command = $this->buildLoadTestCommand($type, $connections, $timeout, $outputFile, $specificTest);

        $io->section('Executing Load Tests');
        $io->text("Command: $command");
        $io->newLine();

        // Execute the command
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ], $pipes);

        if (!is_resource($process)) {
            $io->error('Failed to start load test process');
            return Command::FAILURE;
        }

        // Close stdin
        fclose($pipes[0]);

        // Read output in real-time
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        while (true) {
            $stdout = fread($pipes[1], 8192);
            $stderr = fread($pipes[2], 8192);

            if ($stdout !== false && $stdout !== '') {
                $output->write($stdout);
            }

            if ($stderr !== false && $stderr !== '') {
                $output->write($stderr);
            }

            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }

            usleep(100000); // 100ms
        }

        // Read any remaining output
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);

        if ($stdout) {
            $output->write($stdout);
        }
        if ($stderr) {
            $output->write($stderr);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $io->newLine();
        if ($exitCode === 0) {
            $io->success('Load tests completed successfully!');
        } else {
            $io->error("Load tests failed with exit code: $exitCode");
        }

        return $exitCode;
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
        ];

        if ($this->isWindows) {
            $info['Windows Optimizations'] = $this->checkWindowsOptimizations() ? 'Applied' : 'Not Applied';
        }

        $io->definitionList(...array_map(fn($k, $v) => [$k, $v], array_keys($info), $info));

        if ($this->isWindows && !$this->checkWindowsOptimizations()) {
            $io->warning([
                'Windows optimizations not detected.',
                'For best performance, run: bin/optimize-windows-for-load-tests.ps1 -Apply'
            ]);
        }
    }

    private function checkPrerequisites(SymfonyStyle $io): bool
    {
        $io->section('Checking Prerequisites');

        $checks = [
            'PHPUnit' => $this->checkPhpUnit(),
            'Composer Dependencies' => $this->checkComposerDependencies(),
            'Memory Limit' => $this->checkMemoryLimit(),
        ];

        $allPassed = true;
        foreach ($checks as $check => $passed) {
            if ($passed) {
                $io->text("✓ $check");
            } else {
                $io->text("✗ $check");
                $allPassed = false;
            }
        }

        if (!$allPassed) {
            $io->error('Prerequisites check failed. Please resolve the issues above.');
        }

        return $allPassed;
    }

    private function checkPhpUnit(): bool
    {
        $phpunitPath = $this->isWindows ? 'vendor\\bin\\phpunit.bat' : 'vendor/bin/phpunit';
        return file_exists($phpunitPath);
    }

    private function checkComposerDependencies(): bool
    {
        return file_exists('vendor/autoload.php');
    }

    private function checkMemoryLimit(): bool
    {
        $memoryLimit = ini_get('memory_limit');
        if ($memoryLimit === '-1') {
            return true; // No limit
        }

        $bytes = $this->parseMemoryLimit($memoryLimit);
        return $bytes >= 512 * 1024 * 1024; // At least 512MB
    }

    private function checkWindowsOptimizations(): bool
    {
        return file_exists('.windows-optimized');
    }

    private function buildLoadTestCommand(
        string $type,
        ?string $connections,
        ?string $timeout,
        ?string $outputFile,
        ?string $specificTest
    ): string {
        $phpunit = $this->isWindows ? 'vendor\\bin\\phpunit.bat' : 'vendor/bin/phpunit';
        $command = "php -d memory_limit=1G $phpunit";

        // Add test class/method
        if ($specificTest) {
            $command .= " Tests\\Load\\ConcurrentConnectionTest::$specificTest";
        } else {
            switch ($type) {
                case 'quick':
                    $command .= " Tests\\Load\\SimpleLoadTest";
                    break;
                case 'benchmark':
                    $command .= " Tests\\Load\\ConcurrentConnectionTest::testPerformanceBenchmark";
                    break;
                case 'individual':
                    // This would need interactive selection, for now run all
                    $command .= " Tests\\Load\\ConcurrentConnectionTest";
                    break;
                default:
                    $command .= " Tests\\Load\\ConcurrentConnectionTest";
            }
        }

        // Add options
        if ($connections) {
            $command .= " -d connections=$connections";
        }

        if ($timeout) {
            $command .= " -d timeout=$timeout";
        }

        // Add group filter to run load tests
        $command .= " --group=load";

        return $command;
    }

    private function analyzeResults(string $file, SymfonyStyle $io): int
    {
        if (!file_exists($file)) {
            $io->error("Results file not found: $file");
            return Command::FAILURE;
        }

        $io->section('Analyzing Load Test Results');

        $content = file_get_contents($file);
        if (!$content) {
            $io->error('Could not read results file');
            return Command::FAILURE;
        }

        // Try to parse as JSON
        $results = json_decode($content, true);
        if ($results) {
            $this->displayJsonResults($results, $io);
        } else {
            // Display as text
            $io->text($content);
        }

        return Command::SUCCESS;
    }

    private function displayJsonResults(array $results, SymfonyStyle $io): void
    {
        $io->text('JSON results analysis would be implemented here...');
        // TODO: Implement detailed JSON results analysis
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

    private function parseMemoryLimit(string $limit): int
    {
        if ($limit === '-1') {
            return -1;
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
}