<?php

declare(strict_types=1);

namespace Rephp\Core;

use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use DateTime;

/**
 * Component inspector for detailed component analysis and debugging
 */
class ComponentInspector
{
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private DebugConsole $debugConsole;

    public function __construct(
        ComponentManager $componentManager, 
        StateManager $stateManager,
        DebugConsole $debugConsole
    ) {
        $this->componentManager = $componentManager;
        $this->stateManager = $stateManager;
        $this->debugConsole = $debugConsole;
    }

    /**
     * Inspect a component and return detailed information
     */
    public function inspectComponent(string $componentId): array
    {
        $component = $this->componentManager->getComponent($componentId);
        
        if (!$component) {
            return ['error' => 'Component not found'];
        }

        $reflection = new ReflectionClass($component);
        
        return [
            'basic' => $this->getBasicInfo($component),
            'state' => $this->getStateInfo($component),
            'props' => $this->getPropsInfo($component),
            'methods' => $this->getMethodsInfo($reflection),
            'properties' => $this->getPropertiesInfo($reflection),
            'hierarchy' => $this->getHierarchyInfo($component),
            'performance' => $this->getPerformanceInfo($componentId),
            'events' => $this->getEventInfo($componentId),
            'children' => $this->getChildrenInfo($component)
        ];
    }

    /**
     * Get basic component information
     */
    private function getBasicInfo(Component $component): array
    {
        return [
            'id' => $component->getId(),
            'class' => get_class($component),
            'sessionId' => $component->getSessionId(),
            'created' => date('Y-m-d H:i:s'),
            'memory_usage' => $this->getComponentMemoryUsage($component)
        ];
    }

    /**
     * Get component state information
     */
    private function getStateInfo(Component $component): array
    {
        $state = $component->getState();
        $sessionId = $component->getSessionId();
        $componentId = $component->getId();
        
        $stateInfo = [
            'current' => $state,
            'size' => strlen(json_encode($state)),
            'keys' => array_keys($state),
            'types' => []
        ];

        // Analyze state value types
        foreach ($state as $key => $value) {
            $stateInfo['types'][$key] = gettype($value);
        }

        // Get state history if available
        if ($sessionId && $this->debugConsole->isEnabled()) {
            $stateInfo['history'] = $this->debugConsole->getStateHistory($sessionId, $componentId);
            $stateInfo['history_count'] = count($stateInfo['history']);
        }

        return $stateInfo;
    }

    /**
     * Get component props information
     */
    private function getPropsInfo(Component $component): array
    {
        $props = $component->getProps();
        
        return [
            'current' => $props,
            'size' => strlen(json_encode($props)),
            'keys' => array_keys($props),
            'types' => array_map('gettype', $props)
        ];
    }

    /**
     * Get component methods information
     */
    private function getMethodsInfo(ReflectionClass $reflection): array
    {
        $methods = $reflection->getMethods(ReflectionMethod::IS_PUBLIC);
        $methodsInfo = [];

        foreach ($methods as $method) {
            $methodInfo = [
                'name' => $method->getName(),
                'parameters' => [],
                'return_type' => $method->getReturnType() ? $method->getReturnType()->getName() : 'mixed',
                'is_event_handler' => str_starts_with($method->getName(), 'on'),
                'is_abstract' => $method->isAbstract(),
                'is_static' => $method->isStatic(),
                'declaring_class' => $method->getDeclaringClass()->getName()
            ];

            // Get parameter information
            foreach ($method->getParameters() as $param) {
                $paramInfo = [
                    'name' => $param->getName(),
                    'type' => $param->getType() ? $param->getType()->getName() : 'mixed',
                    'has_default' => $param->isDefaultValueAvailable(),
                    'is_optional' => $param->isOptional()
                ];

                if ($param->isDefaultValueAvailable()) {
                    $paramInfo['default'] = $param->getDefaultValue();
                }

                $methodInfo['parameters'][] = $paramInfo;
            }

            $methodsInfo[] = $methodInfo;
        }

        return $methodsInfo;
    }

    /**
     * Get component properties information
     */
    private function getPropertiesInfo(ReflectionClass $reflection): array
    {
        $properties = $reflection->getProperties();
        $propertiesInfo = [];

        foreach ($properties as $property) {
            $propertyInfo = [
                'name' => $property->getName(),
                'visibility' => $this->getPropertyVisibility($property),
                'type' => $property->getType() ? $property->getType()->getName() : 'mixed',
                'is_static' => $property->isStatic(),
                'declaring_class' => $property->getDeclaringClass()->getName(),
                'has_default' => $property->hasDefaultValue()
            ];

            if ($property->hasDefaultValue()) {
                $propertyInfo['default'] = $property->getDefaultValue();
            }

            $propertiesInfo[] = $propertyInfo;
        }

        return $propertiesInfo;
    }

    /**
     * Get component hierarchy information
     */
    private function getHierarchyInfo(Component $component): array
    {
        $reflection = new ReflectionClass($component);
        $hierarchy = [];

        // Build inheritance chain
        $current = $reflection;
        while ($current) {
            $hierarchy[] = [
                'class' => $current->getName(),
                'is_abstract' => $current->isAbstract(),
                'file' => $current->getFileName(),
                'line' => $current->getStartLine()
            ];
            $current = $current->getParentClass();
        }

        return [
            'inheritance_chain' => $hierarchy,
            'interfaces' => $reflection->getInterfaceNames(),
            'traits' => $reflection->getTraitNames()
        ];
    }

    /**
     * Get performance information for a component
     */
    private function getPerformanceInfo(string $componentId): array
    {
        if (!$this->debugConsole->isEnabled()) {
            return ['error' => 'Debug console not enabled'];
        }

        $metrics = $this->debugConsole->getPerformanceMetrics([
            'operation' => 'component_render'
        ]);

        // Filter metrics for this component
        $componentMetrics = array_filter($metrics, function($metric) use ($componentId) {
            return isset($metric['context']['componentId']) && 
                   $metric['context']['componentId'] === $componentId;
        });

        if (empty($componentMetrics)) {
            return ['render_times' => [], 'average_render_time' => 0];
        }

        $renderTimes = array_column($componentMetrics, 'duration');
        
        return [
            'render_times' => $renderTimes,
            'average_render_time' => array_sum($renderTimes) / count($renderTimes),
            'min_render_time' => min($renderTimes),
            'max_render_time' => max($renderTimes),
            'total_renders' => count($renderTimes)
        ];
    }

    /**
     * Get event information for a component
     */
    private function getEventInfo(string $componentId): array
    {
        if (!$this->debugConsole->isEnabled()) {
            return ['error' => 'Debug console not enabled'];
        }

        $events = $this->debugConsole->getEventLog(['componentId' => $componentId]);
        
        $eventTypes = [];
        foreach ($events as $event) {
            $type = $event['type'];
            if (!isset($eventTypes[$type])) {
                $eventTypes[$type] = 0;
            }
            $eventTypes[$type]++;
        }

        return [
            'total_events' => count($events),
            'event_types' => $eventTypes,
            'recent_events' => array_slice($events, 0, 10) // Last 10 events
        ];
    }

    /**
     * Get children information
     */
    private function getChildrenInfo(Component $component): array
    {
        $children = $component->getChildren();
        $childrenInfo = [];

        foreach ($children as $childId => $child) {
            $childrenInfo[] = [
                'id' => $childId,
                'class' => get_class($child),
                'state_size' => strlen(json_encode($child->getState())),
                'props_size' => strlen(json_encode($child->getProps())),
                'children_count' => count($child->getChildren())
            ];
        }

        return [
            'count' => count($children),
            'children' => $childrenInfo
        ];
    }

    /**
     * Get property visibility as string
     */
    private function getPropertyVisibility(ReflectionProperty $property): string
    {
        if ($property->isPublic()) {
            return 'public';
        } elseif ($property->isProtected()) {
            return 'protected';
        } elseif ($property->isPrivate()) {
            return 'private';
        }
        return 'unknown';
    }

    /**
     * Estimate component memory usage
     */
    private function getComponentMemoryUsage(Component $component): int
    {
        $memoryBefore = memory_get_usage();
        $serialized = serialize($component);
        $memoryAfter = memory_get_usage();
        
        return strlen($serialized) + ($memoryAfter - $memoryBefore);
    }

    /**
     * Compare two components
     */
    public function compareComponents(string $componentId1, string $componentId2): array
    {
        $component1 = $this->componentManager->getComponent($componentId1);
        $component2 = $this->componentManager->getComponent($componentId2);

        if (!$component1 || !$component2) {
            return ['error' => 'One or both components not found'];
        }

        return [
            'classes' => [
                'component1' => get_class($component1),
                'component2' => get_class($component2),
                'same_class' => get_class($component1) === get_class($component2)
            ],
            'state' => [
                'component1' => $component1->getState(),
                'component2' => $component2->getState(),
                'diff' => $this->stateManager->diffState(
                    $component1->getState(), 
                    $component2->getState()
                )
            ],
            'props' => [
                'component1' => $component1->getProps(),
                'component2' => $component2->getProps(),
                'same_props' => $component1->getProps() === $component2->getProps()
            ],
            'children' => [
                'component1_count' => count($component1->getChildren()),
                'component2_count' => count($component2->getChildren())
            ]
        ];
    }

    /**
     * Search components by criteria
     */
    public function searchComponents(string $sessionId, array $criteria): array
    {
        $components = $this->componentManager->getSessionComponents($sessionId);
        $results = [];

        foreach ($components as $componentId => $component) {
            $matches = true;

            // Check class name
            if (isset($criteria['class']) && !str_contains(get_class($component), $criteria['class'])) {
                $matches = false;
            }

            // Check state properties
            if (isset($criteria['state_key']) && !array_key_exists($criteria['state_key'], $component->getState())) {
                $matches = false;
            }

            // Check state values
            if (isset($criteria['state_value'])) {
                $stateValues = array_values($component->getState());
                if (!in_array($criteria['state_value'], $stateValues, true)) {
                    $matches = false;
                }
            }

            // Check props
            if (isset($criteria['prop_key']) && !array_key_exists($criteria['prop_key'], $component->getProps())) {
                $matches = false;
            }

            if ($matches) {
                $results[] = [
                    'id' => $componentId,
                    'class' => get_class($component),
                    'state' => $component->getState(),
                    'props' => $component->getProps()
                ];
            }
        }

        return $results;
    }
}