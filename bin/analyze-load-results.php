#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Load Test Results Analyzer
 * 
 * This script analyzes load test results and generates detailed reports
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

class AnalyzeResultsCommand extends Command
{
    protected static $defaultName = 'analyze';
    
    protected function configure(): void
    {
        $this
            ->setDescription('Analyze load test results and generate reports')
            ->setHelp('This command analyzes load test results and generates detailed performance reports')
            ->addArgument('file', InputArgument::REQUIRED, 'Results file to analyze')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format (text, json, html, csv)', 'text')
            ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Output file path', null)
            ->addOption('detailed', 'd', InputOption::VALUE_NONE, 'Generate detailed analysis')
            ->addOption('compare', 'c', InputOption::VALUE_OPTIONAL, 'Compare with another results file', null)
            ->addOption('threshold', 't', InputOption::VALUE_OPTIONAL, 'Performance threshold file', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $io->title('Load Test Results Analyzer');
        
        $file = $input->getArgument('file');
        $format = $input->getOption('format');
        $outputFile = $input->getOption('output');
        $detailed = $input->getOption('detailed');
        $compareFile = $input->getOption('compare');
        $thresholdFile = $input->getOption('threshold');
        
        // Check if results file exists
        if (!file_exists($file)) {
            $io->error("Results file not found: $file");
            return Command::FAILURE;
        }
        
        // Load and parse results
        $results = $this->loadResults($file, $io);
        if (!$results) {
            return Command::FAILURE;
        }
        
        // Load comparison results if specified
        $compareResults = null;
        if ($compareFile) {
            if (!file_exists($compareFile)) {
                $io->warning("Comparison file not found: $compareFile");
            } else {
                $compareResults = $this->loadResults($compareFile, $io);
            }
        }
        
        // Load thresholds if specified
        $thresholds = null;
        if ($thresholdFile) {
            if (!file_exists($thresholdFile)) {
                $io->warning("Threshold file not found: $thresholdFile");
            } else {
                $thresholds = $this->loadThresholds($thresholdFile, $io);
            }
        }
        
        // Analyze results
        $analysis = $this->analyzeResults($results, $compareResults, $thresholds, $detailed);
        
        // Generate report
        $report = $this->generateReport($analysis, $format, $detailed);
        
        // Output report
        if ($outputFile) {
            file_put_contents($outputFile, $report);
            $io->success("Report saved to: $outputFile");
        } else {
            $output->write($report);
        }
        
        // Display summary
        $this->displaySummary($analysis, $io);
        
        return Command::SUCCESS;
    }
    
    private function loadResults(string $file, SymfonyStyle $io): ?array
    {
        $content = file_get_contents($file);
        if (!$content) {
            $io->error("Could not read file: $file");
            return null;
        }
        
        // Try JSON first
        $results = json_decode($content, true);
        if ($results) {
            return $results;
        }
        
        // Try parsing PHPUnit XML output
        if (strpos($content, '<?xml') === 0) {
            return $this->parseXmlResults($content, $io);
        }
        
        // Try parsing text output
        return $this->parseTextResults($content, $io);
    }
    
    private function parseXmlResults(string $content, SymfonyStyle $io): ?array
    {
        try {
            $xml = new SimpleXMLElement($content);
            
            $results = [
                'format' => 'xml',
                'timestamp' => time(),
                'tests' => [],
                'summary' => [
                    'total_tests' => (int) $xml['tests'],
                    'failures' => (int) $xml['failures'],
                    'errors' => (int) $xml['errors'],
                    'time' => (float) $xml['time'],
                ]
            ];
            
            foreach ($xml->testsuite->testcase as $testcase) {
                $test = [
                    'name' => (string) $testcase['name'],
                    'class' => (string) $testcase['class'],
                    'time' => (float) $testcase['time'],
                    'status' => 'passed'
                ];
                
                if ($testcase->failure) {
                    $test['status'] = 'failed';
                    $test['failure'] = (string) $testcase->failure;
                }
                
                if ($testcase->error) {
                    $test['status'] = 'error';
                    $test['error'] = (string) $testcase->error;
                }
                
                $results['tests'][] = $test;
            }
            
            return $results;
        } catch (Exception $e) {
            $io->error("Failed to parse XML results: " . $e->getMessage());
            return null;
        }
    }
    
    private function parseTextResults(string $content, SymfonyStyle $io): ?array
    {
        $lines = explode("\n", $content);
        $results = [
            'format' => 'text',
            'timestamp' => time(),
            'tests' => [],
            'summary' => [],
            'raw_output' => $content
        ];
        
        // Extract performance metrics from text
        foreach ($lines as $line) {
            // Look for connection establishment metrics
            if (preg_match('/Established: (\d+)/', $line, $matches)) {
                $results['metrics']['connections_established'] = (int) $matches[1];
            }
            
            // Look for timing metrics
            if (preg_match('/Time taken: ([\d.]+) seconds/', $line, $matches)) {
                $results['metrics']['time_taken'] = (float) $matches[1];
            }
            
            // Look for throughput metrics
            if (preg_match('/Rate: ([\d.]+) connections\/second/', $line, $matches)) {
                $results['metrics']['connection_rate'] = (float) $matches[1];
            }
            
            // Look for memory usage
            if (preg_match('/Memory: ([\d.]+) MB/', $line, $matches)) {
                $results['metrics']['memory_usage_mb'] = (float) $matches[1];
            }
            
            // Look for error rates
            if (preg_match('/Error Rate: ([\d.]+)%/', $line, $matches)) {
                $results['metrics']['error_rate'] = (float) $matches[1];
            }
        }
        
        return $results;
    }
    
    private function loadThresholds(string $file, SymfonyStyle $io): ?array
    {
        $content = file_get_contents($file);
        if (!$content) {
            $io->error("Could not read threshold file: $file");
            return null;
        }
        
        $thresholds = json_decode($content, true);
        if (!$thresholds) {
            $io->error("Invalid threshold file format");
            return null;
        }
        
        return $thresholds;
    }
    
    private function analyzeResults(array $results, ?array $compareResults, ?array $thresholds, bool $detailed): array
    {
        $analysis = [
            'timestamp' => time(),
            'results_format' => $results['format'] ?? 'unknown',
            'performance_metrics' => $this->extractPerformanceMetrics($results),
            'test_summary' => $this->analyzeSummary($results),
            'recommendations' => [],
            'issues' => [],
            'passed_thresholds' => [],
            'failed_thresholds' => []
        ];
        
        // Analyze against thresholds
        if ($thresholds) {
            $analysis = $this->analyzeThresholds($analysis, $thresholds);
        }
        
        // Compare with previous results
        if ($compareResults) {
            $analysis['comparison'] = $this->compareResults($results, $compareResults);
        }
        
        // Generate recommendations
        $analysis['recommendations'] = $this->generateRecommendations($analysis);
        
        if ($detailed) {
            $analysis['detailed_metrics'] = $this->extractDetailedMetrics($results);
            $analysis['trend_analysis'] = $this->analyzeTrends($results);
        }
        
        return $analysis;
    }
    
    private function extractPerformanceMetrics(array $results): array
    {
        $metrics = [];
        
        if (isset($results['metrics'])) {
            $metrics = $results['metrics'];
        }
        
        if (isset($results['summary'])) {
            $metrics['total_time'] = $results['summary']['time'] ?? 0;
            $metrics['total_tests'] = $results['summary']['total_tests'] ?? 0;
            $metrics['failures'] = $results['summary']['failures'] ?? 0;
            $metrics['errors'] = $results['summary']['errors'] ?? 0;
        }
        
        // Calculate derived metrics
        if (isset($metrics['connections_established']) && isset($metrics['time_taken'])) {
            $metrics['connections_per_second'] = $metrics['connections_established'] / $metrics['time_taken'];
        }
        
        if (isset($metrics['failures']) && isset($metrics['total_tests'])) {
            $metrics['failure_rate'] = ($metrics['failures'] / $metrics['total_tests']) * 100;
        }
        
        return $metrics;
    }
    
    private function analyzeSummary(array $results): array
    {
        $summary = [
            'overall_status' => 'unknown',
            'total_tests' => 0,
            'passed_tests' => 0,
            'failed_tests' => 0,
            'success_rate' => 0
        ];
        
        if (isset($results['summary'])) {
            $summary['total_tests'] = $results['summary']['total_tests'] ?? 0;
            $summary['failed_tests'] = ($results['summary']['failures'] ?? 0) + ($results['summary']['errors'] ?? 0);
            $summary['passed_tests'] = $summary['total_tests'] - $summary['failed_tests'];
            
            if ($summary['total_tests'] > 0) {
                $summary['success_rate'] = ($summary['passed_tests'] / $summary['total_tests']) * 100;
            }
            
            $summary['overall_status'] = $summary['failed_tests'] === 0 ? 'passed' : 'failed';
        }
        
        return $summary;
    }
    
    private function analyzeThresholds(array $analysis, array $thresholds): array
    {
        $metrics = $analysis['performance_metrics'];
        
        foreach ($thresholds as $metric => $threshold) {
            if (!isset($metrics[$metric])) {
                continue;
            }
            
            $value = $metrics[$metric];
            $passed = false;
            $thresholdDisplay = '';
            $failureReason = '';
            
            if (is_array($threshold)) {
                $min = $threshold['min'] ?? null;
                $max = $threshold['max'] ?? null;
                $description = $threshold['description'] ?? '';
                
                $passed = true;
                $thresholdParts = [];
                
                if ($min !== null) {
                    $thresholdParts[] = "min: $min";
                    if ($value < $min) {
                        $passed = false;
                        $failureReason = "below minimum ($value < $min)";
                    }
                }
                
                if ($max !== null) {
                    $thresholdParts[] = "max: $max";
                    if ($value > $max) {
                        $passed = false;
                        $failureReason = "above maximum ($value > $max)";
                    }
                }
                
                $thresholdDisplay = implode(', ', $thresholdParts);
                if ($description) {
                    $thresholdDisplay .= " ($description)";
                }
            } else {
                // Simple threshold - assume it's a minimum value
                $passed = $value >= $threshold;
                $thresholdDisplay = "min: $threshold";
                if (!$passed) {
                    $failureReason = "below threshold ($value < $threshold)";
                }
            }
            
            if ($passed) {
                $analysis['passed_thresholds'][] = [
                    'metric' => $metric,
                    'value' => $value,
                    'threshold_display' => $thresholdDisplay,
                    'threshold_raw' => $threshold
                ];
            } else {
                $analysis['failed_thresholds'][] = [
                    'metric' => $metric,
                    'value' => $value,
                    'threshold_display' => $thresholdDisplay,
                    'threshold_raw' => $threshold,
                    'failure_reason' => $failureReason
                ];
            }
        }
        
        return $analysis;
    }
    
    private function compareResults(array $current, array $previous): array
    {
        $comparison = [
            'performance_change' => [],
            'regression_detected' => false,
            'improvement_detected' => false
        ];
        
        $currentMetrics = $this->extractPerformanceMetrics($current);
        $previousMetrics = $this->extractPerformanceMetrics($previous);
        
        foreach ($currentMetrics as $metric => $value) {
            if (!isset($previousMetrics[$metric])) {
                continue;
            }
            
            $previousValue = $previousMetrics[$metric];
            $change = $value - $previousValue;
            $changePercent = $previousValue != 0 ? ($change / $previousValue) * 100 : 0;
            
            $comparison['performance_change'][$metric] = [
                'current' => $value,
                'previous' => $previousValue,
                'change' => $change,
                'change_percent' => $changePercent
            ];
            
            // Detect regressions (negative changes in performance metrics)
            if (in_array($metric, ['connections_per_second', 'success_rate']) && $changePercent < -5) {
                $comparison['regression_detected'] = true;
            }
            
            // Detect improvements
            if (in_array($metric, ['connections_per_second', 'success_rate']) && $changePercent > 5) {
                $comparison['improvement_detected'] = true;
            }
        }
        
        return $comparison;
    }
    
    private function generateRecommendations(array $analysis): array
    {
        $recommendations = [];
        $metrics = $analysis['performance_metrics'];
        
        // Analyze failed thresholds and generate specific recommendations
        foreach ($analysis['failed_thresholds'] as $failure) {
            $metric = $failure['metric'];
            $value = $failure['value'];
            $recommendation = $this->getSpecificRecommendation($metric, $value, $failure);
            
            if ($recommendation) {
                $recommendations[] = $recommendation;
            }
        }
        
        // General performance recommendations based on metrics
        $generalRecommendations = $this->getGeneralRecommendations($metrics);
        $recommendations = array_merge($recommendations, $generalRecommendations);
        
        // Remove duplicates
        $recommendations = array_unique($recommendations, SORT_REGULAR);
        
        return $recommendations;
    }
    
    private function getSpecificRecommendation(string $metric, float $value, array $failure): ?array
    {
        switch ($metric) {
            case 'connections_per_second':
                return [
                    'type' => 'performance',
                    'priority' => 'high',
                    'metric' => $metric,
                    'message' => "Connection rate is too low ($value/sec). Try: 1) Run Windows optimization script, 2) Increase TCP port range, 3) Optimize network settings, 4) Use SSD storage"
                ];
                
            case 'error_rate':
                return [
                    'type' => 'reliability',
                    'priority' => 'high',
                    'metric' => $metric,
                    'message' => "Error rate is too high ({$value}%). Try: 1) Check connection timeout settings, 2) Increase server resources, 3) Review error logs, 4) Optimize connection handling"
                ];
                
            case 'concurrent_connections':
                return [
                    'type' => 'capacity',
                    'priority' => 'high',
                    'metric' => $metric,
                    'message' => "Concurrent connections below target ($value). Try: 1) Increase connection pool size, 2) Optimize memory usage, 3) Check system limits, 4) Scale server resources"
                ];
                
            case 'memory_usage_mb':
                return [
                    'type' => 'resource',
                    'priority' => 'medium',
                    'metric' => $metric,
                    'message' => "Memory usage too high ({$value}MB). Try: 1) Increase PHP memory limit, 2) Optimize connection pooling, 3) Enable garbage collection, 4) Add more RAM"
                ];
                
            case 'cpu_usage':
                return [
                    'type' => 'resource',
                    'priority' => 'medium',
                    'metric' => $metric,
                    'message' => "CPU usage too high ({$value}%). Try: 1) Enable High Performance power plan, 2) Close background apps, 3) Optimize code efficiency, 4) Add more CPU cores"
                ];
                
            case 'response_time_ms':
                return [
                    'type' => 'performance',
                    'priority' => 'medium',
                    'metric' => $metric,
                    'message' => "Response time too high ({$value}ms). Try: 1) Optimize network settings, 2) Use faster storage, 3) Reduce connection overhead, 4) Enable caching"
                ];
                
            case 'message_throughput':
                return [
                    'type' => 'performance',
                    'priority' => 'medium',
                    'metric' => $metric,
                    'message' => "Message throughput too low ($value/sec). Try: 1) Optimize message processing, 2) Increase buffer sizes, 3) Use connection pooling, 4) Reduce serialization overhead"
                ];
                
            case 'connection_stability':
                return [
                    'type' => 'reliability',
                    'priority' => 'high',
                    'metric' => $metric,
                    'message' => "Connection stability too low ({$value}%). Try: 1) Increase connection timeouts, 2) Implement better error recovery, 3) Optimize heartbeat intervals, 4) Check network stability"
                ];
                
            default:
                return [
                    'type' => 'threshold',
                    'priority' => 'medium',
                    'metric' => $metric,
                    'message' => "Metric '$metric' failed threshold: {$failure['failure_reason']}"
                ];
        }
    }
    
    private function getGeneralRecommendations(array $metrics): array
    {
        $recommendations = [];
        
        // Windows-specific recommendations
        if (PHP_OS_FAMILY === 'Windows') {
            $recommendations[] = [
                'type' => 'system',
                'priority' => 'medium',
                'message' => 'For Windows optimization: Run bin/optimize-windows-for-load-tests.ps1 -Apply as Administrator'
            ];
        }
        
        // Performance recommendations based on overall metrics
        $connectionRate = $metrics['connections_per_second'] ?? 0;
        $errorRate = $metrics['error_rate'] ?? 0;
        $memoryUsage = $metrics['memory_usage_mb'] ?? 0;
        
        if ($connectionRate < 20 && $errorRate > 10) {
            $recommendations[] = [
                'type' => 'critical',
                'priority' => 'critical',
                'message' => 'System appears to be under severe stress. Consider: 1) Reducing test load, 2) Checking system resources, 3) Reviewing error logs'
            ];
        }
        
        if ($memoryUsage > 800) {
            $recommendations[] = [
                'type' => 'resource',
                'priority' => 'high',
                'message' => 'Very high memory usage detected. System may be approaching memory limits. Consider increasing available memory or optimizing memory usage.'
            ];
        }
        
        return $recommendations;
    }
    
    private function extractDetailedMetrics(array $results): array
    {
        // Extract more detailed metrics for comprehensive analysis
        return [
            'connection_metrics' => $this->extractConnectionMetrics($results),
            'timing_metrics' => $this->extractTimingMetrics($results),
            'resource_metrics' => $this->extractResourceMetrics($results),
            'error_metrics' => $this->extractErrorMetrics($results)
        ];
    }
    
    private function extractConnectionMetrics(array $results): array
    {
        return [
            'total_connections' => $results['metrics']['connections_established'] ?? 0,
            'connection_rate' => $results['metrics']['connection_rate'] ?? 0,
            'concurrent_connections' => $results['metrics']['concurrent_connections'] ?? 0,
            'connection_stability' => $results['metrics']['connection_stability'] ?? 0
        ];
    }
    
    private function extractTimingMetrics(array $results): array
    {
        return [
            'total_time' => $results['metrics']['time_taken'] ?? 0,
            'average_response_time' => $results['metrics']['average_response_time'] ?? 0,
            'connection_establishment_time' => $results['metrics']['connection_establishment_time'] ?? 0
        ];
    }
    
    private function extractResourceMetrics(array $results): array
    {
        return [
            'memory_usage' => $results['metrics']['memory_usage_mb'] ?? 0,
            'cpu_usage' => $results['metrics']['cpu_usage'] ?? 0,
            'disk_usage' => $results['metrics']['disk_usage'] ?? 0
        ];
    }
    
    private function extractErrorMetrics(array $results): array
    {
        return [
            'error_rate' => $results['metrics']['error_rate'] ?? 0,
            'connection_errors' => $results['metrics']['connection_errors'] ?? 0,
            'timeout_errors' => $results['metrics']['timeout_errors'] ?? 0
        ];
    }
    
    private function analyzeTrends(array $results): array
    {
        // Placeholder for trend analysis
        return [
            'performance_trend' => 'stable',
            'resource_trend' => 'stable',
            'error_trend' => 'stable'
        ];
    }
    
    private function generateReport(array $analysis, string $format, bool $detailed): string
    {
        switch ($format) {
            case 'json':
                return json_encode($analysis, JSON_PRETTY_PRINT);
            case 'html':
                return $this->generateHtmlReport($analysis, $detailed);
            case 'csv':
                return $this->generateCsvReport($analysis);
            default:
                return $this->generateTextReport($analysis, $detailed);
        }
    }
    
    private function generateTextReport(array $analysis, bool $detailed): string
    {
        $report = "Load Test Results Analysis\n";
        $report .= "==========================\n\n";
        
        $report .= "Generated: " . date('Y-m-d H:i:s', $analysis['timestamp']) . "\n\n";
        
        // Summary
        $summary = $analysis['test_summary'];
        $report .= "Test Summary:\n";
        $report .= "- Overall Status: " . strtoupper($summary['overall_status']) . "\n";
        $report .= "- Total Tests: {$summary['total_tests']}\n";
        $report .= "- Passed: {$summary['passed_tests']}\n";
        $report .= "- Failed: {$summary['failed_tests']}\n";
        $report .= "- Success Rate: " . round($summary['success_rate'], 2) . "%\n\n";
        
        // Performance Metrics
        $metrics = $analysis['performance_metrics'];
        $report .= "Performance Metrics:\n";
        foreach ($metrics as $metric => $value) {
            $report .= "- " . ucwords(str_replace('_', ' ', $metric)) . ": $value\n";
        }
        $report .= "\n";
        
        // Threshold Analysis
        if (!empty($analysis['failed_thresholds'])) {
            $report .= "Failed Thresholds:\n";
            foreach ($analysis['failed_thresholds'] as $failure) {
                $report .= "- {$failure['metric']}: {$failure['value']} (expected: {$failure['threshold_display']})\n";
                $report .= "  Reason: {$failure['failure_reason']}\n";
            }
            $report .= "\n";
        }
        
        // Passed Thresholds (if any)
        if (!empty($analysis['passed_thresholds'])) {
            $report .= "Passed Thresholds:\n";
            foreach ($analysis['passed_thresholds'] as $success) {
                $report .= "- {$success['metric']}: {$success['value']} (expected: {$success['threshold_display']})\n";
            }
            $report .= "\n";
        }
        
        // Recommendations
        if (!empty($analysis['recommendations'])) {
            $report .= "Recommendations:\n";
            foreach ($analysis['recommendations'] as $rec) {
                $report .= "- [{$rec['priority']}] {$rec['message']}\n";
            }
            $report .= "\n";
        }
        
        return $report;
    }
    
    private function generateHtmlReport(array $analysis, bool $detailed): string
    {
        $html = "<!DOCTYPE html>\n<html>\n<head>\n<title>Load Test Results</title>\n";
        $html .= "<style>body{font-family:Arial,sans-serif;margin:20px;}table{border-collapse:collapse;width:100%;}th,td{border:1px solid #ddd;padding:8px;text-align:left;}th{background-color:#f2f2f2;}.passed{color:green;}.failed{color:red;}</style>\n";
        $html .= "</head>\n<body>\n";
        $html .= "<h1>Load Test Results Analysis</h1>\n";
        
        // Add HTML content based on analysis
        $html .= "<h2>Summary</h2>\n";
        $summary = $analysis['test_summary'];
        $html .= "<p>Overall Status: <span class='" . $summary['overall_status'] . "'>" . strtoupper($summary['overall_status']) . "</span></p>\n";
        
        $html .= "</body>\n</html>";
        
        return $html;
    }
    
    private function generateCsvReport(array $analysis): string
    {
        $csv = "Metric,Value\n";
        
        foreach ($analysis['performance_metrics'] as $metric => $value) {
            $csv .= "$metric,$value\n";
        }
        
        return $csv;
    }
    
    private function displaySummary(array $analysis, SymfonyStyle $io): void
    {
        $io->section('Analysis Summary');
        
        $summary = $analysis['test_summary'];
        
        if ($summary['overall_status'] === 'passed') {
            $io->success("All tests passed! Success rate: " . round($summary['success_rate'], 2) . "%");
        } else {
            $io->error("Some tests failed. Success rate: " . round($summary['success_rate'], 2) . "%");
        }
        
        if (!empty($analysis['failed_thresholds'])) {
            $io->warning(count($analysis['failed_thresholds']) . " performance thresholds failed");
        }
        
        if (!empty($analysis['recommendations'])) {
            $io->note(count($analysis['recommendations']) . " recommendations generated");
        }
    }
}

// Create and run the application
$application = new Application('Load Test Results Analyzer', '1.0.0');
$application->add(new AnalyzeResultsCommand());
$application->setDefaultCommand('analyze', true);
$application->run();