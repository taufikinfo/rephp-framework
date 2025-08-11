<?php

declare(strict_types=1);

namespace Rephp\Core\Exception;

use Exception;

/**
 * Exception thrown when security violations occur
 */
class SecurityException extends Exception
{
    private string $violationType;
    private array $context;

    public function __construct(
        string $message,
        string $violationType = 'unknown',
        array $context = [],
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->violationType = $violationType;
        $this->context = $context;
    }

    public function getViolationType(): string
    {
        return $this->violationType;
    }

    public function getContext(): array
    {
        return $this->context;
    }
}