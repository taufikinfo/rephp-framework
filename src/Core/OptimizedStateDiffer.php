<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Optimized state diffing algorithm for efficient state synchronization
 */
class OptimizedStateDiffer
{
    private array $diffCache = [];
    private int $maxCacheSize = 1000;
    private array $cacheHits = [];
    
    /**
     * Calculate efficient diff between two states using optimized algorithms
     */
    public function diff(array $oldState, array $newState, array $options = []): array
    {
        $cacheKey = $this->generateCacheKey($oldState, $newState);
        
        // Check cache first
        if (isset($this->diffCache[$cacheKey])) {
            $this->cacheHits[$cacheKey] = ($this->cacheHits[$cacheKey] ?? 0) + 1;
            return $this->diffCache[$cacheKey];
        }
        
        $diff = $this->calculateDiff($oldState, $newState, $options);
        
        // Cache the result if cache isn't full
        if (count($this->diffCache) < $this->maxCacheSize) {
            $this->diffCache[$cacheKey] = $diff;
        }
        
        return $diff;
    }
    
    /**
     * Calculate diff using optimized algorithm
     */
    private function calculateDiff(array $oldState, array $newState, array $options): array
    {
        $diff = [
            'added' => [],
            'modified' => [],
            'removed' => [],
            'metadata' => [
                'total_changes' => 0,
                'change_types' => [],
                'deep_changes' => 0
            ]
        ];
        
        // Use array_diff_key for efficient key comparison
        $addedKeys = array_diff_key($newState, $oldState);
        $removedKeys = array_diff_key($oldState, $newState);
        $commonKeys = array_intersect_key($oldState, $newState);
        
        // Process added keys
        foreach ($addedKeys as $key => $value) {
            $diff['added'][$key] = $value;
            $diff['metadata']['total_changes']++;
            $diff['metadata']['change_types']['added'] = ($diff['metadata']['change_types']['added'] ?? 0) + 1;
        }
        
        // Process removed keys
        foreach ($removedKeys as $key => $value) {
            $diff['removed'][$key] = $value;
            $diff['metadata']['total_changes']++;
            $diff['metadata']['change_types']['removed'] = ($diff['metadata']['change_types']['removed'] ?? 0) + 1;
        }
        
        // Process potentially modified keys
        foreach ($commonKeys as $key => $newValue) {
            $oldValue = $oldState[$key];
            
            if ($this->valuesAreDifferent($oldValue, $newValue)) {
                $diff['modified'][$key] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
                
                // Check if this is a deep change (nested array/object)
                if (is_array($oldValue) && is_array($newValue)) {
                    $diff['metadata']['deep_changes']++;
                }
                
                $diff['metadata']['total_changes']++;
                $diff['metadata']['change_types']['modified'] = ($diff['metadata']['change_types']['modified'] ?? 0) + 1;
            }
        }
        
        return $diff;
    }
    
    /**
     * Optimized value comparison
     */
    private function valuesAreDifferent($oldValue, $newValue): bool
    {
        // Fast path for identical values
        if ($oldValue === $newValue) {
            return false;
        }
        
        // Handle arrays with deep comparison
        if (is_array($oldValue) && is_array($newValue)) {
            return $this->arraysAreDifferent($oldValue, $newValue);
        }
        
        // Handle objects
        if (is_object($oldValue) && is_object($newValue)) {
            return $this->objectsAreDifferent($oldValue, $newValue);
        }
        
        // Different types or values
        return true;
    }
    
    /**
     * Optimized array comparison
     */
    private function arraysAreDifferent(array $oldArray, array $newArray): bool
    {
        // Quick size check
        if (count($oldArray) !== count($newArray)) {
            return true;
        }
        
        // Quick key comparison
        if (array_keys($oldArray) !== array_keys($newArray)) {
            return true;
        }
        
        // Deep value comparison
        foreach ($oldArray as $key => $oldValue) {
            if ($this->valuesAreDifferent($oldValue, $newArray[$key])) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Optimized object comparison
     */
    private function objectsAreDifferent(object $oldObject, object $newObject): bool
    {
        // Different classes
        if (get_class($oldObject) !== get_class($newObject)) {
            return true;
        }
        
        // Convert to arrays for comparison
        $oldArray = (array) $oldObject;
        $newArray = (array) $newObject;
        
        return $this->arraysAreDifferent($oldArray, $newArray);
    }
    
    /**
     * Generate cache key for diff
     */
    private function generateCacheKey(array $oldState, array $newState): string
    {
        // Use fast hash for cache key
        return hash('xxh3', serialize($oldState) . '|' . serialize($newState));
    }
    
    /**
     * Create minimal diff containing only essential changes
     */
    public function createMinimalDiff(array $oldState, array $newState): array
    {
        $diff = $this->diff($oldState, $newState);
        
        // Remove metadata for minimal payload
        unset($diff['metadata']);
        
        // Remove empty sections
        $diff = array_filter($diff, fn($section) => !empty($section));
        
        return $diff;
    }
    
    /**
     * Apply diff to state
     */
    public function applyDiff(array $baseState, array $diff): array
    {
        $result = $baseState;
        
        // Apply additions
        if (isset($diff['added'])) {
            foreach ($diff['added'] as $key => $value) {
                $result[$key] = $value;
            }
        }
        
        // Apply modifications
        if (isset($diff['modified'])) {
            foreach ($diff['modified'] as $key => $change) {
                $result[$key] = $change['new'];
            }
        }
        
        // Apply removals
        if (isset($diff['removed'])) {
            foreach ($diff['removed'] as $key => $value) {
                unset($result[$key]);
            }
        }
        
        return $result;
    }
    
    /**
     * Get cache statistics
     */
    public function getCacheStats(): array
    {
        return [
            'cache_size' => count($this->diffCache),
            'max_cache_size' => $this->maxCacheSize,
            'cache_hits' => array_sum($this->cacheHits),
            'cache_entries' => count($this->cacheHits),
            'hit_rate' => count($this->cacheHits) > 0 ? array_sum($this->cacheHits) / count($this->cacheHits) : 0
        ];
    }
    
    /**
     * Clear diff cache
     */
    public function clearCache(): void
    {
        $this->diffCache = [];
        $this->cacheHits = [];
    }
    
    /**
     * Set maximum cache size
     */
    public function setMaxCacheSize(int $size): void
    {
        $this->maxCacheSize = max(1, $size);
        
        // Trim cache if it's too large
        if (count($this->diffCache) > $this->maxCacheSize) {
            $this->diffCache = array_slice($this->diffCache, -$this->maxCacheSize, null, true);
        }
    }
}