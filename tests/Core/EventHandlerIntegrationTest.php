<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Rephp\Core\EventHandler;
use Rephp\Core\EventBinder;
use Rephp\Core\ComponentManagerInterface;
use Rephp\Core\StateManagerInterface;
use Rephp\Core\Component;

class EventHandlerIntegrationTest extends TestCase
{
    private EventHandler $eventHandler;
    private ComponentManagerInterface|MockObject $componentManager;
    private StateManagerInterface|MockObject $stateManager;
    private EventBinder $eventBinder;

    protected function setUp(): void
    {
        $this->componentManager = $this->createMock(ComponentManagerInterface::class);
        $this->stateManager = $this->createMock(StateManagerInterface::class);
        $this->eventBinder = new EventBinder();
        $this->eventHandler = new EventHandler(
            $this->componentManager,
            $this->stateManager,
            $this->eventBinder
        );
    }

    public function testHandleEventWithEventBinderIntegration(): void
    {
        $sessionId = 'test-session';
        $component = new IntegrationTestComponent();
        $componentId = $component->getId();
        $component->setSessionId($sessionId);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->stateManager->expects($this->once())
            ->method('setState')
            ->with($sessionId, $componentId, $this->callback(function ($state) {
                return $state['count'] === 1 && $state['lastAction'] === 'button clicked';
            }));

        // Handle a click event that should trigger state change
        $this->eventHandler->handleEvent($sessionId, $componentId, 'focus', ['target' => 'button']);

        // Verify the component state was updated
        $expectedState = ['count' => 1, 'lastAction' => 'button clicked', 'message' => 'initial'];
        $this->assertEquals($expectedState, $component->getState());
    }

    public function testHandleEventWithComplexEventResult(): void
    {
        $sessionId = 'test-session';
        $component = new IntegrationTestComponent();
        $componentId = $component->getId();
        $component->setSessionId($sessionId);

        // Generate CSRF token for state-changing event
        $token = $this->eventHandler->generateCsrfToken($sessionId);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->stateManager->expects($this->once())
            ->method('setState')
            ->with($sessionId, $componentId, $this->callback(function ($state) {
                return $state['count'] === 1 && $state['message'] === 'Complex action completed';
            }));

        // Handle an event that returns complex result
        $this->eventHandler->handleEvent($sessionId, $componentId, 'input', [
            'value' => 'test input',
            'target' => 'input-field',
            '_csrf_token' => $token
        ]);

        // Verify the component state was updated correctly
        $expectedState = ['count' => 1, 'message' => 'Complex action completed'];
        $this->assertEquals($expectedState, $component->getState());
    }

    public function testGetComponentEventsWithEventBinder(): void
    {
        $component = new IntegrationTestComponent();
        $componentId = $component->getId();

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $events = $this->eventHandler->getComponentEvents($componentId);

        // Should include events from EventBinder
        $this->assertContains('focus', $events);
        $this->assertContains('input', $events);
        $this->assertContains('complexAction', $events);
    }

    public function testEventListenerWithEventBinderResult(): void
    {
        $listenerCalled = false;
        $receivedResult = null;

        $listener = function ($context) use (&$listenerCalled, &$receivedResult) {
            $listenerCalled = true;
            $receivedResult = $context['result'];
        };

        $this->eventHandler->registerEventListener('focus', $listener);

        $sessionId = 'test-session';
        $component = new IntegrationTestComponent();
        $componentId = $component->getId();
        $component->setSessionId($sessionId);

        $this->componentManager->expects($this->once())
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($component);

        $this->stateManager->expects($this->once())
            ->method('setState');

        $this->eventHandler->handleEvent($sessionId, $componentId, 'focus', ['target' => 'button']);

        $this->assertTrue($listenerCalled);
        $this->assertIsArray($receivedResult);
        $this->assertTrue($receivedResult['success']);
        $this->assertTrue($receivedResult['stateChanged']);
    }

    public function testGetEventBinderInstance(): void
    {
        $eventBinder = $this->eventHandler->getEventBinder();
        $this->assertInstanceOf(EventBinder::class, $eventBinder);
        $this->assertSame($this->eventBinder, $eventBinder);
    }

    public function testStatsIncludeEventBinderStats(): void
    {
        $component = new IntegrationTestComponent();
        $this->eventBinder->registerComponent($component);

        $stats = $this->eventHandler->getStats();

        $this->assertArrayHasKey('event_binder', $stats);
        $this->assertIsArray($stats['event_binder']);
        $this->assertArrayHasKey('total_components', $stats['event_binder']);
        $this->assertArrayHasKey('total_bindings', $stats['event_binder']);
    }
}

/**
 * Test component for integration testing
 */
class IntegrationTestComponent extends Component
{
    protected array $state = ['count' => 0, 'message' => 'initial'];

    public function render(): string
    {
        return '<div>Integration Test Component</div>';
    }

    public function onFocus(string $target): array
    {
        return [
            'state' => [
                'count' => $this->state['count'] + 1,
                'lastAction' => $target . ' clicked'
            ]
        ];
    }

    public function onInput(string $value, string $target): array
    {
        return [
            'state' => [
                'count' => $this->state['count'] + 1,
                'message' => 'Complex action completed'
            ],
            'actions' => [
                ['type' => 'log', 'message' => "Input received: {$value} from {$target}"]
            ]
        ];
    }

    public function onComplexAction(array $eventData): array
    {
        return [
            'state' => ['count' => $this->state['count'] + 1],
            'redirect' => '/success',
            'message' => 'Action completed successfully'
        ];
    }
}