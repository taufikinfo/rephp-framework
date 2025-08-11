<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Interface for processing events from the frontend and routing them to components
 */
interface EventHandlerInterface
{
    /**
     * Handle an event from the frontend
     */
    public function handleEvent(string $sessionId, string $componentId, string $event, array $data): void;

    /**
     * Register an event listener
     */
    public function registerEventListener(string $event, callable $handler): void;

    /**
     * Validate an event and its data
     */
    public function validateEvent(string $event, array $data): bool;

    /**
     * Get available events for a component
     */
    public function getComponentEvents(string $componentId): array;

    /**
     * Check if an event is valid for a component
     */
    public function isValidComponentEvent(string $componentId, string $event): bool;

    /**
     * Sanitize event data for security
     */
    public function sanitizeEventData(array $data): array;
}