<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for managing component lifecycle
 */
interface ComponentManagerInterface
{
    /**
     * Create a new component instance
     */
    public function createComponent(string $className, array $props = []): Component;

    /**
     * Update an existing component's state
     */
    public function updateComponent(string $componentId, array $state): void;

    /**
     * Destroy a component and clean up resources
     */
    public function destroyComponent(string $componentId): void;

    /**
     * Get a component by its ID
     */
    public function getComponent(string $componentId): ?Component;

    /**
     * Get all components for a session
     */
    public function getSessionComponents(string $sessionId): array;

    /**
     * Register a component with the manager
     */
    public function registerComponent(Component $component, string $sessionId): void;

    /**
     * Check if a component exists
     */
    public function hasComponent(string $componentId): bool;

    /**
     * Get all registered components
     */
    public function getAllComponents(): array;

    /**
     * Clear all components for a session
     */
    public function clearSession(string $sessionId): void;

    /**
     * Replace a component with another component
     */
    public function replaceComponent(string $componentId, Component $newComponent): void;
}