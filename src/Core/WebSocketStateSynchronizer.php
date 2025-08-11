<?php

declare(strict_types=1);

namespace Rephp\Core;

use InvalidArgumentException;
use Throwable;

/**
 * Integrates WebSocket server with state synchronization for real-time updates
 */
class WebSocketStateSynchronizer
{
    private WebSocketServerInterface $webSocketServer;
    private StateSynchronizer $stateSynchronizer;
    private StateManagerInterface $stateManager;
    private array $connectionRecovery = [];
    private int $heartbeatInterval = 30; // seconds
    private int $maxReconnectAttempts = 5;

    public function __construct(
        WebSocketServerInterface $webSocketServer,
        StateSynchronizer $stateSynchronizer,
        StateManagerInterface $stateManager
    ) {
        $this->webSocketServer = $webSocketServer;
        $this->stateSynchronizer = $stateSynchronizer;
        $this->stateManager = $stateManager;
        
        $this->setupWebSocketHandlers();
        $this->setupHeartbeat();
    }

    /**
     * Setup WebSocket event handlers for state synchronization
     */
    private function setupWebSocketHandlers(): void
    {
        // Handle new WebSocket connections
        $this->webSocketServer->onConnect(function (WebSocketConnection $connection) {
            $this->handleConnection($connection);
        });

        // Handle incoming WebSocket messages
        $this->webSocketServer->onMessage(function (WebSocketConnection $connection, string $message) {
            $this->handleMessage($connection, $message);
        });

        // Handle WebSocket disconnections
        $this->webSocketServer->onDisconnect(function (WebSocketConnection $connection) {
            $this->handleDisconnection($connection);
        });
    }

    /**
     * Handle new WebSocket connection
     */
    private function handleConnection(WebSocketConnection $connection): void
    {
        try {
            $sessionId = $connection->getSessionId();
            $clientId = $connection->getClientId();

            // Register client with state synchronizer
            $this->stateSynchronizer->registerClient($sessionId, $clientId, $connection);

            // Send connection acknowledgment
            $ackMessage = new SyncMessage('connection_ack', [
                'client_id' => $clientId,
                'session_id' => $sessionId,
                'timestamp' => time(),
                'server_info' => [
                    'version' => '1.0.0',
                    'heartbeat_interval' => $this->heartbeatInterval
                ]
            ]);
            $connection->send($ackMessage->toJson());

            // Check if this is a reconnection
            if ($this->isReconnection($sessionId, $clientId)) {
                $this->handleReconnection($sessionId, $clientId);
            } else {
                // Send initial state sync for new connections
                $this->stateSynchronizer->requestFullSync($sessionId, $clientId);
            }

            echo "Client connected: {$clientId} (Session: {$sessionId})\n";

        } catch (Throwable $e) {
            echo "Error handling connection: " . $e->getMessage() . "\n";
        }
    }

    /**
     * Handle incoming WebSocket message
     */
    private function handleMessage(WebSocketConnection $connection, string $message): void
    {
        try {
            $sessionId = $connection->getSessionId();
            $clientId = $connection->getClientId();

            // Update connection activity
            $connection->updateActivity();

            // Parse the message
            $syncMessage = SyncMessage::fromJson($message);

            // Handle different message types
            switch ($syncMessage->getType()) {
                case 'state_change':
                    $this->handleStateChange($sessionId, $clientId, $syncMessage);
                    break;

                case 'component_event':
                    $this->handleComponentEvent($sessionId, $clientId, $syncMessage);
                    break;

                case 'heartbeat':
                    $this->handleHeartbeat($connection, $syncMessage);
                    break;

                case 'request_sync':
                    $this->stateSynchronizer->requestFullSync($sessionId, $clientId);
                    break;

                case 'connection_recovery':
                    $this->handleConnectionRecovery($sessionId, $clientId, $syncMessage);
                    break;

                default:
                    // Forward to state synchronizer for custom handlers
                    $this->stateSynchronizer->processClientMessage($sessionId, $clientId, $message);
                    break;
            }

        } catch (Throwable $e) {
            echo "Error handling message from {$connection->getClientId()}: " . $e->getMessage() . "\n";
            
            // Send error response to client
            $errorMessage = new SyncMessage('error', [
                'message' => 'Failed to process message',
                'error_type' => get_class($e),
                'timestamp' => time()
            ]);
            
            try {
                $connection->send($errorMessage->toJson());
            } catch (Throwable $sendError) {
                echo "Failed to send error message: " . $sendError->getMessage() . "\n";
            }
        }
    }

    /**
     * Handle WebSocket disconnection
     */
    private function handleDisconnection(WebSocketConnection $connection): void
    {
        try {
            $sessionId = $connection->getSessionId();
            $clientId = $connection->getClientId();

            // Store connection info for potential recovery
            $this->storeConnectionRecoveryInfo($sessionId, $clientId, $connection);

            // Unregister client from state synchronizer
            $this->stateSynchronizer->unregisterClient($sessionId, $clientId);

            echo "Client disconnected: {$clientId} (Session: {$sessionId})\n";

        } catch (Throwable $e) {
            echo "Error handling disconnection: " . $e->getMessage() . "\n";
        }
    }

    /**
     * Handle state change from client
     */
    private function handleStateChange(string $sessionId, string $clientId, SyncMessage $message): void
    {
        $componentId = $message->getPayloadProperty('component_id');
        $newState = $message->getPayloadProperty('state', []);
        $version = $message->getPayloadProperty('version', 0);

        if (!$componentId) {
            throw new InvalidArgumentException('State change message missing component_id');
        }

        // Check for version conflicts
        $currentVersion = $this->stateManager->getStateVersion($sessionId, $componentId);
        if ($version > 0 && $version <= $currentVersion) {
            // Version conflict - send current state back to client
            $conflictMessage = new SyncMessage('state_conflict', [
                'component_id' => $componentId,
                'current_state' => $this->stateManager->getState($sessionId, $componentId),
                'current_version' => $currentVersion,
                'client_version' => $version,
                'timestamp' => time()
            ]);
            
            $this->stateSynchronizer->sendToClient($sessionId, $clientId, $conflictMessage);
            return;
        }

        // Update state
        $this->stateManager->setState($sessionId, $componentId, $newState);

        // State change will be automatically propagated to other clients
        // via the StateManager's subscription mechanism
    }

    /**
     * Handle component event from client
     */
    private function handleComponentEvent(string $sessionId, string $clientId, SyncMessage $message): void
    {
        $componentId = $message->getPayloadProperty('component_id');
        $eventType = $message->getPayloadProperty('event_type');
        $eventData = $message->getPayloadProperty('event_data', []);

        if (!$componentId || !$eventType) {
            throw new InvalidArgumentException('Component event message missing required fields');
        }

        // Create event message for broadcasting
        $eventMessage = new SyncMessage('component_event_broadcast', [
            'component_id' => $componentId,
            'event_type' => $eventType,
            'event_data' => $eventData,
            'source_client' => $clientId,
            'timestamp' => time()
        ]);

        // Broadcast to all other clients in the session (excluding sender)
        $this->broadcastToSessionExcept($sessionId, $clientId, $eventMessage);
    }

    /**
     * Handle heartbeat from client
     */
    private function handleHeartbeat(WebSocketConnection $connection, SyncMessage $message): void
    {
        $responseMessage = new SyncMessage('heartbeat_ack', [
            'client_timestamp' => $message->getPayloadProperty('timestamp'),
            'server_timestamp' => time()
        ]);
        
        $connection->send($responseMessage->toJson());
    }

    /**
     * Handle connection recovery request
     */
    private function handleConnectionRecovery(string $sessionId, string $clientId, SyncMessage $message): void
    {
        $lastKnownVersion = $message->getPayloadProperty('last_known_version', 0);
        
        // Send recovery acknowledgment
        $recoveryMessage = new SyncMessage('recovery_ack', [
            'recovery_successful' => true,
            'timestamp' => time()
        ]);
        
        $this->stateSynchronizer->sendToClient($sessionId, $clientId, $recoveryMessage);
        
        // Send full state sync to ensure consistency
        $this->stateSynchronizer->requestFullSync($sessionId, $clientId);
    }

    /**
     * Broadcast message to all clients in session except one
     */
    private function broadcastToSessionExcept(string $sessionId, string $excludeClientId, SyncMessage $message): void
    {
        $connectedClients = $this->stateSynchronizer->getConnectedClients($sessionId);
        
        foreach ($connectedClients as $clientId) {
            if ($clientId !== $excludeClientId) {
                $this->stateSynchronizer->sendToClient($sessionId, $clientId, $message);
            }
        }
    }

    /**
     * Check if this is a reconnection
     */
    private function isReconnection(string $sessionId, string $clientId): bool
    {
        return isset($this->connectionRecovery[$sessionId][$clientId]);
    }

    /**
     * Handle reconnection
     */
    private function handleReconnection(string $sessionId, string $clientId): void
    {
        $recoveryInfo = $this->connectionRecovery[$sessionId][$clientId] ?? null;
        
        if ($recoveryInfo) {
            // Send reconnection notification
            $reconnectMessage = new SyncMessage('reconnection_detected', [
                'last_disconnect' => $recoveryInfo['disconnect_time'],
                'recovery_available' => true,
                'timestamp' => time()
            ]);
            
            $this->stateSynchronizer->sendToClient($sessionId, $clientId, $reconnectMessage);
            
            // Clean up recovery info
            unset($this->connectionRecovery[$sessionId][$clientId]);
        }
    }

    /**
     * Store connection recovery information
     */
    private function storeConnectionRecoveryInfo(string $sessionId, string $clientId, WebSocketConnection $connection): void
    {
        if (!isset($this->connectionRecovery[$sessionId])) {
            $this->connectionRecovery[$sessionId] = [];
        }
        
        $this->connectionRecovery[$sessionId][$clientId] = [
            'disconnect_time' => time(),
            'last_activity' => $connection->getLastActivity(),
            'stats' => $connection->getStats()
        ];
        
        // Clean up old recovery info (older than 5 minutes)
        $this->cleanupOldRecoveryInfo();
    }

    /**
     * Clean up old connection recovery information
     */
    private function cleanupOldRecoveryInfo(): void
    {
        $maxAge = 300; // 5 minutes
        $currentTime = time();
        
        foreach ($this->connectionRecovery as $sessionId => $clients) {
            foreach ($clients as $clientId => $info) {
                if (($currentTime - $info['disconnect_time']) > $maxAge) {
                    unset($this->connectionRecovery[$sessionId][$clientId]);
                }
            }
            
            // Clean up empty session arrays
            if (empty($this->connectionRecovery[$sessionId])) {
                unset($this->connectionRecovery[$sessionId]);
            }
        }
    }

    /**
     * Setup heartbeat mechanism
     */
    private function setupHeartbeat(): void
    {
        // This would typically use a timer/scheduler in a real implementation
        // For now, we'll just document the heartbeat mechanism
        
        // The heartbeat would:
        // 1. Send ping messages to all connected clients periodically
        // 2. Track response times
        // 3. Detect and handle dead connections
        // 4. Trigger reconnection procedures when needed
    }

    /**
     * Send heartbeat to all connected clients
     */
    public function sendHeartbeat(): void
    {
        $heartbeatMessage = new SyncMessage('heartbeat', [
            'timestamp' => time(),
            'server_id' => gethostname()
        ]);
        
        $activeConnections = $this->webSocketServer->getActiveConnections();
        
        foreach ($activeConnections as $connection) {
            if ($connection instanceof WebSocketConnection) {
                try {
                    $connection->send($heartbeatMessage->toJson());
                } catch (Throwable $e) {
                    echo "Failed to send heartbeat to {$connection->getClientId()}: " . $e->getMessage() . "\n";
                }
            }
        }
    }

    /**
     * Get synchronization statistics
     */
    public function getStats(): array
    {
        return [
            'websocket_stats' => $this->webSocketServer->getStats(),
            'synchronizer_stats' => $this->stateSynchronizer->getStats(),
            'state_manager_stats' => $this->stateManager->getStats(),
            'recovery_info' => [
                'pending_recoveries' => count($this->connectionRecovery),
                'heartbeat_interval' => $this->heartbeatInterval,
                'max_reconnect_attempts' => $this->maxReconnectAttempts
            ]
        ];
    }

    /**
     * Start the WebSocket server with state synchronization
     */
    public function start(string $host, int $port): void
    {
        echo "Starting WebSocket server with state synchronization on {$host}:{$port}\n";
        $this->webSocketServer->start($host, $port);
    }

    /**
     * Stop the WebSocket server and clean up
     */
    public function stop(): void
    {
        echo "Stopping WebSocket server with state synchronization\n";
        $this->webSocketServer->stop();
        $this->connectionRecovery = [];
    }
}