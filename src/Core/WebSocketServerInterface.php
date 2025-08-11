<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for managing real-time communication between server and clients
 */
interface WebSocketServerInterface
{
    /**
     * Start the WebSocket server
     */
    public function start(string $host, int $port): void;

    /**
     * Broadcast a message to multiple sessions
     */
    public function broadcast(string $message, array $sessionIds = []): void;

    /**
     * Send a message to a specific session
     */
    public function sendToSession(string $sessionId, string $message): void;

    /**
     * Register a callback for new connections
     */
    public function onConnect(callable $callback): void;

    /**
     * Register a callback for incoming messages
     */
    public function onMessage(callable $callback): void;

    /**
     * Register a callback for disconnections
     */
    public function onDisconnect(callable $callback): void;

    /**
     * Get all active connections
     */
    public function getActiveConnections(): array;

    /**
     * Check if a session is connected
     */
    public function isSessionConnected(string $sessionId): bool;

    /**
     * Close a connection for a session
     */
    public function closeSession(string $sessionId): void;

    /**
     * Get server statistics
     */
    public function getStats(): array;

    /**
     * Stop the WebSocket server
     */
    public function stop(): void;
}