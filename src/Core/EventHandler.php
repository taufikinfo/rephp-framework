<?php

declare(strict_types=1);

namespace Rephp\Core;

use Rephp\Core\Exception\SecurityException;
use Rephp\Core\Exception\EventException;
use InvalidArgumentException;

/**
 * Handles events from the frontend and routes them to component methods
 */
class EventHandler implements EventHandlerInterface
{
    private ComponentManagerInterface $componentManager;
    private StateManagerInterface $stateManager;
    private EventBinder $eventBinder;
    private array $eventListeners = [];
    private array $csrfTokens = [];
    private array $allowedEvents = [
        'click', 'input', 'change', 'submit', 'focus', 'blur', 'keyup', 'keydown', 'keypress'
    ];

    public function __construct(
        ComponentManagerInterface $componentManager,
        StateManagerInterface $stateManager,
        ?EventBinder $eventBinder = null
    ) {
        $this->componentManager = $componentManager;
        $this->stateManager = $stateManager;
        $this->eventBinder = $eventBinder ?? new EventBinder();
    }

    /**
     * Handle an event from the frontend
     */
    public function handleEvent(string $sessionId, string $componentId, string $event, array $data): void
    {
        try {
            // Validate the event
            if (!$this->validateEvent($event, $data)) {
                throw new SecurityException("Invalid event: {$event}");
            }

            // Get the component first
            $component = $this->componentManager->getComponent($componentId);
            if ($component === null) {
                throw new EventException("Component not found: {$componentId}");
            }

            // Verify the component belongs to the session
            if ($component->getSessionId() !== $sessionId) {
                throw new SecurityException("Component does not belong to session");
            }

            // Check if the event is valid for this component
            if (!$this->isValidComponentEventForInstance($component, $event)) {
                throw new EventException("Event '{$event}' is not valid for component '{$componentId}'");
            }

            // Sanitize event data
            $sanitizedData = $this->sanitizeEventData($data);

            // Validate CSRF token for state-changing events
            if ($this->isStateChangingEvent($event)) {
                $this->validateCsrfToken($sessionId, $sanitizedData);
            }

            // Store the old state for comparison
            $oldState = $component->getState();

            // Register component with event binder if not already registered
            if (!$this->eventBinder->hasEventHandler($componentId, $event)) {
                $this->eventBinder->registerComponent($component);
            }

            // Use EventBinder to invoke the event handler method
            $result = null;
            $eventResult = null;
            if ($this->eventBinder->hasEventHandler($componentId, $event)) {
                $result = $this->eventBinder->invokeEventHandler($component, $event, $sanitizedData);
                
                // Process the result
                $eventResult = $this->eventBinder->processEventResult($result, $component);
            } else {
                // Fallback to the old method
                $component->handleEvent($event, $sanitizedData);
                $eventResult = ['success' => true, 'stateChanged' => false, 'shouldRerender' => false];
            }

            // Check if state changed and update state manager
            $newState = $component->getState();
            if ($oldState !== $newState) {
                $this->stateManager->setState($sessionId, $componentId, $newState);
                $eventResult['stateChanged'] = true;
                $eventResult['newState'] = $newState;
            }

            // Trigger registered event listeners
            $this->triggerEventListeners($event, [
                'sessionId' => $sessionId,
                'componentId' => $componentId,
                'data' => $sanitizedData,
                'oldState' => $oldState,
                'newState' => $newState,
                'result' => $eventResult ?? null
            ]);

        } catch (SecurityException $e) {
            // Log security violations
            error_log("Security violation in event handling: " . $e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            throw new EventException("Failed to handle event '{$event}': " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Register an event listener
     */
    public function registerEventListener(string $event, callable $handler): void
    {
        if (!isset($this->eventListeners[$event])) {
            $this->eventListeners[$event] = [];
        }
        $this->eventListeners[$event][] = $handler;
    }

    /**
     * Validate an event and its data
     */
    public function validateEvent(string $event, array $data): bool
    {
        // Check if event type is allowed
        if (!in_array($event, $this->allowedEvents, true)) {
            return false;
        }

        // Validate event name format
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $event)) {
            return false;
        }

        // Validate data structure
        if (!$this->validateEventData($data)) {
            return false;
        }

        return true;
    }

    /**
     * Get available events for a component
     */
    public function getComponentEvents(string $componentId): array
    {
        $component = $this->componentManager->getComponent($componentId);
        if ($component === null) {
            return [];
        }

        // Register component with event binder if not already registered
        $binderEvents = $this->eventBinder->getComponentEvents($componentId);
        if (empty($binderEvents)) {
            $this->eventBinder->registerComponent($component);
            $binderEvents = $this->eventBinder->getComponentEvents($componentId);
        }

        // Merge with component's own event handlers for backward compatibility
        $componentEvents = $component->getEventHandlers();
        
        return array_unique(array_merge($binderEvents, $componentEvents));
    }

    /**
     * Check if an event is valid for a component
     */
    public function isValidComponentEvent(string $componentId, string $event): bool
    {
        $availableEvents = $this->getComponentEvents($componentId);
        return in_array($event, $availableEvents, true);
    }

    /**
     * Check if an event is valid for a component instance
     */
    private function isValidComponentEventForInstance(Component $component, string $event): bool
    {
        $componentId = $component->getId();
        
        // Check EventBinder first
        if (!$this->eventBinder->hasEventHandler($componentId, $event)) {
            $this->eventBinder->registerComponent($component);
        }
        
        if ($this->eventBinder->hasEventHandler($componentId, $event)) {
            return true;
        }
        
        // Fallback to component's own event handlers
        $availableEvents = $component->getEventHandlers();
        return in_array($event, $availableEvents, true);
    }

    /**
     * Sanitize event data for security
     */
    public function sanitizeEventData(array $data): array
    {
        $sanitized = [];
        
        foreach ($data as $key => $value) {
            // Sanitize key
            $sanitizedKey = $this->sanitizeString($key);
            
            // Sanitize value based on type
            if (is_string($value)) {
                $sanitized[$sanitizedKey] = $this->sanitizeString($value);
            } elseif (is_array($value)) {
                $sanitized[$sanitizedKey] = $this->sanitizeEventData($value);
            } elseif (is_numeric($value)) {
                $sanitized[$sanitizedKey] = $value;
            } elseif (is_bool($value)) {
                $sanitized[$sanitizedKey] = $value;
            } elseif ($value === null) {
                $sanitized[$sanitizedKey] = null;
            } else {
                // Convert other types to string and sanitize
                $sanitized[$sanitizedKey] = $this->sanitizeString((string) $value);
            }
        }

        return $sanitized;
    }

    /**
     * Generate a CSRF token for a session
     */
    public function generateCsrfToken(string $sessionId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->csrfTokens[$sessionId] = $token;
        return $token;
    }

    /**
     * Get the CSRF token for a session
     */
    public function getCsrfToken(string $sessionId): ?string
    {
        return $this->csrfTokens[$sessionId] ?? null;
    }

    /**
     * Validate CSRF token
     */
    private function validateCsrfToken(string $sessionId, array $data): void
    {
        if (!isset($data['_csrf_token'])) {
            throw new SecurityException("CSRF token missing");
        }

        $providedToken = $data['_csrf_token'];
        $expectedToken = $this->csrfTokens[$sessionId] ?? null;

        if ($expectedToken === null) {
            throw new SecurityException("No CSRF token found for session");
        }

        if (!hash_equals($expectedToken, $providedToken)) {
            throw new SecurityException("Invalid CSRF token");
        }
    }

    /**
     * Check if an event is state-changing
     */
    private function isStateChangingEvent(string $event): bool
    {
        $stateChangingEvents = ['click', 'submit', 'change', 'input'];
        return in_array($event, $stateChangingEvents, true);
    }

    /**
     * Validate event data structure
     */
    private function validateEventData(array $data): bool
    {
        // Check for maximum nesting depth
        if ($this->getArrayDepth($data) > 10) {
            return false;
        }

        // Check for maximum data size (prevent DoS)
        if ($this->getArraySize($data) > 1000) {
            return false;
        }

        return true;
    }

    /**
     * Sanitize a string value
     */
    private function sanitizeString(string $value): string
    {
        // Remove null bytes
        $value = str_replace("\0", '', $value);
        
        // Trim whitespace
        $value = trim($value);
        
        // Limit length to prevent DoS
        if (strlen($value) > 10000) {
            $value = substr($value, 0, 10000);
        }

        // HTML encode to prevent XSS
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Get the depth of a nested array
     */
    private function getArrayDepth(array $array): int
    {
        $maxDepth = 1;
        
        foreach ($array as $value) {
            if (is_array($value)) {
                $depth = $this->getArrayDepth($value) + 1;
                if ($depth > $maxDepth) {
                    $maxDepth = $depth;
                }
            }
        }

        return $maxDepth;
    }

    /**
     * Get the total size of an array (number of elements recursively)
     */
    private function getArraySize(array $array): int
    {
        $size = count($array);
        
        foreach ($array as $value) {
            if (is_array($value)) {
                $size += $this->getArraySize($value);
            }
        }

        return $size;
    }

    /**
     * Trigger registered event listeners
     */
    private function triggerEventListeners(string $event, array $context): void
    {
        if (!isset($this->eventListeners[$event])) {
            return;
        }

        foreach ($this->eventListeners[$event] as $listener) {
            try {
                $listener($context);
            } catch (\Throwable $e) {
                // Log listener errors but don't stop processing
                error_log("Event listener error for '{$event}': " . $e->getMessage());
            }
        }
    }

    /**
     * Clear CSRF tokens for a session
     */
    public function clearSessionTokens(string $sessionId): void
    {
        unset($this->csrfTokens[$sessionId]);
    }

    /**
     * Get the EventBinder instance
     */
    public function getEventBinder(): EventBinder
    {
        return $this->eventBinder;
    }

    /**
     * Get event handler metadata for a component
     */
    public function getEventHandlerMetadata(string $componentId): array
    {
        return $this->eventBinder->getEventHandlerMetadata($componentId);
    }

    /**
     * Check if an event handler should trigger component re-rendering
     */
    public function shouldTriggerRerender(string $componentId, string $event): bool
    {
        $info = $this->eventBinder->getEventHandlerInfo($componentId, $event);
        if ($info === null) {
            return false;
        }
        
        // Always re-render if the method can return state changes
        $returnType = $info['returnType'];
        if ($returnType === 'array' || $returnType === null) {
            return true;
        }
        
        return false;
    }

    /**
     * Get statistics about the event handler
     */
    public function getStats(): array
    {
        return [
            'registered_listeners' => array_map('count', $this->eventListeners),
            'active_csrf_tokens' => count($this->csrfTokens),
            'allowed_events' => $this->allowedEvents,
            'event_binder' => $this->eventBinder->getStats()
        ];
    }
}