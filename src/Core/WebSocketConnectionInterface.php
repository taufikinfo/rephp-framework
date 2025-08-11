<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for WebSocket connections
 */
interface WebSocketConnectionInterface
{
    /**
     * Get the remote address of the connection
     */
    public function getRemoteAddress(): ?string;
    
    /**
     * Send data to the connection
     */
    public function send(string $data): void;
    
    /**
     * Close the connection
     */
    public function close(): void;
}