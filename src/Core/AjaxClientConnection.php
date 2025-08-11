<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * AJAX client connection implementation for fallback communication
 */
class AjaxClientConnection extends ClientConnection
{
    private ?AjaxFallbackServer $server = null;

    public function __construct(string $clientId, string $sessionId)
    {
        parent::__construct($clientId, $sessionId);
    }

    /**
     * Set the AJAX fallback server reference
     */
    public function setServer(AjaxFallbackServer $server): void
    {
        $this->server = $server;
    }

    /**
     * Send a message to the client via AJAX polling
     */
    public function send(string $message): void
    {
        if (!$this->connected) {
            throw new \InvalidArgumentException('Cannot send message: connection not active');
        }

        $this->updateActivity();

        if ($this->server) {
            $this->server->queueMessage($this->sessionId, $this->clientId, $message);
        }
    }

    /**
     * Close the AJAX connection
     */
    public function close(): void
    {
        $this->disconnect();
    }

    /**
     * Get connection statistics with AJAX specific data
     */
    public function getStats(): array
    {
        $stats = parent::getStats();
        $stats['connection_type'] = 'ajax';
        $stats['server_attached'] = $this->server !== null;
        
        return $stats;
    }
}