<?php

declare(strict_types=1);

namespace Tests\Load;

use PHPUnit\Framework\TestCase;

/**
 * Simple load test to verify the test runner works
 */
class SimpleLoadTest extends TestCase
{
    /**
     * Simple test that should always pass
     */
    public function testSimpleConnection(): void
    {
        echo "\nRunning simple connection test...\n";
        
        // Simulate a simple connection test
        $connections = 0;
        $targetConnections = 10;
        
        for ($i = 0; $i < $targetConnections; $i++) {
            // Simulate connection establishment
            usleep(10000); // 10ms delay
            $connections++;
            echo "Connection $connections established\n";
        }
        
        $this->assertEquals($targetConnections, $connections, 'Should establish all target connections');
        
        echo "✓ Simple connection test completed successfully\n";
        echo "Established $connections/$targetConnections connections\n";
    }

    /**
     * Test that verifies basic PHP functionality
     */
    public function testBasicFunctionality(): void
    {
        echo "\nTesting basic PHP functionality...\n";
        
        // Test memory allocation
        $largeArray = array_fill(0, 10000, 'test');
        $this->assertCount(10000, $largeArray, 'Should create large array');
        
        // Test JSON encoding/decoding
        $data = ['type' => 'test', 'data' => ['message' => 'hello world']];
        $json = json_encode($data);
        $decoded = json_decode($json, true);
        $this->assertEquals($data, $decoded, 'Should encode/decode JSON correctly');
        
        // Test microtime precision
        $start = microtime(true);
        usleep(1000); // 1ms
        $end = microtime(true);
        $duration = $end - $start;
        $this->assertGreaterThan(0.0005, $duration, 'Should measure time accurately');
        
        echo "✓ Basic functionality test completed successfully\n";
        echo "Memory test: " . count($largeArray) . " elements\n";
        echo "JSON test: " . strlen($json) . " bytes\n";
        echo "Timing test: " . round($duration * 1000, 2) . "ms\n";
    }
}