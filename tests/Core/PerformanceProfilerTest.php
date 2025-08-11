<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\PerformanceProfiler;
use Rephp\Core\DebugConsole;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\Component;

class ProfilerTestComponent extends Component
{
    public function render(): string
    {
        return '<div>Test</div>';
    }
}

class PerformanceProfilerTest extends TestCase
{
    private PerformanceProfiler $profiler;
    private DebugConsole $debugConsole;

    protected function setUp(): void
    {
        $componentManager = new ComponentManager();
        $stateManager = new StateManager();
        $this->debugConsole = new DebugConsole($componentManager, $stateManager);
        $this->profiler = new PerformanceProfiler($this->debugConsole);
    }

    public function testProfilerInitialization(): void
    {
        $this->assertFalse($this->profiler->isEnabled());
        $this->assertEmpty($this->profiler->getActiveTimers());
        $this->assertEmpty($this->profiler->getMemorySnapshots());
    }

    public function testEnableDisableProfiler(): void
    {
        $this->profiler->setEnabled(true);
        $this->assertTrue($this->profiler->isEnabled());

        $this->profiler->setEnabled(false);
        $this->assertFalse($this->profiler->isEnabled());
    }

    public function testStartStopTimer(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $timerId = $this->profiler->startTimer('test_operation', ['context' => 'test']);
        $this->assertNotEmpty($timerId);

        // Check that timer is active
        $activeTimers = $this->profiler->getActiveTimers();
        $this->assertCount(1, $activeTimers);
        $this->assertArrayHasKey($timerId, $activeTimers);

        // Add a small delay to ensure measurable duration
        usleep(1000); // 1ms

        $duration = $this->profiler->stopTimer($timerId);
        $this->assertIsFloat($duration);
        $this->assertGreaterThan(0, $duration);

        // Check that timer is no longer active
        $activeTimers = $this->profiler->getActiveTimers();
        $this->assertEmpty($activeTimers);

        // Check that performance was logged
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $this->assertEquals('test_operation', $metrics[0]['operation']);
    }

    public function testStartStopTimerWhenDisabled(): void
    {
        $this->profiler->setEnabled(false);

        $timerId = $this->profiler->startTimer('test_operation');
        $this->assertEmpty($timerId);

        $duration = $this->profiler->stopTimer('non-existent');
        $this->assertNull($duration);
    }

    public function testStopNonExistentTimer(): void
    {
        $this->profiler->setEnabled(true);

        $duration = $this->profiler->stopTimer('non-existent');
        $this->assertNull($duration);
    }

    public function testProfileCallable(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $result = $this->profiler->profile('test_operation', function() {
            usleep(1000); // 1ms
            return 'test_result';
        }, ['context' => 'test']);

        $this->assertEquals('test_result', $result);

        // Check that performance was logged
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $this->assertEquals('test_operation', $metrics[0]['operation']);
        $this->assertGreaterThan(0, $metrics[0]['duration']);
    }

    public function testProfileCallableWithException(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Test exception');

        try {
            $this->profiler->profile('test_operation', function() {
                throw new \RuntimeException('Test exception');
            });
        } finally {
            // Check that performance was still logged despite exception
            $metrics = $this->debugConsole->getPerformanceMetrics();
            $this->assertCount(1, $metrics);
            $this->assertEquals('test_operation', $metrics[0]['operation']);
        }
    }

    public function testProfileCallableWhenDisabled(): void
    {
        $this->profiler->setEnabled(false);
        $this->debugConsole->setEnabled(true);

        $result = $this->profiler->profile('test_operation', function() {
            return 'test_result';
        });

        $this->assertEquals('test_result', $result);

        // Check that no performance was logged
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertEmpty($metrics);
    }

    public function testProfileComponentRender(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $component = new ProfilerTestComponent(['prop1' => 'value1']);
        $component->setSessionId('session1');
        $component->setState(['state1' => 'value1']);

        $html = $this->profiler->profileComponentRender($component, function() use ($component) {
            return $component->render();
        });

        $this->assertEquals('<div>Test</div>', $html);

        // Check that performance was logged with component context
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $metric = $metrics[0];
        $this->assertEquals('component_render', $metric['operation']);
        $this->assertArrayHasKey('componentId', $metric['context']);
        $this->assertArrayHasKey('componentClass', $metric['context']);
        $this->assertArrayHasKey('sessionId', $metric['context']);
        $this->assertEquals(ProfilerTestComponent::class, $metric['context']['componentClass']);
    }

    public function testProfileStateOperation(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $result = $this->profiler->profileStateOperation('set', 'session1', 'component1', function() {
            return 'state_result';
        });

        $this->assertEquals('state_result', $result);

        // Check that performance was logged with state context
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $metric = $metrics[0];
        $this->assertEquals('state_set', $metric['operation']);
        $this->assertEquals('session1', $metric['context']['sessionId']);
        $this->assertEquals('component1', $metric['context']['componentId']);
    }

    public function testProfileWebSocketOperation(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $result = $this->profiler->profileWebSocketOperation('send', 'session1', function() {
            return 'websocket_result';
        });

        $this->assertEquals('websocket_result', $result);

        // Check that performance was logged with WebSocket context
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $metric = $metrics[0];
        $this->assertEquals('websocket_send', $metric['operation']);
        $this->assertEquals('session1', $metric['context']['sessionId']);
    }

    public function testTakeMemorySnapshot(): void
    {
        $this->profiler->setEnabled(true);

        $this->profiler->takeMemorySnapshot('test_snapshot');

        $snapshots = $this->profiler->getMemorySnapshots();
        $this->assertCount(1, $snapshots);

        $snapshot = $snapshots[0];
        $this->assertEquals('test_snapshot', $snapshot['label']);
        $this->assertArrayHasKey('timestamp', $snapshot);
        $this->assertArrayHasKey('memory_usage', $snapshot);
        $this->assertArrayHasKey('peak_memory', $snapshot);
        $this->assertArrayHasKey('allocated_memory', $snapshot);
    }

    public function testTakeMemorySnapshotWhenDisabled(): void
    {
        $this->profiler->setEnabled(false);

        $this->profiler->takeMemorySnapshot('test_snapshot');

        $snapshots = $this->profiler->getMemorySnapshots();
        $this->assertEmpty($snapshots);
    }

    public function testAnalyzeMemoryUsage(): void
    {
        $this->profiler->setEnabled(true);

        // Take multiple snapshots
        $this->profiler->takeMemorySnapshot('start');
        
        // Allocate some memory
        $data = str_repeat('x', 1000);
        
        $this->profiler->takeMemorySnapshot('middle');
        
        // Allocate more memory
        $moreData = str_repeat('y', 2000);
        
        $this->profiler->takeMemorySnapshot('end');

        $analysis = $this->profiler->analyzeMemoryUsage();
        $this->assertCount(2, $analysis);

        $firstAnalysis = $analysis[0];
        $this->assertEquals('start', $firstAnalysis['from']);
        $this->assertEquals('middle', $firstAnalysis['to']);
        $this->assertArrayHasKey('memory_diff', $firstAnalysis);
        $this->assertArrayHasKey('peak_diff', $firstAnalysis);
        $this->assertArrayHasKey('time_diff', $firstAnalysis);
    }

    public function testAnalyzeMemoryUsageWithInsufficientSnapshots(): void
    {
        $this->profiler->setEnabled(true);

        // Take only one snapshot
        $this->profiler->takeMemorySnapshot('single');

        $analysis = $this->profiler->analyzeMemoryUsage();
        $this->assertEmpty($analysis);
    }

    public function testGetStats(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        // Add some data
        $this->profiler->startTimer('operation1');
        $this->profiler->takeMemorySnapshot('snapshot1');
        $this->profiler->profile('operation2', function() { return 'result'; });

        $stats = $this->profiler->getStats();

        $this->assertIsArray($stats);
        $this->assertTrue($stats['enabled']);
        $this->assertEquals(1, $stats['active_timers']);
        $this->assertEquals(1, $stats['memory_snapshots']);
        $this->assertEquals(1, $stats['total_metrics']);
        $this->assertArrayHasKey('operations', $stats);
        $this->assertArrayHasKey('current_memory', $stats);
        $this->assertArrayHasKey('peak_memory', $stats);
    }

    public function testGetSlowOperations(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        // Log operations with different durations
        $this->debugConsole->logPerformance('fast_operation', 50.0);
        $this->debugConsole->logPerformance('slow_operation', 150.0);
        $this->debugConsole->logPerformance('very_slow_operation', 250.0);

        $slowOps = $this->profiler->getSlowOperations(100.0);
        $this->assertCount(2, $slowOps);

        $operationNames = array_column($slowOps, 'operation');
        $this->assertContains('slow_operation', $operationNames);
        $this->assertContains('very_slow_operation', $operationNames);
        $this->assertNotContains('fast_operation', $operationNames);
    }

    public function testGetOperationsByType(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        // Log operations of different types
        $this->debugConsole->logPerformance('component_render', 50.0);
        $this->debugConsole->logPerformance('component_update', 75.0);
        $this->debugConsole->logPerformance('state_set', 25.0);
        $this->debugConsole->logPerformance('websocket_send', 10.0);

        $componentOps = $this->profiler->getOperationsByType('component');
        $this->assertCount(2, $componentOps);

        $stateOps = $this->profiler->getOperationsByType('state');
        $this->assertCount(1, $stateOps);

        $websocketOps = $this->profiler->getOperationsByType('websocket');
        $this->assertCount(1, $websocketOps);
    }

    public function testClear(): void
    {
        $this->profiler->setEnabled(true);

        // Add some data
        $this->profiler->startTimer('operation1');
        $this->profiler->takeMemorySnapshot('snapshot1');

        $this->assertNotEmpty($this->profiler->getActiveTimers());
        $this->assertNotEmpty($this->profiler->getMemorySnapshots());

        $this->profiler->clear();

        $this->assertEmpty($this->profiler->getActiveTimers());
        $this->assertEmpty($this->profiler->getMemorySnapshots());
    }

    public function testStopAllTimers(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        // Start multiple timers
        $timer1 = $this->profiler->startTimer('operation1');
        $timer2 = $this->profiler->startTimer('operation2');
        $timer3 = $this->profiler->startTimer('operation3');

        $this->assertCount(3, $this->profiler->getActiveTimers());

        $results = $this->profiler->stopAllTimers();

        $this->assertCount(3, $results);
        $this->assertArrayHasKey($timer1, $results);
        $this->assertArrayHasKey($timer2, $results);
        $this->assertArrayHasKey($timer3, $results);
        $this->assertEmpty($this->profiler->getActiveTimers());
    }

    public function testProfileDatabaseOperation(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $query = 'SELECT * FROM users WHERE id = ?';
        $result = $this->profiler->profileDatabaseOperation($query, function() {
            return ['id' => 1, 'name' => 'John'];
        });

        $this->assertEquals(['id' => 1, 'name' => 'John'], $result);

        // Check that performance was logged with database context
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $metric = $metrics[0];
        $this->assertEquals('database_query', $metric['operation']);
        $this->assertArrayHasKey('query', $metric['context']);
        $this->assertArrayHasKey('query_length', $metric['context']);
    }

    public function testProfileTemplateRender(): void
    {
        $this->profiler->setEnabled(true);
        $this->debugConsole->setEnabled(true);

        $templateName = 'user_profile.php';
        $html = $this->profiler->profileTemplateRender($templateName, function() {
            return '<div>User Profile</div>';
        });

        $this->assertEquals('<div>User Profile</div>', $html);

        // Check that performance was logged with template context
        $metrics = $this->debugConsole->getPerformanceMetrics();
        $this->assertCount(1, $metrics);
        $metric = $metrics[0];
        $this->assertEquals('template_render', $metric['operation']);
        $this->assertEquals($templateName, $metric['context']['template']);
    }
}