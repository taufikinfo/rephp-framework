<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\DebugConsole;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\Component;

class DebugConsoleTest extends TestCase
{
    private DebugConsole $debugConsole;
    private ComponentManager $componentManager;
    private StateManager $stateManager;

    protected function setUp(): void
    {
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $this->debugConsole = new DebugConsole($this->componentManager, $this->stateManager);
    }

    public function testDebugConsoleInitialization(): void
    {
        $this->assertFalse($this->debugConsole->isEnabled());
        $this->assertEmpty($this->debugConsole->getEventLog());
        $this->assertEmpty($this->debugConsole->getPerformanceMetrics());
    }

    public function testEnableDisableDebugConsole(): void
    {
        $this->debugConsole->setEnabled(true);
        $this->assertTrue($this->debugConsole->isEnabled());

        $this->debugConsole->setEnabled(false);
        $this->assertFalse($this->debugConsole->isEnabled());
    }

    public function testEventLogging(): void
    {
        $this->debugConsole->setEnabled(true);

        $this->debugConsole->logEvent('test_event', 'session1', 'component1', ['key' => 'value']);

        $events = $this->debugConsole->getEventLog();
        $this->assertCount(1, $events);

        $event = $events[0];
        $this->assertEquals('test_event', $event['type']);
        $this->assertEquals('session1', $event['sessionId']);
        $this->assertEquals('component1', $event['componentId']);
        $this->assertEquals(['key' => 'value'], $event['data']);
        $this->assertArrayHasKey('timestamp', $event);
        $this->assertArrayHasKey('memory', $event);
    }

    public function testEventLoggingWhenDisabled(): void
    {
        $this->debugConsole->setEnabled(false);

        $this->debugConsole->logEvent('test_event', 'session1', 'component1', ['key' => 'value']);

        $events = $this->debugConsole->getEventLog();
        $this->assertEmpty($events);
    }

    public function testStateChangeLogging(): void
    {
        $this->debugConsole->setEnabled(true);

        $oldState = ['count' => 0];
        $newState = ['count' => 1];

        $this->debugConsole->logStateChange('session1', 'component1', $oldState, $newState);

        $stateHistory = $this->debugConsole->getStateHistory('session1', 'component1');
        $this->assertCount(1, $stateHistory);

        $stateChange = $stateHistory[0];
        $this->assertEquals('session1', $stateChange['sessionId']);
        $this->assertEquals('component1', $stateChange['componentId']);
        $this->assertEquals($oldState, $stateChange['oldState']);
        $this->assertEquals($newState, $stateChange['newState']);
        $this->assertArrayHasKey('diff', $stateChange);
        $this->assertArrayHasKey('timestamp', $stateChange);

        // Check that it also logged an event
        $events = $this->debugConsole->getEventLog();
        $this->assertCount(1, $events);
        $this->assertEquals('state_change', $events[0]['type']);
    }

    public function testPerformanceLogging(): void
    {
        $this->debugConsole->setEnabled(true);

        $this->debugConsole->logPerformance('test_operation', 123.45, ['context' => 'test']);

        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);

        $metric = $metrics[0];
        $this->assertEquals('test_operation', $metric['operation']);
        $this->assertEquals(123.45, $metric['duration']);
        $this->assertEquals(['context' => 'test'], $metric['context']);
        $this->assertArrayHasKey('timestamp', $metric);
    }

    public function testEventLogFiltering(): void
    {
        $this->debugConsole->setEnabled(true);

        // Log multiple events
        $this->debugConsole->logEvent('event1', 'session1', 'component1');
        $this->debugConsole->logEvent('event2', 'session1', 'component2');
        $this->debugConsole->logEvent('event1', 'session2', 'component1');

        // Test session filtering
        $sessionEvents = $this->debugConsole->getEventLog(['sessionId' => 'session1']);
        $this->assertCount(2, $sessionEvents);

        // Test component filtering
        $componentEvents = $this->debugConsole->getEventLog(['componentId' => 'component1']);
        $this->assertCount(2, $componentEvents);

        // Test type filtering
        $typeEvents = $this->debugConsole->getEventLog(['type' => 'event1']);
        $this->assertCount(2, $typeEvents);

        // Test combined filtering
        $combinedEvents = $this->debugConsole->getEventLog([
            'sessionId' => 'session1',
            'type' => 'event1'
        ]);
        $this->assertCount(1, $combinedEvents);
    }

    public function testPerformanceMetricsFiltering(): void
    {
        $this->debugConsole->setEnabled(true);

        // Log multiple metrics
        $this->debugConsole->logPerformance('operation1', 100.0);
        $this->debugConsole->logPerformance('operation2', 200.0);
        $this->debugConsole->logPerformance('operation1', 150.0);

        // Test operation filtering
        $operation1Metrics = $this->debugConsole->getPerformanceMetrics(['operation' => 'operation1']);
        $this->assertCount(2, $operation1Metrics);

        $operation2Metrics = $this->debugConsole->getPerformanceMetrics(['operation' => 'operation2']);
        $this->assertCount(1, $operation2Metrics);
    }

    public function testComponentTreeBuilding(): void
    {
        $this->debugConsole->setEnabled(true);

        // Create a mock component
        $component = $this->createMockComponent('TestComponent', 'component1', 'session1');
        $this->componentManager->registerComponent($component, 'session1');

        $tree = $this->debugConsole->buildComponentTree('session1');

        $this->assertArrayHasKey('component1', $tree);
        $componentData = $tree['component1'];
        
        $this->assertEquals('component1', $componentData['id']);
        $this->assertStringContainsString('Component', $componentData['class']); // Mock class name contains Component
        $this->assertEquals('session1', $componentData['sessionId']);
        $this->assertArrayHasKey('state', $componentData);
        $this->assertArrayHasKey('props', $componentData);
        $this->assertArrayHasKey('children', $componentData);
        $this->assertArrayHasKey('eventHandlers', $componentData);
    }

    public function testMaxLogEntriesLimit(): void
    {
        $this->debugConsole->setEnabled(true);
        $this->debugConsole->setMaxLogEntries(3);

        // Log more events than the limit
        for ($i = 1; $i <= 5; $i++) {
            $this->debugConsole->logEvent("event$i", 'session1', 'component1');
        }

        $events = $this->debugConsole->getEventLog();
        $this->assertCount(3, $events);

        // Check that the oldest events were removed (should have events 3, 4, 5)
        $eventTypes = array_column($events, 'type');
        $this->assertContains('event3', $eventTypes);
        $this->assertContains('event4', $eventTypes);
        $this->assertContains('event5', $eventTypes);
        $this->assertNotContains('event1', $eventTypes);
        $this->assertNotContains('event2', $eventTypes);
    }

    public function testClearAllData(): void
    {
        $this->debugConsole->setEnabled(true);

        // Add some data
        $this->debugConsole->logEvent('test_event', 'session1', 'component1');
        $this->debugConsole->logPerformance('test_operation', 100.0);
        $this->debugConsole->logStateChange('session1', 'component1', [], ['key' => 'value']);

        $this->assertNotEmpty($this->debugConsole->getEventLog());
        $this->assertNotEmpty($this->debugConsole->getPerformanceMetrics());

        $this->debugConsole->clear();

        $this->assertEmpty($this->debugConsole->getEventLog());
        $this->assertEmpty($this->debugConsole->getPerformanceMetrics());
        $this->assertEmpty($this->debugConsole->getStateHistory('session1', 'component1'));
    }

    public function testClearSessionData(): void
    {
        $this->debugConsole->setEnabled(true);

        // Add data for multiple sessions
        $this->debugConsole->logEvent('event1', 'session1', 'component1');
        $this->debugConsole->logEvent('event2', 'session2', 'component2');
        $this->debugConsole->logStateChange('session1', 'component1', [], ['key' => 'value']);

        $this->debugConsole->clearSession('session1');

        // Session1 events should be removed
        $events = $this->debugConsole->getEventLog();
        $this->assertCount(1, $events);
        $this->assertEquals('session2', $events[0]['sessionId']);

        // Session1 state history should be removed
        $this->assertEmpty($this->debugConsole->getStateHistory('session1', 'component1'));
    }

    public function testExportData(): void
    {
        $this->debugConsole->setEnabled(true);

        $this->debugConsole->logEvent('test_event', 'session1', 'component1');
        $this->debugConsole->logPerformance('test_operation', 100.0);

        $exportData = $this->debugConsole->exportData();
        $this->assertIsString($exportData);

        $data = json_decode($exportData, true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('stats', $data);
        $this->assertArrayHasKey('eventLog', $data);
        $this->assertArrayHasKey('performanceMetrics', $data);
        $this->assertArrayHasKey('timestamp', $data);
    }

    public function testGetStats(): void
    {
        $this->debugConsole->setEnabled(true);

        $this->debugConsole->logEvent('test_event', 'session1', 'component1');
        $this->debugConsole->logPerformance('test_operation', 100.0);

        $stats = $this->debugConsole->getStats();

        $this->assertIsArray($stats);
        $this->assertTrue($stats['enabled']);
        $this->assertEquals(1, $stats['event_log_size']);
        $this->assertEquals(1, $stats['performance_metrics_count']);
        $this->assertArrayHasKey('memory_usage', $stats);
        $this->assertArrayHasKey('peak_memory', $stats);
    }

    private function createMockComponent(string $className, string $id, string $sessionId): Component
    {
        $component = $this->createMock(Component::class);
        $component->method('getId')->willReturn($id);
        $component->method('getSessionId')->willReturn($sessionId);
        $component->method('getState')->willReturn(['test' => 'state']);
        $component->method('getProps')->willReturn(['test' => 'props']);
        $component->method('getChildren')->willReturn([]);
        $component->method('getEventHandlers')->willReturn(['click', 'change']);
        
        return $component;
    }
}