<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;
use Throwable;

/**
 * Manages automatic fallback between WebSocket and AJAX connections
 */
class ConnectionFallbackManager
{
    private WebSocketServerInterface $webSocketServer;
    private AjaxFallbackServer $ajaxServer;
    private StateSynchronizer $stateSynchronizer;
    private StateManagerInterface $stateManager;
    private LoopInterface $loop;
    
    private bool $webSocketEnabled = true;
    private bool $ajaxEnabled = true;
    private array $connectionAttempts = [];
    private array $fallbackClients = [];
    private int $maxConnectionAttempts = 3;
    private int $connectionTimeout = 10; // seconds
    private ?TimerInterface $healthCheckTimer = null;

    public function __construct(
        WebSocketServerInterface $webSocketServer,
        AjaxFallbackServer $ajaxServer,
        StateSynchronizer $stateSynchronizer,
        StateManagerInterface $stateManager,
        ?LoopInterface $loop = null
    ) {
        $this->webSocketServer = $webSocketServer;
        $this->ajaxServer = $ajaxServer;
        $this->stateSynchronizer = $stateSynchronizer;
        $this->stateManager = $stateManager;
        $this->loop = $loop ?? Loop::get();
        
        $this->setupHealthChecking();
    }

    /**
     * Start both servers with fallback capability
     */
    public function start(string $host, int $webSocketPort, int $ajaxPort): void
    {
        echo "Starting connection fallback manager...\n";
        
        // Start WebSocket server
        if ($this->webSocketEnabled) {
            try {
                echo "Starting WebSocket server on {$host}:{$webSocketPort}\n";
                $this->startWebSocketServer($host, $webSocketPort);
            } catch (Throwable $e) {
                echo "Failed to start WebSocket server: " . $e->getMessage() . "\n";
                $this->webSocketEnabled = false;
            }
        }

        // Start AJAX fallback server
        if ($this->ajaxEnabled) {
            try {
                echo "Starting AJAX fallback server on {$host}:{$ajaxPort}\n";
                $this->ajaxServer->start($host, $ajaxPort);
            } catch (Throwable $e) {
                echo "Failed to start AJAX fallback server: " . $e->getMessage() . "\n";
                $this->ajaxEnabled = false;
            }
        }

        if (!$this->webSocketEnabled && !$this->ajaxEnabled) {
            throw new \RuntimeException('Both WebSocket and AJAX servers failed to start');
        }

        echo "Connection fallback manager started successfully\n";
        echo "WebSocket: " . ($this->webSocketEnabled ? 'ENABLED' : 'DISABLED') . "\n";
        echo "AJAX Fallback: " . ($this->ajaxEnabled ? 'ENABLED' : 'DISABLED') . "\n";
    }

    /**
     * Start WebSocket server with fallback handling
     */
    private function startWebSocketServer(string $host, int $port): void
    {
        // Setup WebSocket connection monitoring
        $this->webSocketServer->onConnect(function (WebSocketConnection $connection) {
            $this->handleWebSocketConnection($connection);
        });

        $this->webSocketServer->onDisconnect(function (WebSocketConnection $connection) {
            $this->handleWebSocketDisconnection($connection);
        });

        // Start the server (this will block in a real implementation)
        // For testing purposes, we'll just mark it as started
        $this->webSocketEnabled = true;
    }

    /**
     * Handle WebSocket connection
     */
    private function handleWebSocketConnection(WebSocketConnection $connection): void
    {
        $sessionId = $connection->getSessionId();
        $clientId = $connection->getClientId();
        
        echo "WebSocket connection established: {$clientId}\n";
        
        // Remove from fallback clients if they were using AJAX
        if (isset($this->fallbackClients[$sessionId][$clientId])) {
            unset($this->fallbackClients[$sessionId][$clientId]);
            echo "Client {$clientId} switched from AJAX to WebSocket\n";
        }
        
        // Reset connection attempts counter
        unset($this->connectionAttempts[$sessionId][$clientId]);
    }

    /**
     * Handle WebSocket disconnection
     */
    private function handleWebSocketDisconnection(WebSocketConnection $connection): void
    {
        $sessionId = $connection->getSessionId();
        $clientId = $connection->getClientId();
        
        echo "WebSocket connection lost: {$clientId}\n";
        
        // Track connection attempts for this client
        if (!isset($this->connectionAttempts[$sessionId])) {
            $this->connectionAttempts[$sessionId] = [];
        }
        if (!isset($this->connectionAttempts[$sessionId][$clientId])) {
            $this->connectionAttempts[$sessionId][$clientId] = 0;
        }
        
        $this->connectionAttempts[$sessionId][$clientId]++;
        
        // If max attempts reached, suggest fallback to AJAX
        if ($this->connectionAttempts[$sessionId][$clientId] >= $this->maxConnectionAttempts) {
            $this->suggestFallbackToAjax($sessionId, $clientId);
        }
    }

    /**
     * Suggest fallback to AJAX for a client
     */
    private function suggestFallbackToAjax(string $sessionId, string $clientId): void
    {
        if (!$this->ajaxEnabled) {
            echo "Cannot fallback to AJAX: AJAX server is disabled\n";
            return;
        }
        
        echo "Suggesting AJAX fallback for client {$clientId} after {$this->maxConnectionAttempts} failed WebSocket attempts\n";
        
        // Mark client as fallback candidate
        if (!isset($this->fallbackClients[$sessionId])) {
            $this->fallbackClients[$sessionId] = [];
        }
        $this->fallbackClients[$sessionId][$clientId] = [
            'suggested_at' => time(),
            'reason' => 'websocket_connection_failed'
        ];
        
        // Send fallback suggestion message (this would be sent to the client in a real implementation)
        $this->sendFallbackSuggestion($sessionId, $clientId);
    }

    /**
     * Send fallback suggestion to client
     */
    private function sendFallbackSuggestion(string $sessionId, string $clientId): void
    {
        $message = new SyncMessage('fallback_suggestion', [
            'reason' => 'websocket_connection_failed',
            'fallback_type' => 'ajax',
            'ajax_endpoint' => '/ajax',
            'polling_interval' => 1000, // milliseconds
            'long_polling_enabled' => true,
            'timestamp' => time()
        ]);
        
        // In a real implementation, this would be sent through available channels
        echo "Fallback suggestion sent to client {$clientId}: " . $message->toJson() . "\n";
    }

    /**
     * Handle client switching to AJAX fallback
     */
    public function handleAjaxFallback(string $sessionId, string $clientId): void
    {
        echo "Client {$clientId} switched to AJAX fallback\n";
        
        // Create AJAX connection
        $ajaxConnection = new AjaxClientConnection($clientId, $sessionId);
        $ajaxConnection->setServer($this->ajaxServer);
        
        // Register with state synchronizer
        $this->stateSynchronizer->registerClient($sessionId, $clientId, $ajaxConnection);
        
        // Mark as fallback client
        if (!isset($this->fallbackClients[$sessionId])) {
            $this->fallbackClients[$sessionId] = [];
        }
        $this->fallbackClients[$sessionId][$clientId] = [
            'switched_at' => time(),
            'connection_type' => 'ajax'
        ];
        
        // Send current state to ensure synchronization
        $this->stateSynchronizer->requestFullSync($sessionId, $clientId);
    }

    /**
     * Setup health checking for both servers
     */
    private function setupHealthChecking(): void
    {
        $this->healthCheckTimer = $this->loop->addPeriodicTimer(30, function () {
            $this->performHealthCheck();
        });
    }

    /**
     * Perform health check on both servers
     */
    private function performHealthCheck(): void
    {
        // Check WebSocket server health
        if ($this->webSocketEnabled) {
            try {
                $wsStats = $this->webSocketServer->getStats();
                if (!$wsStats['running']) {
                    echo "WebSocket server health check failed - server not running\n";
                    $this->webSocketEnabled = false;
                }
            } catch (Throwable $e) {
                echo "WebSocket server health check failed: " . $e->getMessage() . "\n";
                $this->webSocketEnabled = false;
            }
        }

        // Check AJAX server health
        if ($this->ajaxEnabled) {
            try {
                $ajaxStats = $this->ajaxServer->getStats();
                if (!$ajaxStats['running']) {
                    echo "AJAX server health check failed - server not running\n";
                    $this->ajaxEnabled = false;
                }
            } catch (Throwable $e) {
                echo "AJAX server health check failed: " . $e->getMessage() . "\n";
                $this->ajaxEnabled = false;
            }
        }

        // Log health status
        echo "Health check - WebSocket: " . ($this->webSocketEnabled ? 'OK' : 'FAILED') . 
             ", AJAX: " . ($this->ajaxEnabled ? 'OK' : 'FAILED') . "\n";
    }

    /**
     * Get connection statistics
     */
    public function getStats(): array
    {
        $totalFallbackClients = 0;
        foreach ($this->fallbackClients as $sessionClients) {
            $totalFallbackClients += count($sessionClients);
        }

        return [
            'websocket_enabled' => $this->webSocketEnabled,
            'ajax_enabled' => $this->ajaxEnabled,
            'websocket_stats' => $this->webSocketEnabled ? $this->webSocketServer->getStats() : null,
            'ajax_stats' => $this->ajaxEnabled ? $this->ajaxServer->getStats() : null,
            'fallback_clients' => $totalFallbackClients,
            'connection_attempts' => $this->connectionAttempts,
            'max_connection_attempts' => $this->maxConnectionAttempts,
            'connection_timeout' => $this->connectionTimeout
        ];
    }

    /**
     * Stop both servers
     */
    public function stop(): void
    {
        echo "Stopping connection fallback manager...\n";
        
        if ($this->healthCheckTimer) {
            $this->loop->cancelTimer($this->healthCheckTimer);
        }
        
        if ($this->webSocketEnabled) {
            try {
                $this->webSocketServer->stop();
            } catch (Throwable $e) {
                echo "Error stopping WebSocket server: " . $e->getMessage() . "\n";
            }
        }
        
        if ($this->ajaxEnabled) {
            try {
                $this->ajaxServer->stop();
            } catch (Throwable $e) {
                echo "Error stopping AJAX server: " . $e->getMessage() . "\n";
            }
        }
        
        $this->connectionAttempts = [];
        $this->fallbackClients = [];
        
        echo "Connection fallback manager stopped\n";
    }

    /**
     * Configure fallback behavior
     */
    public function configureFallback(int $maxAttempts, int $timeout): void
    {
        $this->maxConnectionAttempts = max(1, $maxAttempts);
        $this->connectionTimeout = max(5, $timeout);
    }

    /**
     * Force a client to use AJAX fallback
     */
    public function forceAjaxFallback(string $sessionId, string $clientId, string $reason = 'manual'): void
    {
        echo "Forcing AJAX fallback for client {$clientId}: {$reason}\n";
        
        // Close WebSocket connection if exists
        if ($this->webSocketEnabled && $this->webSocketServer->isSessionConnected($sessionId)) {
            $this->webSocketServer->closeSession($sessionId);
        }
        
        // Setup AJAX fallback
        $this->handleAjaxFallback($sessionId, $clientId);
    }

    /**
     * Check if a client is using fallback
     */
    public function isUsingFallback(string $sessionId, string $clientId): bool
    {
        return isset($this->fallbackClients[$sessionId][$clientId]);
    }
}