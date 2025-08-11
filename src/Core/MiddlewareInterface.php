<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for route middleware
 */
interface MiddlewareInterface
{
    /**
     * Execute middleware logic
     * 
     * @param array $parameters Route parameters
     * @param string $sessionId Current session ID
     * @return bool True to continue, false to reject
     */
    public function execute(array $parameters, string $sessionId): bool;
}