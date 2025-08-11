<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\DebugIntegration;
use Rephp\Core\DebugConsole;
use Rephp\Core\ComponentInspector;
use Rephp\Core\PerformanceProfiler;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\WebSocketServer;
use Rephp\Core\Component;

class TestIntegrationComponent extends Component
{
    public function render(): string
    {
        return '<div>Integration Test</div>';
    }
    
    public function onClick(array $data): void
    {
        $this->setState(['clicked' => true]);
    }
}

class DebugIntegrationTest extends TestCase
{
    private DebugIntegration $integration;
    private DebugConsole $debugConsole;
    private ComponentInspector $inspector;
    private PerformanceProfiler $profiler;
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private WebSocketServer $webSocketServer;

    protected function setUp(): void
    {
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $this->webSocketServer = $this->createMock(WebSocketServer::class);
        
        $this->debugConsole = new DebugConsole($this->componentManager, $this->stateManager);
        $this->inspector = new ComponentInspector(
            $this->componentManager,
            $this->stateManager,
            $this->debugConsole
        );
        $this->profiler = new PerformanceProfiler($this->debugConsole);
        
        $this->integration = new DebugIntegration(
            $this->debugConsole,
            $this->inspector,
            $this->profiler,
            $this->componentManager,
            $this->stateManager,
            $this->webSocketServer
        );

        // Register test component
        $this->componentManager->registerComponentClass(TestIntegrationComponent::class);
    }

    public function testInitialization(): void
    {
        $this->assertFalse($this->integration->isDebugEnabled());
        $this->assertInstanceOf(DebugConsole::class, $this->integration->getDebugConsole());
        $this->assertInstanceOf(ComponentInspector::class, $this->integration->getComponentInspector());
        $this->assertInstanceOf(PerformanceProfiler::class, $this->integration->getPerformanceProfiler());
    }

    public function testEnableDisableDebug(): void
    {
        $this->integration->enableDebug();
        $this->assertTrue($this->integration->isDebugEnabled());
        $this->assertTrue($this->debugConsole->isEnabled());
        $this->assertTrue($this->profiler->isEnabled());

        // Check that debug enabled event was logged
        $events = $this->debugConsole->getEventLog();
        $this->assertCount(1, $events);
        $this->assertEquals('debug_enabled', $events[0]['type']);

        $this->integration->disableDebug();
        $this->assertFalse($this->integration->isDebugEnabled());
        $this->assertFalse($this->debugConsole->isEnabled());
        $this->assertFalse($this->profiler->isEnabled());
    }

    public function testCreateComponentWithDebug(): void
    {
        $this->integration->enableDebug();

        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1',
            ['prop1' => 'value1']
        );

        $this->assertInstanceOf(TestIntegrationComponent::class, $component);
        $this->assertEquals('session1', $component->getSessionId());

        // Check that component creation was logged
        $events = $this->debugConsole->getEventLog();
        $creationEvents = array_filter($events, fn($e) => $e['type'] === 'component_created');
        $this->assertCount(1, $creationEvents);

        $creationEvent = array_values($creationEvents)[0];
        $this->assertEquals('session1', $creationEvent['sessionId']);
        $this->assertEquals($component->getId(), $creationEvent['componentId']);
        $this->assertEquals(TestIntegrationComponent::class, $creationEvent['data']['class']);

        // Check that performance was tracked
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertNotEmpty($metrics);
        $this->assertEquals('component_create', $metrics[0]['operation']);
    }

    public function testRenderComponentWithDebug(): void
    {
        $this->integration->enableDebug();

        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1'
        );

        $html = $this->integration->renderComponentWithDebug($component);

        $this->assertEquals('<div>Integration Test</div>', $html);

        // Check that render events were logged
        $events = $this->debugConsole->getEventLog();
        $renderEvents = array_filter($events, fn($e) => str_contains($e['type'], 'render'));
        $this->assertGreaterThanOrEqual(2, count($renderEvents)); // start and complete

        // Check that performance was tracked
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $renderMetrics = array_filter($metrics, fn($m) => $m['operation'] === 'component_render');
        $this->assertNotEmpty($renderMetrics);
    }

    public function testHandleEventWithDebug(): void
    {
        $this->integration->enableDebug();

        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1'
        );

        $this->integration->handleEventWithDebug($component, 'click', ['x' => 100, 'y' => 200]);

        // Check that the event was handled (state should change)
        $this->assertTrue($component->getStateProperty('clicked', false));

        // Check that event handling was logged
        $events = $this->debugConsole->getEventLog();
        $eventHandlingEvents = array_filter($events, fn($e) => str_contains($e['type'], 'event'));
        $this->assertGreaterThanOrEqual(2, count($eventHandlingEvents)); // received and handled

        // Check that performance was tracked
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $eventMetrics = array_filter($metrics, fn($m) => $m['operation'] === 'event_handling');
        $this->assertNotEmpty($eventMetrics);
    }

    public function testHandleEventWithDebugException(): void
    {
        $this->integration->enableDebug();

        // Create a mock component that throws an exception
        $component = $this->createMock(Component::class);
        $component->method('getId')->willReturn('test-component');
        $component->method('getSessionId')->willReturn('session1');
        $component->method('handleEvent')->willThrowException(new \RuntimeException('Test exception'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Test exception');

        try {
            $this->integration->handleEventWithDebug($component, 'click', []);
        } finally {
            // Check that error event was logged
            $events = $this->debugConsole->getEventLog();
            $errorEvents = array_filter($events, fn($e) => $e['type'] === 'event_error');
            $this->assertCount(1, $errorEvents);

            $errorEvent = array_values($errorEvents)[0];
            $this->assertEquals('Test exception', $errorEvent['data']['error']);
            $this->assertFalse($errorEvent['data']['success']);
        }
    }

    public function testSetStateWithDebug(): void
    {
        $this->integration->enableDebug();

        $this->integration->setStateWithDebug('session1', 'component1', ['key' => 'value']);

        // Check that performance was tracked
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $stateMetrics = array_filter($metrics, fn($m) => $m['operation'] === 'state_set');
        $this->assertNotEmpty($stateMetrics);

        $stateMetric = array_values($stateMetrics)[0];
        $this->assertEquals('session1', $stateMetric['context']['sessionId']);
        $this->assertEquals('component1', $stateMetric['context']['componentId']);
    }

    public function testGetSessionDebugData(): void
    {
        $this->integration->enableDebug();

        // Create a component and generate some debug data
        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1'
        );
        $this->integration->renderComponentWithDebug($component);
        $this->integration->handleEventWithDebug($component, 'click', []);

        $debugData = $this->integration->getSessionDebugData('session1');

        $this->assertIsArray($debugData);
        $this->assertArrayHasKey('component_tree', $debugData);
        $this->assertArrayHasKey('events', $debugData);
        $this->assertArrayHasKey('state_history', $debugData);
        $this->assertArrayHasKey('performance', $debugData);
        $this->assertArrayHasKey('stats', $debugData);

        // Check component tree
        $this->assertNotEmpty($debugData['component_tree']);
        $this->assertArrayHasKey($component->getId(), $debugData['component_tree']);

        // Check events
        $this->assertNotEmpty($debugData['events']);

        // Check performance data
        $this->assertNotEmpty($debugData['performance']);
    }

    public function testClearSessionDebugData(): void
    {
        $this->integration->enableDebug();

        // Create some debug data
        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1'
        );

        // Verify data exists
        $debugData = $this->integration->getSessionDebugData('session1');
        $this->assertNotEmpty($debugData['events']);

        // Clear session data
        $this->integration->clearSessionDebugData('session1');

        // Check that clear event was logged
        $events = $this->debugConsole->getEventLog();
        $clearEvents = array_filter($events, fn($e) => $e['type'] === 'debug_cleared');
        $this->assertCount(1, $clearEvents);

        // Verify session-specific data was cleared (component tree should be empty or rebuilt)
        $debugData = $this->integration->getSessionDebugData('session1');
        // The component tree might be rebuilt, so we check that session-specific events were cleared
        $sessionEvents = array_filter($debugData['events'], fn($e) => $e['sessionId'] === 'session1' && $e['type'] !== 'debug_cleared');
        $this->assertEmpty($sessionEvents);
    }

    public function testExportSessionDebugData(): void
    {
        $this->integration->enableDebug();

        // Create some debug data
        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1'
        );

        $exportData = $this->integration->exportSessionDebugData('session1');

        $this->assertIsString($exportData);
        $data = json_decode($exportData, true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('stats', $data);
        $this->assertArrayHasKey('eventLog', $data);
        $this->assertArrayHasKey('componentTree', $data);
    }

    public function testMonitorSystemResources(): void
    {
        $this->integration->enableDebug();

        // Mock WebSocket server to return active connections
        $this->webSocketServer->method('getActiveConnections')->willReturn(['conn1', 'conn2']);

        $resources = $this->integration->monitorSystemResources();

        $this->assertIsArray($resources);
        $this->assertArrayHasKey('memory_usage', $resources);
        $this->assertArrayHasKey('peak_memory', $resources);
        $this->assertArrayHasKey('memory_limit', $resources);
        $this->assertArrayHasKey('active_connections', $resources);
        $this->assertArrayHasKey('total_components', $resources);
        $this->assertArrayHasKey('debug_stats', $resources);
        $this->assertArrayHasKey('profiler_stats', $resources);

        $this->assertEquals(2, $resources['active_connections']);
        $this->assertIsInt($resources['memory_usage']);
        $this->assertIsInt($resources['peak_memory']);
    }

    public function testStateManagerIntegration(): void
    {
        $this->integration->enableDebug();

        // Create a component and set its state
        $component = $this->integration->createComponentWithDebug(
            TestIntegrationComponent::class,
            'session1'
        );

        // Use the integration method to set state (which should trigger logging)
        $this->integration->setStateWithDebug('session1', $component->getId(), ['test' => 'value']);

        // Check that performance was tracked (which indicates integration is working)
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $stateMetrics = array_filter($metrics, fn($m) => $m['operation'] === 'state_set');
        $this->assertNotEmpty($stateMetrics);
    }

    public function testWebSocketIntegration(): void
    {
        $this->integration->enableDebug();

        // Mock WebSocket connection
        $connection = $this->createMock(\Rephp\Core\WebSocketConnection::class);
        $connection->method('getSessionId')->willReturn('session1');
        $connection->method('getClientId')->willReturn('client1');

        // Set up expectations for WebSocket server callbacks
        $connectCallback = null;
        $disconnectCallback = null;
        $messageCallback = null;

        $this->webSocketServer->expects($this->once())
            ->method('onConnect')
            ->willReturnCallback(function($callback) use (&$connectCallback) {
                $connectCallback = $callback;
            });

        $this->webSocketServer->expects($this->once())
            ->method('onDisconnect')
            ->willReturnCallback(function($callback) use (&$disconnectCallback) {
                $disconnectCallback = $callback;
            });

        $this->webSocketServer->expects($this->once())
            ->method('onMessage')
            ->willReturnCallback(function($callback) use (&$messageCallback) {
                $messageCallback = $callback;
            });

        // Initialize integration (this sets up WebSocket callbacks)
        $this->integration->initialize();

        // Simulate WebSocket events
        if ($connectCallback) {
            $connectCallback($connection);
        }

        if ($messageCallback) {
            $messageCallback($connection, 'test message');
        }

        if ($disconnectCallback) {
            $disconnectCallback($connection);
        }

        // Check that WebSocket events were logged
        $events = $this->debugConsole->getEventLog();
        $wsEvents = array_filter($events, fn($e) => str_starts_with($e['type'], 'websocket_'));
        $this->assertCount(3, $wsEvents);

        $eventTypes = array_column($wsEvents, 'type');
        $this->assertContains('websocket_connect', $eventTypes);
        $this->assertContains('websocket_message', $eventTypes);
        $this->assertContains('websocket_disconnect', $eventTypes);
    }
}