<?php

namespace Tests\Performance;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Component;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\EventHandler;
use Rephp\Core\TemplateEngine;
use Rephp\Core\WebSocketServer;

/**
 * Performance benchmarks for response times
 * Tests that all operations meet the sub-100ms requirement
 * 
 * Requirements: 10.1 - Performance requirements (sub-100ms response times)
 * Requirements: 2.4 - State updates within 100ms
 */
class ResponseTimeBenchmarkTest extends TestCase
{
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private EventHandler $eventHandler;
    private TemplateEngine $templateEngine;
    private WebSocketServer $webSocketServer;
    private array $performanceMetrics = [];

    protected function setUp(): void
    {
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $this->eventHandler = new EventHandler($this->componentManager, $this->stateManager);
        $this->templateEngine = new TemplateEngine();
        $this->webSocketServer = new WebSocketServer();
        $this->performanceMetrics = [];
    }

    protected function tearDown(): void
    {
        // Output performance metrics summary
        if (!empty($this->performanceMetrics)) {
            echo "\n=== Performance Metrics Summary ===\n";
            foreach ($this->performanceMetrics as $operation => $times) {
                $avgTime = array_sum($times) / count($times);
                $maxTime = max($times);
                $minTime = min($times);
                echo sprintf(
                    "%s: Avg: %.2fms, Max: %.2fms, Min: %.2fms\n",
                    $operation,
                    $avgTime,
                    $maxTime,
                    $minTime
                );
            }
            echo "=====================================\n";
        }
    }

    /**
     * Benchmark component creation performance
     * Requirements: 1.1, 1.5
     */
    public function testComponentCreationBenchmark(): void
    {
        $iterations = 100;
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);
            
            $componentId = $this->componentManager->createComponent(BenchmarkComponent::class, [
                'title' => "Component {$i}",
                'data' => range(1, 10)
            ]);
            
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            $times[] = $responseTime;

            $this->assertNotEmpty($componentId);
            $this->assertLessThan(100, $responseTime, "Component creation should be under 100ms");
        }

        $this->performanceMetrics['Component Creation'] = $times;
        $avgTime = array_sum($times) / count($times);
        $this->assertLessThan(50, $avgTime, "Average component creation time should be under 50ms");
    }

    /**
     * Benchmark state update performance
     * Requirements: 2.4, 6.2
     */
    public function testStateUpdateBenchmark(): void
    {
        $componentId = $this->componentManager->createComponent(BenchmarkComponent::class);
        $sessionId = 'benchmark_session';
        $iterations = 100;
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);
            
            $this->stateManager->setState($sessionId, $componentId, [
                'counter' => $i,
                'timestamp' => time(),
                'data' => ['iteration' => $i, 'random' => rand(1, 1000)]
            ]);
            
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            $times[] = $responseTime;

            $this->assertLessThan(100, $responseTime, "State update should be under 100ms");
        }

        $this->performanceMetrics['State Update'] = $times;
        $avgTime = array_sum($times) / count($times);
        $this->assertLessThan(25, $avgTime, "Average state update time should be under 25ms");
    }

    /**
     * Benchmark event handling performance
     * Requirements: 3.4, 3.5
     */
    public function testEventHandlingBenchmark(): void
    {
        $componentId = $this->componentManager->createComponent(BenchmarkComponent::class);
        $sessionId = 'benchmark_session';
        $iterations = 100;
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);
            
            $this->eventHandler->handleEvent($sessionId, $componentId, 'handleBenchmarkEvent', [
                'iteration' => $i,
                'data' => ['value' => rand(1, 1000)]
            ]);
            
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            $times[] = $responseTime;

            $this->assertLessThan(100, $responseTime, "Event handling should be under 100ms");
        }

        $this->performanceMetrics['Event Handling'] = $times;
        $avgTime = array_sum($times) / count($times);
        $this->assertLessThan(30, $avgTime, "Average event handling time should be under 30ms");
    }

    /**
     * Benchmark template rendering performance
     * Requirements: 1.2, 2.1, 2.2
     */
    public function testTemplateRenderingBenchmark(): void
    {
        $iterations = 100;
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $component = new BenchmarkComponent();
            $component->setState([
                'title' => "Benchmark Component {$i}",
                'items' => range(1, 50),
                'metadata' => ['iteration' => $i, 'timestamp' => time()]
            ]);

            $startTime = microtime(true);
            
            $html = $this->templateEngine->render($component);
            
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            $times[] = $responseTime;

            $this->assertNotEmpty($html);
            $this->assertLessThan(100, $responseTime, "Template rendering should be under 100ms");
        }

        $this->performanceMetrics['Template Rendering'] = $times;
        $avgTime = array_sum($times) / count($times);
        $this->assertLessThan(40, $avgTime, "Average template rendering time should be under 40ms");
    }

    /**
     * Benchmark WebSocket message processing performance
     * Requirements: 4.1, 4.3
     */
    public function testWebSocketMessageBenchmark(): void
    {
        $iterations = 100;
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $message = json_encode([
                'type' => 'state_update',
                'sessionId' => 'benchmark_session',
                'componentId' => 'component_' . $i,
                'data' => ['counter' => $i, 'timestamp' => microtime(true)]
            ]);

            $startTime = microtime(true);
            
            // Simulate message processing
            $decoded = json_decode($message, true);
            $processed = $this->processWebSocketMessage($decoded);
            
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            $times[] = $responseTime;

            $this->assertTrue($processed);
            $this->assertLessThan(100, $responseTime, "WebSocket message processing should be under 100ms");
        }

        $this->performanceMetrics['WebSocket Message Processing'] = $times;
        $avgTime = array_sum($times) / count($times);
        $this->assertLessThan(20, $avgTime, "Average WebSocket message processing time should be under 20ms");
    }

    /**
     * Benchmark concurrent operations performance
     * Requirements: 10.2, 6.4
     */
    public function testConcurrentOperationsBenchmark(): void
    {
        $concurrentOperations = 50;
        $times = [];

        $startTime = microtime(true);

        // Simulate concurrent component creation and state updates
        $componentIds = [];
        for ($i = 0; $i < $concurrentOperations; $i++) {
            $componentId = $this->componentManager->createComponent(BenchmarkComponent::class, [
                'id' => $i,
                'data' => range(1, 10)
            ]);
            $componentIds[] = $componentId;
        }

        // Concurrent state updates
        foreach ($componentIds as $index => $componentId) {
            $this->stateManager->setState('concurrent_session', $componentId, [
                'updated' => true,
                'index' => $index,
                'timestamp' => microtime(true)
            ]);
        }

        $endTime = microtime(true);
        $totalTime = ($endTime - $startTime) * 1000;
        $avgTimePerOperation = $totalTime / $concurrentOperations;

        $this->assertLessThan(5000, $totalTime, "Total concurrent operations should complete in under 5 seconds");
        $this->assertLessThan(100, $avgTimePerOperation, "Average time per concurrent operation should be under 100ms");

        $this->performanceMetrics['Concurrent Operations'] = [$totalTime];
    }

    /**
     * Benchmark memory usage during operations
     * Requirements: 10.1
     */
    public function testMemoryUsageBenchmark(): void
    {
        $initialMemory = memory_get_usage(true);
        $iterations = 100;

        // Create multiple components and track memory usage
        $componentIds = [];
        for ($i = 0; $i < $iterations; $i++) {
            $componentId = $this->componentManager->createComponent(BenchmarkComponent::class, [
                'data' => range(1, 100),
                'metadata' => ['iteration' => $i]
            ]);
            $componentIds[] = $componentId;
        }

        $peakMemory = memory_get_peak_usage(true);
        $memoryUsed = $peakMemory - $initialMemory;
        $memoryPerComponent = $memoryUsed / $iterations;

        // Clean up components
        foreach ($componentIds as $componentId) {
            $this->componentManager->destroyComponent($componentId);
        }

        $finalMemory = memory_get_usage(true);
        $memoryLeaked = $finalMemory - $initialMemory;

        // Memory usage assertions
        $this->assertLessThan(50 * 1024 * 1024, $memoryUsed, "Total memory usage should be under 50MB");
        $this->assertLessThan(500 * 1024, $memoryPerComponent, "Memory per component should be under 500KB");
        $this->assertLessThan(1024 * 1024, $memoryLeaked, "Memory leak should be under 1MB");

        echo sprintf(
            "\nMemory Usage: Total: %.2fMB, Per Component: %.2fKB, Leaked: %.2fKB\n",
            $memoryUsed / (1024 * 1024),
            $memoryPerComponent / 1024,
            $memoryLeaked / 1024
        );
    }

    /**
     * Benchmark state synchronization performance
     * Requirements: 2.4, 4.3
     */
    public function testStateSynchronizationBenchmark(): void
    {
        $componentId = $this->componentManager->createComponent(BenchmarkComponent::class);
        $sessionIds = ['session_1', 'session_2', 'session_3', 'session_4', 'session_5'];
        $iterations = 50;
        $times = [];

        for ($i = 0; $i < $iterations; $i++) {
            $startTime = microtime(true);

            // Update state and synchronize across multiple sessions
            $newState = [
                'syncIteration' => $i,
                'timestamp' => microtime(true),
                'data' => range(1, 20)
            ];

            foreach ($sessionIds as $sessionId) {
                $this->stateManager->setState($sessionId, $componentId, $newState);
            }

            // Simulate state synchronization broadcast
            $this->broadcastStateUpdate($componentId, $newState, $sessionIds);

            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            $times[] = $responseTime;

            $this->assertLessThan(100, $responseTime, "State synchronization should be under 100ms");
        }

        $this->performanceMetrics['State Synchronization'] = $times;
        $avgTime = array_sum($times) / count($times);
        $this->assertLessThan(50, $avgTime, "Average state synchronization time should be under 50ms");
    }

    /**
     * Helper method to process WebSocket messages
     */
    private function processWebSocketMessage(array $message): bool
    {
        // Simulate message validation and processing
        if (!isset($message['type']) || !isset($message['sessionId'])) {
            return false;
        }

        // Simulate processing based on message type
        switch ($message['type']) {
            case 'state_update':
                return isset($message['componentId']) && isset($message['data']);
            case 'event':
                return isset($message['componentId']) && isset($message['eventName']);
            case 'ping':
                return true;
            default:
                return false;
        }
    }

    /**
     * Helper method to simulate state update broadcasting
     */
    private function broadcastStateUpdate(string $componentId, array $state, array $sessionIds): void
    {
        $message = json_encode([
            'type' => 'state_update',
            'componentId' => $componentId,
            'state' => $state,
            'timestamp' => microtime(true)
        ]);

        // Simulate broadcasting to all sessions
        foreach ($sessionIds as $sessionId) {
            // In real implementation, this would send via WebSocket
            $this->assertTrue(strlen($message) > 0);
        }
    }
}

/**
 * Benchmark component for performance testing
 */
class BenchmarkComponent extends Component
{
    protected array $state = [
        'title' => 'Benchmark Component',
        'counter' => 0,
        'data' => [],
        'metadata' => []
    ];

    public function render(): string
    {
        $itemsHtml = '';
        if (isset($this->state['items']) && is_array($this->state['items'])) {
            foreach ($this->state['items'] as $item) {
                $itemsHtml .= "<li>{$item}</li>";
            }
        }

        return sprintf(
            '<div class="benchmark-component">
                <h2>%s</h2>
                <p>Counter: %d</p>
                <ul>%s</ul>
                <div class="metadata">%s</div>
            </div>',
            $this->state['title'],
            $this->state['counter'],
            $itemsHtml,
            json_encode($this->state['metadata'] ?? [])
        );
    }

    public function handleBenchmarkEvent(array $data): void
    {
        $this->setState([
            'counter' => $this->state['counter'] + 1,
            'lastEventData' => $data,
            'lastEventTime' => microtime(true)
        ]);
    }
}