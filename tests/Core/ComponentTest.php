<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Component;

class ComponentTest extends TestCase
{
    private TestComponent $component;

    protected function setUp(): void
    {
        $this->component = new TestComponent(['title' => 'Test Title']);
    }

    public function testComponentHasUniqueId(): void
    {
        $component1 = new TestComponent();
        $component2 = new TestComponent();
        
        $this->assertNotEmpty($component1->getId());
        $this->assertNotEmpty($component2->getId());
        $this->assertNotEquals($component1->getId(), $component2->getId());
    }

    public function testComponentIdContainsClassName(): void
    {
        $id = $this->component->getId();
        $this->assertStringContainsString('TestComponent', $id);
    }

    public function testSetAndGetState(): void
    {
        $initialState = $this->component->getState();
        $this->assertEquals(['count' => 0], $initialState);

        $this->component->setState(['count' => 5, 'name' => 'test']);
        $newState = $this->component->getState();
        
        $this->assertEquals(['count' => 5, 'name' => 'test'], $newState);
    }

    public function testSetStateMergesWithExistingState(): void
    {
        $this->component->setState(['count' => 10]);
        $this->component->setState(['name' => 'merged']);
        
        $state = $this->component->getState();
        $this->assertEquals(['count' => 10, 'name' => 'merged'], $state);
    }

    public function testGetStateProperty(): void
    {
        $this->component->setState(['count' => 15, 'name' => 'test']);
        
        $this->assertEquals(15, $this->component->getStateProperty('count'));
        $this->assertEquals('test', $this->component->getStateProperty('name'));
        $this->assertNull($this->component->getStateProperty('nonexistent'));
        $this->assertEquals('default', $this->component->getStateProperty('nonexistent', 'default'));
    }

    public function testSetStateProperty(): void
    {
        $this->component->setStateProperty('count', 25);
        $this->component->setStateProperty('active', true);
        
        $state = $this->component->getState();
        $this->assertEquals(['count' => 25, 'active' => true], $state);
    }

    public function testGetProps(): void
    {
        $props = $this->component->getProps();
        $this->assertEquals(['title' => 'Test Title'], $props);
    }

    public function testGetProp(): void
    {
        $this->assertEquals('Test Title', $this->component->getProp('title'));
        $this->assertNull($this->component->getProp('nonexistent'));
        $this->assertEquals('default', $this->component->getProp('nonexistent', 'default'));
    }

    public function testSessionIdManagement(): void
    {
        $this->assertNull($this->component->getSessionId());
        
        $this->component->setSessionId('session123');
        $this->assertEquals('session123', $this->component->getSessionId());
    }

    public function testChildComponentManagement(): void
    {
        $child1 = new TestComponent(['name' => 'child1']);
        $child2 = new TestComponent(['name' => 'child2']);
        
        $this->component->setSessionId('parent-session');
        $this->component->addChild($child1);
        $this->component->addChild($child2);
        
        $children = $this->component->getChildren();
        $this->assertCount(2, $children);
        $this->assertSame($child1, $children[$child1->getId()]);
        $this->assertSame($child2, $children[$child2->getId()]);
        
        // Check that session ID is propagated to children
        $this->assertEquals('parent-session', $child1->getSessionId());
        $this->assertEquals('parent-session', $child2->getSessionId());
    }

    public function testGetChild(): void
    {
        $child = new TestComponent(['name' => 'child']);
        $this->component->addChild($child);
        
        $retrievedChild = $this->component->getChild($child->getId());
        $this->assertSame($child, $retrievedChild);
        
        $nonExistentChild = $this->component->getChild('nonexistent');
        $this->assertNull($nonExistentChild);
    }

    public function testRemoveChild(): void
    {
        $child = new TestComponent(['name' => 'child']);
        $this->component->addChild($child);
        
        $this->assertCount(1, $this->component->getChildren());
        
        $this->component->removeChild($child->getId());
        $this->assertCount(0, $this->component->getChildren());
    }

    public function testEventHandling(): void
    {
        $this->component->handleEvent('click', ['x' => 10, 'y' => 20]);
        
        // Check that the onClick method was called and state was updated
        $this->assertEquals(['count' => 1, 'lastClick' => ['x' => 10, 'y' => 20]], $this->component->getState());
    }

    public function testUnhandledEvent(): void
    {
        $this->component->handleEvent('unknownEvent', ['data' => 'test']);
        
        // Check that unhandled event was recorded
        $this->assertEquals('unknownEvent', $this->component->getLastUnhandledEvent());
    }

    public function testGetEventHandlers(): void
    {
        $handlers = $this->component->getEventHandlers();
        
        $this->assertContains('click', $handlers);
        $this->assertContains('change', $handlers);
        $this->assertNotContains('unhandledEvent', $handlers); // onUnhandledEvent should be excluded
    }

    public function testShouldUpdate(): void
    {
        $currentState = $this->component->getState();
        $currentProps = $this->component->getProps();
        
        // Same state and props should not trigger update
        $this->assertFalse($this->component->shouldUpdate($currentState, $currentProps));
        
        // Different state should trigger update
        $this->assertTrue($this->component->shouldUpdate(['count' => 1], $currentProps));
        
        // Different props should trigger update
        $this->assertTrue($this->component->shouldUpdate($currentState, ['title' => 'New Title']));
    }

    public function testSerialization(): void
    {
        $child = new TestComponent(['name' => 'child']);
        $this->component->addChild($child);
        $this->component->setState(['count' => 5]);
        
        $serialized = $this->component->serialize();
        
        $this->assertArrayHasKey('id', $serialized);
        $this->assertArrayHasKey('class', $serialized);
        $this->assertArrayHasKey('state', $serialized);
        $this->assertArrayHasKey('props', $serialized);
        $this->assertArrayHasKey('children', $serialized);
        
        $this->assertEquals(TestComponent::class, $serialized['class']);
        $this->assertEquals(['count' => 5], $serialized['state']);
        $this->assertEquals(['title' => 'Test Title'], $serialized['props']);
        $this->assertContains($child->getId(), $serialized['children']);
    }

    public function testRenderMethodIsAbstract(): void
    {
        $reflection = new \ReflectionClass(Component::class);
        $renderMethod = $reflection->getMethod('render');
        
        $this->assertTrue($renderMethod->isAbstract());
    }

    public function testStateChangeCallback(): void
    {
        $this->component->setState(['count' => 10]);
        
        // TestComponent tracks state changes
        $this->assertTrue($this->component->wasStateChangeCalled());
    }
}

/**
 * Test implementation of Component for testing purposes
 */
class TestComponent extends Component
{
    private ?string $lastUnhandledEvent = null;
    private bool $stateChangeCalled = false;

    protected function initializeState(): void
    {
        $this->state = ['count' => 0];
    }

    public function render(): string
    {
        $title = $this->getProp('title', 'Default Title');
        $count = $this->getStateProperty('count', 0);
        
        return "<div id=\"{$this->getId()}\"><h1>{$title}</h1><p>Count: {$count}</p></div>";
    }

    public function onClick(array $data): void
    {
        $this->setState([
            'count' => $this->getStateProperty('count', 0) + 1,
            'lastClick' => $data
        ]);
    }

    public function onChange(array $data): void
    {
        $this->setState(['lastChange' => $data]);
    }

    protected function onUnhandledEvent(string $event, array $data): void
    {
        $this->lastUnhandledEvent = $event;
    }

    protected function onStateChanged(array $oldState, array $newState): void
    {
        $this->stateChangeCalled = true;
    }

    public function getLastUnhandledEvent(): ?string
    {
        return $this->lastUnhandledEvent;
    }

    public function wasStateChangeCalled(): bool
    {
        return $this->stateChangeCalled;
    }
}