<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Mock client connection for testing purposes
 */
class MockClientConnection extends ClientConnection
{
    private array $sentMessages = [];
    private bool $shouldFailSend = false;
    private bool $forcedDisconnected = false;

    /**
     * Send a message to the client
     */
    public function send(string $message): void
    {
        if ($this->shouldFailSend) {
            throw new \RuntimeException('Simulated send failure');
        }

        if (!$this->isConnected()) {
            throw new \RuntimeException('Connection is not active');
        }

        $this->sentMessages[] = [
            'message' => $message,
            'timestamp' => time()
        ];

        $this->updateActivity();
    }

    /**
     * Close the connection
     */
    public function close(): void
    {
        $this->disconnect();
    }

    /**
     * Check if the connection is active (override to include forced disconnection)
     */
    public function isConnected(): bool
    {
        return parent::isConnected() && !$this->forcedDisconnected;
    }

    /**
     * Get all sent messages
     */
    public function getSentMessages(): array
    {
        return $this->sentMessages;
    }

    /**
     * Get the last sent message
     */
    public function getLastSentMessage(): ?string
    {
        if (empty($this->sentMessages)) {
            return null;
        }

        return end($this->sentMessages)['message'];
    }

    /**
     * Clear sent messages history
     */
    public function clearSentMessages(): void
    {
        $this->sentMessages = [];
    }

    /**
     * Simulate send failure
     */
    public function setShouldFailSend(bool $shouldFail): void
    {
        $this->shouldFailSend = $shouldFail;
    }

    /**
     * Force disconnection for testing
     */
    public function forceDisconnect(): void
    {
        $this->forcedDisconnected = true;
    }

    /**
     * Reconnect after forced disconnection
     */
    public function reconnect(): void
    {
        $this->forcedDisconnected = false;
        $this->connected = true;
        $this->updateActivity();
    }

    /**
     * Get the number of sent messages
     */
    public function getSentMessageCount(): int
    {
        return count($this->sentMessages);
    }

    /**
     * Check if a specific message was sent
     */
    public function wasMessageSent(string $message): bool
    {
        foreach ($this->sentMessages as $sentMessage) {
            if ($sentMessage['message'] === $message) {
                return true;
            }
        }
        return false;
    }
}