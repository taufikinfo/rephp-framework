<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * DOM update batcher for efficient batching and throttling of DOM updates
 */
class DOMUpdateBatcher
{
    private array $pendingUpdates = [];
    private array $updateQueue = [];
    private float $batchInterval = 16.67; // ~60fps in milliseconds
    private float $lastBatchTime = 0;
    private int $maxBatchSize = 50;
    private bool $isProcessing = false;
    private array $updatePriorities = [];
    private array $componentUpdateCounts = [];
    
    // Priority levels for different update types
    public const PRIORITY_CRITICAL = 1;
    public const PRIORITY_HIGH = 2;
    public const PRIORITY_NORMAL = 3;
    public const PRIORITY_LOW = 4;
    
    /**
     * Add DOM update to batch queue
     */
    public function addUpdate(string $componentId, array $update, int $priority = self::PRIORITY_NORMAL): void
    {
        $updateId = $this->generateUpdateId($componentId, $update);
        
        // Merge with existing update if possible
        if (isset($this->pendingUpdates[$componentId])) {
            $this->pendingUpdates[$componentId] = $this->mergeUpdates(
                $this->pendingUpdates[$componentId],
                $update
            );
        } else {
            $this->pendingUpdates[$componentId] = $update;
        }
        
        // Track update priority
        $this->updatePriorities[$componentId] = min(
            $this->updatePriorities[$componentId] ?? self::PRIORITY_LOW,
            $priority
        );
        
        // Track component update frequency
        $this->componentUpdateCounts[$componentId] = ($this->componentUpdateCounts[$componentId] ?? 0) + 1;
        
        // Schedule batch processing if not already scheduled
        $this->scheduleBatchProcessing();
    }
    
    /**
     * Process batched updates
     */
    public function processBatch(): array
    {
        if ($this->isProcessing || empty($this->pendingUpdates)) {
            return [];
        }
        
        $this->isProcessing = true;
        $currentTime = microtime(true) * 1000;
        
        try {
            // Sort updates by priority
            $sortedUpdates = $this->sortUpdatesByPriority();
            
            // Limit batch size to prevent overwhelming the client
            $batchUpdates = array_slice($sortedUpdates, 0, $this->maxBatchSize, true);
            
            // Create optimized update payload
            $updatePayload = $this->createUpdatePayload($batchUpdates);
            
            // Remove processed updates
            foreach (array_keys($batchUpdates) as $componentId) {
                unset($this->pendingUpdates[$componentId]);
                unset($this->updatePriorities[$componentId]);
            }
            
            $this->lastBatchTime = $currentTime;
            
            return $updatePayload;
            
        } finally {
            $this->isProcessing = false;
        }
    }
    
    /**
     * Check if batch should be processed now
     */
    public function shouldProcessBatch(): bool
    {
        if (empty($this->pendingUpdates) || $this->isProcessing) {
            return false;
        }
        
        $currentTime = microtime(true) * 1000;
        $timeSinceLastBatch = $currentTime - $this->lastBatchTime;
        
        // Process immediately if we have critical updates
        if ($this->hasCriticalUpdates()) {
            return true;
        }
        
        // Process if enough time has passed
        if ($timeSinceLastBatch >= $this->batchInterval) {
            return true;
        }
        
        // Process if we have too many pending updates
        if (count($this->pendingUpdates) >= $this->maxBatchSize) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Merge two updates for the same component
     */
    private function mergeUpdates(array $existingUpdate, array $newUpdate): array
    {
        $merged = $existingUpdate;
        
        // Merge different update types
        foreach ($newUpdate as $type => $data) {
            switch ($type) {
                case 'attributes':
                    $merged['attributes'] = array_merge(
                        $merged['attributes'] ?? [],
                        $data
                    );
                    break;
                    
                case 'properties':
                    $merged['properties'] = array_merge(
                        $merged['properties'] ?? [],
                        $data
                    );
                    break;
                    
                case 'classes':
                    // Merge class operations
                    if (isset($merged['classes'])) {
                        $merged['classes'] = $this->mergeClassOperations($merged['classes'], $data);
                    } else {
                        $merged['classes'] = $data;
                    }
                    break;
                    
                case 'styles':
                    $merged['styles'] = array_merge(
                        $merged['styles'] ?? [],
                        $data
                    );
                    break;
                    
                case 'html':
                case 'text':
                case 'value':
                    // These operations override previous ones
                    $merged[$type] = $data;
                    break;
                    
                default:
                    $merged[$type] = $data;
                    break;
            }
        }
        
        return $merged;
    }
    
    /**
     * Merge class operations (add/remove)
     */
    private function mergeClassOperations(array $existing, array $new): array
    {
        $merged = $existing;
        
        // Handle add operations
        if (isset($new['add'])) {
            $merged['add'] = array_unique(array_merge(
                $merged['add'] ?? [],
                $new['add']
            ));
        }
        
        // Handle remove operations
        if (isset($new['remove'])) {
            $merged['remove'] = array_unique(array_merge(
                $merged['remove'] ?? [],
                $new['remove']
            ));
        }
        
        // Remove conflicts (don't add and remove the same class)
        if (isset($merged['add']) && isset($merged['remove'])) {
            $conflicts = array_intersect($merged['add'], $merged['remove']);
            $merged['add'] = array_diff($merged['add'], $conflicts);
            $merged['remove'] = array_diff($merged['remove'], $conflicts);
        }
        
        return $merged;
    }
    
    /**
     * Sort updates by priority
     */
    private function sortUpdatesByPriority(): array
    {
        $updates = $this->pendingUpdates;
        
        uksort($updates, function($a, $b) {
            $priorityA = $this->updatePriorities[$a] ?? self::PRIORITY_NORMAL;
            $priorityB = $this->updatePriorities[$b] ?? self::PRIORITY_NORMAL;
            
            // Lower number = higher priority
            if ($priorityA !== $priorityB) {
                return $priorityA - $priorityB;
            }
            
            // Secondary sort by update frequency (more frequent = higher priority)
            $countA = $this->componentUpdateCounts[$a] ?? 0;
            $countB = $this->componentUpdateCounts[$b] ?? 0;
            
            return $countB - $countA;
        });
        
        return $updates;
    }
    
    /**
     * Create optimized update payload
     */
    private function createUpdatePayload(array $updates): array
    {
        $payload = [
            'type' => 'batch_dom_update',
            'timestamp' => microtime(true) * 1000,
            'updates' => [],
            'metadata' => [
                'batch_size' => count($updates),
                'has_critical' => $this->hasCriticalUpdates(),
                'processing_time' => 0
            ]
        ];
        
        $startTime = microtime(true);
        
        foreach ($updates as $componentId => $update) {
            $payload['updates'][] = [
                'component_id' => $componentId,
                'priority' => $this->updatePriorities[$componentId] ?? self::PRIORITY_NORMAL,
                'operations' => $this->optimizeUpdateOperations($update)
            ];
        }
        
        $payload['metadata']['processing_time'] = (microtime(true) - $startTime) * 1000;
        
        return $payload;
    }
    
    /**
     * Optimize update operations
     */
    private function optimizeUpdateOperations(array $update): array
    {
        $optimized = [];
        
        // Prioritize operations by impact
        $operationOrder = ['html', 'text', 'value', 'attributes', 'properties', 'classes', 'styles'];
        
        foreach ($operationOrder as $operation) {
            if (isset($update[$operation])) {
                $optimized[$operation] = $update[$operation];
            }
        }
        
        // Add any remaining operations
        foreach ($update as $operation => $data) {
            if (!isset($optimized[$operation])) {
                $optimized[$operation] = $data;
            }
        }
        
        return $optimized;
    }
    
    /**
     * Check if there are critical updates
     */
    private function hasCriticalUpdates(): bool
    {
        foreach ($this->updatePriorities as $priority) {
            if ($priority === self::PRIORITY_CRITICAL) {
                return true;
            }
        }
        return false;
    }
    
    /**
     * Schedule batch processing
     */
    private function scheduleBatchProcessing(): void
    {
        // In a real implementation, this would use a timer or event loop
        // For now, we'll just mark that processing should happen
    }
    
    /**
     * Generate unique update ID
     */
    private function generateUpdateId(string $componentId, array $update): string
    {
        return $componentId . '_' . hash('crc32', serialize($update));
    }
    
    /**
     * Set batch interval
     */
    public function setBatchInterval(float $intervalMs): void
    {
        $this->batchInterval = max(1, $intervalMs);
    }
    
    /**
     * Set maximum batch size
     */
    public function setMaxBatchSize(int $size): void
    {
        $this->maxBatchSize = max(1, $size);
    }
    
    /**
     * Get pending update count
     */
    public function getPendingUpdateCount(): int
    {
        return count($this->pendingUpdates);
    }
    
    /**
     * Get batch statistics
     */
    public function getStats(): array
    {
        $priorityCounts = array_count_values($this->updatePriorities);
        
        return [
            'pending_updates' => count($this->pendingUpdates),
            'batch_interval' => $this->batchInterval,
            'max_batch_size' => $this->maxBatchSize,
            'last_batch_time' => $this->lastBatchTime,
            'is_processing' => $this->isProcessing,
            'priority_distribution' => $priorityCounts,
            'component_update_counts' => $this->componentUpdateCounts,
            'has_critical_updates' => $this->hasCriticalUpdates()
        ];
    }
    
    /**
     * Clear all pending updates
     */
    public function clear(): void
    {
        $this->pendingUpdates = [];
        $this->updateQueue = [];
        $this->updatePriorities = [];
        $this->componentUpdateCounts = [];
        $this->isProcessing = false;
    }
    
    /**
     * Force process all pending updates immediately
     */
    public function flush(): array
    {
        $originalMaxBatchSize = $this->maxBatchSize;
        $this->maxBatchSize = count($this->pendingUpdates);
        
        try {
            return $this->processBatch();
        } finally {
            $this->maxBatchSize = $originalMaxBatchSize;
        }
    }
}