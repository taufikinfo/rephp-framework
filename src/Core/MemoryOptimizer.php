<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Memory optimization manager for large component trees
 */
class MemoryOptimizer
{
    private array $componentCache = [];
    private array $stateCache = [];
    private array $renderCache = [];
    private array $accessTimes = [];
    private array $memoryUsage = [];
    
    private int $maxCacheSize = 500;
    private int $maxStateSize = 1000;
    private int $maxRenderCacheSize = 100;
    private float $cacheEvictionThreshold = 0.8; // 80% of max size
    private int $maxIdleTime = 300; // 5 minutes
    
    /**
     * Optimize component memory usage
     */
    public function optimizeComponent(Component $component): Component
    {
        $componentId = $component->getId();
        $currentTime = time();
        
        // Track memory usage
        $this->trackMemoryUsage($componentId);
        
        // Update access time
        $this->accessTimes[$componentId] = $currentTime;
        
        // Check if component can be cached
        if ($this->shouldCacheComponent($component)) {
            $this->cacheComponent($component);
        }
        
        // Optimize component state
        $this->optimizeComponentState($component);
        
        // Clean up if needed
        if ($this->shouldCleanup()) {
            $this->performCleanup();
        }
        
        return $component;
    }
    
    /**
     * Optimize component state for memory efficiency
     */
    public function optimizeComponentState(Component $component): void
    {
        $state = $component->getState();
        $componentId = $component->getId();
        
        // Compress large state objects
        if ($this->getStateSize($state) > $this->maxStateSize) {
            $optimizedState = $this->compressState($state);
            $component->setState($optimizedState);
        }
        
        // Cache frequently accessed state
        if ($this->isFrequentlyAccessed($componentId)) {
            $this->cacheState($componentId, $state);
        }
    }
    
    /**
     * Get cached component if available
     */
    public function getCachedComponent(string $componentId): ?Component
    {
        if (isset($this->componentCache[$componentId])) {
            $this->accessTimes[$componentId] = time();
            return clone $this->componentCache[$componentId];
        }
        
        return null;
    }
    
    /**
     * Cache component render output
     */
    public function cacheRender(string $componentId, string $html, array $context = []): void
    {
        if (count($this->renderCache) >= $this->maxRenderCacheSize) {
            $this->evictOldestRenderCache();
        }
        
        $this->renderCache[$componentId] = [
            'html' => $html,
            'context' => $context,
            'timestamp' => time(),
            'size' => strlen($html)
        ];
    }
    
    /**
     * Get cached render output
     */
    public function getCachedRender(string $componentId, array $context = []): ?string
    {
        if (!isset($this->renderCache[$componentId])) {
            return null;
        }
        
        $cached = $this->renderCache[$componentId];
        
        // Check if context matches (simple comparison)
        if ($this->contextMatches($cached['context'], $context)) {
            $this->accessTimes[$componentId] = time();
            return $cached['html'];
        }
        
        return null;
    }
    
    /**
     * Compress state data to reduce memory usage
     */
    private function compressState(array $state): array
    {
        $compressed = [];
        
        foreach ($state as $key => $value) {
            if (is_array($value)) {
                // Recursively compress nested arrays
                $compressed[$key] = $this->compressState($value);
            } elseif (is_string($value) && strlen($value) > 1000) {
                // Compress large strings
                $compressed[$key] = [
                    '_compressed' => true,
                    '_data' => gzcompress($value, 6)
                ];
            } else {
                $compressed[$key] = $value;
            }
        }
        
        return $compressed;
    }
    
    /**
     * Decompress state data
     */
    public function decompressState(array $state): array
    {
        $decompressed = [];
        
        foreach ($state as $key => $value) {
            if (is_array($value)) {
                if (isset($value['_compressed']) && $value['_compressed'] === true) {
                    // Decompress compressed string
                    $decompressed[$key] = gzuncompress($value['_data']);
                } else {
                    // Recursively decompress nested arrays
                    $decompressed[$key] = $this->decompressState($value);
                }
            } else {
                $decompressed[$key] = $value;
            }
        }
        
        return $decompressed;
    }
    
    /**
     * Check if component should be cached
     */
    private function shouldCacheComponent(Component $component): bool
    {
        $componentId = $component->getId();
        
        // Don't cache if already cached
        if (isset($this->componentCache[$componentId])) {
            return false;
        }
        
        // Don't cache if cache is full
        if (count($this->componentCache) >= $this->maxCacheSize) {
            return false;
        }
        
        // Cache if component is frequently accessed
        return $this->isFrequentlyAccessed($componentId);
    }
    
    /**
     * Cache component
     */
    private function cacheComponent(Component $component): void
    {
        $componentId = $component->getId();
        
        // Clone component to avoid reference issues
        $this->componentCache[$componentId] = clone $component;
        $this->accessTimes[$componentId] = time();
    }
    
    /**
     * Cache component state
     */
    private function cacheState(string $componentId, array $state): void
    {
        $this->stateCache[$componentId] = [
            'state' => $state,
            'timestamp' => time(),
            'size' => $this->getStateSize($state)
        ];
    }
    
    /**
     * Get cached state
     */
    public function getCachedState(string $componentId): ?array
    {
        if (isset($this->stateCache[$componentId])) {
            $this->accessTimes[$componentId] = time();
            return $this->stateCache[$componentId]['state'];
        }
        
        return null;
    }
    
    /**
     * Check if component is frequently accessed
     */
    private function isFrequentlyAccessed(string $componentId): bool
    {
        // Simple heuristic: if accessed in the last minute, consider it frequent
        $lastAccess = $this->accessTimes[$componentId] ?? 0;
        return (time() - $lastAccess) < 60;
    }
    
    /**
     * Get state size in bytes
     */
    private function getStateSize(array $state): int
    {
        return strlen(serialize($state));
    }
    
    /**
     * Track memory usage for component
     */
    private function trackMemoryUsage(string $componentId): void
    {
        $this->memoryUsage[$componentId] = [
            'timestamp' => time(),
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];
    }
    
    /**
     * Check if cleanup should be performed
     */
    private function shouldCleanup(): bool
    {
        $totalCacheSize = count($this->componentCache) + count($this->stateCache) + count($this->renderCache);
        $maxTotalSize = $this->maxCacheSize + $this->maxStateSize + $this->maxRenderCacheSize;
        
        return ($totalCacheSize / $maxTotalSize) > $this->cacheEvictionThreshold;
    }
    
    /**
     * Perform memory cleanup
     */
    private function performCleanup(): void
    {
        $currentTime = time();
        
        // Clean up idle components
        $this->cleanupIdleComponents($currentTime);
        
        // Clean up old state cache
        $this->cleanupOldStateCache($currentTime);
        
        // Clean up old render cache
        $this->cleanupOldRenderCache($currentTime);
        
        // Force garbage collection if memory usage is high
        if (memory_get_usage(true) > (1024 * 1024 * 100)) { // 100MB
            gc_collect_cycles();
        }
    }
    
    /**
     * Clean up idle components
     */
    private function cleanupIdleComponents(int $currentTime): void
    {
        foreach ($this->accessTimes as $componentId => $lastAccess) {
            if (($currentTime - $lastAccess) > $this->maxIdleTime) {
                unset($this->componentCache[$componentId]);
                unset($this->stateCache[$componentId]);
                unset($this->renderCache[$componentId]);
                unset($this->accessTimes[$componentId]);
                unset($this->memoryUsage[$componentId]);
            }
        }
    }
    
    /**
     * Clean up old state cache
     */
    private function cleanupOldStateCache(int $currentTime): void
    {
        foreach ($this->stateCache as $componentId => $cached) {
            if (($currentTime - $cached['timestamp']) > $this->maxIdleTime) {
                unset($this->stateCache[$componentId]);
            }
        }
    }
    
    /**
     * Clean up old render cache
     */
    private function cleanupOldRenderCache(int $currentTime): void
    {
        foreach ($this->renderCache as $componentId => $cached) {
            if (($currentTime - $cached['timestamp']) > $this->maxIdleTime) {
                unset($this->renderCache[$componentId]);
            }
        }
    }
    
    /**
     * Evict oldest render cache entry
     */
    private function evictOldestRenderCache(): void
    {
        if (empty($this->renderCache)) {
            return;
        }
        
        $oldest = null;
        $oldestTime = PHP_INT_MAX;
        
        foreach ($this->renderCache as $componentId => $cached) {
            if ($cached['timestamp'] < $oldestTime) {
                $oldestTime = $cached['timestamp'];
                $oldest = $componentId;
            }
        }
        
        if ($oldest !== null) {
            unset($this->renderCache[$oldest]);
        }
    }
    
    /**
     * Check if contexts match
     */
    private function contextMatches(array $cached, array $current): bool
    {
        // Simple comparison - can be made more sophisticated
        return $cached === $current;
    }
    
    /**
     * Get memory optimization statistics
     */
    public function getStats(): array
    {
        $totalCacheSize = count($this->componentCache) + count($this->stateCache) + count($this->renderCache);
        $totalMemoryUsage = array_sum(array_column($this->memoryUsage, 'memory_usage'));
        
        return [
            'component_cache_size' => count($this->componentCache),
            'state_cache_size' => count($this->stateCache),
            'render_cache_size' => count($this->renderCache),
            'total_cache_size' => $totalCacheSize,
            'max_cache_size' => $this->maxCacheSize,
            'cache_utilization' => $totalCacheSize / ($this->maxCacheSize + $this->maxStateSize + $this->maxRenderCacheSize),
            'tracked_components' => count($this->accessTimes),
            'current_memory_usage' => memory_get_usage(true),
            'peak_memory_usage' => memory_get_peak_usage(true),
            'total_tracked_memory' => $totalMemoryUsage,
            'cleanup_threshold' => $this->cacheEvictionThreshold,
            'max_idle_time' => $this->maxIdleTime
        ];
    }
    
    /**
     * Configure optimization settings
     */
    public function configure(array $options): void
    {
        if (isset($options['max_cache_size'])) {
            $this->maxCacheSize = max(1, $options['max_cache_size']);
        }
        
        if (isset($options['max_state_size'])) {
            $this->maxStateSize = max(100, $options['max_state_size']);
        }
        
        if (isset($options['max_render_cache_size'])) {
            $this->maxRenderCacheSize = max(10, $options['max_render_cache_size']);
        }
        
        if (isset($options['cache_eviction_threshold'])) {
            $this->cacheEvictionThreshold = max(0.1, min(1.0, $options['cache_eviction_threshold']));
        }
        
        if (isset($options['max_idle_time'])) {
            $this->maxIdleTime = max(60, $options['max_idle_time']);
        }
    }
    
    /**
     * Clear all caches
     */
    public function clearAll(): void
    {
        $this->componentCache = [];
        $this->stateCache = [];
        $this->renderCache = [];
        $this->accessTimes = [];
        $this->memoryUsage = [];
        
        gc_collect_cycles();
    }
    
    /**
     * Get memory usage for specific component
     */
    public function getComponentMemoryUsage(string $componentId): ?array
    {
        return $this->memoryUsage[$componentId] ?? null;
    }
}