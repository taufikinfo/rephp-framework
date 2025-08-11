<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Connection pool manager for handling concurrent WebSocket connections
 */
class ConnectionPool
{
    private LoopInterface $loop;
    private array $pools = [];
    private array $poolStats = [];
    private int $maxConnectionsPerPool;
    private int $maxPools;
    private int $currentPoolIndex = 0;
    private ?TimerInterface $cleanupTimer = null;
    private ?TimerInterface $balancingTimer = null;
    private array $config;

    public function __construct(
        LoopInterface $loop,
        int $maxConnectionsPerPool = 250,
        int $maxPools = 4,
        array $config = []
    ) {
        $this->loop = $loop;
        $this->maxConnectionsPerPool = $maxConnectionsPerPool;
        $this->maxPools = $maxPools;
        $this->config = array_merge([
            'cleanup_interval' => 30, // seconds
            'balancing_interval' => 5, // seconds
            'idle_timeout' => 300, // seconds
            'max_memory_per_pool' => 128 * 1024 * 1024, // 128MB
            'enable_auto_scaling' => true,
            'scale_up_threshold' => 0.8, // 80% capacity
            'scale_down_threshold' => 0.3, // 30% capacity
        ], $config);

        $this->initializePools();
        $this->startMaintenanceTasks();
    }

    /**
     * Initialize connection pools
     */
    private function initializePools(): void
    {
        // Start with one pool
        $this->createPool(0);
    }

    /**
     * Create a new connection pool
     */
    private function createPool(int $poolId): void
    {
        if (isset($this->pools[$poolId])) {
            throw new InvalidArgumentException("Pool $poolId already exists");
        }

        $this->pools[$poolId] = [
            'connections' => [],
            'created_at' => time(),
            'last_activity' => time(),
            'memory_usage' => 0,
            'message_count' => 0,
            'error_count' => 0,
        ];

        $this->poolStats[$poolId] = [
            'peak_connections' => 0,
            'total_connections' => 0,
            'total_messages' => 0,
            'total_errors' => 0,
            'uptime' => 0,
        ];
    }

    /**
     * Add a connection to the pool
     */
    public function addConnection(WebSocketConnection $connection): int
    {
        $poolId = $this->selectOptimalPool();
        
        if (!isset($this->pools[$poolId])) {
            $this->createPool($poolId);
        }

        $connectionId = $connection->getClientId();
        $this->pools[$poolId]['connections'][$connectionId] = $connection;
        $this->pools[$poolId]['last_activity'] = time();
        
        // Update statistics
        $this->poolStats[$poolId]['total_connections']++;
        $currentCount = count($this->pools[$poolId]['connections']);
        if ($currentCount > $this->poolStats[$poolId]['peak_connections']) {
            $this->poolStats[$poolId]['peak_connections'] = $currentCount;
        }

        // Check if we need to scale up
        if ($this->config['enable_auto_scaling']) {
            $this->checkScaleUp();
        }

        return $poolId;
    }

    /**
     * Remove a connection from the pool
     */
    public function removeConnection(string $connectionId): bool
    {
        foreach ($this->pools as $poolId => &$pool) {
            if (isset($pool['connections'][$connectionId])) {
                unset($pool['connections'][$connectionId]);
                $pool['last_activity'] = time();
                
                // Check if we need to scale down
                if ($this->config['enable_auto_scaling']) {
                    $this->checkScaleDown();
                }
                
                return true;
            }
        }
        
        return false;
    }

    /**
     * Get a connection by ID
     */
    public function getConnection(string $connectionId): ?WebSocketConnection
    {
        foreach ($this->pools as $pool) {
            if (isset($pool['connections'][$connectionId])) {
                return $pool['connections'][$connectionId];
            }
        }
        
        return null;
    }

    /**
     * Select the optimal pool for a new connection
     */
    private function selectOptimalPool(): int
    {
        // Find the pool with the least connections that's not at capacity
        $bestPool = null;
        $minConnections = PHP_INT_MAX;
        
        foreach ($this->pools as $poolId => $pool) {
            $connectionCount = count($pool['connections']);
            
            if ($connectionCount < $this->maxConnectionsPerPool && $connectionCount < $minConnections) {
                $bestPool = $poolId;
                $minConnections = $connectionCount;
            }
        }

        // If all pools are at capacity, create a new one if possible
        if ($bestPool === null && count($this->pools) < $this->maxPools) {
            $newPoolId = count($this->pools);
            $this->createPool($newPoolId);
            return $newPoolId;
        }

        // If we can't create a new pool, use round-robin on existing pools
        if ($bestPool === null) {
            $this->currentPoolIndex = ($this->currentPoolIndex + 1) % count($this->pools);
            return $this->currentPoolIndex;
        }

        return $bestPool;
    }

    /**
     * Check if we need to scale up (create more pools)
     */
    private function checkScaleUp(): void
    {
        if (count($this->pools) >= $this->maxPools) {
            return;
        }

        $totalConnections = $this->getTotalConnections();
        $totalCapacity = count($this->pools) * $this->maxConnectionsPerPool;
        $utilizationRatio = $totalConnections / $totalCapacity;

        if ($utilizationRatio > $this->config['scale_up_threshold']) {
            $newPoolId = count($this->pools);
            $this->createPool($newPoolId);
        }
    }

    /**
     * Check if we need to scale down (remove empty pools)
     */
    private function checkScaleDown(): void
    {
        if (count($this->pools) <= 1) {
            return;
        }

        $totalConnections = $this->getTotalConnections();
        $totalCapacity = count($this->pools) * $this->maxConnectionsPerPool;
        $utilizationRatio = $totalConnections / $totalCapacity;

        if ($utilizationRatio < $this->config['scale_down_threshold']) {
            // Find empty pools to remove
            foreach ($this->pools as $poolId => $pool) {
                if (empty($pool['connections']) && count($this->pools) > 1) {
                    unset($this->pools[$poolId]);
                    unset($this->poolStats[$poolId]);
                    break; // Remove one pool at a time
                }
            }
        }
    }

    /**
     * Get total number of connections across all pools
     */
    public function getTotalConnections(): int
    {
        $total = 0;
        foreach ($this->pools as $pool) {
            $total += count($pool['connections']);
        }
        return $total;
    }

    /**
     * Get connections by session ID
     */
    public function getConnectionsBySession(string $sessionId): array
    {
        $connections = [];
        
        foreach ($this->pools as $pool) {
            foreach ($pool['connections'] as $connection) {
                if ($connection->getSessionId() === $sessionId) {
                    $connections[] = $connection;
                }
            }
        }
        
        return $connections;
    }

    /**
     * Broadcast message to all connections
     */
    public function broadcast(string $message, array $sessionIds = []): void
    {
        foreach ($this->pools as $poolId => $pool) {
            foreach ($pool['connections'] as $connection) {
                if (empty($sessionIds) || in_array($connection->getSessionId(), $sessionIds)) {
                    try {
                        $connection->send($message);
                        $this->pools[$poolId]['message_count']++;
                        $this->poolStats[$poolId]['total_messages']++;
                    } catch (\Throwable $e) {
                        $this->pools[$poolId]['error_count']++;
                        $this->poolStats[$poolId]['total_errors']++;
                    }
                }
            }
        }
    }

    /**
     * Send message to specific session
     */
    public function sendToSession(string $sessionId, string $message): void
    {
        $connections = $this->getConnectionsBySession($sessionId);
        
        foreach ($connections as $connection) {
            try {
                $connection->send($message);
                // Find the pool this connection belongs to and update stats
                foreach ($this->pools as $poolId => $pool) {
                    if (isset($pool['connections'][$connection->getClientId()])) {
                        $this->pools[$poolId]['message_count']++;
                        $this->poolStats[$poolId]['total_messages']++;
                        break;
                    }
                }
            } catch (\Throwable $e) {
                // Update error stats
                foreach ($this->pools as $poolId => $pool) {
                    if (isset($pool['connections'][$connection->getClientId()])) {
                        $this->pools[$poolId]['error_count']++;
                        $this->poolStats[$poolId]['total_errors']++;
                        break;
                    }
                }
            }
        }
    }

    /**
     * Start maintenance tasks
     */
    private function startMaintenanceTasks(): void
    {
        // Cleanup timer for removing idle connections
        $this->cleanupTimer = $this->loop->addPeriodicTimer(
            $this->config['cleanup_interval'],
            [$this, 'cleanupIdleConnections']
        );

        // Load balancing timer
        $this->balancingTimer = $this->loop->addPeriodicTimer(
            $this->config['balancing_interval'],
            [$this, 'rebalanceConnections']
        );
    }

    /**
     * Cleanup idle connections
     */
    public function cleanupIdleConnections(): void
    {
        $currentTime = time();
        $idleTimeout = $this->config['idle_timeout'];

        foreach ($this->pools as $poolId => &$pool) {
            foreach ($pool['connections'] as $connectionId => $connection) {
                if ($currentTime - $connection->getLastActivity() > $idleTimeout) {
                    $connection->close(1000, 'Idle timeout');
                    unset($pool['connections'][$connectionId]);
                }
            }
        }
    }

    /**
     * Rebalance connections across pools
     */
    public function rebalanceConnections(): void
    {
        if (count($this->pools) <= 1) {
            return;
        }

        // Find the most loaded and least loaded pools
        $poolLoads = [];
        foreach ($this->pools as $poolId => $pool) {
            $poolLoads[$poolId] = count($pool['connections']);
        }

        $maxLoad = max($poolLoads);
        $minLoad = min($poolLoads);
        $maxPoolId = array_search($maxLoad, $poolLoads);
        $minPoolId = array_search($minLoad, $poolLoads);

        // If the difference is significant, move some connections
        if ($maxLoad - $minLoad > 10 && $maxLoad > $this->maxConnectionsPerPool * 0.7) {
            $connectionsToMove = min(5, intval(($maxLoad - $minLoad) / 2));
            $this->moveConnections($maxPoolId, $minPoolId, $connectionsToMove);
        }
    }

    /**
     * Move connections between pools
     */
    private function moveConnections(int $fromPoolId, int $toPoolId, int $count): void
    {
        if (!isset($this->pools[$fromPoolId]) || !isset($this->pools[$toPoolId])) {
            return;
        }

        $moved = 0;
        foreach ($this->pools[$fromPoolId]['connections'] as $connectionId => $connection) {
            if ($moved >= $count) {
                break;
            }

            // Move the connection
            $this->pools[$toPoolId]['connections'][$connectionId] = $connection;
            unset($this->pools[$fromPoolId]['connections'][$connectionId]);
            $moved++;
        }
    }

    /**
     * Get pool statistics
     */
    public function getPoolStats(): array
    {
        $stats = [];
        
        foreach ($this->pools as $poolId => $pool) {
            $currentTime = time();
            $this->poolStats[$poolId]['uptime'] = $currentTime - $pool['created_at'];
            
            $stats[$poolId] = [
                'current_connections' => count($pool['connections']),
                'max_connections' => $this->maxConnectionsPerPool,
                'utilization' => count($pool['connections']) / $this->maxConnectionsPerPool,
                'memory_usage' => $pool['memory_usage'],
                'message_count' => $pool['message_count'],
                'error_count' => $pool['error_count'],
                'last_activity' => $pool['last_activity'],
                'idle_time' => $currentTime - $pool['last_activity'],
                'stats' => $this->poolStats[$poolId],
            ];
        }
        
        return $stats;
    }

    /**
     * Get overall statistics
     */
    public function getOverallStats(): array
    {
        $totalConnections = 0;
        $totalMessages = 0;
        $totalErrors = 0;
        $totalMemory = 0;
        $avgUtilization = 0;

        foreach ($this->pools as $poolId => $pool) {
            $totalConnections += count($pool['connections']);
            $totalMessages += $pool['message_count'];
            $totalErrors += $pool['error_count'];
            $totalMemory += $pool['memory_usage'];
            $avgUtilization += count($pool['connections']) / $this->maxConnectionsPerPool;
        }

        $poolCount = count($this->pools);
        $avgUtilization = $poolCount > 0 ? $avgUtilization / $poolCount : 0;

        return [
            'total_pools' => $poolCount,
            'max_pools' => $this->maxPools,
            'total_connections' => $totalConnections,
            'max_total_connections' => $poolCount * $this->maxConnectionsPerPool,
            'overall_utilization' => $totalConnections / ($poolCount * $this->maxConnectionsPerPool),
            'average_pool_utilization' => $avgUtilization,
            'total_messages' => $totalMessages,
            'total_errors' => $totalErrors,
            'error_rate' => $totalMessages > 0 ? $totalErrors / $totalMessages : 0,
            'total_memory_usage' => $totalMemory,
            'system_memory_usage' => memory_get_usage(true),
            'system_peak_memory' => memory_get_peak_usage(true),
        ];
    }

    /**
     * Close all connections and stop the pool
     */
    public function shutdown(): void
    {
        // Cancel timers
        if ($this->cleanupTimer) {
            $this->loop->cancelTimer($this->cleanupTimer);
        }
        if ($this->balancingTimer) {
            $this->loop->cancelTimer($this->balancingTimer);
        }

        // Close all connections
        foreach ($this->pools as $pool) {
            foreach ($pool['connections'] as $connection) {
                $connection->close(1001, 'Server shutdown');
            }
        }

        // Clear pools
        $this->pools = [];
        $this->poolStats = [];
    }

    /**
     * Get configuration
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Update configuration
     */
    public function updateConfig(array $config): void
    {
        $this->config = array_merge($this->config, $config);
    }
}