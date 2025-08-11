<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;

/**
 * System resource monitor for tracking CPU and memory usage
 */
class SystemResourceMonitor
{
    private LoopInterface $loop;
    private ?TimerInterface $monitoringTimer = null;
    private array $metrics = [];
    private array $alerts = [];
    private array $config;
    private int $maxMetricsHistory;
    private array $callbacks = [];

    public function __construct(LoopInterface $loop, array $config = [])
    {
        $this->loop = $loop;
        $this->config = array_merge([
            'monitoring_interval' => 5, // seconds
            'cpu_alert_threshold' => 80, // percentage
            'memory_alert_threshold' => 85, // percentage
            'disk_alert_threshold' => 90, // percentage
            'connection_alert_threshold' => 900, // number of connections
            'enable_alerts' => true,
            'alert_cooldown' => 300, // seconds between same alert types
        ], $config);
        
        $this->maxMetricsHistory = 720; // 1 hour of 5-second intervals
    }

    /**
     * Start monitoring system resources
     */
    public function start(): void
    {
        if ($this->monitoringTimer !== null) {
            return;
        }

        $this->monitoringTimer = $this->loop->addPeriodicTimer(
            $this->config['monitoring_interval'],
            [$this, 'collectMetrics']
        );

        // Collect initial metrics
        $this->collectMetrics();
    }

    /**
     * Stop monitoring
     */
    public function stop(): void
    {
        if ($this->monitoringTimer !== null) {
            $this->loop->cancelTimer($this->monitoringTimer);
            $this->monitoringTimer = null;
        }
    }

    /**
     * Collect system metrics
     */
    public function collectMetrics(): void
    {
        $timestamp = time();
        
        $metrics = [
            'timestamp' => $timestamp,
            'memory' => $this->getMemoryMetrics(),
            'cpu' => $this->getCpuMetrics(),
            'disk' => $this->getDiskMetrics(),
            'network' => $this->getNetworkMetrics(),
            'process' => $this->getProcessMetrics(),
        ];

        // Add to history
        $this->metrics[] = $metrics;
        
        // Limit history size
        if (count($this->metrics) > $this->maxMetricsHistory) {
            array_shift($this->metrics);
        }

        // Check for alerts
        if ($this->config['enable_alerts']) {
            $this->checkAlerts($metrics);
        }

        // Trigger callbacks
        $this->triggerCallbacks('metrics_collected', $metrics);
    }

    /**
     * Get memory metrics
     */
    private function getMemoryMetrics(): array
    {
        $memoryUsage = memory_get_usage(true);
        $peakMemory = memory_get_peak_usage(true);
        $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
        
        $systemMemory = $this->getSystemMemoryInfo();

        return [
            'php_memory_usage' => $memoryUsage,
            'php_peak_memory' => $peakMemory,
            'php_memory_limit' => $memoryLimit,
            'php_memory_usage_percent' => $memoryLimit > 0 ? ($memoryUsage / $memoryLimit) * 100 : 0,
            'system_memory_total' => $systemMemory['total'] ?? 0,
            'system_memory_free' => $systemMemory['free'] ?? 0,
            'system_memory_used' => $systemMemory['used'] ?? 0,
            'system_memory_usage_percent' => $systemMemory['usage_percent'] ?? 0,
        ];
    }

    /**
     * Get CPU metrics
     */
    private function getCpuMetrics(): array
    {
        static $lastCpuTime = null;
        static $lastSystemTime = null;

        $cpuInfo = $this->getSystemCpuInfo();
        $loadAverage = $this->getLoadAverage();
        
        $currentTime = microtime(true);
        $cpuUsage = 0;

        // Calculate CPU usage if we have previous measurements
        if ($lastCpuTime !== null && $lastSystemTime !== null) {
            $timeDiff = $currentTime - $lastSystemTime;
            if ($timeDiff > 0) {
                $cpuUsage = $cpuInfo['usage'] ?? 0;
            }
        }

        $lastCpuTime = $cpuInfo['total'] ?? 0;
        $lastSystemTime = $currentTime;

        return [
            'cpu_usage_percent' => $cpuUsage,
            'load_average_1min' => $loadAverage[0] ?? 0,
            'load_average_5min' => $loadAverage[1] ?? 0,
            'load_average_15min' => $loadAverage[2] ?? 0,
            'cpu_cores' => $cpuInfo['cores'] ?? 1,
        ];
    }

    /**
     * Get disk metrics
     */
    private function getDiskMetrics(): array
    {
        $diskTotal = disk_total_space('.');
        $diskFree = disk_free_space('.');
        $diskUsed = $diskTotal - $diskFree;
        $diskUsagePercent = $diskTotal > 0 ? ($diskUsed / $diskTotal) * 100 : 0;

        return [
            'disk_total' => $diskTotal,
            'disk_free' => $diskFree,
            'disk_used' => $diskUsed,
            'disk_usage_percent' => $diskUsagePercent,
        ];
    }

    /**
     * Get network metrics
     */
    private function getNetworkMetrics(): array
    {
        // Basic network stats - can be extended with more detailed metrics
        return [
            'connections_established' => $this->getNetworkConnections(),
            'network_interfaces' => $this->getNetworkInterfaces(),
        ];
    }

    /**
     * Get process metrics
     */
    private function getProcessMetrics(): array
    {
        return [
            'process_id' => getmypid(),
            'process_uptime' => time() - $_SERVER['REQUEST_TIME_FLOAT'],
            'php_version' => PHP_VERSION,
            'max_execution_time' => ini_get('max_execution_time'),
            'max_input_time' => ini_get('max_input_time'),
        ];
    }

    /**
     * Parse memory limit string to bytes
     */
    private function parseMemoryLimit(string $limit): int
    {
        if ($limit === '-1') {
            return -1; // No limit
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

    /**
     * Get system memory information
     */
    private function getSystemMemoryInfo(): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->getWindowsMemoryInfo();
        } else {
            return $this->getLinuxMemoryInfo();
        }
    }

    /**
     * Get Windows memory information
     */
    private function getWindowsMemoryInfo(): array
    {
        try {
            $output = shell_exec('wmic OS get TotalVisibleMemorySize,FreePhysicalMemory /value');
            if (!$output) {
                return [];
            }

            $lines = explode("\n", $output);
            $memInfo = [];
            
            foreach ($lines as $line) {
                if (strpos($line, '=') !== false) {
                    [$key, $value] = explode('=', trim($line), 2);
                    $memInfo[$key] = (int) $value * 1024; // Convert from KB to bytes
                }
            }

            $total = $memInfo['TotalVisibleMemorySize'] ?? 0;
            $free = $memInfo['FreePhysicalMemory'] ?? 0;
            $used = $total - $free;

            return [
                'total' => $total,
                'free' => $free,
                'used' => $used,
                'usage_percent' => $total > 0 ? ($used / $total) * 100 : 0,
            ];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Get Linux memory information
     */
    private function getLinuxMemoryInfo(): array
    {
        try {
            if (!file_exists('/proc/meminfo')) {
                return [];
            }

            $meminfo = file_get_contents('/proc/meminfo');
            if (!$meminfo) {
                return [];
            }

            preg_match('/MemTotal:\s+(\d+)\s+kB/', $meminfo, $totalMatch);
            preg_match('/MemAvailable:\s+(\d+)\s+kB/', $meminfo, $availableMatch);
            
            $total = isset($totalMatch[1]) ? (int) $totalMatch[1] * 1024 : 0;
            $available = isset($availableMatch[1]) ? (int) $availableMatch[1] * 1024 : 0;
            $used = $total - $available;

            return [
                'total' => $total,
                'free' => $available,
                'used' => $used,
                'usage_percent' => $total > 0 ? ($used / $total) * 100 : 0,
            ];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Get system CPU information
     */
    private function getSystemCpuInfo(): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->getWindowsCpuInfo();
        } else {
            return $this->getLinuxCpuInfo();
        }
    }

    /**
     * Get Windows CPU information
     */
    private function getWindowsCpuInfo(): array
    {
        try {
            $output = shell_exec('wmic cpu get LoadPercentage,NumberOfCores /value');
            if (!$output) {
                return ['usage' => 0, 'cores' => 1];
            }

            $lines = explode("\n", $output);
            $cpuInfo = [];
            
            foreach ($lines as $line) {
                if (strpos($line, '=') !== false) {
                    [$key, $value] = explode('=', trim($line), 2);
                    $cpuInfo[$key] = (int) $value;
                }
            }

            return [
                'usage' => $cpuInfo['LoadPercentage'] ?? 0,
                'cores' => $cpuInfo['NumberOfCores'] ?? 1,
                'total' => 0,
            ];
        } catch (\Throwable $e) {
            return ['usage' => 0, 'cores' => 1];
        }
    }

    /**
     * Get Linux CPU information
     */
    private function getLinuxCpuInfo(): array
    {
        try {
            if (!file_exists('/proc/stat')) {
                return ['usage' => 0, 'cores' => 1];
            }

            $stat = file_get_contents('/proc/stat');
            if (!$stat) {
                return ['usage' => 0, 'cores' => 1];
            }

            $lines = explode("\n", $stat);
            $cpuLine = $lines[0];
            
            $values = preg_split('/\s+/', $cpuLine);
            array_shift($values); // Remove 'cpu' label
            
            $idle = (int) $values[3];
            $total = array_sum(array_map('intval', $values));
            $usage = $total > 0 ? (($total - $idle) / $total) * 100 : 0;

            // Count CPU cores
            $cores = 1;
            if (file_exists('/proc/cpuinfo')) {
                $cpuinfo = file_get_contents('/proc/cpuinfo');
                $cores = substr_count($cpuinfo, 'processor');
            }

            return [
                'usage' => $usage,
                'cores' => $cores,
                'total' => $total,
            ];
        } catch (\Throwable $e) {
            return ['usage' => 0, 'cores' => 1];
        }
    }

    /**
     * Get load average
     */
    private function getLoadAverage(): array
    {
        if (function_exists('sys_getloadavg')) {
            return sys_getloadavg();
        }

        if (PHP_OS_FAMILY !== 'Windows' && file_exists('/proc/loadavg')) {
            $loadavg = file_get_contents('/proc/loadavg');
            if ($loadavg) {
                $values = explode(' ', $loadavg);
                return [
                    (float) $values[0],
                    (float) $values[1],
                    (float) $values[2],
                ];
            }
        }

        return [0, 0, 0];
    }

    /**
     * Get network connections count
     */
    private function getNetworkConnections(): int
    {
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $output = shell_exec('netstat -an | find "ESTABLISHED" /c');
                return (int) trim($output);
            } else {
                $output = shell_exec('netstat -an | grep ESTABLISHED | wc -l');
                return (int) trim($output);
            }
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Get network interfaces
     */
    private function getNetworkInterfaces(): array
    {
        // Simplified network interface detection
        return ['lo', 'eth0']; // Placeholder
    }

    /**
     * Check for alerts based on current metrics
     */
    private function checkAlerts(array $metrics): void
    {
        $currentTime = time();
        
        // CPU alert
        if ($metrics['cpu']['cpu_usage_percent'] > $this->config['cpu_alert_threshold']) {
            $this->triggerAlert('cpu_high', [
                'current' => $metrics['cpu']['cpu_usage_percent'],
                'threshold' => $this->config['cpu_alert_threshold'],
            ]);
        }

        // Memory alert
        if ($metrics['memory']['system_memory_usage_percent'] > $this->config['memory_alert_threshold']) {
            $this->triggerAlert('memory_high', [
                'current' => $metrics['memory']['system_memory_usage_percent'],
                'threshold' => $this->config['memory_alert_threshold'],
            ]);
        }

        // Disk alert
        if ($metrics['disk']['disk_usage_percent'] > $this->config['disk_alert_threshold']) {
            $this->triggerAlert('disk_high', [
                'current' => $metrics['disk']['disk_usage_percent'],
                'threshold' => $this->config['disk_alert_threshold'],
            ]);
        }
    }

    /**
     * Trigger an alert
     */
    private function triggerAlert(string $type, array $data): void
    {
        $currentTime = time();
        $cooldown = $this->config['alert_cooldown'];

        // Check cooldown
        if (isset($this->alerts[$type]) && 
            ($currentTime - $this->alerts[$type]['last_triggered']) < $cooldown) {
            return;
        }

        $alert = [
            'type' => $type,
            'timestamp' => $currentTime,
            'data' => $data,
            'last_triggered' => $currentTime,
        ];

        $this->alerts[$type] = $alert;
        $this->triggerCallbacks('alert_triggered', $alert);
    }

    /**
     * Register a callback for events
     */
    public function onEvent(string $event, callable $callback): void
    {
        if (!isset($this->callbacks[$event])) {
            $this->callbacks[$event] = [];
        }
        $this->callbacks[$event][] = $callback;
    }

    /**
     * Trigger callbacks for an event
     */
    private function triggerCallbacks(string $event, array $data): void
    {
        if (!isset($this->callbacks[$event])) {
            return;
        }

        foreach ($this->callbacks[$event] as $callback) {
            try {
                $callback($data);
            } catch (\Throwable $e) {
                // Log error but don't stop other callbacks
            }
        }
    }

    /**
     * Get current metrics
     */
    public function getCurrentMetrics(): ?array
    {
        return end($this->metrics) ?: null;
    }

    /**
     * Get metrics history
     */
    public function getMetricsHistory(int $limit = null): array
    {
        if ($limit === null) {
            return $this->metrics;
        }
        
        return array_slice($this->metrics, -$limit);
    }

    /**
     * Get active alerts
     */
    public function getActiveAlerts(): array
    {
        return $this->alerts;
    }

    /**
     * Clear alerts
     */
    public function clearAlerts(): void
    {
        $this->alerts = [];
    }

    /**
     * Get statistics
     */
    public function getStats(): array
    {
        $current = $this->getCurrentMetrics();
        if (!$current) {
            return [];
        }

        return [
            'monitoring_active' => $this->monitoringTimer !== null,
            'metrics_collected' => count($this->metrics),
            'active_alerts' => count($this->alerts),
            'current_metrics' => $current,
            'config' => $this->config,
        ];
    }
}