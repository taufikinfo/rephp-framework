<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for routing system
 */
interface RouterInterface
{
    /**
     * Add a route with pattern and component class
     */
    public function addRoute(string $method, string $pattern, string $componentClass, array $middleware = []): void;

    /**
     * Match a URL against registered routes
     */
    public function match(string $method, string $url): ?RouteMatch;

    /**
     * Add middleware to be applied to routes
     */
    public function addMiddleware(string $name, callable $middleware): void;

    /**
     * Get all registered routes
     */
    public function getRoutes(): array;

    /**
     * Generate URL for a named route
     */
    public function generateUrl(string $name, array $parameters = []): string;
}