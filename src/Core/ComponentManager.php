<?php

declare(strict_types=1);

namespace Rephp\Core;

use InvalidArgumentException;
use RuntimeException;

/**
 * Manages component lifecycle, creation, updates, and destruction
 */
class ComponentManager implements ComponentManagerInterface
{
    /**
     * Registry of all components indexed by component ID
     */
    private array $components = [];

    /**
     * Mapping of session ID to component IDs
     */
    private array $sessionComponents = [];

    /**
     * Mapping of component class names to their constructors
     */
    private array $componentClasses = [];

    public function __construct()
    {
        // Component manager is ready to register concrete component classes
    }

    /**
     * Register a component class for creation
     */
    public function registerComponentClass(string $className): void
    {
        if (!class_exists($className)) {
            throw new InvalidArgumentException("Component class '{$className}' does not exist");
        }

        if (!is_subclass_of($className, Component::class) && $className !== Component::class) {
            throw new InvalidArgumentException("Class '{$className}' must extend Component");
        }

        // Check if the class is abstract (cannot be instantiated)
        $reflection = new \ReflectionClass($className);
        if ($reflection->isAbstract()) {
            throw new InvalidArgumentException("Cannot register abstract class '{$className}'");
        }

        $this->componentClasses[$className] = $className;
    }

    /**
     * Create a new component instance
     */
    public function createComponent(string $className, array $props = []): Component
    {
        if (!isset($this->componentClasses[$className])) {
            throw new InvalidArgumentException("Component class '{$className}' is not registered");
        }

        try {
            $component = new $className($props);
            
            if (!$component instanceof Component) {
                throw new RuntimeException("Created object is not a Component instance");
            }

            return $component;
        } catch (\Throwable $e) {
            throw new RuntimeException("Failed to create component '{$className}': " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Register a component with the manager
     */
    public function registerComponent(Component $component, string $sessionId): void
    {
        $componentId = $component->getId();
        
        // Set the session ID on the component
        $component->setSessionId($sessionId);
        
        // Store the component
        $this->components[$componentId] = $component;
        
        // Track session association
        if (!isset($this->sessionComponents[$sessionId])) {
            $this->sessionComponents[$sessionId] = [];
        }
        $this->sessionComponents[$sessionId][$componentId] = $componentId;
    }

    /**
     * Update an existing component's state
     */
    public function updateComponent(string $componentId, array $state): void
    {
        $component = $this->getComponent($componentId);
        
        if ($component === null) {
            throw new InvalidArgumentException("Component with ID '{$componentId}' not found");
        }

        $component->setState($state);
    }

    /**
     * Destroy a component and clean up resources
     */
    public function destroyComponent(string $componentId): void
    {
        $component = $this->getComponent($componentId);
        
        if ($component === null) {
            return; // Component doesn't exist, nothing to destroy
        }

        $sessionId = $component->getSessionId();
        
        // Remove from components registry
        unset($this->components[$componentId]);
        
        // Remove from session tracking
        if ($sessionId && isset($this->sessionComponents[$sessionId])) {
            unset($this->sessionComponents[$sessionId][$componentId]);
            
            // Clean up empty session arrays
            if (empty($this->sessionComponents[$sessionId])) {
                unset($this->sessionComponents[$sessionId]);
            }
        }
    }

    /**
     * Get a component by its ID
     */
    public function getComponent(string $componentId): ?Component
    {
        return $this->components[$componentId] ?? null;
    }

    /**
     * Get all components for a session
     */
    public function getSessionComponents(string $sessionId): array
    {
        if (!isset($this->sessionComponents[$sessionId])) {
            return [];
        }

        $components = [];
        foreach ($this->sessionComponents[$sessionId] as $componentId) {
            if (isset($this->components[$componentId])) {
                $components[$componentId] = $this->components[$componentId];
            }
        }

        return $components;
    }

    /**
     * Check if a component exists
     */
    public function hasComponent(string $componentId): bool
    {
        return isset($this->components[$componentId]);
    }

    /**
     * Get all registered components
     */
    public function getAllComponents(): array
    {
        return $this->components;
    }

    /**
     * Clear all components for a session
     */
    public function clearSession(string $sessionId): void
    {
        if (!isset($this->sessionComponents[$sessionId])) {
            return;
        }

        // Destroy all components in the session
        foreach ($this->sessionComponents[$sessionId] as $componentId) {
            $this->destroyComponent($componentId);
        }
    }

    /**
     * Get statistics about the component manager
     */
    public function getStats(): array
    {
        return [
            'total_components' => count($this->components),
            'total_sessions' => count($this->sessionComponents),
            'registered_classes' => array_keys($this->componentClasses),
            'components_per_session' => array_map('count', $this->sessionComponents)
        ];
    }

    /**
     * Create and register a component in one operation
     */
    public function createAndRegister(string $className, string $sessionId, array $props = []): Component
    {
        $component = $this->createComponent($className, $props);
        $this->registerComponent($component, $sessionId);
        return $component;
    }

    /**
     * Find components by session and class
     */
    public function findComponents(string $sessionId, ?string $className = null): array
    {
        $sessionComponents = $this->getSessionComponents($sessionId);
        
        if ($className === null) {
            return $sessionComponents;
        }

        return array_filter($sessionComponents, function (Component $component) use ($className) {
            return $component instanceof $className;
        });
    }

    /**
     * Replace a component with another component
     */
    public function replaceComponent(string $componentId, Component $newComponent): void
    {
        $oldComponent = $this->getComponent($componentId);
        
        if ($oldComponent === null) {
            throw new InvalidArgumentException("Component with ID '{$componentId}' not found");
        }

        $sessionId = $oldComponent->getSessionId();
        
        // Destroy the old component
        $this->destroyComponent($componentId);
        
        // Register the new component with the same session
        if ($sessionId) {
            $this->registerComponent($newComponent, $sessionId);
        }
    }
}