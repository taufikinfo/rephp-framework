<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Abstract base class for all reactive components
 */
abstract class Component
{
    protected array $state = [];
    protected string $id;
    protected array $children = [];
    protected array $props = [];
    protected ?string $sessionId = null;

    public function __construct(array $props = [])
    {
        $this->id = $this->generateId();
        $this->props = $props;
        $this->initializeState();
    }

    /**
     * Abstract method that must be implemented by all components
     * Returns the HTML representation of the component
     */
    abstract public function render(): string;

    /**
     * Get the component's unique ID
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Set the session ID for this component
     */
    public function setSessionId(string $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    /**
     * Get the session ID for this component
     */
    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    /**
     * Update the component's state
     */
    public function setState(array $newState): void
    {
        $oldState = $this->state;
        $this->state = array_merge($this->state, $newState);
        $this->onStateChanged($oldState, $this->state);
    }

    /**
     * Get the current state
     */
    public function getState(): array
    {
        return $this->state;
    }

    /**
     * Get a specific state property
     */
    public function getStateProperty(string $key, mixed $default = null): mixed
    {
        return $this->state[$key] ?? $default;
    }

    /**
     * Set a specific state property
     */
    public function setStateProperty(string $key, mixed $value): void
    {
        $oldState = $this->state;
        $this->state[$key] = $value;
        $this->onStateChanged($oldState, $this->state);
    }

    /**
     * Get component properties
     */
    public function getProps(): array
    {
        return $this->props;
    }

    /**
     * Get a specific property
     */
    public function getProp(string $key, mixed $default = null): mixed
    {
        return $this->props[$key] ?? $default;
    }

    /**
     * Handle an event triggered from the frontend
     */
    public function handleEvent(string $event, array $data): void
    {
        $methodName = 'on' . ucfirst($event);
        
        if (method_exists($this, $methodName)) {
            $this->$methodName($data);
        } else {
            $this->onUnhandledEvent($event, $data);
        }
    }

    /**
     * Add a child component
     */
    public function addChild(Component $child): void
    {
        $this->children[$child->getId()] = $child;
        if ($this->sessionId !== null) {
            $child->setSessionId($this->sessionId);
        }
    }

    /**
     * Remove a child component
     */
    public function removeChild(string $childId): void
    {
        unset($this->children[$childId]);
    }

    /**
     * Get all child components
     */
    public function getChildren(): array
    {
        return $this->children;
    }

    /**
     * Get a specific child component
     */
    public function getChild(string $childId): ?Component
    {
        return $this->children[$childId] ?? null;
    }

    /**
     * Check if the component should re-render
     */
    public function shouldUpdate(array $newState, array $newProps): bool
    {
        return $newState !== $this->state || $newProps !== $this->props;
    }

    /**
     * Called before the component is rendered
     */
    protected function beforeRender(): void
    {
        // Override in subclasses if needed
    }

    /**
     * Called after the component is rendered
     */
    protected function afterRender(string $html): void
    {
        // Override in subclasses if needed
    }

    /**
     * Called when state changes
     */
    protected function onStateChanged(array $oldState, array $newState): void
    {
        // Override in subclasses if needed
    }

    /**
     * Called when an unhandled event is received
     */
    protected function onUnhandledEvent(string $event, array $data): void
    {
        // Override in subclasses if needed
    }

    /**
     * Initialize the component's default state
     */
    protected function initializeState(): void
    {
        // Override in subclasses to set default state
    }

    /**
     * Generate a unique ID for the component
     */
    private function generateId(): string
    {
        return uniqid(static::class . '_', true);
    }

    /**
     * Get all public methods that can be used as event handlers
     */
    public function getEventHandlers(): array
    {
        $reflection = new \ReflectionClass($this);
        $methods = $reflection->getMethods(\ReflectionMethod::IS_PUBLIC);
        
        $handlers = [];
        foreach ($methods as $method) {
            $name = $method->getName();
            if (str_starts_with($name, 'on') && $name !== 'onUnhandledEvent') {
                $handlers[] = lcfirst(substr($name, 2));
            }
        }
        
        return $handlers;
    }

    /**
     * Serialize component state for transmission
     */
    public function serialize(): array
    {
        return [
            'id' => $this->id,
            'class' => static::class,
            'state' => $this->state,
            'props' => $this->props,
            'children' => array_keys($this->children)
        ];
    }
}