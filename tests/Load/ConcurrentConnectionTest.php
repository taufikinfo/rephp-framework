<?php

declare(strict_types=1);

namespace Tests\Load;

use PHPUnit\Framework\TestCase;
use React\EventLoop\Loop;
use React\Socket\Connector;
use Rephp\Core\ScalableWebSocketServer;
use React\Socket\ConnectionInterface;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;

/**
 * Comprehensive load tests for 1000+ concurrent connections
 */
class ConcurrentConnectionTest extends TestCase
{
    private LoopInterface $loop;
    private ScalableWebSocketServer $server;
    private array $connections = [];

    private bool $isWindows = true;
    private int $testPort = 8081;
    private string $testHost = '127.0.0.1';
    private ?TimerInterface $testTimer = null;

    protected function setUp(): void
    {
        $this->loop = Loop::get();
        $this->connections = [];

        $this->isWindows = PHP_OS_FAMILY === 'Windows';

        // Configure server for high load testing on Windows 11
        $config = [
            'max_connections_per_pool' => $this->isWindows ? 200 : 250, // Lower for Windows
            'max_pools' => $this->isWindows ? 6 : 8, // Reduced for Windows
            'enable_auto_scaling' => true,
            'stats_interval' => 5,
            'scaling_check_interval' => 10,
            'cpu_scale_up_threshold' => $this->isWindows ? 75 : 70, // Higher threshold for Windows
            'memory_scale_up_threshold' => $this->isWindows ? 85 : 80, // Higher threshold for Windows
            'connection_scale_up_threshold' => 0.8,
            'scale_down_threshold' => 0.3,
            'min_server_instances' => 1,
            'max_server_instances' => $this->isWindows ? 3 : 4, // Reduced for Windows
        ];

        $this->server = new ScalableWebSocketServer($this->loop, $config);
        
        // Windows-specific optimizations
        if ($this->isWindows) {
            ini_set('memory_limit', '1G');
            ini_set('max_execution_time', '300'); // 5 minutes
        }
    }

    protected function tearDown(): void
    {
        $this->closeAllConnections();

        if ($this->testTimer) {
            $this->loop->cancelTimer($this->testTimer);
        }

        $this->server->stop();
    }

    /**
     * Test 1000 concurrent connections establishment
     */
    public function testThousandConcurrentConnections(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        // Adjust targets for Windows 11
        $targetConnections = $this->isWindows ? 800 : 1000; // Reduced for Windows
        $connectionBatchSize = $this->isWindows ? 25 : 50; // Smaller batches for Windows
        $batchDelay = $this->isWindows ? 0.2 : 0.1; // Longer delay for Windows

        $startTime = microtime(true);
        $connectionsEstablished = 0;
        $connectionErrors = 0;

        // Start the server in a separate process or thread
        $this->startServerAsync();

        // Wait for server to start
        $this->loop->addTimer(2, function () use ($targetConnections, $connectionBatchSize, $batchDelay, &$connectionsEstablished, &$connectionErrors, $startTime) {
            $this->establishConnectionsInBatches(
                $targetConnections,
                $connectionBatchSize,
                $batchDelay,
                $connectionsEstablished,
                $connectionErrors,
                $startTime
            );
        });

        // Set test timeout
        $this->loop->addTimer(120, function () {
            $this->fail('Test timeout: Could not establish all connections within 2 minutes');
        });

        $this->loop->run();

        // Assertions - adjusted for Windows
        $minConnections = $this->isWindows ? ($targetConnections * 0.90) : ($targetConnections * 0.95);
        $maxErrors = $this->isWindows ? ($targetConnections * 0.10) : ($targetConnections * 0.05);
        $maxTime = $this->isWindows ? 90 : 60; // More time for Windows
        
        $this->assertGreaterThanOrEqual($minConnections, $connectionsEstablished, 'Should establish at least 90% of target connections on Windows');
        $this->assertLessThan($maxErrors, $connectionErrors, 'Should have acceptable connection error rate');

        $endTime = microtime(true);
        $totalTime = $endTime - $startTime;
        $this->assertLessThan($maxTime, $totalTime, 'Should establish all connections within time limit');

        echo "\nLoad Test Results:\n";
        echo "Target Connections: $targetConnections\n";
        echo "Established: $connectionsEstablished\n";
        echo "Errors: $connectionErrors\n";
        echo "Success Rate: " . (($connectionsEstablished / $targetConnections) * 100) . "%\n";
        echo "Total Time: " . round($totalTime, 2) . " seconds\n";
        echo "Connections/Second: " . round($connectionsEstablished / $totalTime, 2) . "\n";
    }

    /**
     * Test connection pool scaling under load
     */
    public function testConnectionPoolScaling(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        $this->startServerAsync();

        $connectionPool = $this->server->getConnectionPool();

        // Wait for server to start
        $this->loop->addTimer(1, function () use ($connectionPool) {
            // Establish connections gradually to trigger scaling - reduced for Windows
            $connectionTarget = $this->isWindows ? 400 : 500;
            $this->establishConnectionsGradually($connectionTarget, function () use ($connectionPool) {
                $stats = $connectionPool->getOverallStats();

                // Verify pool scaling occurred
                $this->assertGreaterThan(1, $stats['total_pools'], 'Should create additional pools under load');
                $this->assertGreaterThan(0.7, $stats['overall_utilization'], 'Should maintain high utilization');
                $this->assertLessThan(0.05, $stats['error_rate'], 'Should maintain low error rate');

                echo "\nPool Scaling Results:\n";
                echo "Total Pools: {$stats['total_pools']}\n";
                echo "Total Connections: {$stats['total_connections']}\n";
                echo "Overall Utilization: " . round($stats['overall_utilization'] * 100, 2) . "%\n";
                echo "Error Rate: " . round($stats['error_rate'] * 100, 4) . "%\n";
            });
        });

        $this->loop->addTimer(60, function () {
            $this->fail('Pool scaling test timeout');
        });

        $this->loop->run();
    }

    /**
     * Test system resource monitoring under load
     */
    public function testResourceMonitoringUnderLoad(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        $this->startServerAsync();

        $resourceMonitor = $this->server->getResourceMonitor();
        $resourceAlerts = [];

        // Monitor resource alerts
        $resourceMonitor->onEvent('alert_triggered', function ($alert) use (&$resourceAlerts) {
            $resourceAlerts[] = $alert;
        });

        $this->loop->addTimer(1, function () use (&$resourceAlerts) {
            // Establish high load - reduced for Windows
            $loadConnections = $this->isWindows ? 600 : 800;
            $this->establishConnectionsGradually($loadConnections, function () use (&$resourceAlerts) {
                // Send continuous messages to increase load
                $this->sendContinuousMessages(100, function () use (&$resourceAlerts) {
                    $metrics = $this->server->getResourceMonitor()->getCurrentMetrics();

                    // Verify resource monitoring
                    $this->assertNotNull($metrics, 'Should collect resource metrics');
                    $this->assertArrayHasKey('cpu', $metrics);
                    $this->assertArrayHasKey('memory', $metrics);

                    // Check if system handled load appropriately
                    if (!empty($resourceAlerts)) {
                        echo "\nResource Alerts Triggered:\n";
                        foreach ($resourceAlerts as $alert) {
                            echo "- {$alert['type']}: {$alert['data']['current']}% (threshold: {$alert['data']['threshold']}%)\n";
                        }
                    }

                    echo "\nResource Metrics Under Load:\n";
                    echo "CPU Usage: {$metrics['cpu']['cpu_usage_percent']}%\n";
                    echo "Memory Usage: {$metrics['memory']['system_memory_usage_percent']}%\n";
                    echo "PHP Memory: " . round($metrics['memory']['php_memory_usage'] / 1024 / 1024, 2) . " MB\n";
                });
            });
        });

        $this->loop->addTimer(90, function () {
            $this->fail('Resource monitoring test timeout');
        });

        $this->loop->run();
    }

    /**
     * Test load balancer performance under high load
     */
    public function testLoadBalancerPerformance(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        $this->startServerAsync();

        $loadBalancer = $this->server->getLoadBalancer();

        // Add multiple server instances for load balancing
        $loadBalancer->addServer('server2', '127.0.0.1', 8082, 1);
        $loadBalancer->addServer('server3', '127.0.0.1', 8083, 1);

        $this->loop->addTimer(1, function () use ($loadBalancer) {
            // Simulate high connection load
            for ($i = 0; $i < 1000; $i++) {
                $server = $loadBalancer->getNextServer();
                $loadBalancer->recordConnection($server['id']);

                // Simulate some response times and errors
                if ($i % 100 === 0) {
                    $loadBalancer->recordError($server['id'], 1000);
                } else {
                    $loadBalancer->recordResponseTime($server['id'], rand(50, 200));
                }
            }

            $stats = $loadBalancer->getStats();

            // Verify load balancer performance
            $this->assertGreaterThan(0, $stats['total_requests'], 'Should handle requests');
            $this->assertLessThan(0.1, $stats['overall_error_rate'], 'Should maintain low error rate');
            $this->assertLessThan(500, $stats['average_response_time'], 'Should maintain reasonable response times');

            echo "\nLoad Balancer Performance:\n";
            echo "Total Requests: {$stats['total_requests']}\n";
            echo "Total Errors: {$stats['total_errors']}\n";
            echo "Error Rate: " . round($stats['overall_error_rate'] * 100, 2) . "%\n";
            echo "Average Response Time: " . round($stats['average_response_time'], 2) . "ms\n";
            echo "Healthy Servers: {$stats['healthy_servers']}/{$stats['total_servers']}\n";
        });

        $this->loop->addTimer(30, function () {
            $this->fail('Load balancer test timeout');
        });

        $this->loop->run();
    }

    /**
     * Test message throughput under high concurrent load
     */
    public function testMessageThroughputUnderLoad(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        $this->startServerAsync();

        // Adjust for Windows performance
        $targetConnections = $this->isWindows ? 300 : 500;
        $messagesPerConnection = $this->isWindows ? 8 : 10;
        $totalExpectedMessages = $targetConnections * $messagesPerConnection;
        $messagesReceived = 0;
        $messagesSent = 0;

        $startTime = microtime(true);

        $this->loop->addTimer(2, function () use ($targetConnections, $messagesPerConnection, &$messagesReceived, &$messagesSent, $startTime, $totalExpectedMessages) {
            // Establish connections first
            $this->establishConnectionsGradually($targetConnections, function () use ($messagesPerConnection, &$messagesReceived, &$messagesSent, $startTime, $totalExpectedMessages) {
                // Send messages from all connections
                foreach ($this->connections as $connection) {
                    for ($i = 0; $i < $messagesPerConnection; $i++) {
                        $message = json_encode([
                            'type' => 'test_message',
                            'data' => ['index' => $i, 'timestamp' => microtime(true)],
                        ]);

                        $connection->write($message);
                        $messagesSent++;
                    }

                    // Set up message handler
                    $connection->on('data', function ($data) use (&$messagesReceived, $totalExpectedMessages, $startTime, &$messagesSent) {
                        $messagesReceived++;

                        // Check if all messages received
                        if ($messagesReceived >= $totalExpectedMessages) {
                            $endTime = microtime(true);
                            $totalTime = $endTime - $startTime;
                            $throughput = $messagesReceived / $totalTime;

                            echo "\nMessage Throughput Results:\n";
                            echo "Messages Sent: $messagesSent\n";
                            echo "Messages Received: $messagesReceived\n";
                            echo "Total Time: " . round($totalTime, 2) . " seconds\n";
                            echo "Throughput: " . round($throughput, 2) . " messages/second\n";
                            echo "Success Rate: " . round(($messagesReceived / $messagesSent) * 100, 2) . "%\n";

                            $minThroughput = $this->isWindows ? 800 : 1000; // Lower expectation for Windows
                            $minDeliveryRate = $this->isWindows ? 0.90 : 0.95; // Lower expectation for Windows
                            
                            $this->assertGreaterThan($minThroughput, $throughput, "Should handle at least $minThroughput messages/second");
                            $this->assertGreaterThan($minDeliveryRate, $messagesReceived / $messagesSent, "Should have " . ($minDeliveryRate * 100) . "%+ message delivery rate");
                        }
                    });
                }
            });
        });

        $this->loop->addTimer(120, function () {
            $this->fail('Message throughput test timeout');
        });

        $this->loop->run();
    }

    /**
     * Test connection stability over time
     */
    public function testConnectionStabilityOverTime(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        $this->startServerAsync();

        // Adjust for Windows
        $targetConnections = $this->isWindows ? 200 : 300;
        $testDuration = $this->isWindows ? 45 : 60; // Shorter test for Windows
        $connectionDrops = 0;
        $reconnections = 0;

        $this->loop->addTimer(2, function () use ($targetConnections, $testDuration, &$connectionDrops, &$reconnections) {
            $this->establishConnectionsGradually($targetConnections, function () use ($testDuration, &$connectionDrops, &$reconnections) {
                $startTime = time();

                // Monitor connections for drops
                foreach ($this->connections as $index => $connection) {
                    $connection->on('close', function () use ($index, &$connectionDrops, &$reconnections) {
                        $connectionDrops++;

                        // Attempt reconnection
                        $this->reconnectConnection($index, function () use (&$reconnections) {
                            $reconnections++;
                        });
                    });
                }

                // Send periodic heartbeat messages
                $heartbeatTimer = $this->loop->addPeriodicTimer(5, function () {
                    foreach ($this->connections as $connection) {
                        if ($connection->isWritable()) {
                            $connection->write(json_encode(['type' => 'heartbeat']));
                        }
                    }
                });

                // End test after duration
                $this->loop->addTimer($testDuration, function () use ($heartbeatTimer, $connectionDrops, $reconnections, $targetConnections) {
                    $this->loop->cancelTimer($heartbeatTimer);

                    $activeConnections = count(array_filter($this->connections, function ($conn) {
                        return $conn->isWritable();
                    }));

                    $stabilityRate = ($activeConnections / $targetConnections) * 100;

                    echo "\nConnection Stability Results:\n";
                    echo "Target Connections: $targetConnections\n";
                    echo "Active Connections: $activeConnections\n";
                    echo "Connection Drops: $connectionDrops\n";
                    echo "Reconnections: $reconnections\n";
                    echo "Stability Rate: " . round($stabilityRate, 2) . "%\n";

                    $minStability = $this->isWindows ? 85 : 90; // Lower expectation for Windows
                    $maxDropRate = $this->isWindows ? 0.15 : 0.1; // Higher tolerance for Windows
                    
                    $this->assertGreaterThan($minStability, $stabilityRate, "Should maintain $minStability%+ connection stability");
                    $this->assertLessThan($targetConnections * $maxDropRate, $connectionDrops, "Should have less than " . ($maxDropRate * 100) . "% connection drops");
                });
            });
        });

        $this->loop->addTimer($testDuration + 10, function () {
            $this->fail('Connection stability test timeout');
        });

        $this->loop->run();
    }

    /**
     * Start server asynchronously
     */
    private function startServerAsync(): void
    {
        // Start server in background
        $this->loop->futureTick(function () {
            try {
                $this->server->start($this->testHost, $this->testPort);
            } catch (\Throwable $e) {
                echo "Server start error: " . $e->getMessage() . "\n";
            }
        });
    }

    /**
     * Establish connections in batches
     */
    private function establishConnectionsInBatches(
        int $targetConnections,
        int $batchSize,
        float $batchDelay,
        int &$connectionsEstablished,
        int &$connectionErrors,
        float $startTime
    ): void {
        $batches = ceil($targetConnections / $batchSize);
        $currentBatch = 0;

        $batchTimer = $this->loop->addPeriodicTimer($batchDelay, function () use (
            $batchSize,
            $targetConnections,
            &$currentBatch,
            $batches,
            &$connectionsEstablished,
            &$connectionErrors,
            $startTime
        ) {
            if ($currentBatch >= $batches) {
                return;
            }

            $connectionsInBatch = min($batchSize, $targetConnections - ($currentBatch * $batchSize));

            for ($i = 0; $i < $connectionsInBatch; $i++) {
                $this->createConnection(
                    function () use (&$connectionsEstablished, $targetConnections, $startTime) {
                        $connectionsEstablished++;

                        if ($connectionsEstablished >= $targetConnections) {
                            $endTime = microtime(true);
                            $totalTime = $endTime - $startTime;

                            echo "\nConnection establishment completed!\n";
                            echo "Time taken: " . round($totalTime, 2) . " seconds\n";
                            echo "Rate: " . round($connectionsEstablished / $totalTime, 2) . " connections/second\n";
                        }
                    },
                    function () use (&$connectionErrors) {
                        $connectionErrors++;
                    }
                );
            }

            $currentBatch++;
            echo "Batch $currentBatch/$batches completed. Connections: $connectionsEstablished\n";
        });

        // Stop batch timer when done
        $this->loop->addTimer(($batches * $batchDelay) + 5, function () use ($batchTimer) {
            if ($batchTimer) {
                $this->loop->cancelTimer($batchTimer);
            }
        });
    }

    /**
     * Establish connections gradually
     */
    private function establishConnectionsGradually(int $targetConnections, callable $onComplete): void
    {
        $connectionsEstablished = 0;
        $connectionDelay = 0.01; // 10ms between connections

        $connectionTimer = $this->loop->addPeriodicTimer($connectionDelay, function () use (
            $targetConnections,
            &$connectionsEstablished,
            $onComplete,
            &$connectionTimer
        ) {
            if ($connectionsEstablished >= $targetConnections) {
                if ($connectionTimer) {
                    $this->loop->cancelTimer($connectionTimer);
                }
                $onComplete();
                return;
            }

            $this->createConnection(
                function () use (&$connectionsEstablished) {
                    $connectionsEstablished++;
                },
                function () {
                    // Handle connection error
                }
            );
        });

        $this->loop->addTimer(($targetConnections * $connectionDelay) + 10, function () use (&$connectionTimer) {
            if ($connectionTimer) {
                $this->loop->cancelTimer($connectionTimer);
            }
        });
    }

    /**
     * Create a single connection
     */
    private function createConnection(callable $onSuccess, callable $onError): void
    {
        $connector = new Connector($this->loop);

        $connector->connect("tcp://{$this->testHost}:{$this->testPort}")
            ->then(function (ConnectionInterface $connection) use ($onSuccess) {
                $this->connections[] = $connection;
                $onSuccess();
            })
            ->catch(function (\Exception $e) use ($onError) {
                $onError();
            });
    }

    /**
     * Reconnect a dropped connection
     */
    private function reconnectConnection(int $index, callable $onSuccess): void
    {
        $connector = new Connector($this->loop);

        $connector->connect("tcp://{$this->testHost}:{$this->testPort}")
            ->then(function (ConnectionInterface $connection) use ($index, $onSuccess) {
                $this->connections[$index] = $connection;
                $onSuccess();
            })
            ->catch(function (\Exception $e) {
                // Reconnection failed - log for debugging on Windows
                if ($this->isWindows) {
                    echo "Reconnection failed: " . $e->getMessage() . "\n";
                }
            });
    }

    /**
     * Send continuous messages for load testing
     */
    private function sendContinuousMessages(int $messagesPerSecond, callable $onComplete): void
    {
        $messageInterval = 1.0 / $messagesPerSecond;
        $messagesSent = 0;
        $targetMessages = $messagesPerSecond * 30; // 30 seconds of messages

        $messageTimer = $this->loop->addPeriodicTimer($messageInterval, function () use (&$messagesSent, $targetMessages, $onComplete) {
            if ($messagesSent >= $targetMessages) {
                $onComplete();
                return;
            }

            // Send message to random connection
            if (!empty($this->connections)) {
                $randomConnection = $this->connections[array_rand($this->connections)];
                if ($randomConnection->isWritable()) {
                    $message = json_encode([
                        'type' => 'load_test',
                        'data' => ['message_id' => $messagesSent, 'timestamp' => microtime(true)],
                    ]);
                    $randomConnection->write($message);
                    $messagesSent++;
                }
            }
        });

        $this->loop->addTimer(35, function () use ($messageTimer) {
            $this->loop->cancelTimer($messageTimer);
        });
    }

    /**
     * Close all test connections
     */
    private function closeAllConnections(): void
    {
        foreach ($this->connections as $connection) {
            if ($connection->isWritable()) {
                $connection->close();
            }
        }
        $this->connections = [];
    }

    /**
     * Performance benchmark test
     */
    public function testPerformanceBenchmark(): void
    {
        $this->markTestSkipped('Load test - run manually with: vendor/bin/phpunit --group=load');

        $benchmarkResults = [];
        // Adjust connection counts for Windows
        $connectionCounts = $this->isWindows ? [50, 100, 200, 400, 600] : [100, 250, 500, 750, 1000];

        foreach ($connectionCounts as $connectionCount) {
            echo "\nTesting with $connectionCount connections...\n";

            $this->setUp(); // Reset for each test
            $this->startServerAsync();

            $startTime = microtime(true);
            $connectionsEstablished = 0;
            $errors = 0;

            $this->loop->addTimer(2, function () use ($connectionCount, &$connectionsEstablished, &$errors, $startTime, &$benchmarkResults) {
                $this->establishConnectionsGradually($connectionCount, function () use ($connectionCount, &$connectionsEstablished, &$errors, $startTime, &$benchmarkResults) {
                    $endTime = microtime(true);
                    $totalTime = $endTime - $startTime;
                    $connectionsPerSecond = $connectionsEstablished / $totalTime;

                    $serverStats = $this->server->getStats();

                    $benchmarkResults[$connectionCount] = [
                        'connections_established' => $connectionsEstablished,
                        'errors' => $errors,
                        'time_taken' => $totalTime,
                        'connections_per_second' => $connectionsPerSecond,
                        'memory_usage' => memory_get_usage(true),
                        'peak_memory' => memory_get_peak_usage(true),
                        'server_stats' => $serverStats,
                    ];

                    echo "Results for $connectionCount connections:\n";
                    echo "- Established: $connectionsEstablished\n";
                    echo "- Time: " . round($totalTime, 2) . "s\n";
                    echo "- Rate: " . round($connectionsPerSecond, 2) . " conn/s\n";
                    echo "- Memory: " . round(memory_get_usage(true) / 1024 / 1024, 2) . " MB\n";
                });
            });

            $this->loop->addTimer(60, function () {
                // Timeout for this test
            });

            $this->loop->run();
            $this->tearDown();
        }

        // Print final benchmark report
        echo "\n=== PERFORMANCE BENCHMARK REPORT ===\n";
        foreach ($benchmarkResults as $connectionCount => $results) {
            echo "\n$connectionCount Connections:\n";
            echo "  Success Rate: " . round(($results['connections_established'] / $connectionCount) * 100, 2) . "%\n";
            echo "  Time: " . round($results['time_taken'], 2) . "s\n";
            echo "  Rate: " . round($results['connections_per_second'], 2) . " conn/s\n";
            echo "  Memory: " . round($results['memory_usage'] / 1024 / 1024, 2) . " MB\n";
            echo "  Peak Memory: " . round($results['peak_memory'] / 1024 / 1024, 2) . " MB\n";
        }
    }
}
