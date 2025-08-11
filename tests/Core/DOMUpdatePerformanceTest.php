<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\DOMUpdateBatcher;

class DOMUpdatePerformanceTest extends TestCase
{
    private DOMUpdateBatcher $batcher;

    protected function setUp(): void
    {
        $this->batcher = new DOMUpdateBatcher();
    }

    public function testHighFrequencyUpdatesPerformance(): void
    {
        $componentId = 'high_freq_component';
        $startTime = microtime(true);
        
        // Simulate high-frequency updates (like real-time data)
        for ($i = 0; $i < 10000; $i++) {
            $this->batcher->addUpdate($componentId, [
                'text' => "Value: {$i}",
                'attributes' => [
                    'data-value' => (string) $i,
                    'data-timestamp' => (string) time()
                ]
            ]);
        }
        
        $addDuration = (microtime(true) - $startTime) * 1000;
        
        // Adding 10,000 updates should be very fast (< 100ms)
        $this->assertLessThan(100, $addDuration, 'Adding 10,000 updates should take less than 100ms');
        
        // Should have only 1 pending update due to merging
        $this->assertEquals(1, $this->batcher->getPendingUpdateCount());
        
        // Process the batch
        $startTime = microtime(true);
        $batch = $this->batcher->processBatch();
        $processDuration = (microtime(true) - $startTime) * 1000;
        
        // Processing should be very fast (< 10ms)
        $this->assertLessThan(10, $processDuration, 'Processing batch should take less than 10ms');
        
        // Verify the final merged update
        $this->assertCount(1, $batch['updates']);
        $update = $batch['updates'][0];
        $this->assertEquals('Value: 9999', $update['operations']['text']);
        $this->assertEquals('9999', $update['operations']['attributes']['data-value']);
    }

    public function testBatchSizeOptimization(): void
    {
        // Set small batch size for testing
        $this->batcher->setMaxBatchSize(10);
        
        // Add more updates than batch size
        for ($i = 0; $i < 25; $i++) {
            $this->batcher->addUpdate("comp_{$i}", [
                'text' => "Component {$i}"
            ]);
        }
        
        $this->assertEquals(25, $this->batcher->getPendingUpdateCount());
        
        // First batch should process only 10 updates
        $batch1 = $this->batcher->processBatch();
        $this->assertCount(10, $batch1['updates']);
        $this->assertEquals(15, $this->batcher->getPendingUpdateCount());
        
        // Second batch should process next 10
        $batch2 = $this->batcher->processBatch();
        $this->assertCount(10, $batch2['updates']);
        $this->assertEquals(5, $this->batcher->getPendingUpdateCount());
        
        // Third batch should process remaining 5
        $batch3 = $this->batcher->processBatch();
        $this->assertCount(5, $batch3['updates']);
        $this->assertEquals(0, $this->batcher->getPendingUpdateCount());
    }

    public function testUpdateMergingEfficiency(): void
    {
        $componentId = 'merge_test_component';
        
        // Add multiple updates that should be merged
        $this->batcher->addUpdate($componentId, ['text' => 'First']);
        $this->batcher->addUpdate($componentId, ['attributes' => ['class' => 'test']]);
        $this->batcher->addUpdate($componentId, ['text' => 'Second']); // Should override first text
        $this->batcher->addUpdate($componentId, ['attributes' => ['id' => 'test-id']]);
        $this->batcher->addUpdate($componentId, ['styles' => ['color' => 'red']]);
        $this->batcher->addUpdate($componentId, ['text' => 'Final']); // Should override second text
        
        // Should have only 1 pending update (all merged)
        $this->assertEquals(1, $this->batcher->getPendingUpdateCount());
        
        $batch = $this->batcher->processBatch();
        $this->assertCount(1, $batch['updates']);
        
        $update = $batch['updates'][0]['operations'];
        
        // Verify merged result
        $this->assertEquals('Final', $update['text']); // Latest text value
        $this->assertEquals('test', $update['attributes']['class']);
        $this->assertEquals('test-id', $update['attributes']['id']);
        $this->assertEquals('red', $update['styles']['color']);
    }

    public function testClassOperationMerging(): void
    {
        $componentId = 'class_test_component';
        
        // Add class operations that should be merged intelligently
        $this->batcher->addUpdate($componentId, [
            'classes' => [
                'add' => ['class1', 'class2']
            ]
        ]);
        
        $this->batcher->addUpdate($componentId, [
            'classes' => [
                'add' => ['class3'],
                'remove' => ['class1'] // Should conflict with previous add
            ]
        ]);
        
        $this->batcher->addUpdate($componentId, [
            'classes' => [
                'add' => ['class4'],
                'remove' => ['class5']
            ]
        ]);
        
        $batch = $this->batcher->processBatch();
        $classOps = $batch['updates'][0]['operations']['classes'];
        
        // class1 should not be in add (due to conflict with remove)
        $this->assertNotContains('class1', $classOps['add']);
        $this->assertContains('class2', $classOps['add']);
        $this->assertContains('class3', $classOps['add']);
        $this->assertContains('class4', $classOps['add']);
        
        // Should have remove operations
        $this->assertContains('class5', $classOps['remove']);
    }

    public function testPriorityBasedProcessing(): void
    {
        // Add updates with different priorities
        $this->batcher->addUpdate('low1', ['text' => 'Low 1'], 4); // PRIORITY_LOW
        $this->batcher->addUpdate('normal1', ['text' => 'Normal 1'], 3); // PRIORITY_NORMAL
        $this->batcher->addUpdate('high1', ['text' => 'High 1'], 2); // PRIORITY_HIGH
        $this->batcher->addUpdate('critical1', ['text' => 'Critical 1'], 1); // PRIORITY_CRITICAL
        $this->batcher->addUpdate('low2', ['text' => 'Low 2'], 4);
        $this->batcher->addUpdate('normal2', ['text' => 'Normal 2'], 3);
        
        $batch = $this->batcher->processBatch();
        
        // Should be sorted by priority (lower number = higher priority)
        $priorities = array_column($batch['updates'], 'priority');
        $this->assertEquals([1, 2, 3, 3, 4, 4], $priorities);
        
        // Critical should be first
        $this->assertEquals('critical1', $batch['updates'][0]['component_id']);
    }

    public function testBatchIntervalRespected(): void
    {
        // Set batch interval to 50ms
        $this->batcher->setBatchInterval(50);
        
        $this->batcher->addUpdate('comp1', ['text' => 'Test']);
        
        // Simulate that we just processed a batch (set lastBatchTime to now)
        $reflection = new \ReflectionClass($this->batcher);
        $lastBatchTimeProperty = $reflection->getProperty('lastBatchTime');
        $lastBatchTimeProperty->setAccessible(true);
        $lastBatchTimeProperty->setValue($this->batcher, microtime(true) * 1000); // Now
        
        // Should not process immediately (interval not reached)
        $this->assertFalse($this->batcher->shouldProcessBatch());
        
        // Simulate time passing - set last batch time to 60ms ago
        $lastBatchTimeProperty->setValue($this->batcher, (microtime(true) * 1000) - 60);
        
        // Now should process (60ms > 50ms interval)
        $this->assertTrue($this->batcher->shouldProcessBatch());
    }

    public function testCriticalUpdatesBypassInterval(): void
    {
        // Set long batch interval
        $this->batcher->setBatchInterval(1000); // 1 second
        
        // Simulate that we just processed a batch (set lastBatchTime to now)
        $reflection = new \ReflectionClass($this->batcher);
        $lastBatchTimeProperty = $reflection->getProperty('lastBatchTime');
        $lastBatchTimeProperty->setAccessible(true);
        $lastBatchTimeProperty->setValue($this->batcher, microtime(true) * 1000); // Now
        
        // Add normal update
        $this->batcher->addUpdate('normal', ['text' => 'Normal'], 3);
        $this->assertFalse($this->batcher->shouldProcessBatch());
        
        // Add critical update - should bypass interval
        $this->batcher->addUpdate('critical', ['text' => 'Critical'], 1);
        $this->assertTrue($this->batcher->shouldProcessBatch());
    }

    public function testMemoryUsageWithManyUpdates(): void
    {
        $initialMemory = memory_get_usage(true);
        
        // Add many updates
        for ($i = 0; $i < 10000; $i++) {
            $this->batcher->addUpdate("comp_{$i}", [
                'text' => "Component {$i} with some longer text content",
                'attributes' => [
                    'data-id' => (string) $i,
                    'data-name' => "component-{$i}",
                    'class' => 'test-class dynamic-class'
                ],
                'styles' => [
                    'color' => '#' . dechex(rand(0, 16777215)),
                    'background' => '#' . dechex(rand(0, 16777215))
                ]
            ]);
        }
        
        $afterAddingMemory = memory_get_usage(true);
        $memoryIncrease = $afterAddingMemory - $initialMemory;
        
        // Memory increase should be reasonable (less than 20MB for 10,000 updates)
        $this->assertLessThan(20 * 1024 * 1024, $memoryIncrease, 'Memory usage should be reasonable');
        
        // Process all updates
        $batch = $this->batcher->flush();
        
        $afterProcessingMemory = memory_get_usage(true);
        
        // Memory should not increase significantly during processing
        $processingMemoryIncrease = $afterProcessingMemory - $afterAddingMemory;
        $this->assertLessThan(12 * 1024 * 1024, $processingMemoryIncrease, 'Processing should not use excessive memory');
        
        // Verify all updates were processed
        $this->assertCount(10000, $batch['updates']);
    }

    public function testBatchMetadata(): void
    {
        // Add updates with different priorities
        $this->batcher->addUpdate('comp1', ['text' => 'Normal'], 3);
        $this->batcher->addUpdate('comp2', ['text' => 'Critical'], 1);
        $this->batcher->addUpdate('comp3', ['text' => 'High'], 2);
        
        $startTime = microtime(true) * 1000;
        $batch = $this->batcher->processBatch();
        $endTime = microtime(true) * 1000;
        
        // Verify metadata
        $this->assertArrayHasKey('metadata', $batch);
        $metadata = $batch['metadata'];
        
        $this->assertEquals(3, $metadata['batch_size']);
        $this->assertTrue($metadata['has_critical']);
        $this->assertGreaterThan(0, $metadata['processing_time']);
        $this->assertLessThan($endTime - $startTime + 1, $metadata['processing_time']); // Allow 1ms tolerance
    }

    public function testClearFunctionality(): void
    {
        // Add some updates
        for ($i = 0; $i < 10; $i++) {
            $this->batcher->addUpdate("comp_{$i}", ['text' => "Test {$i}"]);
        }
        
        $this->assertEquals(10, $this->batcher->getPendingUpdateCount());
        
        // Clear all updates
        $this->batcher->clear();
        
        $this->assertEquals(0, $this->batcher->getPendingUpdateCount());
        
        // Stats should be reset
        $stats = $this->batcher->getStats();
        $this->assertEquals(0, $stats['pending_updates']);
        $this->assertEmpty($stats['component_update_counts']);
    }

    public function testStatsAccuracy(): void
    {
        // Add various updates
        $this->batcher->addUpdate('comp1', ['text' => 'Test'], 1); // Critical
        $this->batcher->addUpdate('comp1', ['text' => 'Test2'], 2); // High (should merge)
        $this->batcher->addUpdate('comp2', ['text' => 'Test'], 3); // Normal
        $this->batcher->addUpdate('comp3', ['text' => 'Test'], 4); // Low
        
        $stats = $this->batcher->getStats();
        
        $this->assertEquals(3, $stats['pending_updates']);
        $this->assertTrue($stats['has_critical_updates']);
        $this->assertEquals(2, $stats['component_update_counts']['comp1']); // Updated twice
        $this->assertEquals(1, $stats['component_update_counts']['comp2']);
        $this->assertEquals(1, $stats['component_update_counts']['comp3']);
        
        // Priority distribution
        $this->assertEquals(1, $stats['priority_distribution'][1]); // 1 critical (comp1 merged to highest priority)
        $this->assertEquals(1, $stats['priority_distribution'][3]); // 1 normal
        $this->assertEquals(1, $stats['priority_distribution'][4]); // 1 low
    }
}