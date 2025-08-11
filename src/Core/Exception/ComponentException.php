<?php

declare(strict_types=1);

namespace Rephp\Core\Exception;

use Exception;

/**
 * Exception thrown when component-related errors occur
 */
class ComponentException extends Exception
{
    private string $componentId;
    private string $componentClass;

    public function __construct(
        string $message,
        string $componentId = '',
        string $componentClass = '',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->componentId = $componentId;
        $this->componentClass = $componentClass;
    }

    public function getComponentId(): string
    {
        return $this->componentId;
    }

    public function getComponentClass(): string
    {
        return $this->componentClass;
    }
}