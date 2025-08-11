<?php

declare(strict_types=1);

namespace Rephp\Core;

use DateTime;
use InvalidArgumentException;

/**
 * Web-based debug console for state monitoring and component inspection
 */
class DebugConsole
{
    private array $eventLog = [];
    private array $stateHistory = [];
    private array $performanceMetrics = [];
    private array $componentTree = [];
    private bool $enabled = false;
    private int $maxLogEntries = 1000;
    private ComponentManager $componentManager;
    private StateManager $stateManager;

    public function __construct(ComponentManager $componentManager, StateManager $stateManager)
    {
        $this->componentManager = $componentManager;
        $this->stateManager = $stateManager;
    }

    /**
     * Enable or disable the debug console
     */
    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    /**
     * Check if debug console is enabled
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Log an event to the debug console
     */
    public function logEvent(string $type, string $sessionId, string $componentId, array $data = []): void
    {
        if (!$this->enabled) {
            return;
        }

        $event = [
            'id' => uniqid('event_', true),
            'type' => $type,
            'sessionId' => $sessionId,
            'componentId' => $componentId,
            'data' => $data,
            'timestamp' => new DateTime(),
            'memory' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];

        $this->eventLog[] = $event;

        // Limit log size
        if (count($this->eventLog) > $this->maxLogEntries) {
            array_shift($this->eventLog);
        }
    }

    /**
     * Log state change
     */
    public function logStateChange(string $sessionId, string $componentId, array $oldState, array $newState): void
    {
        if (!$this->enabled) {
            return;
        }

        $diff = $this->stateManager->diffState($oldState, $newState);
        
        $stateChange = [
            'id' => uniqid('state_', true),
            'sessionId' => $sessionId,
            'componentId' => $componentId,
            'oldState' => $oldState,
            'newState' => $newState,
            'diff' => $diff,
            'timestamp' => new DateTime()
        ];

        if (!isset($this->stateHistory[$sessionId])) {
            $this->stateHistory[$sessionId] = [];
        }
        if (!isset($this->stateHistory[$sessionId][$componentId])) {
            $this->stateHistory[$sessionId][$componentId] = [];
        }

        $this->stateHistory[$sessionId][$componentId][] = $stateChange;

        // Log as event too
        $this->logEvent('state_change', $sessionId, $componentId, [
            'diff' => $diff,
            'state_size' => strlen(json_encode($newState))
        ]);
    }

    /**
     * Log performance metric
     */
    public function logPerformance(string $operation, float $duration, array $context = []): void
    {
        if (!$this->enabled) {
            return;
        }

        $metric = [
            'id' => uniqid('perf_', true),
            'operation' => $operation,
            'duration' => $duration,
            'context' => $context,
            'timestamp' => new DateTime(),
            'memory_before' => $context['memory_before'] ?? null,
            'memory_after' => $context['memory_after'] ?? null
        ];

        $this->performanceMetrics[] = $metric;

        // Limit metrics size
        if (count($this->performanceMetrics) > $this->maxLogEntries) {
            array_shift($this->performanceMetrics);
        }
    }

    /**
     * Build component tree for visualization
     */
    public function buildComponentTree(string $sessionId): array
    {
        if (!$this->enabled) {
            return [];
        }

        $components = $this->componentManager->getSessionComponents($sessionId);
        $tree = [];

        foreach ($components as $componentId => $component) {
            $componentData = [
                'id' => $componentId,
                'class' => get_class($component),
                'state' => $component->getState(),
                'props' => $component->getProps(),
                'children' => [],
                'eventHandlers' => $component->getEventHandlers(),
                'sessionId' => $component->getSessionId()
            ];

            // Add children
            foreach ($component->getChildren() as $childId => $child) {
                $componentData['children'][] = [
                    'id' => $childId,
                    'class' => get_class($child),
                    'state' => $child->getState(),
                    'props' => $child->getProps()
                ];
            }

            $tree[$componentId] = $componentData;
        }

        $this->componentTree[$sessionId] = $tree;
        return $tree;
    }

    /**
     * Get event log entries
     */
    public function getEventLog(array $filters = []): array
    {
        if (!$this->enabled) {
            return [];
        }

        $log = $this->eventLog;

        // Apply filters
        if (!empty($filters['sessionId'])) {
            $log = array_filter($log, fn($event) => $event['sessionId'] === $filters['sessionId']);
        }

        if (!empty($filters['componentId'])) {
            $log = array_filter($log, fn($event) => $event['componentId'] === $filters['componentId']);
        }

        if (!empty($filters['type'])) {
            $log = array_filter($log, fn($event) => $event['type'] === $filters['type']);
        }

        if (!empty($filters['since'])) {
            $since = new DateTime($filters['since']);
            $log = array_filter($log, fn($event) => $event['timestamp'] >= $since);
        }

        // Sort by timestamp (newest first)
        usort($log, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        return array_values($log);
    }

    /**
     * Get state history for a component
     */
    public function getStateHistory(string $sessionId, string $componentId): array
    {
        if (!$this->enabled) {
            return [];
        }

        return $this->stateHistory[$sessionId][$componentId] ?? [];
    }

    /**
     * Get performance metrics
     */
    public function getPerformanceMetrics(array $filters = []): array
    {
        if (!$this->enabled) {
            return [];
        }

        $metrics = $this->performanceMetrics;

        // Apply filters
        if (!empty($filters['operation'])) {
            $metrics = array_filter($metrics, fn($metric) => $metric['operation'] === $filters['operation']);
        }

        if (!empty($filters['since'])) {
            $since = new DateTime($filters['since']);
            $metrics = array_filter($metrics, fn($metric) => $metric['timestamp'] >= $since);
        }

        // Sort by timestamp (newest first)
        usort($metrics, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        return array_values($metrics);
    }

    /**
     * Get component tree for a session
     */
    public function getComponentTree(string $sessionId): array
    {
        if (!$this->enabled) {
            return [];
        }

        return $this->componentTree[$sessionId] ?? $this->buildComponentTree($sessionId);
    }

    /**
     * Get debug console statistics
     */
    public function getStats(): array
    {
        return [
            'enabled' => $this->enabled,
            'event_log_size' => count($this->eventLog),
            'state_history_sessions' => count($this->stateHistory),
            'performance_metrics_count' => count($this->performanceMetrics),
            'component_trees' => count($this->componentTree),
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];
    }

    /**
     * Clear all debug data
     */
    public function clear(): void
    {
        $this->eventLog = [];
        $this->stateHistory = [];
        $this->performanceMetrics = [];
        $this->componentTree = [];
    }

    /**
     * Clear debug data for a specific session
     */
    public function clearSession(string $sessionId): void
    {
        // Remove session-specific data
        unset($this->stateHistory[$sessionId]);
        unset($this->componentTree[$sessionId]);

        // Remove session events from log
        $this->eventLog = array_filter($this->eventLog, fn($event) => $event['sessionId'] !== $sessionId);
        $this->eventLog = array_values($this->eventLog);
    }

    /**
     * Export debug data as JSON
     */
    public function exportData(string $sessionId = null): string
    {
        $data = [
            'stats' => $this->getStats(),
            'eventLog' => $this->getEventLog($sessionId ? ['sessionId' => $sessionId] : []),
            'performanceMetrics' => $this->getPerformanceMetrics(),
            'timestamp' => new DateTime()
        ];

        if ($sessionId) {
            $data['componentTree'] = $this->getComponentTree($sessionId);
            $data['stateHistory'] = $this->stateHistory[$sessionId] ?? [];
        } else {
            $data['componentTrees'] = $this->componentTree;
            $data['stateHistory'] = $this->stateHistory;
        }

        return json_encode($data, JSON_PRETTY_PRINT);
    }

    /**
     * Set maximum log entries
     */
    public function setMaxLogEntries(int $maxEntries): void
    {
        if ($maxEntries < 1) {
            throw new InvalidArgumentException('Max log entries must be at least 1');
        }

        $this->maxLogEntries = $maxEntries;

        // Trim existing logs if necessary
        if (count($this->eventLog) > $maxEntries) {
            $this->eventLog = array_slice($this->eventLog, -$maxEntries);
        }

        if (count($this->performanceMetrics) > $maxEntries) {
            $this->performanceMetrics = array_slice($this->performanceMetrics, -$maxEntries);
        }
    }
}