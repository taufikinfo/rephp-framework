<?php

declare(strict_types=1);

namespace Rephp\Core\Middleware;

use Rephp\Core\MiddlewareInterface;

/**
 * Authentication middleware for protecting routes
 */
class AuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private array $authenticatedSessions = []
    ) {}

    /**
     * Execute authentication check
     */
    public function execute(array $parameters, string $sessionId): bool
    {
        // Check if session is authenticated
        return in_array($sessionId, $this->authenticatedSessions, true);
    }

    /**
     * Add authenticated session
     */
    public function addAuthenticatedSession(string $sessionId): void
    {
        if (!in_array($sessionId, $this->authenticatedSessions, true)) {
            $this->authenticatedSessions[] = $sessionId;
        }
    }

    /**
     * Remove authenticated session
     */
    public function removeAuthenticatedSession(string $sessionId): void
    {
        $key = array_search($sessionId, $this->authenticatedSessions, true);
        if ($key !== false) {
            unset($this->authenticatedSessions[$key]);
            $this->authenticatedSessions = array_values($this->authenticatedSessions);
        }
    }

    /**
     * Check if session is authenticated
     */
    public function isAuthenticated(string $sessionId): bool
    {
        return in_array($sessionId, $this->authenticatedSessions, true);
    }
}