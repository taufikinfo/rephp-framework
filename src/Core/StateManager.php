<?php

declare(strict_types=1);

namespace Rephp\Core;

use DateTime;
use InvalidArgumentException;

/**
 * Manages server-side state persistence with session-based storage
 */
class StateManager implements StateManagerInterface
{
    /**
     * Session-based state storage
     * Structure: [sessionId => [componentId => ComponentState]]
     */
    private array $sessionStates = [];

    /**
     * State change subscribers
     * Structure: [sessionId => [callable]]
     */
    private array $subscribers = [];

    /**
     * State version tracking for conflict resolution
     * Structure: [sessionId => [componentId => version]]
     */
    private array $stateVersions = [];

    /**
     * Optimized state differ for efficient state comparisons
     */
    private OptimizedStateDiffer $stateDiffer;

    /**
     * DOM update batcher for efficient DOM updates
     */
    private DOMUpdateBatcher $domBatcher;

    /**
     * Memory optimizer for large component trees
     */
    private MemoryOptimizer $memoryOptimizer;

    public function __construct(
        ?OptimizedStateDiffer $stateDiffer = null,
        ?DOMUpdateBatcher $domBatcher = null,
        ?MemoryOptimizer $memoryOptimizer = null
    ) {
        $this->stateDiffer = $stateDiffer ?? new OptimizedStateDiffer();
        $this->domBatcher = $domBatcher ?? new DOMUpdateBatcher();
        $this->memoryOptimizer = $memoryOptimizer ?? new MemoryOptimizer();
    }

    /**
     * Get component state for a session
     */
    public function getState(string $sessionId, string $componentId): array
    {
        if (!$this->hasState($sessionId, $componentId)) {
            return [];
        }

        $componentState = $this->sessionStates[$sessionId][$componentId];
        return $componentState->getData();
    }

    /**
     * Set component state for a session
     */
    public function setState(string $sessionId, string $componentId, array $state): void
    {
        if (empty($sessionId) || empty($componentId)) {
            throw new InvalidArgumentException('Session ID and Component ID cannot be empty');
        }

        // Initialize session if it doesn't exist
        if (!isset($this->sessionStates[$sessionId])) {
            $this->sessionStates[$sessionId] = [];
            $this->stateVersions[$sessionId] = [];
        }

        // Get old state for diffing
        $oldState = $this->hasState($sessionId, $componentId) 
            ? $this->getState($sessionId, $componentId) 
            : [];

        // Create or update component state
        $version = $this->getNextVersion($sessionId, $componentId);
        $componentState = new ComponentState($componentId, $sessionId, $state, $version);
        
        $this->sessionStates[$sessionId][$componentId] = $componentState;
        $this->stateVersions[$sessionId][$componentId] = $version;

        // Notify subscribers of state changes with optimized diffing
        $this->notifyStateChange($sessionId, $componentId, $oldState, $state);
    }

    /**
     * Subscribe to state changes for a session
     */
    public function subscribeToChanges(string $sessionId, callable $callback): void
    {
        if (empty($sessionId)) {
            throw new InvalidArgumentException('Session ID cannot be empty');
        }

        if (!isset($this->subscribers[$sessionId])) {
            $this->subscribers[$sessionId] = [];
        }

        $this->subscribers[$sessionId][] = $callback;
    }

    /**
     * Calculate the difference between two states using optimized algorithm
     */
    public function diffState(array $oldState, array $newState): array
    {
        return $this->stateDiffer->diff($oldState, $newState);
    }

    /**
     * Get all state for a session
     */
    public function getSessionState(string $sessionId): array
    {
        if (!isset($this->sessionStates[$sessionId])) {
            return [];
        }

        $sessionState = [];
        foreach ($this->sessionStates[$sessionId] as $componentId => $componentState) {
            $sessionState[$componentId] = $componentState->getData();
        }

        return $sessionState;
    }

    /**
     * Clear state for a session
     */
    public function clearSessionState(string $sessionId): void
    {
        unset($this->sessionStates[$sessionId]);
        unset($this->subscribers[$sessionId]);
        unset($this->stateVersions[$sessionId]);
    }

    /**
     * Check if state exists for a component
     */
    public function hasState(string $sessionId, string $componentId): bool
    {
        return isset($this->sessionStates[$sessionId][$componentId]);
    }

    /**
     * Get the current version of a component's state
     */
    public function getStateVersion(string $sessionId, string $componentId): int
    {
        return $this->stateVersions[$sessionId][$componentId] ?? 0;
    }

    /**
     * Get all component states for a session (including metadata)
     */
    public function getSessionComponentStates(string $sessionId): array
    {
        return $this->sessionStates[$sessionId] ?? [];
    }

    /**
     * Serialize session state for persistence
     */
    public function serializeSessionState(string $sessionId): string
    {
        if (!isset($this->sessionStates[$sessionId])) {
            return json_encode([]);
        }

        $serializedData = [];
        foreach ($this->sessionStates[$sessionId] as $componentId => $componentState) {
            $serializedData[$componentId] = $componentState->toArray();
        }

        return json_encode($serializedData);
    }

    /**
     * Deserialize session state from persistence
     */
    public function deserializeSessionState(string $sessionId, string $serializedData): void
    {
        $data = json_decode($serializedData, true);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Invalid serialized state data');
        }

        $this->sessionStates[$sessionId] = [];
        $this->stateVersions[$sessionId] = [];

        foreach ($data as $componentId => $stateData) {
            $componentState = ComponentState::fromArray($stateData);
            $this->sessionStates[$sessionId][$componentId] = $componentState;
            $this->stateVersions[$sessionId][$componentId] = $componentState->getVersion();
        }
    }

    /**
     * Get statistics about the state manager
     */
    public function getStats(): array
    {
        $totalComponents = 0;
        $sessionStats = [];

        foreach ($this->sessionStates as $sessionId => $components) {
            $componentCount = count($components);
            $totalComponents += $componentCount;
            $sessionStats[$sessionId] = [
                'components' => $componentCount,
                'subscribers' => count($this->subscribers[$sessionId] ?? [])
            ];
        }

        return [
            'total_sessions' => count($this->sessionStates),
            'total_components' => $totalComponents,
            'session_stats' => $sessionStats
        ];
    }

    /**
     * Get the next version number for a component
     */
    private function getNextVersion(string $sessionId, string $componentId): int
    {
        $currentVersion = $this->stateVersions[$sessionId][$componentId] ?? 0;
        return $currentVersion + 1;
    }

    /**
     * Get backup state for a session
     */
    public function getBackupState(string $sessionId): ?array
    {
        // For now, return null - backup functionality would be implemented
        // with persistent storage like Redis or database
        return null;
    }

    /**
     * Restore state from backup
     */
    public function restoreState(string $sessionId, array $backupState): void
    {
        // Restore state from backup
        $this->sessionStates[$sessionId] = [];
        $this->stateVersions[$sessionId] = [];

        foreach ($backupState as $componentId => $stateData) {
            if (is_array($stateData)) {
                $this->setState($sessionId, $componentId, $stateData);
            }
        }
    }

    /**
     * Reset session to initial state
     */
    public function resetToInitialState(string $sessionId): void
    {
        // Clear all state for the session
        $this->clearSessionState($sessionId);
    }

    /**
     * Clear all state for a session
     */
    public function clearSession(string $sessionId): void
    {
        $this->clearSessionState($sessionId);
    }

    /**
     * Notify subscribers of state changes with optimized processing
     */
    private function notifyStateChange(string $sessionId, string $componentId, array $oldState, array $newState): void
    {
        if (!isset($this->subscribers[$sessionId])) {
            return;
        }

        // Use optimized differ for efficient state comparison
        $diff = $this->stateDiffer->diff($oldState, $newState);
        
        // Only notify if there are actual changes
        if (!empty($diff['added']) || !empty($diff['modified']) || !empty($diff['removed'])) {
            // Create DOM update for batching
            $domUpdate = $this->createDOMUpdateFromDiff($componentId, $diff);
            if (!empty($domUpdate)) {
                $this->domBatcher->addUpdate($componentId, $domUpdate);
            }
            
            foreach ($this->subscribers[$sessionId] as $callback) {
                try {
                    $callback($componentId, $oldState, $newState, $diff);
                } catch (\Throwable $e) {
                    // Log error but don't stop other notifications
                    error_log("State change notification error: " . $e->getMessage());
                }
            }
        }
    }

    /**
     * Create DOM update from state diff
     */
    private function createDOMUpdateFromDiff(string $componentId, array $diff): array
    {
        $domUpdate = [];
        
        // Convert state changes to DOM operations
        if (!empty($diff['added']) || !empty($diff['modified'])) {
            $domUpdate['attributes'] = [];
            $domUpdate['properties'] = [];
            
            // Process added values
            foreach ($diff['added'] ?? [] as $key => $value) {
                if (is_scalar($value)) {
                    $domUpdate['attributes']["data-{$key}"] = (string) $value;
                }
            }
            
            // Process modified values
            foreach ($diff['modified'] ?? [] as $key => $change) {
                if (is_scalar($change['new'])) {
                    $domUpdate['attributes']["data-{$key}"] = (string) $change['new'];
                }
            }
        }
        
        return $domUpdate;
    }

    /**
     * Process batched DOM updates
     */
    public function processBatchedUpdates(): array
    {
        if ($this->domBatcher->shouldProcessBatch()) {
            return $this->domBatcher->processBatch();
        }
        
        return [];
    }

    /**
     * Get optimization statistics
     */
    public function getOptimizationStats(): array
    {
        return [
            'state_differ' => $this->stateDiffer->getCacheStats(),
            'dom_batcher' => $this->domBatcher->getStats(),
            'memory_optimizer' => $this->memoryOptimizer->getStats()
        ];
    }
}