<?php

declare(strict_types=1);

namespace Rephp\Core;

use DateTime;

/**
 * Performance profiler for tracking and analyzing performance metrics
 */
class PerformanceProfiler
{
    private DebugConsole $debugConsole;
    private array $activeTimers = [];
    private array $memorySnapshots = [];
    private bool $enabled = false;

    public function __construct(DebugConsole $debugConsole)
    {
        $this->debugConsole = $debugConsole;
    }

    /**
     * Enable or disable the profiler
     */
    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    /**
     * Check if profiler is enabled
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Start timing an operation
     */
    public function startTimer(string $operation, array $context = []): string
    {
        if (!$this->enabled) {
            return '';
        }

        $timerId = uniqid($operation . '_', true);
        
        $this->activeTimers[$timerId] = [
            'operation' => $operation,
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(true),
            'context' => $context
        ];

        return $timerId;
    }

    /**
     * Stop timing an operation
     */
    public function stopTimer(string $timerId): ?float
    {
        if (!$this->enabled || !isset($this->activeTimers[$timerId])) {
            return null;
        }

        $timer = $this->activeTimers[$timerId];
        $endTime = microtime(true);
        $endMemory = memory_get_usage(true);
        
        $duration = ($endTime - $timer['start_time']) * 1000; // Convert to milliseconds
        $memoryDiff = $endMemory - $timer['start_memory'];

        $context = array_merge($timer['context'], [
            'memory_before' => $timer['start_memory'],
            'memory_after' => $endMemory,
            'memory_diff' => $memoryDiff
        ]);

        // Log to debug console
        $this->debugConsole->logPerformance($timer['operation'], $duration, $context);

        // Clean up
        unset($this->activeTimers[$timerId]);

        return $duration;
    }

    /**
     * Profile a callable operation
     */
    public function profile(string $operation, callable $callback, array $context = []): mixed
    {
        if (!$this->enabled) {
            return $callback();
        }

        $timerId = $this->startTimer($operation, $context);
        
        try {
            $result = $callback();
            $this->stopTimer($timerId);
            return $result;
        } catch (\Throwable $e) {
            $this->stopTimer($timerId);
            throw $e;
        }
    }

    /**
     * Profile component rendering
     */
    public function profileComponentRender(Component $component, callable $renderCallback): string
    {
        if (!$this->enabled) {
            return $renderCallback();
        }

        $context = [
            'componentId' => $component->getId(),
            'componentClass' => get_class($component),
            'sessionId' => $component->getSessionId(),
            'state_size' => strlen(json_encode($component->getState())),
            'props_size' => strlen(json_encode($component->getProps()))
        ];

        return $this->profile('component_render', $renderCallback, $context);
    }

    /**
     * Profile state operations
     */
    public function profileStateOperation(string $operation, string $sessionId, string $componentId, callable $callback): mixed
    {
        if (!$this->enabled) {
            return $callback();
        }

        $context = [
            'sessionId' => $sessionId,
            'componentId' => $componentId
        ];

        return $this->profile("state_$operation", $callback, $context);
    }

    /**
     * Profile WebSocket operations
     */
    public function profileWebSocketOperation(string $operation, string $sessionId, callable $callback): mixed
    {
        if (!$this->enabled) {
            return $callback();
        }

        $context = [
            'sessionId' => $sessionId
        ];

        return $this->profile("websocket_$operation", $callback, $context);
    }

    /**
     * Take a memory snapshot
     */
    public function takeMemorySnapshot(string $label): void
    {
        if (!$this->enabled) {
            return;
        }

        $this->memorySnapshots[] = [
            'label' => $label,
            'timestamp' => new DateTime(),
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'allocated_memory' => memory_get_usage(false)
        ];
    }

    /**
     * Get memory snapshots
     */
    public function getMemorySnapshots(): array
    {
        return $this->memorySnapshots;
    }

    /**
     * Analyze memory usage between snapshots
     */
    public function analyzeMemoryUsage(): array
    {
        if (count($this->memorySnapshots) < 2) {
            return [];
        }

        $analysis = [];
        for ($i = 1; $i < count($this->memorySnapshots); $i++) {
            $current = $this->memorySnapshots[$i];
            $previous = $this->memorySnapshots[$i - 1];

            $analysis[] = [
                'from' => $previous['label'],
                'to' => $current['label'],
                'memory_diff' => $current['memory_usage'] - $previous['memory_usage'],
                'peak_diff' => $current['peak_memory'] - $previous['peak_memory'],
                'time_diff' => $current['timestamp']->getTimestamp() - $previous['timestamp']->getTimestamp()
            ];
        }

        return $analysis;
    }

    /**
     * Get performance statistics
     */
    public function getStats(): array
    {
        $metrics = $this->debugConsole->getPerformanceMetrics();
        
        if (empty($metrics)) {
            return [
                'enabled' => $this->enabled,
                'active_timers' => count($this->activeTimers),
                'memory_snapshots' => count($this->memorySnapshots),
                'total_metrics' => 0
            ];
        }

        // Group metrics by operation
        $operations = [];
        $totalDuration = 0;
        
        foreach ($metrics as $metric) {
            $op = $metric['operation'];
            if (!isset($operations[$op])) {
                $operations[$op] = [
                    'count' => 0,
                    'total_duration' => 0,
                    'min_duration' => PHP_FLOAT_MAX,
                    'max_duration' => 0,
                    'durations' => []
                ];
            }
            
            $operations[$op]['count']++;
            $operations[$op]['total_duration'] += $metric['duration'];
            $operations[$op]['min_duration'] = min($operations[$op]['min_duration'], $metric['duration']);
            $operations[$op]['max_duration'] = max($operations[$op]['max_duration'], $metric['duration']);
            $operations[$op]['durations'][] = $metric['duration'];
            
            $totalDuration += $metric['duration'];
        }

        // Calculate averages and percentiles
        foreach ($operations as $op => &$stats) {
            $stats['average_duration'] = $stats['total_duration'] / $stats['count'];
            
            // Calculate percentiles
            sort($stats['durations']);
            $count = count($stats['durations']);
            $stats['p50'] = $stats['durations'][intval($count * 0.5)];
            $stats['p90'] = $stats['durations'][intval($count * 0.9)];
            $stats['p95'] = $stats['durations'][intval($count * 0.95)];
            $stats['p99'] = $stats['durations'][intval($count * 0.99)];
            
            // Remove raw durations to save memory
            unset($stats['durations']);
        }

        return [
            'enabled' => $this->enabled,
            'active_timers' => count($this->activeTimers),
            'memory_snapshots' => count($this->memorySnapshots),
            'total_metrics' => count($metrics),
            'total_duration' => $totalDuration,
            'operations' => $operations,
            'current_memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];
    }

    /**
     * Get slow operations (above threshold)
     */
    public function getSlowOperations(float $thresholdMs = 100.0): array
    {
        $metrics = $this->debugConsole->getPerformanceMetrics();
        
        return array_filter($metrics, function($metric) use ($thresholdMs) {
            return $metric['duration'] > $thresholdMs;
        });
    }

    /**
     * Get operations by type
     */
    public function getOperationsByType(string $operationType): array
    {
        $metrics = $this->debugConsole->getPerformanceMetrics();
        
        return array_filter($metrics, function($metric) use ($operationType) {
            return str_contains($metric['operation'], $operationType);
        });
    }

    /**
     * Clear all profiler data
     */
    public function clear(): void
    {
        $this->activeTimers = [];
        $this->memorySnapshots = [];
    }

    /**
     * Get active timers (for debugging)
     */
    public function getActiveTimers(): array
    {
        return array_map(function($timer) {
            return [
                'operation' => $timer['operation'],
                'elapsed' => (microtime(true) - $timer['start_time']) * 1000,
                'context' => $timer['context']
            ];
        }, $this->activeTimers);
    }

    /**
     * Force stop all active timers
     */
    public function stopAllTimers(): array
    {
        $results = [];
        
        foreach (array_keys($this->activeTimers) as $timerId) {
            $duration = $this->stopTimer($timerId);
            if ($duration !== null) {
                $results[$timerId] = $duration;
            }
        }

        return $results;
    }

    /**
     * Profile database operations
     */
    public function profileDatabaseOperation(string $query, callable $callback): mixed
    {
        if (!$this->enabled) {
            return $callback();
        }

        $context = [
            'query' => substr($query, 0, 100), // Truncate long queries
            'query_length' => strlen($query)
        ];

        return $this->profile('database_query', $callback, $context);
    }

    /**
     * Profile template rendering
     */
    public function profileTemplateRender(string $templateName, callable $callback): string
    {
        if (!$this->enabled) {
            return $callback();
        }

        $context = [
            'template' => $templateName
        ];

        return $this->profile('template_render', $callback, $context);
    }
}