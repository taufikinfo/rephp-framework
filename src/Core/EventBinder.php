<?php

declare(strict_types=1);

namespace Rephp\Core;

use Rephp\Core\Exception\EventException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionException;

/**
 * Handles automatic event binding and method invocation for components
 */
class EventBinder
{
    private array $componentBindings = [];
    private array $methodCache = [];

    /**
     * Register event bindings for a component
     */
    public function registerComponent(Component $component): void
    {
        $componentId = $component->getId();
        $this->componentBindings[$componentId] = $this->extractEventBindings($component);
    }

    /**
     * Unregister event bindings for a component
     */
    public function unregisterComponent(string $componentId): void
    {
        unset($this->componentBindings[$componentId]);
        unset($this->methodCache[$componentId]);
    }

    /**
     * Invoke an event handler method on a component
     */
    public function invokeEventHandler(Component $component, string $event, array $data): mixed
    {
        $componentId = $component->getId();
        
        if (!isset($this->componentBindings[$componentId])) {
            $this->registerComponent($component);
        }

        $bindings = $this->componentBindings[$componentId];
        
        if (!isset($bindings[$event])) {
            throw new EventException("No handler found for event '{$event}' on component '{$componentId}'");
        }

        $methodName = $bindings[$event]['method'];
        $parameters = $bindings[$event]['parameters'];

        try {
            // Get reflection method (cached)
            $reflectionMethod = $this->getReflectionMethod($component, $methodName);
            
            // Bind parameters
            $boundParameters = $this->bindParameters($reflectionMethod, $data, $parameters);
            
            // Invoke the method
            $result = $reflectionMethod->invokeArgs($component, $boundParameters);
            
            return $result;
            
        } catch (ReflectionException $e) {
            throw new EventException("Failed to invoke event handler '{$methodName}': " . $e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            throw new EventException("Error in event handler '{$methodName}': " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Get available events for a component
     */
    public function getComponentEvents(string $componentId): array
    {
        return array_keys($this->componentBindings[$componentId] ?? []);
    }

    /**
     * Check if a component has a specific event handler
     */
    public function hasEventHandler(string $componentId, string $event): bool
    {
        return isset($this->componentBindings[$componentId][$event]);
    }

    /**
     * Get event handler information for a component
     */
    public function getEventHandlerInfo(string $componentId, string $event): ?array
    {
        return $this->componentBindings[$componentId][$event] ?? null;
    }

    /**
     * Get all event handler metadata for a component
     */
    public function getEventHandlerMetadata(string $componentId): array
    {
        $bindings = $this->componentBindings[$componentId] ?? [];
        $metadata = [];
        
        foreach ($bindings as $event => $binding) {
            $metadata[$event] = [
                'method' => $binding['method'],
                'parameters' => $binding['parameters'],
                'returnType' => $binding['returnType'],
                'isStatic' => $binding['isStatic'],
                'hasAttribute' => $binding['hasAttribute'] ?? false,
                'parameterCount' => count($binding['parameters']),
                'requiredParameterCount' => count(array_filter($binding['parameters'], fn($p) => !$p['isOptional']))
            ];
        }
        
        return $metadata;
    }

    /**
     * Extract event bindings from a component using reflection
     */
    private function extractEventBindings(Component $component): array
    {
        $bindings = [];
        
        try {
            $reflection = new ReflectionClass($component);
            $methods = $reflection->getMethods(ReflectionMethod::IS_PUBLIC);
            
            foreach ($methods as $method) {
                $methodName = $method->getName();
                
                // Skip magic methods and inherited methods from Component base class
                if ($this->shouldSkipMethod($methodName, $method)) {
                    continue;
                }
                
                // Check for event handler methods (starting with 'on')
                if (str_starts_with($methodName, 'on') && strlen($methodName) > 2) {
                    $eventName = lcfirst(substr($methodName, 2));
                    $bindings[$eventName] = [
                        'method' => $methodName,
                        'parameters' => $this->extractParameterInfo($method),
                        'returnType' => $method->getReturnType()?->getName(),
                        'isStatic' => $method->isStatic()
                    ];
                }
                
                // Check for methods with event attributes
                $attributes = $method->getAttributes();
                foreach ($attributes as $attribute) {
                    $attributeName = $attribute->getName();
                    if ($attributeName === 'Rephp\\Core\\Attributes\\EventHandler' || 
                        $attributeName === 'EventHandler') {
                        $args = $attribute->getArguments();
                        $eventName = $args[0] ?? lcfirst($methodName);
                        $bindings[$eventName] = [
                            'method' => $methodName,
                            'parameters' => $this->extractParameterInfo($method),
                            'returnType' => $method->getReturnType()?->getName(),
                            'isStatic' => $method->isStatic(),
                            'hasAttribute' => true
                        ];
                    }
                }
            }
            
        } catch (ReflectionException $e) {
            throw new EventException("Failed to extract event bindings: " . $e->getMessage(), 0, $e);
        }
        
        return $bindings;
    }

    /**
     * Check if a method should be skipped during binding extraction
     */
    private function shouldSkipMethod(string $methodName, ReflectionMethod $method): bool
    {
        // Skip magic methods
        if (str_starts_with($methodName, '__')) {
            return true;
        }
        
        // Skip methods from Component base class that shouldn't be event handlers
        $skipMethods = [
            'getId', 'setSessionId', 'getSessionId', 'setState', 'getState', 
            'getStateProperty', 'setStateProperty', 'getProps', 'getProp',
            'addChild', 'removeChild', 'getChildren', 'getChild', 'shouldUpdate',
            'serialize', 'getEventHandlers', 'handleEvent'
        ];
        
        if (in_array($methodName, $skipMethods, true)) {
            return true;
        }
        
        // Skip if method is from Component class and not overridden
        if ($method->getDeclaringClass()->getName() === Component::class) {
            return true;
        }
        
        return false;
    }

    /**
     * Extract parameter information from a method
     */
    private function extractParameterInfo(ReflectionMethod $method): array
    {
        $parameters = [];
        
        foreach ($method->getParameters() as $param) {
            $parameters[] = [
                'name' => $param->getName(),
                'type' => $param->getType()?->getName(),
                'isOptional' => $param->isOptional(),
                'defaultValue' => $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null,
                'allowsNull' => $param->allowsNull()
            ];
        }
        
        return $parameters;
    }

    /**
     * Get cached reflection method
     */
    private function getReflectionMethod(Component $component, string $methodName): ReflectionMethod
    {
        $componentId = $component->getId();
        $cacheKey = $componentId . '::' . $methodName;
        
        if (!isset($this->methodCache[$cacheKey])) {
            $reflection = new ReflectionClass($component);
            $this->methodCache[$cacheKey] = $reflection->getMethod($methodName);
        }
        
        return $this->methodCache[$cacheKey];
    }

    /**
     * Bind parameters for method invocation
     */
    private function bindParameters(ReflectionMethod $method, array $eventData, array $parameterInfo): array
    {
        $boundParameters = [];
        $parameters = $method->getParameters();
        
        foreach ($parameters as $index => $param) {
            $paramName = $param->getName();
            $paramInfo = $parameterInfo[$index] ?? null;
            
            if ($paramInfo === null) {
                throw new EventException("Parameter info missing for '{$paramName}'");
            }
            
            // Try to bind parameter from event data
            $value = $this->bindParameter($param, $eventData, $paramInfo);
            $boundParameters[] = $value;
        }
        
        return $boundParameters;
    }

    /**
     * Bind a single parameter
     */
    private function bindParameter(ReflectionParameter $param, array $eventData, array $paramInfo): mixed
    {
        $paramName = $param->getName();
        
        // Special parameter names that map to specific event data
        switch ($paramName) {
            case 'event':
            case 'eventData':
                return $eventData;
                
            case 'target':
                return $eventData['target'] ?? null;
                
            case 'value':
                return $eventData['value'] ?? null;
                
            case 'data':
                return $eventData['data'] ?? $eventData;
        }
        
        // Try to find parameter in event data by name
        if (array_key_exists($paramName, $eventData)) {
            $value = $eventData[$paramName];
            return $this->castParameterValue($value, $paramInfo);
        }
        
        // Use default value if available
        if ($param->isOptional()) {
            return $param->getDefaultValue();
        }
        
        // Check if null is allowed
        if ($param->allowsNull()) {
            return null;
        }
        
        throw new EventException("Required parameter '{$paramName}' not found in event data");
    }

    /**
     * Cast parameter value to the expected type
     */
    private function castParameterValue(mixed $value, array $paramInfo): mixed
    {
        $type = $paramInfo['type'];
        
        if ($type === null || $value === null) {
            return $value;
        }
        
        return match ($type) {
            'string' => (string) $value,
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => (bool) $value,
            'array' => is_array($value) ? $value : [$value],
            default => $value
        };
    }

    /**
     * Process the result of an event handler method
     */
    public function processEventResult(mixed $result, Component $component): array
    {
        $response = [
            'success' => true,
            'result' => $result,
            'stateChanged' => false,
            'newState' => null,
            'actions' => [],
            'shouldRerender' => false,
            'affectedComponents' => []
        ];
        
        // If result is an array, it might contain special instructions
        if (is_array($result)) {
            // Handle state updates
            if (isset($result['state'])) {
                $oldState = $component->getState();
                $component->setState($result['state']);
                $response['stateChanged'] = true;
                $response['newState'] = $component->getState();
                $response['shouldRerender'] = true;
                $response['affectedComponents'][] = $component->getId();
            }
            
            // Handle explicit re-render requests
            if (isset($result['rerender']) && $result['rerender'] === true) {
                $response['shouldRerender'] = true;
                $response['affectedComponents'][] = $component->getId();
            }
            
            // Handle affected components for re-rendering
            if (isset($result['affectedComponents']) && is_array($result['affectedComponents'])) {
                $response['affectedComponents'] = array_merge(
                    $response['affectedComponents'], 
                    $result['affectedComponents']
                );
                $response['shouldRerender'] = true;
            }
            
            // Handle actions
            if (isset($result['actions'])) {
                $response['actions'] = is_array($result['actions']) ? $result['actions'] : [$result['actions']];
            }
            
            // Handle shorthand actions
            if (isset($result['redirect'])) {
                $response['actions'][] = ['type' => 'redirect', 'url' => $result['redirect']];
            }
            
            if (isset($result['message'])) {
                $response['actions'][] = ['type' => 'message', 'content' => $result['message']];
            }
            
            if (isset($result['alert'])) {
                $response['actions'][] = ['type' => 'alert', 'content' => $result['alert']];
            }
            
            if (isset($result['refresh']) && $result['refresh'] === true) {
                $response['actions'][] = ['type' => 'refresh'];
            }
        }
        
        return $response;
    }

    /**
     * Get statistics about event bindings
     */
    public function getStats(): array
    {
        $totalBindings = 0;
        $bindingsByComponent = [];
        
        foreach ($this->componentBindings as $componentId => $bindings) {
            $count = count($bindings);
            $totalBindings += $count;
            $bindingsByComponent[$componentId] = $count;
        }
        
        return [
            'total_components' => count($this->componentBindings),
            'total_bindings' => $totalBindings,
            'bindings_per_component' => $bindingsByComponent,
            'cached_methods' => count($this->methodCache)
        ];
    }

    /**
     * Clear all bindings and cache
     */
    public function clear(): void
    {
        $this->componentBindings = [];
        $this->methodCache = [];
    }
}