<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\ComponentInspector;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\DebugConsole;
use Rephp\Core\Component;

class TestableComponent extends Component
{
    protected array $state = ['count' => 0, 'name' => 'test'];
    
    public function render(): string
    {
        return '<div>Test Component</div>';
    }
    
    public function onClick(array $data): void
    {
        $this->setState(['count' => $this->state['count'] + 1]);
    }
    
    public function onSubmit(array $data): void
    {
        // Test event handler
    }
    
    private function privateMethod(): void
    {
        // Private method for testing
    }
    
    protected function protectedMethod(): void
    {
        // Protected method for testing
    }
}

class ComponentInspectorTest extends TestCase
{
    private ComponentInspector $inspector;
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private DebugConsole $debugConsole;

    protected function setUp(): void
    {
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $this->debugConsole = new DebugConsole($this->componentManager, $this->stateManager);
        $this->inspector = new ComponentInspector(
            $this->componentManager,
            $this->stateManager,
            $this->debugConsole
        );

        // Register the test component class
        $this->componentManager->registerComponentClass(TestableComponent::class);
    }

    public function testInspectNonExistentComponent(): void
    {
        $result = $this->inspector->inspectComponent('non-existent');
        
        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('Component not found', $result['error']);
    }

    public function testInspectComponent(): void
    {
        // Create and register a component
        $component = $this->componentManager->createAndRegister(
            TestableComponent::class,
            'session1',
            ['prop1' => 'value1', 'prop2' => 42]
        );

        $result = $this->inspector->inspectComponent($component->getId());

        // Test basic info
        $this->assertArrayHasKey('basic', $result);
        $basic = $result['basic'];
        $this->assertEquals($component->getId(), $basic['id']);
        $this->assertEquals(TestableComponent::class, $basic['class']);
        $this->assertEquals('session1', $basic['sessionId']);
        $this->assertArrayHasKey('memory_usage', $basic);

        // Test state info
        $this->assertArrayHasKey('state', $result);
        $state = $result['state'];
        $this->assertEquals(['count' => 0, 'name' => 'test'], $state['current']);
        $this->assertArrayHasKey('size', $state);
        $this->assertArrayHasKey('keys', $state);
        $this->assertArrayHasKey('types', $state);
        $this->assertEquals(['count', 'name'], $state['keys']);

        // Test props info
        $this->assertArrayHasKey('props', $result);
        $props = $result['props'];
        $this->assertEquals(['prop1' => 'value1', 'prop2' => 42], $props['current']);
        $this->assertArrayHasKey('types', $props);

        // Test methods info
        $this->assertArrayHasKey('methods', $result);
        $methods = $result['methods'];
        $this->assertIsArray($methods);
        
        // Find the onClick method
        $onClickMethod = null;
        foreach ($methods as $method) {
            if ($method['name'] === 'onClick') {
                $onClickMethod = $method;
                break;
            }
        }
        $this->assertNotNull($onClickMethod);
        $this->assertTrue($onClickMethod['is_event_handler']);

        // Test properties info
        $this->assertArrayHasKey('properties', $result);
        $this->assertIsArray($result['properties']);

        // Test hierarchy info
        $this->assertArrayHasKey('hierarchy', $result);
        $hierarchy = $result['hierarchy'];
        $this->assertArrayHasKey('inheritance_chain', $hierarchy);
        $this->assertArrayHasKey('interfaces', $hierarchy);
        $this->assertArrayHasKey('traits', $hierarchy);

        // Test children info
        $this->assertArrayHasKey('children', $result);
        $children = $result['children'];
        $this->assertEquals(0, $children['count']);
        $this->assertEmpty($children['children']);
    }

    public function testInspectComponentWithDebugConsoleEnabled(): void
    {
        $this->debugConsole->setEnabled(true);

        // Create component and log some state changes
        $component = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');
        $componentId = $component->getId();

        // Log some state changes
        $this->debugConsole->logStateChange('session1', $componentId, [], ['count' => 1]);
        $this->debugConsole->logStateChange('session1', $componentId, ['count' => 1], ['count' => 2]);

        $result = $this->inspector->inspectComponent($componentId);

        // Check that state history is included
        $this->assertArrayHasKey('state', $result);
        $state = $result['state'];
        $this->assertArrayHasKey('history', $state);
        $this->assertArrayHasKey('history_count', $state);
        $this->assertEquals(2, $state['history_count']);
    }

    public function testInspectComponentPerformanceInfo(): void
    {
        $this->debugConsole->setEnabled(true);

        $component = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');
        $componentId = $component->getId();

        // Log some performance metrics
        $this->debugConsole->logPerformance('component_render', 50.0, ['componentId' => $componentId]);
        $this->debugConsole->logPerformance('component_render', 75.0, ['componentId' => $componentId]);

        $result = $this->inspector->inspectComponent($componentId);

        $this->assertArrayHasKey('performance', $result);
        $performance = $result['performance'];
        $this->assertArrayHasKey('render_times', $performance);
        $this->assertArrayHasKey('average_render_time', $performance);
        $this->assertEquals(2, $performance['total_renders']);
        $this->assertEquals(62.5, $performance['average_render_time']);
    }

    public function testInspectComponentEventInfo(): void
    {
        $this->debugConsole->setEnabled(true);

        $component = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');
        $componentId = $component->getId();

        // Log some events
        $this->debugConsole->logEvent('click', 'session1', $componentId);
        $this->debugConsole->logEvent('submit', 'session1', $componentId);
        $this->debugConsole->logEvent('click', 'session1', $componentId);

        $result = $this->inspector->inspectComponent($componentId);

        $this->assertArrayHasKey('events', $result);
        $events = $result['events'];
        $this->assertEquals(3, $events['total_events']);
        $this->assertArrayHasKey('event_types', $events);
        $this->assertEquals(2, $events['event_types']['click']);
        $this->assertEquals(1, $events['event_types']['submit']);
        $this->assertArrayHasKey('recent_events', $events);
    }

    public function testCompareComponents(): void
    {
        // Create two components
        $component1 = $this->componentManager->createAndRegister(
            TestableComponent::class,
            'session1',
            ['prop1' => 'value1']
        );
        $component2 = $this->componentManager->createAndRegister(
            TestableComponent::class,
            'session1',
            ['prop1' => 'value2']
        );

        // Modify states
        $component1->setState(['count' => 5]);
        $component2->setState(['count' => 10]);

        $result = $this->inspector->compareComponents($component1->getId(), $component2->getId());

        // Test class comparison
        $this->assertArrayHasKey('classes', $result);
        $classes = $result['classes'];
        $this->assertEquals(TestableComponent::class, $classes['component1']);
        $this->assertEquals(TestableComponent::class, $classes['component2']);
        $this->assertTrue($classes['same_class']);

        // Test state comparison
        $this->assertArrayHasKey('state', $result);
        $state = $result['state'];
        $this->assertArrayHasKey('diff', $state);

        // Test props comparison
        $this->assertArrayHasKey('props', $result);
        $props = $result['props'];
        $this->assertFalse($props['same_props']);

        // Test children comparison
        $this->assertArrayHasKey('children', $result);
        $children = $result['children'];
        $this->assertEquals(0, $children['component1_count']);
        $this->assertEquals(0, $children['component2_count']);
    }

    public function testCompareNonExistentComponents(): void
    {
        $result = $this->inspector->compareComponents('non-existent1', 'non-existent2');
        
        $this->assertArrayHasKey('error', $result);
        $this->assertEquals('One or both components not found', $result['error']);
    }

    public function testSearchComponents(): void
    {
        // Create multiple components
        $component1 = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');
        $component2 = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');

        // Modify states
        $component1->setState(['count' => 5, 'name' => 'first']);
        $component2->setState(['count' => 10, 'name' => 'second']);

        // Search by class
        $results = $this->inspector->searchComponents('session1', ['class' => 'TestableComponent']);
        $this->assertCount(2, $results);

        // Search by state key
        $results = $this->inspector->searchComponents('session1', ['state_key' => 'count']);
        $this->assertCount(2, $results);

        // Search by state value
        $results = $this->inspector->searchComponents('session1', ['state_value' => 'first']);
        $this->assertCount(1, $results);
        $this->assertEquals($component1->getId(), $results[0]['id']);

        // Search by prop key (components don't have props in this test)
        $results = $this->inspector->searchComponents('session1', ['prop_key' => 'nonexistent']);
        $this->assertEmpty($results);
    }

    public function testSearchComponentsWithProps(): void
    {
        $component = $this->componentManager->createAndRegister(
            TestableComponent::class,
            'session1',
            ['type' => 'button', 'color' => 'blue']
        );

        // Search by prop key
        $results = $this->inspector->searchComponents('session1', ['prop_key' => 'type']);
        $this->assertCount(1, $results);
        $this->assertEquals($component->getId(), $results[0]['id']);

        // Search by non-existent prop key
        $results = $this->inspector->searchComponents('session1', ['prop_key' => 'nonexistent']);
        $this->assertEmpty($results);
    }

    public function testSearchComponentsEmptySession(): void
    {
        $results = $this->inspector->searchComponents('empty-session', []);
        $this->assertEmpty($results);
    }

    public function testInspectComponentWithChildren(): void
    {
        // Create parent and child components
        $parent = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');
        $child1 = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');
        $child2 = $this->componentManager->createAndRegister(TestableComponent::class, 'session1');

        // Add children to parent
        $parent->addChild($child1);
        $parent->addChild($child2);

        $result = $this->inspector->inspectComponent($parent->getId());

        $this->assertArrayHasKey('children', $result);
        $children = $result['children'];
        $this->assertEquals(2, $children['count']);
        $this->assertCount(2, $children['children']);

        // Check child information
        $childInfo = $children['children'][0];
        $this->assertArrayHasKey('id', $childInfo);
        $this->assertArrayHasKey('class', $childInfo);
        $this->assertArrayHasKey('state_size', $childInfo);
        $this->assertArrayHasKey('props_size', $childInfo);
        $this->assertArrayHasKey('children_count', $childInfo);
    }
}