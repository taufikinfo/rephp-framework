<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use InvalidArgumentException;

/**
 * Load balancer for distributing connections across multiple server instances
 */
class LoadBalancer
{
    private LoopInterface $loop;
    private array $servers = [];
    private array $serverStats = [];
    private string $algorithm;
    private int $currentServerIndex = 0;
    private ?TimerInterface $healthCheckTimer = null;
    private array $config;
    private array $callbacks = [];

    public const ALGORITHM_ROUND_ROBIN = 'round_robin';
    public const ALGORITHM_LEAST_CONNECTIONS = 'least_connections';
    public const ALGORITHM_WEIGHTED_ROUND_ROBIN = 'weighted_round_robin';
    public const ALGORITHM_RESOURCE_BASED = 'resource_based';

    public function __construct(
        LoopInterface $loop,
        string $algorithm = self::ALGORITHM_LEAST_CONNECTIONS,
        array $config = []
    ) {
        $this->loop = $loop;
        $this->algorithm = $algorithm;
        $this->config = array_merge([
            'health_check_interval' => 30, // seconds
            'max_response_time' => 5000, // milliseconds
            'max_error_rate' => 0.1, // 10%
            'min_healthy_servers' => 1,
            'failover_enabled' => true,
            'sticky_sessions' => false,
        ], $config);

        $this->startHealthChecks();
    }

    /**
     * Add a server to the load balancer
     */
    public function addServer(
        string $serverId,
        string $host,
        int $port,
        int $weight = 1,
        array $metadata = []
    ): void {
        if (isset($this->servers[$serverId])) {
            throw new InvalidArgumentException("Server $serverId already exists");
        }

        $this->servers[$serverId] = [
            'id' => $serverId,
            'host' => $host,
            'port' => $port,
            'weight' => $weight,
            'metadata' => $metadata,
            'status' => 'healthy',
            'added_at' => time(),
            'last_health_check' => 0,
        ];

        $this->serverStats[$serverId] = [
            'connections' => 0,
            'total_requests' => 0,
            'total_errors' => 0,
            'response_times' => [],
            'last_response_time' => 0,
            'average_response_time' => 0,
            'error_rate' => 0,
            'uptime' => 0,
            'cpu_usage' => 0,
            'memory_usage' => 0,
        ];
    }

    /**
     * Remove a server from the load balancer
     */
    public function removeServer(string $serverId): bool
    {
        if (!isset($this->servers[$serverId])) {
            return false;
        }

        unset($this->servers[$serverId]);
        unset($this->serverStats[$serverId]);
        
        $this->triggerCallbacks('server_removed', ['server_id' => $serverId]);
        return true;
    }

    /**
     * Get the next server based on the load balancing algorithm
     */
    public function getNextServer(array $context = []): ?array
    {
        $healthyServers = $this->getHealthyServers();
        
        if (empty($healthyServers)) {
            return null;
        }

        switch ($this->algorithm) {
            case self::ALGORITHM_ROUND_ROBIN:
                return $this->getRoundRobinServer($healthyServers);
                
            case self::ALGORITHM_LEAST_CONNECTIONS:
                return $this->getLeastConnectionsServer($healthyServers);
                
            case self::ALGORITHM_WEIGHTED_ROUND_ROBIN:
                return $this->getWeightedRoundRobinServer($healthyServers);
                
            case self::ALGORITHM_RESOURCE_BASED:
                return $this->getResourceBasedServer($healthyServers);
                
            default:
                return $this->getLeastConnectionsServer($healthyServers);
        }
    }

    /**
     * Get server using round-robin algorithm
     */
    private function getRoundRobinServer(array $servers): array
    {
        $serverIds = array_keys($servers);
        $serverId = $serverIds[$this->currentServerIndex % count($serverIds)];
        $this->currentServerIndex++;
        
        return $servers[$serverId];
    }

    /**
     * Get server with least connections
     */
    private function getLeastConnectionsServer(array $servers): array
    {
        $minConnections = PHP_INT_MAX;
        $selectedServer = null;
        
        foreach ($servers as $serverId => $server) {
            $connections = $this->serverStats[$serverId]['connections'];
            if ($connections < $minConnections) {
                $minConnections = $connections;
                $selectedServer = $server;
            }
        }
        
        return $selectedServer;
    }

    /**
     * Get server using weighted round-robin algorithm
     */
    private function getWeightedRoundRobinServer(array $servers): array
    {
        static $weightedList = [];
        static $currentIndex = 0;
        
        // Rebuild weighted list if servers changed
        if (empty($weightedList) || count($weightedList) !== array_sum(array_column($servers, 'weight'))) {
            $weightedList = [];
            foreach ($servers as $serverId => $server) {
                for ($i = 0; $i < $server['weight']; $i++) {
                    $weightedList[] = $serverId;
                }
            }
            shuffle($weightedList); // Randomize to avoid patterns
        }
        
        if (empty($weightedList)) {
            return reset($servers);
        }
        
        $serverId = $weightedList[$currentIndex % count($weightedList)];
        $currentIndex++;
        
        return $servers[$serverId];
    }

    /**
     * Get server based on resource usage
     */
    private function getResourceBasedServer(array $servers): array
    {
        $bestScore = PHP_FLOAT_MAX;
        $selectedServer = null;
        
        foreach ($servers as $serverId => $server) {
            $stats = $this->serverStats[$serverId];
            
            // Calculate composite score based on multiple factors
            $connectionScore = $stats['connections'] / 100; // Normalize connections
            $responseTimeScore = $stats['average_response_time'] / 1000; // Normalize response time
            $errorRateScore = $stats['error_rate'] * 10; // Weight error rate heavily
            $cpuScore = $stats['cpu_usage'] / 100; // Normalize CPU usage
            $memoryScore = $stats['memory_usage'] / 100; // Normalize memory usage
            
            $compositeScore = $connectionScore + $responseTimeScore + $errorRateScore + $cpuScore + $memoryScore;
            
            if ($compositeScore < $bestScore) {
                $bestScore = $compositeScore;
                $selectedServer = $server;
            }
        }
        
        return $selectedServer ?: reset($servers);
    }

    /**
     * Get healthy servers
     */
    private function getHealthyServers(): array
    {
        return array_filter($this->servers, function($server) {
            return $server['status'] === 'healthy';
        });
    }

    /**
     * Record a connection to a server
     */
    public function recordConnection(string $serverId): void
    {
        if (isset($this->serverStats[$serverId])) {
            $this->serverStats[$serverId]['connections']++;
            $this->serverStats[$serverId]['total_requests']++;
        }
    }

    /**
     * Record a disconnection from a server
     */
    public function recordDisconnection(string $serverId): void
    {
        if (isset($this->serverStats[$serverId])) {
            $this->serverStats[$serverId]['connections'] = max(0, $this->serverStats[$serverId]['connections'] - 1);
        }
    }

    /**
     * Record an error for a server
     */
    public function recordError(string $serverId, float $responseTime = 0): void
    {
        if (!isset($this->serverStats[$serverId])) {
            return;
        }

        $stats = &$this->serverStats[$serverId];
        $stats['total_errors']++;
        
        if ($responseTime > 0) {
            $this->recordResponseTime($serverId, $responseTime);
        }
        
        // Update error rate
        if ($stats['total_requests'] > 0) {
            $stats['error_rate'] = $stats['total_errors'] / $stats['total_requests'];
        }
        
        // Check if server should be marked unhealthy
        if ($stats['error_rate'] > $this->config['max_error_rate']) {
            $this->markServerUnhealthy($serverId, 'High error rate');
        }
    }

    /**
     * Record response time for a server
     */
    public function recordResponseTime(string $serverId, float $responseTime): void
    {
        if (!isset($this->serverStats[$serverId])) {
            return;
        }

        $stats = &$this->serverStats[$serverId];
        $stats['response_times'][] = $responseTime;
        $stats['last_response_time'] = $responseTime;
        
        // Keep only last 100 response times
        if (count($stats['response_times']) > 100) {
            array_shift($stats['response_times']);
        }
        
        // Calculate average response time
        $stats['average_response_time'] = array_sum($stats['response_times']) / count($stats['response_times']);
        
        // Check if response time is too high
        if ($responseTime > $this->config['max_response_time']) {
            $this->markServerUnhealthy($serverId, 'High response time');
        }
    }

    /**
     * Update server resource usage
     */
    public function updateServerResources(string $serverId, float $cpuUsage, float $memoryUsage): void
    {
        if (isset($this->serverStats[$serverId])) {
            $this->serverStats[$serverId]['cpu_usage'] = $cpuUsage;
            $this->serverStats[$serverId]['memory_usage'] = $memoryUsage;
        }
    }

    /**
     * Mark a server as unhealthy
     */
    public function markServerUnhealthy(string $serverId, string $reason = ''): void
    {
        if (!isset($this->servers[$serverId])) {
            return;
        }

        $this->servers[$serverId]['status'] = 'unhealthy';
        $this->servers[$serverId]['unhealthy_reason'] = $reason;
        $this->servers[$serverId]['unhealthy_since'] = time();
        
        $this->triggerCallbacks('server_unhealthy', [
            'server_id' => $serverId,
            'reason' => $reason,
        ]);
    }

    /**
     * Mark a server as healthy
     */
    public function markServerHealthy(string $serverId): void
    {
        if (!isset($this->servers[$serverId])) {
            return;
        }

        $wasUnhealthy = $this->servers[$serverId]['status'] === 'unhealthy';
        
        $this->servers[$serverId]['status'] = 'healthy';
        unset($this->servers[$serverId]['unhealthy_reason']);
        unset($this->servers[$serverId]['unhealthy_since']);
        
        if ($wasUnhealthy) {
            $this->triggerCallbacks('server_healthy', [
                'server_id' => $serverId,
            ]);
        }
    }

    /**
     * Start health checks
     */
    private function startHealthChecks(): void
    {
        $this->healthCheckTimer = $this->loop->addPeriodicTimer(
            $this->config['health_check_interval'],
            [$this, 'performHealthChecks']
        );
    }

    /**
     * Perform health checks on all servers
     */
    public function performHealthChecks(): void
    {
        foreach ($this->servers as $serverId => $server) {
            $this->performHealthCheck($serverId);
        }
    }

    /**
     * Perform health check on a specific server
     */
    private function performHealthCheck(string $serverId): void
    {
        if (!isset($this->servers[$serverId])) {
            return;
        }

        $server = $this->servers[$serverId];
        $stats = $this->serverStats[$serverId];
        
        // Simple health check based on error rate and response time
        $isHealthy = true;
        $reason = '';
        
        if ($stats['error_rate'] > $this->config['max_error_rate']) {
            $isHealthy = false;
            $reason = "Error rate too high: {$stats['error_rate']}";
        }
        
        if ($stats['average_response_time'] > $this->config['max_response_time']) {
            $isHealthy = false;
            $reason = "Response time too high: {$stats['average_response_time']}ms";
        }
        
        // Update server status
        if ($isHealthy) {
            $this->markServerHealthy($serverId);
        } else {
            $this->markServerUnhealthy($serverId, $reason);
        }
        
        $this->servers[$serverId]['last_health_check'] = time();
    }

    /**
     * Get server statistics
     */
    public function getServerStats(string $serverId = null): array
    {
        if ($serverId !== null) {
            return $this->serverStats[$serverId] ?? [];
        }
        
        return $this->serverStats;
    }

    /**
     * Get all servers
     */
    public function getServers(): array
    {
        return $this->servers;
    }

    /**
     * Get load balancer statistics
     */
    public function getStats(): array
    {
        $totalServers = count($this->servers);
        $healthyServers = count($this->getHealthyServers());
        $totalConnections = array_sum(array_column($this->serverStats, 'connections'));
        $totalRequests = array_sum(array_column($this->serverStats, 'total_requests'));
        $totalErrors = array_sum(array_column($this->serverStats, 'total_errors'));
        
        $avgResponseTime = 0;
        if ($totalServers > 0) {
            $avgResponseTime = array_sum(array_column($this->serverStats, 'average_response_time')) / $totalServers;
        }
        
        return [
            'algorithm' => $this->algorithm,
            'total_servers' => $totalServers,
            'healthy_servers' => $healthyServers,
            'unhealthy_servers' => $totalServers - $healthyServers,
            'total_connections' => $totalConnections,
            'total_requests' => $totalRequests,
            'total_errors' => $totalErrors,
            'overall_error_rate' => $totalRequests > 0 ? $totalErrors / $totalRequests : 0,
            'average_response_time' => $avgResponseTime,
            'config' => $this->config,
        ];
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
     * Set load balancing algorithm
     */
    public function setAlgorithm(string $algorithm): void
    {
        $validAlgorithms = [
            self::ALGORITHM_ROUND_ROBIN,
            self::ALGORITHM_LEAST_CONNECTIONS,
            self::ALGORITHM_WEIGHTED_ROUND_ROBIN,
            self::ALGORITHM_RESOURCE_BASED,
        ];
        
        if (!in_array($algorithm, $validAlgorithms)) {
            throw new InvalidArgumentException("Invalid algorithm: $algorithm");
        }
        
        $this->algorithm = $algorithm;
    }

    /**
     * Stop the load balancer
     */
    public function stop(): void
    {
        if ($this->healthCheckTimer) {
            $this->loop->cancelTimer($this->healthCheckTimer);
            $this->healthCheckTimer = null;
        }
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