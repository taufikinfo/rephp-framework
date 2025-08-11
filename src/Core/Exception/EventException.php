<?php

declare(strict_types=1);

namespace Rephp\Core\Exception;

use Exception;

/**
 * Exception thrown when event handling errors occur
 */
class EventException extends Exception
{
    private string $eventType;
    private string $componentId;
    private array $eventData;

    public function __construct(
        string $message,
        string $eventType = '',
        string $componentId = '',
        array $eventData = [],
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->eventType = $eventType;
        $this->componentId = $componentId;
        $this->eventData = $eventData;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getComponentId(): string
    {
        return $this->componentId;
    }

    public function getEventData(): array
    {
        return $this->eventData;
    }
}