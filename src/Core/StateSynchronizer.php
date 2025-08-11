<?php

declare(strict_types=1);

namespace Rephp\Core;

use InvalidArgumentException;

/**
 * Handles state synchronization and automatic propagation to connected clients
 */
class StateSynchronizer
{
    private StateManagerInterface $stateManager;
    
    /**
     * Connected clients for each session
     * Structure: [sessionId => [clientId => ClientConnection]]
     */
    private array $connectedClients = [];

    /**
     * Message queue for offline clients
     * Structure: [sessionId => [clientId => [messages]]]
     */
    private array $messageQueue = [];

    /**
     * Synchronization callbacks for different message types
     */
    private array $messageHandlers = [];

    public function __construct(StateManagerInterface $stateManager)
    {
        $this->stateManager = $stateManager;
        $this->setupDefaultHandlers();
    }

    /**
     * Register a client connection for a session
     */
    public function registerClient(string $sessionId, string $clientId, ClientConnection $connection): void
    {
        if (empty($sessionId) || empty($clientId)) {
            throw new InvalidArgumentException('Session ID and Client ID cannot be empty');
        }

        if (!isset($this->connectedClients[$sessionId])) {
            $this->connectedClients[$sessionId] = [];
        }

        $this->connectedClients[$sessionId][$clientId] = $connection;

        // Subscribe to state changes for this session if not already subscribed
        if (count($this->connectedClients[$sessionId]) === 1) {
            $this->stateManager->subscribeToChanges($sessionId, function($componentId, $oldState, $newState, $diff) use ($sessionId) {
                $this->handleStateChangeForSession($sessionId, $componentId, $oldState, $newState, $diff);
            });
        }

        // Send any queued messages to the newly connected client
        $this->deliverQueuedMessages($sessionId, $clientId);
    }

    /**
     * Unregister a client connection
     */
    public function unregisterClient(string $sessionId, string $clientId): void
    {
        if (isset($this->connectedClients[$sessionId][$clientId])) {
            unset($this->connectedClients[$sessionId][$clientId]);

            // Clean up empty session arrays
            if (empty($this->connectedClients[$sessionId])) {
                unset($this->connectedClients[$sessionId]);
            }
        }
    }

    /**
     * Handle state changes and propagate to connected clients
     */
    public function handleStateChange(string $componentId, array $oldState, array $newState, array $diff): void
    {
        // Find the session ID for this component
        $sessionId = $this->findSessionForComponent($componentId);
        if ($sessionId === null) {
            return;
        }

        $this->handleStateChangeForSession($sessionId, $componentId, $oldState, $newState, $diff);
    }

    /**
     * Handle state changes for a specific session
     */
    private function handleStateChangeForSession(string $sessionId, string $componentId, array $oldState, array $newState, array $diff): void
    {
        $message = new SyncMessage('state_update', [
            'componentId' => $componentId,
            'oldState' => $oldState,
            'newState' => $newState,
            'diff' => $diff,
            'timestamp' => time()
        ]);

        $this->broadcastToSession($sessionId, $message);
    }

    /**
     * Broadcast a message to all clients in a session
     */
    public function broadcastToSession(string $sessionId, SyncMessage $message): void
    {
        if (!isset($this->connectedClients[$sessionId])) {
            return;
        }

        foreach ($this->connectedClients[$sessionId] as $clientId => $connection) {
            $this->sendToClient($sessionId, $clientId, $message);
        }
    }

    /**
     * Send a message to a specific client
     */
    public function sendToClient(string $sessionId, string $clientId, SyncMessage $message): void
    {
        if (!isset($this->connectedClients[$sessionId][$clientId])) {
            // Client is offline, queue the message
            $this->queueMessage($sessionId, $clientId, $message);
            return;
        }

        $connection = $this->connectedClients[$sessionId][$clientId];
        
        try {
            if ($connection->isConnected()) {
                $connection->send($message->toJson());
            } else {
                // Connection is dead, remove it and queue the message
                $this->unregisterClient($sessionId, $clientId);
                $this->queueMessage($sessionId, $clientId, $message);
            }
        } catch (\Throwable $e) {
            // Connection failed, queue the message for later delivery
            $this->queueMessage($sessionId, $clientId, $message);
            error_log("Failed to send message to client {$clientId}: " . $e->getMessage());
        }
    }

    /**
     * Queue a message for offline client
     */
    public function queueMessage(string $sessionId, string $clientId, SyncMessage $message): void
    {
        if (!isset($this->messageQueue[$sessionId])) {
            $this->messageQueue[$sessionId] = [];
        }

        if (!isset($this->messageQueue[$sessionId][$clientId])) {
            $this->messageQueue[$sessionId][$clientId] = [];
        }

        $this->messageQueue[$sessionId][$clientId][] = $message;

        // Limit queue size to prevent memory issues
        $maxQueueSize = 100;
        if (count($this->messageQueue[$sessionId][$clientId]) > $maxQueueSize) {
            array_shift($this->messageQueue[$sessionId][$clientId]);
        }
    }

    /**
     * Deliver queued messages to a newly connected client
     */
    public function deliverQueuedMessages(string $sessionId, string $clientId): void
    {
        if (!isset($this->messageQueue[$sessionId][$clientId])) {
            return;
        }

        $messages = $this->messageQueue[$sessionId][$clientId];
        unset($this->messageQueue[$sessionId][$clientId]);

        foreach ($messages as $message) {
            $this->sendToClient($sessionId, $clientId, $message);
        }
    }

    /**
     * Get connected clients for a session
     */
    public function getConnectedClients(string $sessionId): array
    {
        return array_keys($this->connectedClients[$sessionId] ?? []);
    }

    /**
     * Check if a client is connected
     */
    public function isClientConnected(string $sessionId, string $clientId): bool
    {
        return isset($this->connectedClients[$sessionId][$clientId]) &&
               $this->connectedClients[$sessionId][$clientId]->isConnected();
    }

    /**
     * Get statistics about the synchronizer
     */
    public function getStats(): array
    {
        $totalClients = 0;
        $totalQueuedMessages = 0;
        $sessionStats = [];

        // Get all unique session IDs from both connected clients and message queue
        $allSessionIds = array_unique(array_merge(
            array_keys($this->connectedClients),
            array_keys($this->messageQueue)
        ));

        foreach ($allSessionIds as $sessionId) {
            $clientCount = count($this->connectedClients[$sessionId] ?? []);
            $totalClients += $clientCount;
            
            $queuedCount = 0;
            if (isset($this->messageQueue[$sessionId])) {
                foreach ($this->messageQueue[$sessionId] as $clientMessages) {
                    $queuedCount += count($clientMessages);
                }
            }
            $totalQueuedMessages += $queuedCount;

            $sessionStats[$sessionId] = [
                'connected_clients' => $clientCount,
                'queued_messages' => $queuedCount
            ];
        }

        return [
            'total_sessions' => count($this->connectedClients),
            'total_clients' => $totalClients,
            'total_queued_messages' => $totalQueuedMessages,
            'session_stats' => $sessionStats
        ];
    }

    /**
     * Clear all data for a session
     */
    public function clearSession(string $sessionId): void
    {
        unset($this->connectedClients[$sessionId]);
        unset($this->messageQueue[$sessionId]);
    }

    /**
     * Register a custom message handler
     */
    public function registerMessageHandler(string $messageType, callable $handler): void
    {
        $this->messageHandlers[$messageType] = $handler;
    }

    /**
     * Process an incoming message from a client
     */
    public function processClientMessage(string $sessionId, string $clientId, string $messageJson): void
    {
        try {
            $message = SyncMessage::fromJson($messageJson);
            
            if (isset($this->messageHandlers[$message->getType()])) {
                $handler = $this->messageHandlers[$message->getType()];
                $handler($sessionId, $clientId, $message);
            }
        } catch (\Throwable $e) {
            error_log("Failed to process client message: " . $e->getMessage());
        }
    }

    /**
     * Request full state synchronization for a client
     */
    public function requestFullSync(string $sessionId, string $clientId): void
    {
        $sessionState = $this->stateManager->getSessionState($sessionId);
        
        $message = new SyncMessage('full_sync', [
            'sessionState' => $sessionState,
            'timestamp' => time()
        ]);

        $this->sendToClient($sessionId, $clientId, $message);
    }

    /**
     * Component to session mapping for efficient lookups
     */
    private array $componentToSession = [];

    /**
     * Find the session ID for a component (helper method)
     */
    private function findSessionForComponent(string $componentId): ?string
    {
        // Check our mapping first
        if (isset($this->componentToSession[$componentId])) {
            return $this->componentToSession[$componentId];
        }

        // Fallback to searching through all sessions
        foreach ($this->connectedClients as $sessionId => $clients) {
            if ($this->stateManager->hasState($sessionId, $componentId)) {
                $this->componentToSession[$componentId] = $sessionId;
                return $sessionId;
            }
        }
        return null;
    }

    /**
     * Update component to session mapping
     */
    public function updateComponentMapping(string $componentId, string $sessionId): void
    {
        $this->componentToSession[$componentId] = $sessionId;
    }

    /**
     * Setup default message handlers
     */
    private function setupDefaultHandlers(): void
    {
        $this->registerMessageHandler('ping', function ($sessionId, $clientId, $message) {
            $pongMessage = new SyncMessage('pong', ['timestamp' => time()]);
            $this->sendToClient($sessionId, $clientId, $pongMessage);
        });

        $this->registerMessageHandler('request_sync', function ($sessionId, $clientId, $message) {
            $this->requestFullSync($sessionId, $clientId);
        });
    }
}