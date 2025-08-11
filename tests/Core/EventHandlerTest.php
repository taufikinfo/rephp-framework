<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Rephp\Core\EventHandler;
use Rephp\Core\ComponentManagerInterface;
use Rephp\Core\StateManagerInterface;
use Rephp\Core\Component;
use Rephp\Core\Exception\SecurityException;
use Rephp\Core\Exception\EventException;

class EventHandlerTest extends TestCase
{
    private EventHandler $eventHandler;
    private ComponentManagerInterface|MockObject $componentManager;
    private StateManagerInterface|MockObject $stateManager;

    protected function setUp(): void
    {
        $this->componentManager = $this->createMock(ComponentManagerInterface::class);
        $this->stateManager = $this->createMock(StateManagerInterface::class);
        $this->eventHandler = new EventHandler($this->componentManager, $this->stateManager);
    }

    public function testValidateEventWithValidEvent(): void
    {
        $result = $this->eventHandler->validateEvent('click', ['target' => 'button']);
        $this->assertTrue($result);
    }

    public function testValidateEventWithInvalidEventName(): void
    {
        $result = $this->eventHandler->validateEvent('invalid-event', []);
        $this->assertFalse($result);
    }

    public function testValidateEventWithDisallowedEvent(): void
    {
        $result = $this->eventHandler->validateEvent('malicious', []);
        $this->assertFalse($result);
    }

    public function testSanitizeEventDataWithStrings(): void
    {
        $data = [
            'name' => '<script>alert("xss")</script>',
            'value' => 'normal text',
            'nested' => [
                'key' => '<img src=x onerror=alert(1)>'
            ]
        ];

        $sanitized = $this->eventHandler->sanitizeEventData($data);

        $this->assertEquals('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $sanitized['name']);
        $this->assertEquals('normal text', $sanitized['value']);
        $this->assertEquals('&lt;img src=x onerror=alert(1)&gt;', $sanitized['nested']['key']);
    }

    public function testSanitizeEventDataWithMixedTypes(): void
    {
        $data = [
            'string' => 'text',
            'number' => 42,
            'float' => 3.14,
            'boolean' => true,
            'null' => null,
            'array' => ['nested' => 'value']
        ];

        $sanitized = $this->eventHandler->sanitizeEventData($data);

        $this->assertEquals('text', $sanitized['string']);
        $this->assertEquals(42, $sanitized['number']);
        $this->assertEquals(3.14, $sanitized['float']);
        $this->assertTrue($sanitized['boolean']);
        $this->assertNull($sanitized['null']);
        $this->assertEquals(['nested' => 'value'], $sanitized['array']);
    }

    public function testGenerateAndValidateCsrfToken(): void
    {
        $sessionId = 'test-session';
        $token = $this->eventHandler->generateCsrfToken($sessionId);

        $this->assertIsString($token);
        $this->assertEquals(64, strlen($token)); // 32 bytes = 64 hex chars
        $this->assertEquals($token, $this->eventHandler->getCsrfToken($sessionId));
    }

    public function testHandleEventWithValidComponent(): void
    {
        $sessionId = 'test-session';
        $componentId = 'test-component';
        $event = 'focus'; // Non-state-changing event
        $data = ['target' => 'button'];

        // Create a mock component
        $component = $this->createMockComponent($componentId, $sessionId);
        $component->expects($this->once())
            ->method('handleEvent')
            ->with($event, $this->callback(function ($sanitizedData) {
                return $sanitizedData['target'] === 'button';
            }));

        $component->expects($this->exactly(2))
            ->method('getState')
            ->willReturn(['count' => 0], ['count' => 1]);

        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['focus', 'input']);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->stateManager->expects($this->once())
            ->method('setState')
            ->with($sessionId, $componentId, ['count' => 1]);

        $this->eventHandler->handleEvent($sessionId, $componentId, $event, $data);
    }

    public function testHandleEventWithNonExistentComponent(): void
    {
        $this->expectException(EventException::class);
        $this->expectExceptionMessage('Component not found: non-existent');

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with('non-existent')
            ->willReturn(null);

        $this->eventHandler->handleEvent('session', 'non-existent', 'focus', []);
    }

    public function testHandleEventWithWrongSession(): void
    {
        $sessionId = 'session1';
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, 'session2'); // Different session

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Component does not belong to session');

        $this->eventHandler->handleEvent($sessionId, $componentId, 'focus', []);
    }

    public function testHandleEventWithInvalidEvent(): void
    {
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Invalid event: malicious');

        $this->eventHandler->handleEvent('session', 'component', 'malicious', []);
    }

    public function testHandleEventWithInvalidComponentEvent(): void
    {
        $sessionId = 'test-session';
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, $sessionId);
        
        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['input']); // Only supports 'input', not 'focus'

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->expectException(EventException::class);
        $this->expectExceptionMessage("Event 'focus' is not valid for component");

        $this->eventHandler->handleEvent($sessionId, $componentId, 'focus', []);
    }

    public function testHandleStateChangingEventWithoutCsrfToken(): void
    {
        $sessionId = 'test-session';
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, $sessionId);
        
        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['click']);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('CSRF token missing');

        $this->eventHandler->handleEvent($sessionId, $componentId, 'click', ['data' => 'test']);
    }

    public function testHandleStateChangingEventWithValidCsrfToken(): void
    {
        $sessionId = 'test-session';
        $componentId = 'test-component';
        $token = $this->eventHandler->generateCsrfToken($sessionId);
        
        $component = $this->createMockComponent($componentId, $sessionId);
        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['click']);
        
        $component->expects($this->once())
            ->method('handleEvent');
        
        $component->expects($this->exactly(2))
            ->method('getState')
            ->willReturn(['count' => 0]);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $data = ['_csrf_token' => $token, 'data' => 'test'];
        $this->eventHandler->handleEvent($sessionId, $componentId, 'click', $data);
    }

    public function testHandleStateChangingEventWithInvalidCsrfToken(): void
    {
        $sessionId = 'test-session';
        $componentId = 'test-component';
        $this->eventHandler->generateCsrfToken($sessionId);
        
        $component = $this->createMockComponent($componentId, $sessionId);
        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['click']);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Invalid CSRF token');

        $data = ['_csrf_token' => 'invalid-token', 'data' => 'test'];
        $this->eventHandler->handleEvent($sessionId, $componentId, 'click', $data);
    }

    public function testRegisterAndTriggerEventListener(): void
    {
        $listenerCalled = false;
        $receivedContext = null;

        $listener = function ($context) use (&$listenerCalled, &$receivedContext) {
            $listenerCalled = true;
            $receivedContext = $context;
        };

        $this->eventHandler->registerEventListener('focus', $listener);

        $sessionId = 'test-session';
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, $sessionId);
        
        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['focus']);
        
        $component->expects($this->once())
            ->method('handleEvent');
        
        $component->expects($this->exactly(2))
            ->method('getState')
            ->willReturn(['count' => 0]);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->willReturn($component);

        $this->eventHandler->handleEvent($sessionId, $componentId, 'focus', ['target' => 'button']);

        $this->assertTrue($listenerCalled);
        $this->assertEquals($sessionId, $receivedContext['sessionId']);
        $this->assertEquals($componentId, $receivedContext['componentId']);
        $this->assertEquals('button', $receivedContext['data']['target']);
    }

    public function testGetComponentEvents(): void
    {
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, 'session');
        
        $component->expects($this->once())
            ->method('getEventHandlers')
            ->willReturn(['click', 'input', 'change']);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $events = $this->eventHandler->getComponentEvents($componentId);
        $this->assertEquals(['click', 'input', 'change'], $events);
    }

    public function testGetComponentEventsForNonExistentComponent(): void
    {
        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with('non-existent')
            ->willReturn(null);

        $events = $this->eventHandler->getComponentEvents('non-existent');
        $this->assertEquals([], $events);
    }

    public function testIsValidComponentEvent(): void
    {
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, 'session');
        
        $component->expects($this->exactly(2))
            ->method('getEventHandlers')
            ->willReturn(['click', 'input']);

        $this->componentManager->expects($this->exactly(2))
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->assertTrue($this->eventHandler->isValidComponentEvent($componentId, 'click'));
        $this->assertFalse($this->eventHandler->isValidComponentEvent($componentId, 'submit'));
    }

    public function testClearSessionTokens(): void
    {
        $sessionId = 'test-session';
        $token = $this->eventHandler->generateCsrfToken($sessionId);
        
        $this->assertEquals($token, $this->eventHandler->getCsrfToken($sessionId));
        
        $this->eventHandler->clearSessionTokens($sessionId);
        
        $this->assertNull($this->eventHandler->getCsrfToken($sessionId));
    }

    public function testGetStats(): void
    {
        $this->eventHandler->registerEventListener('click', function () {});
        $this->eventHandler->registerEventListener('click', function () {});
        $this->eventHandler->registerEventListener('input', function () {});
        $this->eventHandler->generateCsrfToken('session1');
        $this->eventHandler->generateCsrfToken('session2');

        $stats = $this->eventHandler->getStats();

        $this->assertEquals(2, $stats['registered_listeners']['click']);
        $this->assertEquals(1, $stats['registered_listeners']['input']);
        $this->assertEquals(2, $stats['active_csrf_tokens']);
        $this->assertIsArray($stats['allowed_events']);
    }

    public function testGetEventHandlerMetadata(): void
    {
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, 'session');
        
        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        // This will trigger registration with EventBinder
        $this->eventHandler->getComponentEvents($componentId);
        
        $metadata = $this->eventHandler->getEventHandlerMetadata($componentId);
        $this->assertIsArray($metadata);
    }

    public function testShouldTriggerRerender(): void
    {
        $componentId = 'test-component';
        $component = $this->createMockComponent($componentId, 'session');
        
        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        // This will trigger registration with EventBinder
        $this->eventHandler->getComponentEvents($componentId);
        
        // Test with a method that returns array (should trigger rerender)
        $shouldRerender = $this->eventHandler->shouldTriggerRerender($componentId, 'click');
        $this->assertIsBool($shouldRerender);
    }

    private function createMockComponent(string $id, string $sessionId): Component|MockObject
    {
        $component = $this->createMock(Component::class);
        $component->method('getId')->willReturn($id);
        $component->method('getSessionId')->willReturn($sessionId);
        return $component;
    }
}