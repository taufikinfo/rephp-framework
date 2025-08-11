<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Represents a single route definition
 */
class Route
{
    private string $compiledPattern;
    private array $parameterNames = [];

    public function __construct(
        private string $method,
        private string $pattern,
        private string $componentClass,
        private array $middleware = [],
        private ?string $name = null
    ) {
        $this->compilePattern();
    }

    /**
     * Get HTTP method
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * Get URL pattern
     */
    public function getPattern(): string
    {
        return $this->pattern;
    }

    /**
     * Get component class
     */
    public function getComponentClass(): string
    {
        return $this->componentClass;
    }

    /**
     * Get middleware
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
     * Set route name
     */
    public function setName(string $name): void
    {
        $this->name = $name;
    }

    /**
     * Match URL against this route
     */
    public function match(string $url): ?RouteMatch
    {
        if (!preg_match($this->compiledPattern, $url, $matches)) {
            return null;
        }

        $parameters = [];
        foreach ($this->parameterNames as $index => $name) {
            if (isset($matches[$index + 1])) {
                $parameters[$name] = $matches[$index + 1];
            }
        }

        return new RouteMatch(
            $this->componentClass,
            $parameters,
            $this->middleware,
            $this->name
        );
    }

    /**
     * Generate URL for this route with given parameters
     */
    public function generateUrl(array $parameters = []): string
    {
        $url = $this->pattern;
        
        // Replace provided parameters
        foreach ($parameters as $key => $value) {
            $url = str_replace('{' . $key . '}', (string)$value, $url);
            $url = str_replace('{' . $key . '?}', (string)$value, $url);
        }
        
        // Remove optional parameters that weren't provided (including their leading slash if present)
        $url = preg_replace('/\/\{[^}]+\?\}/', '', $url);
        $url = preg_replace('/\{[^}]+\?\}/', '', $url);
        
        // Clean up any double slashes that might have been created
        $url = preg_replace('/\/+/', '/', $url);
        
        return $url;
    }

    /**
     * Compile pattern into regex
     */
    private function compilePattern(): void
    {
        $pattern = $this->pattern;
        
        // Extract parameter names
        preg_match_all('/\{([^}]+)\}/', $pattern, $matches);
        $this->parameterNames = [];
        
        foreach ($matches[1] as $paramName) {
            $isOptional = str_ends_with($paramName, '?');
            $cleanName = $isOptional ? substr($paramName, 0, -1) : $paramName;
            $this->parameterNames[] = $cleanName;
        }
        
        // Convert to regex pattern
        // Handle optional parameters - they should match /value or nothing
        $pattern = preg_replace('/\/\{([^}]+)\?\}/', '(?:/([^/]+))?', $pattern); // Optional parameters with leading slash
        $pattern = preg_replace('/\{([^}]+)\?\}/', '([^/]*)', $pattern); // Optional parameters without leading slash
        $pattern = preg_replace('/\{([^}]+)\}/', '([^/]+)', $pattern); // Required parameters
        $pattern = str_replace('/', '\/', $pattern);
        
        $this->compiledPattern = '/^' . $pattern . '$/';
    }
}