<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\ComponentManager;
use Rephp\Core\Component;
use InvalidArgumentException;
use RuntimeException;

class ComponentManagerTest extends TestCase
{
    private ComponentManager $manager;

    protected function setUp(): void
    {
        $this->manager = new ComponentManager();
        $this->manager->registerComponentClass(ManagerTestComponent::class);
    }

    public function testCreateComponent(): void
    {
        $component = $this->manager->createComponent(ManagerTestComponent::class, ['title' => 'Test']);
        
        $this->assertInstanceOf(ManagerTestComponent::class, $component);
        $this->assertEquals('Test', $component->getProp('title'));
        $this->assertNotEmpty($component->getId());
    }

    public function testCreateComponentWithInvalidClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Component class 'NonExistentClass' is not registered");
        
        $this->manager->createComponent('NonExistentClass');
    }

    public function testRegisterComponentClass(): void
    {
        $this->manager->registerComponentClass(AnotherTestComponent::class);
        
        $component = $this->manager->createComponent(AnotherTestComponent::class);
        $this->assertInstanceOf(AnotherTestComponent::class, $component);
    }

    public function testRegisterNonExistentClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Component class 'NonExistentClass' does not exist");
        
        $this->manager->registerComponentClass('NonExistentClass');
    }

    public function testRegisterNonComponentClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Class 'stdClass' must extend Component");
        
        $this->manager->registerComponentClass(\stdClass::class);
    }

    public function testRegisterComponent(): void
    {
        $component = $this->manager->createComponent(ManagerTestComponent::class);
        $sessionId = 'session123';
        
        $this->manager->registerComponent($component, $sessionId);
        
        $this->assertTrue($this->manager->hasComponent($component->getId()));
        $this->assertSame($component, $this->manager->getComponent($component->getId()));
        $this->assertEquals($sessionId, $component->getSessionId());
    }

    public function testGetComponent(): void
    {
        $component = $this->manager->createComponent(ManagerTestComponent::class);
        $this->manager->registerComponent($component, 'session123');
        
        $retrieved = $this->manager->getComponent($component->getId());
        $this->assertSame($component, $retrieved);
        
        $nonExistent = $this->manager->getComponent('nonexistent');
        $this->assertNull($nonExistent);
    }

    public function testHasComponent(): void
    {
        $component = $this->manager->createComponent(ManagerTestComponent::class);
        
        $this->assertFalse($this->manager->hasComponent($component->getId()));
        
        $this->manager->registerComponent($component, 'session123');
        $this->assertTrue($this->manager->hasComponent($component->getId()));
    }

    public function testUpdateComponent(): void
    {
        $component = $this->manager->createComponent(ManagerTestComponent::class);
        $this->manager->registerComponent($component, 'session123');
        
        $this->manager->updateComponent($component->getId(), ['count' => 5]);
        
        $this->assertEquals(['count' => 5], $component->getState());
    }

    public function testUpdateNonExistentComponent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Component with ID 'nonexistent' not found");
        
        $this->manager->updateComponent('nonexistent', ['count' => 5]);
    }

    public function testDestroyComponent(): void
    {
        $component = $this->manager->createComponent(ManagerTestComponent::class);
        $sessionId = 'session123';
        $this->manager->registerComponent($component, $sessionId);
        
        $this->assertTrue($this->manager->hasComponent($component->getId()));
        
        $this->manager->destroyComponent($component->getId());
        
        $this->assertFalse($this->manager->hasComponent($component->getId()));
        $this->assertNull($this->manager->getComponent($component->getId()));
        $this->assertEmpty($this->manager->getSessionComponents($sessionId));
    }

    public function testDestroyNonExistentComponent(): void
    {
        // Should not throw an exception
        $this->manager->destroyComponent('nonexistent');
        $this->assertTrue(true); // Test passes if no exception is thrown
    }

    public function testGetSessionComponents(): void
    {
        $sessionId = 'session123';
        $component1 = $this->manager->createComponent(ManagerTestComponent::class, ['name' => 'comp1']);
        $component2 = $this->manager->createComponent(ManagerTestComponent::class, ['name' => 'comp2']);
        
        $this->manager->registerComponent($component1, $sessionId);
        $this->manager->registerComponent($component2, $sessionId);
        
        $sessionComponents = $this->manager->getSessionComponents($sessionId);
        
        $this->assertCount(2, $sessionComponents);
        $this->assertContains($component1, $sessionComponents);
        $this->assertContains($component2, $sessionComponents);
    }

    public function testGetSessionComponentsForNonExistentSession(): void
    {
        $components = $this->manager->getSessionComponents('nonexistent');
        $this->assertEmpty($components);
    }

    public function testGetAllComponents(): void
    {
        $component1 = $this->manager->createComponent(ManagerTestComponent::class);
        $component2 = $this->manager->createComponent(ManagerTestComponent::class);
        
        $this->manager->registerComponent($component1, 'session1');
        $this->manager->registerComponent($component2, 'session2');
        
        $allComponents = $this->manager->getAllComponents();
        
        $this->assertCount(2, $allComponents);
        $this->assertContains($component1, $allComponents);
        $this->assertContains($component2, $allComponents);
    }

    public function testClearSession(): void
    {
        $sessionId = 'session123';
        $component1 = $this->manager->createComponent(ManagerTestComponent::class);
        $component2 = $this->manager->createComponent(ManagerTestComponent::class);
        
        $this->manager->registerComponent($component1, $sessionId);
        $this->manager->registerComponent($component2, $sessionId);
        
        $this->assertCount(2, $this->manager->getSessionComponents($sessionId));
        
        $this->manager->clearSession($sessionId);
        
        $this->assertEmpty($this->manager->getSessionComponents($sessionId));
        $this->assertFalse($this->manager->hasComponent($component1->getId()));
        $this->assertFalse($this->manager->hasComponent($component2->getId()));
    }

    public function testClearNonExistentSession(): void
    {
        // Should not throw an exception
        $this->manager->clearSession('nonexistent');
        $this->assertTrue(true); // Test passes if no exception is thrown
    }

    public function testGetStats(): void
    {
        $component1 = $this->manager->createComponent(ManagerTestComponent::class);
        $component2 = $this->manager->createComponent(ManagerTestComponent::class);
        
        $this->manager->registerComponent($component1, 'session1');
        $this->manager->registerComponent($component2, 'session1');
        
        $stats = $this->manager->getStats();
        
        $this->assertEquals(2, $stats['total_components']);
        $this->assertEquals(1, $stats['total_sessions']);
        $this->assertContains(ManagerTestComponent::class, $stats['registered_classes']);
        $this->assertEquals(['session1' => 2], $stats['components_per_session']);
    }

    public function testCreateAndRegister(): void
    {
        $component = $this->manager->createAndRegister(ManagerTestComponent::class, 'session123', ['title' => 'Test']);
        
        $this->assertInstanceOf(ManagerTestComponent::class, $component);
        $this->assertEquals('Test', $component->getProp('title'));
        $this->assertEquals('session123', $component->getSessionId());
        $this->assertTrue($this->manager->hasComponent($component->getId()));
    }

    public function testFindComponents(): void
    {
        $this->manager->registerComponentClass(AnotherTestComponent::class);
        
        $sessionId = 'session123';
        $testComponent = $this->manager->createAndRegister(ManagerTestComponent::class, $sessionId);
        $anotherComponent = $this->manager->createAndRegister(AnotherTestComponent::class, $sessionId);
        
        // Find all components in session
        $allComponents = $this->manager->findComponents($sessionId);
        $this->assertCount(2, $allComponents);
        
        // Find specific component type
        $testComponents = $this->manager->findComponents($sessionId, ManagerTestComponent::class);
        $this->assertCount(1, $testComponents);
        $this->assertContains($testComponent, $testComponents);
        
        $anotherComponents = $this->manager->findComponents($sessionId, AnotherTestComponent::class);
        $this->assertCount(1, $anotherComponents);
        $this->assertContains($anotherComponent, $anotherComponents);
    }

    public function testMultipleSessionsIsolation(): void
    {
        $component1 = $this->manager->createAndRegister(ManagerTestComponent::class, 'session1');
        $component2 = $this->manager->createAndRegister(ManagerTestComponent::class, 'session2');
        
        $session1Components = $this->manager->getSessionComponents('session1');
        $session2Components = $this->manager->getSessionComponents('session2');
        
        $this->assertCount(1, $session1Components);
        $this->assertCount(1, $session2Components);
        $this->assertContains($component1, $session1Components);
        $this->assertContains($component2, $session2Components);
        $this->assertNotContains($component2, $session1Components);
        $this->assertNotContains($component1, $session2Components);
    }
}

/**
 * Test component for testing purposes
 */
class ManagerTestComponent extends Component
{
    protected function initializeState(): void
    {
        $this->state = ['count' => 0];
    }

    public function render(): string
    {
        return "<div>Test Component</div>";
    }
}

/**
 * Another test component for testing purposes
 */
class AnotherTestComponent extends Component
{
    public function render(): string
    {
        return "<div>Another Test Component</div>";
    }
}