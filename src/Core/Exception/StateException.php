<?php

declare(strict_types=1);

namespace Rephp\Core\Exception;

use Exception;

/**
 * Exception thrown when state management errors occur
 */
class StateException extends Exception
{
    private string $sessionId;
    private string $componentId;

    public function __construct(
        string $message,
        string $sessionId = '',
        string $componentId = '',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->sessionId = $sessionId;
        $this->componentId = $componentId;
    }

    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    public function getComponentId(): string
    {
        return $this->componentId;
    }
}