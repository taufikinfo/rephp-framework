<?php

declare(strict_types=1);

namespace Rephp\Core;

use InvalidArgumentException;
use JsonException;

/**
 * Represents a synchronization message between server and client
 */
class SyncMessage
{
    private string $type;
    private array $payload;
    private int $timestamp;

    public function __construct(string $type, array $payload = [])
    {
        if (empty($type)) {
            throw new InvalidArgumentException('Message type cannot be empty');
        }

        $this->type = $type;
        $this->payload = $payload;
        $this->timestamp = time();
    }

    /**
     * Get the message type
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Get the message payload
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * Get the timestamp
     */
    public function getTimestamp(): int
    {
        return $this->timestamp;
    }

    /**
     * Get a specific payload property
     */
    public function getPayloadProperty(string $key, mixed $default = null): mixed
    {
        return $this->payload[$key] ?? $default;
    }

    /**
     * Set a payload property
     */
    public function setPayloadProperty(string $key, mixed $value): void
    {
        $this->payload[$key] = $value;
    }

    /**
     * Check if a payload property exists
     */
    public function hasPayloadProperty(string $key): bool
    {
        return array_key_exists($key, $this->payload);
    }

    /**
     * Convert to JSON string
     */
    public function toJson(): string
    {
        try {
            return json_encode([
                'type' => $this->type,
                'payload' => $this->payload,
                'timestamp' => $this->timestamp
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Failed to encode message to JSON: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Create instance from JSON string
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Invalid JSON message: ' . $e->getMessage(), 0, $e);
        }

        if (!is_array($data) || !isset($data['type'])) {
            throw new InvalidArgumentException('Invalid message format: missing type');
        }

        $message = new self($data['type'], $data['payload'] ?? []);
        
        if (isset($data['timestamp'])) {
            $message->timestamp = (int) $data['timestamp'];
        }

        return $message;
    }

    /**
     * Convert to array
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'payload' => $this->payload,
            'timestamp' => $this->timestamp
        ];
    }

    /**
     * Create instance from array
     */
    public static function fromArray(array $data): self
    {
        if (!isset($data['type'])) {
            throw new InvalidArgumentException('Invalid message format: missing type');
        }

        $message = new self($data['type'], $data['payload'] ?? []);
        
        if (isset($data['timestamp'])) {
            $message->timestamp = (int) $data['timestamp'];
        }

        return $message;
    }

    /**
     * Check if this is a specific message type
     */
    public function isType(string $type): bool
    {
        return $this->type === $type;
    }

    /**
     * Create a response message
     */
    public function createResponse(string $responseType, array $responsePayload = []): self
    {
        return new self($responseType, array_merge($responsePayload, [
            'in_response_to' => $this->type,
            'original_timestamp' => $this->timestamp
        ]));
    }

    /**
     * Get the size of the message in bytes
     */
    public function getSize(): int
    {
        return strlen($this->toJson());
    }

    /**
     * Clone the message with a new payload
     */
    public function withPayload(array $newPayload): self
    {
        $clone = new self($this->type, $newPayload);
        $clone->timestamp = $this->timestamp;
        return $clone;
    }

    /**
     * Clone the message with additional payload data
     */
    public function withAdditionalPayload(array $additionalPayload): self
    {
        return $this->withPayload(array_merge($this->payload, $additionalPayload));
    }
}