<?php

declare(strict_types=1);

namespace Rephp\Core;

use InvalidArgumentException;

/**
 * Represents a client connection for state synchronization
 */
abstract class ClientConnection
{
    protected string $clientId;
    protected string $sessionId;
    protected bool $connected = false;
    protected int $lastActivity;

    public function __construct(string $clientId, string $sessionId)
    {
        if (empty($clientId)) {
            throw new InvalidArgumentException('Client ID cannot be empty');
        }

        if (empty($sessionId)) {
            throw new InvalidArgumentException('Session ID cannot be empty');
        }

        $this->clientId = $clientId;
        $this->sessionId = $sessionId;
        $this->lastActivity = time();
        $this->connected = true;
    }

    /**
     * Get the client ID
     */
    public function getClientId(): string
    {
        return $this->clientId;
    }

    /**
     * Get the session ID
     */
    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    /**
     * Check if the connection is active
     */
    public function isConnected(): bool
    {
        return $this->connected;
    }

    /**
     * Get the last activity timestamp
     */
    public function getLastActivity(): int
    {
        return $this->lastActivity;
    }

    /**
     * Update the last activity timestamp
     */
    public function updateActivity(): void
    {
        $this->lastActivity = time();
    }

    /**
     * Mark the connection as disconnected
     */
    public function disconnect(): void
    {
        $this->connected = false;
    }

    /**
     * Send a message to the client
     */
    abstract public function send(string $message): void;

    /**
     * Close the connection
     */
    abstract public function close(): void;

    /**
     * Get connection statistics
     */
    public function getStats(): array
    {
        return [
            'client_id' => $this->clientId,
            'session_id' => $this->sessionId,
            'connected' => $this->connected,
            'last_activity' => $this->lastActivity,
            'idle_time' => time() - $this->lastActivity
        ];
    }
}