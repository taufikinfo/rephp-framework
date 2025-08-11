<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\Socket\ConnectionInterface;
use Ratchet\RFC6455\Messaging\MessageInterface;
use Ratchet\RFC6455\Messaging\Frame;
use Ratchet\RFC6455\Messaging\CloseFrameChecker;
use InvalidArgumentException;

/**
 * WebSocket connection implementation
 */
class WebSocketConnection extends ClientConnection
{
    private ConnectionInterface $connection;
    private bool $handshakeCompleted = false;
    private array $headers = [];

    public function __construct(string $clientId, string $sessionId, ConnectionInterface $connection)
    {
        parent::__construct($clientId, $sessionId);
        $this->connection = $connection;
        
        // Set up connection event handlers
        $this->connection->on('close', function () {
            $this->disconnect();
        });
    }

    /**
     * Complete the WebSocket handshake
     */
    public function completeHandshake(array $headers = []): void
    {
        $this->handshakeCompleted = true;
        $this->headers = $headers;
    }

    /**
     * Check if handshake is completed
     */
    public function isHandshakeCompleted(): bool
    {
        return $this->handshakeCompleted;
    }

    /**
     * Get handshake headers
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Send a message to the client
     */
    public function send(string $message): void
    {
        if (!$this->connected || !$this->handshakeCompleted) {
            throw new InvalidArgumentException('Cannot send message: connection not ready');
        }

        $this->updateActivity();
        
        // Create WebSocket frame
        $frame = new Frame($message, true, Frame::OP_TEXT);
        $this->connection->write($frame->getContents());
    }

    /**
     * Send a ping frame
     */
    public function ping(string $data = ''): void
    {
        if (!$this->connected || !$this->handshakeCompleted) {
            return;
        }

        $frame = new Frame($data, true, Frame::OP_PING);
        $this->connection->write($frame->getContents());
    }

    /**
     * Send a pong frame
     */
    public function pong(string $data = ''): void
    {
        if (!$this->connected || !$this->handshakeCompleted) {
            return;
        }

        $frame = new Frame($data, true, Frame::OP_PONG);
        $this->connection->write($frame->getContents());
    }

    /**
     * Close the connection
     */
    public function close(int $code = 1000, string $reason = ''): void
    {
        if (!$this->connected) {
            return;
        }

        $this->disconnect();
        
        if ($this->handshakeCompleted) {
            // Send close frame
            $closeData = pack('n', $code) . $reason;
            $frame = new Frame($closeData, true, Frame::OP_CLOSE);
            $this->connection->write($frame->getContents());
        }
        
        $this->connection->close();
    }

    /**
     * Get the underlying connection
     */
    public function getConnection(): ConnectionInterface
    {
        return $this->connection;
    }

    /**
     * Get connection remote address
     */
    public function getRemoteAddress(): ?string
    {
        return $this->connection->getRemoteAddress();
    }

    /**
     * Get connection local address
     */
    public function getLocalAddress(): ?string
    {
        return $this->connection->getLocalAddress();
    }

    /**
     * Get connection statistics with WebSocket specific data
     */
    public function getStats(): array
    {
        $stats = parent::getStats();
        $stats['handshake_completed'] = $this->handshakeCompleted;
        $stats['remote_address'] = $this->getRemoteAddress();
        $stats['local_address'] = $this->getLocalAddress();
        $stats['headers'] = $this->headers;
        
        return $stats;
    }
}