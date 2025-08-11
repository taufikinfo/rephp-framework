<?php

declare(strict_types=1);

namespace Rephp\Core;

use Rephp\Core\Exception\RouteNotFoundException;
use Rephp\Core\Exception\InvalidRouteException;

/**
 * Router implementation for mapping URLs to components
 */
class Router implements RouterInterface
{
    /** @var Route[] */
    private array $routes = [];
    
    /** @var callable[] */
    private array $middleware = [];
    
    /** @var Route[] */
    private array $namedRoutes = [];

    /**
     * Add a route with pattern and component class
     */
    public function addRoute(string $method, string $pattern, string $componentClass, array $middleware = []): void
    {
        if (!class_exists($componentClass)) {
            throw new InvalidRouteException("Component class '{$componentClass}' does not exist");
        }

        if (!is_subclass_of($componentClass, Component::class)) {
            throw new InvalidRouteException("Component class '{$componentClass}' must extend Component");
        }

        $route = new Route($method, $pattern, $componentClass, $middleware);
        $this->routes[] = $route;
    }

    /**
     * Add a named route
     */
    public function addNamedRoute(string $name, string $method, string $pattern, string $componentClass, array $middleware = []): void
    {
        $this->addRoute($method, $pattern, $componentClass, $middleware);
        $route = end($this->routes);
        $route->setName($name);
        $this->namedRoutes[$name] = $route;
    }

    /**
     * Add GET route
     */
    public function get(string $pattern, string $componentClass, array $middleware = []): void
    {
        $this->addRoute('GET', $pattern, $componentClass, $middleware);
    }

    /**
     * Add POST route
     */
    public function post(string $pattern, string $componentClass, array $middleware = []): void
    {
        $this->addRoute('POST', $pattern, $componentClass, $middleware);
    }

    /**
     * Add PUT route
     */
    public function put(string $pattern, string $componentClass, array $middleware = []): void
    {
        $this->addRoute('PUT', $pattern, $componentClass, $middleware);
    }

    /**
     * Add DELETE route
     */
    public function delete(string $pattern, string $componentClass, array $middleware = []): void
    {
        $this->addRoute('DELETE', $pattern, $componentClass, $middleware);
    }

    /**
     * Match a URL against registered routes
     */
    public function match(string $method, string $url): ?RouteMatch
    {
        $method = strtoupper($method);
        
        foreach ($this->routes as $route) {
            if ($route->getMethod() !== $method) {
                continue;
            }

            $match = $route->match($url);
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * Add middleware to be applied to routes
     */
    public function addMiddleware(string $name, callable $middleware): void
    {
        $this->middleware[$name] = $middleware;
    }

    /**
     * Get middleware by name
     */
    public function getMiddleware(string $name): ?callable
    {
        return $this->middleware[$name] ?? null;
    }

    /**
     * Get all registered routes
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    /**
     * Generate URL for a named route
     */
    public function generateUrl(string $name, array $parameters = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new RouteNotFoundException("Named route '{$name}' not found");
        }

        return $this->namedRoutes[$name]->generateUrl($parameters);
    }

    /**
     * Dispatch a route match to create component instance
     */
    public function dispatch(RouteMatch $match, string $sessionId): Component
    {
        $componentClass = $match->getComponentClass();
        $parameters = $match->getParameters();

        // Execute middleware before component instantiation
        foreach ($match->getMiddleware() as $middlewareName) {
            $middleware = $this->getMiddleware($middlewareName);
            if ($middleware !== null) {
                $result = $middleware($parameters, $sessionId);
                if ($result === false) {
                    throw new \RuntimeException("Middleware '{$middlewareName}' rejected the request");
                }
            }
        }

        // Create component instance with route parameters as props
        $component = new $componentClass($parameters);
        $component->setSessionId($sessionId);

        return $component;
    }

    /**
     * Clear all routes (useful for testing)
     */
    public function clearRoutes(): void
    {
        $this->routes = [];
        $this->namedRoutes = [];
    }

    /**
     * Get route count
     */
    public function getRouteCount(): int
    {
        return count($this->routes);
    }
}