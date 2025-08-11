<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Represents a matched route with parameters and component information
 */
class RouteMatch
{
    public function __construct(
        private string $componentClass,
        private array $parameters = [],
        private array $middleware = [],
        private ?string $name = null
    ) {}

    /**
     * Get the component class for this route
     */
    public function getComponentClass(): string
    {
        return $this->componentClass;
    }

    /**
     * Get route parameters
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Get a specific parameter
     */
    public function getParameter(string $key, mixed $default = null): mixed
    {
        return $this->parameters[$key] ?? $default;
    }

    /**
     * Get middleware for this route
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * Get route name
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * Check if route has a specific parameter
     */
    public function hasParameter(string $key): bool
    {
        return array_key_exists($key, $this->parameters);
    }
}