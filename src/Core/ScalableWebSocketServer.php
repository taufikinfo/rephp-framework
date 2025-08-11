<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Socket\Server;
use React\Socket\ConnectionInterface;
use React\EventLoop\TimerInterface;
use RuntimeException;
use Throwable;

/**
 * Scalable WebSocket server with connection pooling and load balancing
 */
class ScalableWebSocketServer implements WebSocketServerInterface
{
    private LoopInterface $loop;
    private ?Server $server = null;
    private ConnectionPool $connectionPool;
    private SystemResourceMonitor $resourceMonitor;
    private LoadBalancer $loadBalancer;
    private PerformanceProfiler $profiler;
    private bool $running = false;
    private array $config;
    private array $callbacks = [];
    private ?TimerInterface $statsTimer = null;
    private ?TimerInterface $scalingTimer = null;
    private array $serverInstances = [];

    public function __construct(
        ?LoopInterface $loop = null,
        array $config = []
    ) {
        $this->loop = $loop ?? Loop::get();
        $this->config = array_merge([
            'max_connections_per_pool' => 250,
            'max_pools' => 4,
            'enable_auto_scaling' => true,
            'stats_interval' => 10, // seconds
            'scaling_check_interval' => 30, // seconds
            'cpu_scale_up_threshold' => 70, // percentage
            'memory_scale_up_threshold' => 80, // percentage
            'connection_scale_up_threshold' => 0.8, // 80% of capacity
            'scale_down_threshold' => 0.3, // 30% of capacity
            'min_server_instances' => 1,
            'max_server_instances' => 4,
        ], $config);

        $this->initializeComponents();
    }

    /**
     * Initialize all components
     */
    private function initializeComponents(): void
    {
        // Initialize connection pool
        $this->connectionPool = new ConnectionPool(
            $this->loop,
            $this->config['max_connections_per_pool'],
            $this->config['max_pools'],
            [
                'enable_auto_scaling' => $this->config['enable_auto_scaling'],
                'scale_up_threshold' => $this->config['connection_scale_up_threshold'],
                'scale_down_threshold' => $this->config['scale_down_threshold'],
            ]
        );

        // Initialize resource monitor
        $this->resourceMonitor = new SystemResourceMonitor($this->loop, [
            'cpu_alert_threshold' => $this->config['cpu_scale_up_threshold'],
            'memory_alert_threshold' => $this->config['memory_scale_up_threshold'],
        ]);

        // Initialize load balancer
        $this->loadBalancer = new LoadBalancer(
            $this->loop,
            LoadBalancer::ALGORITHM_RESOURCE_BASED
        );

        // Initialize performance profiler
        $debugConsole = new DebugConsole();
        $this->profiler = new PerformanceProfiler($debugConsole);
        $this->profiler->setEnabled(true);

        $this->setupEventHandlers();
    }

    /**
     * Setup event handlers for monitoring and scaling
     */
    private function setupEventHandlers(): void
    {
        // Resource monitor alerts
        $this->resourceMonitor->onEvent('alert_triggered', function($alert) {
            $this->handleResourceAlert($alert);
        });

        // Load balancer events
        $this->loadBalancer->onEvent('server_unhealthy', function($data) {
            $this->handleUnhealthyServer($data['server_id'], $data['reason']);
        });

        $this->loadBalancer->onEvent('server_healthy', function($data) {
            $this->handleHealthyServer($data['server_id']);
        });
    }

    /**
     * Start the scalable WebSocket server
     */
    public function start(string $host, int $port): void
    {
        if ($this->running) {
            throw new RuntimeException('Server is already running');
        }

        try {
            // Start the main server
            $this->server = new Server("$host:$port", $this->loop);
            $this->server->on('connection', [$this, 'handleConnection']);

            // Add this server to the load balancer
            $this->loadBalancer->addServer('main', $host, $port, 1, [
                'type' => 'main',
                'started_at' => time(),
            ]);

            // Start monitoring
            $this->resourceMonitor->start();
            
            // Start periodic tasks
            $this->startPeriodicTasks();

            $this->running = true;
            
            echo "Scalable WebSocket server started on $host:$port\n";
            echo "Connection pooling: enabled (max {$this->config['max_pools']} pools)\n";
            echo "Auto-scaling: " . ($this->config['enable_auto_scaling'] ? 'enabled' : 'disabled') . "\n";
            
            // Start the event loop
            $this->loop->run();
            
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to start scalable WebSocket server: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Handle new connection with load balancing and pooling
     */
    public function handleConnection(ConnectionInterface $connection): void
    {
        $timerId = $this->profiler->startTimer('connection_handling');

        try {
            // Create WebSocket connection wrapper
            $connectionId = uniqid('conn_', true);
            $sessionId = $this->extractSessionId($connection);
            $wsConnection = new WebSocketConnection($connectionId, $sessionId, $connection);

            // Add to connection pool
            $poolId = $this->connectionPool->addConnection($wsConnection);
            
            // Record connection in load balancer
            $this->loadBalancer->recordConnection('main');

            // Set up connection event handlers
            $connection->on('data', function ($data) use ($wsConnection) {
                $this->handleWebSocketData($wsConnection, $data);
            });

            $connection->on('close', function () use ($wsConnection, $connectionId) {
                $this->handleDisconnection($wsConnection, $connectionId);
            });

            $connection->on('error', function (Throwable $error) use ($wsConnection, $connectionId) {
                $this->handleConnectionError($wsConnection, $connectionId, $error);
            });

            // Trigger connect callbacks
            $this->triggerCallbacks('connect', $wsConnection);

        } catch (Throwable $e) {
            echo "Connection handling error: " . $e->getMessage() . "\n";
            $connection->close();
            $this->loadBalancer->recordError('main');
        } finally {
            $this->profiler->stopTimer($timerId);
        }
    }

    /**
     * Handle WebSocket data
     */
    private function handleWebSocketData(WebSocketConnection $wsConnection, string $data): void
    {
        $timerId = $this->profiler->startTimer('websocket_message_processing');

        try {
            // Process WebSocket handshake or message
            if (!$wsConnection->isHandshakeCompleted()) {
                $this->processHandshake($wsConnection, $data);
            } else {
                $this->processMessage($wsConnection, $data);
            }
        } catch (Throwable $e) {
            echo "WebSocket data error: " . $e->getMessage() . "\n";
            $this->loadBalancer->recordError('main');
        } finally {
            $this->profiler->stopTimer($timerId);
        }
    }

    /**
     * Process WebSocket handshake
     */
    private function processHandshake(WebSocketConnection $wsConnection, string $data): void
    {
        // Simplified handshake processing
        // In a real implementation, you would parse the HTTP request and generate proper response
        $wsConnection->completeHandshake();
    }

    /**
     * Process WebSocket message
     */
    private function processMessage(WebSocketConnection $wsConnection, string $data): void
    {
        $this->triggerCallbacks('message', $wsConnection, $data);
    }

    /**
     * Handle connection disconnection
     */
    private function handleDisconnection(WebSocketConnection $wsConnection, string $connectionId): void
    {
        $this->connectionPool->removeConnection($connectionId);
        $this->loadBalancer->recordDisconnection('main');
        $this->triggerCallbacks('disconnect', $wsConnection);
    }

    /**
     * Handle connection error
     */
    private function handleConnectionError(WebSocketConnection $wsConnection, string $connectionId, Throwable $error): void
    {
        echo "Connection error: " . $error->getMessage() . "\n";
        $this->connectionPool->removeConnection($connectionId);
        $this->loadBalancer->recordError('main');
        $this->handleDisconnection($wsConnection, $connectionId);
    }

    /**
     * Extract session ID from connection
     */
    private function extractSessionId(ConnectionInterface $connection): string
    {
        // Simplified session ID extraction
        // In a real implementation, you would extract from headers or query parameters
        return uniqid('session_', true);
    }

    /**
     * Start periodic tasks
     */
    private function startPeriodicTasks(): void
    {
        // Statistics collection timer
        $this->statsTimer = $this->loop->addPeriodicTimer(
            $this->config['stats_interval'],
            [$this, 'collectAndLogStats']
        );

        // Scaling check timer
        if ($this->config['enable_auto_scaling']) {
            $this->scalingTimer = $this->loop->addPeriodicTimer(
                $this->config['scaling_check_interval'],
                [$this, 'checkScaling']
            );
        }
    }

    /**
     * Collect and log statistics
     */
    public function collectAndLogStats(): void
    {
        $poolStats = $this->connectionPool->getOverallStats();
        $resourceStats = $this->resourceMonitor->getCurrentMetrics();
        $loadBalancerStats = $this->loadBalancer->getStats();
        $profilerStats = $this->profiler->getStats();

        $stats = [
            'timestamp' => time(),
            'connections' => $poolStats,
            'resources' => $resourceStats,
            'load_balancer' => $loadBalancerStats,
            'performance' => $profilerStats,
        ];

        // Log stats (you could send to monitoring system)
        echo "Server Stats: " . json_encode($stats, JSON_PRETTY_PRINT) . "\n";
    }

    /**
     * Check if scaling is needed
     */
    public function checkScaling(): void
    {
        $resourceMetrics = $this->resourceMonitor->getCurrentMetrics();
        $poolStats = $this->connectionPool->getOverallStats();

        if (!$resourceMetrics) {
            return;
        }

        $shouldScaleUp = false;
        $shouldScaleDown = false;

        // Check CPU usage
        if ($resourceMetrics['cpu']['cpu_usage_percent'] > $this->config['cpu_scale_up_threshold']) {
            $shouldScaleUp = true;
        }

        // Check memory usage
        if ($resourceMetrics['memory']['system_memory_usage_percent'] > $this->config['memory_scale_up_threshold']) {
            $shouldScaleUp = true;
        }

        // Check connection utilization
        if ($poolStats['overall_utilization'] > $this->config['connection_scale_up_threshold']) {
            $shouldScaleUp = true;
        }

        // Check for scale down conditions
        if ($poolStats['overall_utilization'] < $this->config['scale_down_threshold'] &&
            $resourceMetrics['cpu']['cpu_usage_percent'] < 30 &&
            $resourceMetrics['memory']['system_memory_usage_percent'] < 50) {
            $shouldScaleDown = true;
        }

        if ($shouldScaleUp) {
            $this->scaleUp();
        } elseif ($shouldScaleDown) {
            $this->scaleDown();
        }
    }

    /**
     * Scale up by adding more server instances
     */
    private function scaleUp(): void
    {
        if (count($this->serverInstances) >= $this->config['max_server_instances']) {
            echo "Cannot scale up: maximum server instances reached\n";
            return;
        }

        echo "Scaling up: adding new server instance\n";
        
        // In a real implementation, you would start a new server process
        // For this example, we'll simulate by adding to the load balancer
        $instanceId = 'instance_' . (count($this->serverInstances) + 1);
        $port = 8080 + count($this->serverInstances) + 1;
        
        $this->loadBalancer->addServer($instanceId, '127.0.0.1', $port, 1, [
            'type' => 'scaled',
            'started_at' => time(),
        ]);
        
        $this->serverInstances[$instanceId] = [
            'id' => $instanceId,
            'port' => $port,
            'started_at' => time(),
        ];
    }

    /**
     * Scale down by removing server instances
     */
    private function scaleDown(): void
    {
        if (count($this->serverInstances) <= $this->config['min_server_instances']) {
            echo "Cannot scale down: minimum server instances reached\n";
            return;
        }

        echo "Scaling down: removing server instance\n";
        
        // Remove the most recent instance
        $instanceId = array_key_last($this->serverInstances);
        if ($instanceId) {
            $this->loadBalancer->removeServer($instanceId);
            unset($this->serverInstances[$instanceId]);
        }
    }

    /**
     * Handle resource alerts
     */
    private function handleResourceAlert(array $alert): void
    {
        echo "Resource Alert: {$alert['type']} - Current: {$alert['data']['current']}%, Threshold: {$alert['data']['threshold']}%\n";
        
        // Trigger scaling if auto-scaling is enabled
        if ($this->config['enable_auto_scaling']) {
            $this->checkScaling();
        }
    }

    /**
     * Handle unhealthy server
     */
    private function handleUnhealthyServer(string $serverId, string $reason): void
    {
        echo "Server $serverId marked as unhealthy: $reason\n";
        
        // If this is a scaled instance, consider removing it
        if (isset($this->serverInstances[$serverId])) {
            $this->loadBalancer->removeServer($serverId);
            unset($this->serverInstances[$serverId]);
        }
    }

    /**
     * Handle healthy server
     */
    private function handleHealthyServer(string $serverId): void
    {
        echo "Server $serverId is now healthy\n";
    }

    /**
     * Broadcast message using connection pool
     */
    public function broadcast(string $message, array $sessionIds = []): void
    {
        $timerId = $this->profiler->startTimer('broadcast');
        
        try {
            $this->connectionPool->broadcast($message, $sessionIds);
        } finally {
            $this->profiler->stopTimer($timerId);
        }
    }

    /**
     * Send message to session using connection pool
     */
    public function sendToSession(string $sessionId, string $message): void
    {
        $timerId = $this->profiler->startTimer('send_to_session');
        
        try {
            $this->connectionPool->sendToSession($sessionId, $message);
        } finally {
            $this->profiler->stopTimer($timerId);
        }
    }

    /**
     * Register callbacks
     */
    public function onConnect(callable $callback): void
    {
        $this->callbacks['connect'][] = $callback;
    }

    public function onMessage(callable $callback): void
    {
        $this->callbacks['message'][] = $callback;
    }

    public function onDisconnect(callable $callback): void
    {
        $this->callbacks['disconnect'][] = $callback;
    }

    /**
     * Trigger callbacks
     */
    private function triggerCallbacks(string $event, WebSocketConnection $connection, string $data = ''): void
    {
        if (!isset($this->callbacks[$event])) {
            return;
        }

        foreach ($this->callbacks[$event] as $callback) {
            try {
                if ($event === 'message') {
                    $callback($connection, $data);
                } else {
                    $callback($connection);
                }
            } catch (Throwable $e) {
                echo "Callback error: " . $e->getMessage() . "\n";
            }
        }
    }

    /**
     * Get comprehensive server statistics
     */
    public function getStats(): array
    {
        return [
            'running' => $this->running,
            'server_instances' => count($this->serverInstances) + 1, // +1 for main server
            'connection_pool' => $this->connectionPool->getOverallStats(),
            'load_balancer' => $this->loadBalancer->getStats(),
            'resource_monitor' => $this->resourceMonitor->getStats(),
            'performance' => $this->profiler->getStats(),
            'config' => $this->config,
        ];
    }

    /**
     * Stop the server
     */
    public function stop(): void
    {
        if (!$this->running) {
            return;
        }

        // Cancel timers
        if ($this->statsTimer) {
            $this->loop->cancelTimer($this->statsTimer);
        }
        if ($this->scalingTimer) {
            $this->loop->cancelTimer($this->scalingTimer);
        }

        // Stop components
        $this->connectionPool->shutdown();
        $this->resourceMonitor->stop();
        $this->loadBalancer->stop();

        // Close server
        if ($this->server) {
            $this->server->close();
        }

        $this->running = false;
        echo "Scalable WebSocket server stopped\n";
    }

    /**
     * Get connection pool
     */
    public function getConnectionPool(): ConnectionPool
    {
        return $this->connectionPool;
    }

    /**
     * Get resource monitor
     */
    public function getResourceMonitor(): SystemResourceMonitor
    {
        return $this->resourceMonitor;
    }

    /**
     * Get load balancer
     */
    public function getLoadBalancer(): LoadBalancer
    {
        return $this->loadBalancer;
    }

    /**
     * Get performance profiler
     */
    public function getPerformanceProfiler(): PerformanceProfiler
    {
        return $this->profiler;
    }
}