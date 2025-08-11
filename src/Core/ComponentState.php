<?php

declare(strict_types=1);

namespace Rephp\Core;

use DateTime;
use InvalidArgumentException;

/**
 * Represents the state of a component with metadata
 */
class ComponentState
{
    private string $componentId;
    private string $sessionId;
    private array $data;
    private int $version;
    private DateTime $lastModified;

    public function __construct(string $componentId, string $sessionId, array $data, int $version = 1)
    {
        if (empty($componentId)) {
            throw new InvalidArgumentException('Component ID cannot be empty');
        }
        
        if (empty($sessionId)) {
            throw new InvalidArgumentException('Session ID cannot be empty');
        }

        if ($version < 1) {
            throw new InvalidArgumentException('Version must be greater than 0');
        }

        $this->componentId = $componentId;
        $this->sessionId = $sessionId;
        $this->data = $data;
        $this->version = $version;
        $this->lastModified = new DateTime();
    }

    /**
     * Get the component ID
     */
    public function getComponentId(): string
    {
        return $this->componentId;
    }

    /**
     * Get the session ID
     */
    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    /**
     * Get the state data
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Get the version number
     */
    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * Get the last modified timestamp
     */
    public function getLastModified(): DateTime
    {
        return $this->lastModified;
    }

    /**
     * Update the state data and increment version
     */
    public function updateData(array $newData): void
    {
        $this->data = $newData;
        $this->version++;
        $this->lastModified = new DateTime();
    }

    /**
     * Convert to array for serialization
     */
    public function toArray(): array
    {
        return [
            'componentId' => $this->componentId,
            'sessionId' => $this->sessionId,
            'data' => $this->data,
            'version' => $this->version,
            'lastModified' => $this->lastModified->format('Y-m-d H:i:s.u')
        ];
    }

    /**
     * Create instance from array data
     */
    public static function fromArray(array $data): self
    {
        if (!isset($data['componentId'], $data['sessionId'], $data['data'], $data['version'])) {
            throw new InvalidArgumentException('Missing required fields in state data');
        }

        $instance = new self(
            $data['componentId'],
            $data['sessionId'],
            $data['data'],
            $data['version']
        );

        // Set last modified if provided
        if (isset($data['lastModified'])) {
            $lastModified = DateTime::createFromFormat('Y-m-d H:i:s.u', $data['lastModified']);
            if ($lastModified === false) {
                $instance->lastModified = new DateTime();
            } else {
                $instance->lastModified = $lastModified;
            }
        }

        return $instance;
    }

    /**
     * Calculate difference with another ComponentState
     */
    public function diff(ComponentState $other): array
    {
        if ($this->componentId !== $other->componentId) {
            throw new InvalidArgumentException('Cannot diff states from different components');
        }

        $diff = [
            'added' => [],
            'modified' => [],
            'removed' => []
        ];

        $oldData = $this->data;
        $newData = $other->data;

        // Find added and modified keys
        foreach ($newData as $key => $value) {
            if (!array_key_exists($key, $oldData)) {
                $diff['added'][$key] = $value;
            } elseif ($oldData[$key] !== $value) {
                $diff['modified'][$key] = [
                    'old' => $oldData[$key],
                    'new' => $value
                ];
            }
        }

        // Find removed keys
        foreach ($oldData as $key => $value) {
            if (!array_key_exists($key, $newData)) {
                $diff['removed'][$key] = $value;
            }
        }

        return $diff;
    }

    /**
     * Check if this state is newer than another
     */
    public function isNewerThan(ComponentState $other): bool
    {
        if ($this->componentId !== $other->componentId) {
            throw new InvalidArgumentException('Cannot compare states from different components');
        }

        return $this->version > $other->version;
    }

    /**
     * Clone the state with new data
     */
    public function withData(array $newData): self
    {
        return new self(
            $this->componentId,
            $this->sessionId,
            $newData,
            $this->version + 1
        );
    }

    /**
     * Get a specific data property
     */
    public function getDataProperty(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    /**
     * Check if a data property exists
     */
    public function hasDataProperty(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /**
     * Get the size of the state data in bytes
     */
    public function getDataSize(): int
    {
        return strlen(serialize($this->data));
    }
}