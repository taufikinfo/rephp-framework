# Concurrent Connection Handling Implementation

This document describes the comprehensive concurrent connection handling system implemented for the Reactive PHP Framework, addressing task 11.2 from the implementation plan.

## Overview

The concurrent connection handling system enables the framework to efficiently manage 1000+ simultaneous WebSocket connections with automatic scaling, load balancing, and comprehensive monitoring. The implementation includes Windows-specific optimizations and extensive testing infrastructure.

## Core Components

### 1. Connection Pool Management (`src/Core/ConnectionPool.php`)

**Features:**
- Multiple connection pools with configurable limits (default: 250 connections per pool)
- Automatic pool creation and scaling based on load
- Connection load balancing across pools
- Idle connection cleanup and maintenance
- Real-time statistics and monitoring

**Key Methods:**
```php
$connectionPool = new ConnectionPool($loop, 250, 4, [
    'enable_auto_scaling' => true,
    'scale_up_threshold' => 0.8,
    'scale_down_threshold' => 0.3,
]);

$poolId = $connectionPool->addConnection($connection);
$connectionPool->broadcast($message, $sessionIds);
$stats = $connectionPool->getOverallStats();
```

### 2. Load Balancer (`src/Core/LoadBalancer.php`)

**Features:**
- Multiple load balancing algorithms:
  - Round Robin
  - Least Connections
  - Weighted Round Robin
  - Resource-Based (CPU/Memory aware)
- Health monitoring and automatic failover
- Performance metrics tracking
- Server instance management

**Usage:**
```php
$loadBalancer = new LoadBalancer($loop, LoadBalancer::ALGORITHM_RESOURCE_BASED);
$loadBalancer->addServer('server1', '127.0.0.1', 8080, 1);
$server = $loadBalancer->getNextServer();
```

### 3. System Resource Monitor (`src/Core/SystemResourceMonitor.php`)

**Features:**
- Real-time CPU and memory monitoring
- Cross-platform support (Windows/Linux/Mac)
- Configurable alerting thresholds
- Performance counter integration
- Historical metrics storage

**Monitoring Capabilities:**
- CPU usage percentage
- Memory consumption (system and PHP)
- Disk usage and I/O
- Network connection counts
- Load averages (Unix systems)

### 4. Scalable WebSocket Server (`src/Core/ScalableWebSocketServer.php`)

**Features:**
- Integration of all concurrent handling components
- Automatic scaling based on resource usage
- Performance profiling and metrics collection
- Event-driven architecture
- Graceful shutdown and cleanup

**Configuration:**
```php
$server = new ScalableWebSocketServer($loop, [
    'max_connections_per_pool' => 250,
    'max_pools' => 4,
    'enable_auto_scaling' => true,
    'cpu_scale_up_threshold' => 70,
    'memory_scale_up_threshold' => 80,
]);
```

## Load Testing Infrastructure

### 1. Comprehensive Test Suite (`tests/Load/ConcurrentConnectionTest.php`)

**Test Coverage:**
- 1000+ concurrent connection establishment
- Connection pool scaling under load
- Resource monitoring during high load
- Load balancer performance testing
- Message throughput testing
- Connection stability over time
- Performance benchmarking

**Windows Optimizations:**
- Reduced connection targets for Windows (800 vs 1000)
- Adjusted timeouts and batch sizes
- Windows-specific performance expectations
- Error handling for Windows networking limitations

### 2. CLI Tools and Scripts

#### Load Test Runner (`bin/run-load-tests.php`)
```bash
# Run all tests
php bin/run-load-tests.php --run

# Quick validation
php bin/run-load-tests.php --quick

# Performance benchmark
php bin/run-load-tests.php --benchmark

# Individual test selection
php bin/run-load-tests.php --individual
```

#### Windows Scripts
- **Batch Runner** (`bin/run-load-tests.bat`): Easy Windows execution
- **PowerShell Runner** (`bin/run-load-tests.ps1`): Advanced Windows features
- **Optimization Script** (`bin/optimize-windows-for-load-tests.ps1`): System optimization

#### Results Analyzer (`bin/analyze-load-results.php`)
```bash
# Analyze results with thresholds
php bin/analyze-load-results.php results.json --threshold thresholds.json

# Generate detailed HTML report
php bin/analyze-load-results.php results.json --format html --detailed --output report.html

# Compare with previous results
php bin/analyze-load-results.php current.json --compare previous.json
```

### 3. Performance Analysis and Reporting

**Threshold-Based Analysis:**
- Configurable performance thresholds
- Automatic pass/fail determination
- Specific recommendations for improvements
- Trend analysis and regression detection

**Metrics Tracked:**
- Connection establishment rate (connections/second)
- Concurrent connection count
- Memory usage (MB)
- CPU usage (%)
- Error rate (%)
- Message throughput (messages/second)
- Connection stability (%)
- Response time (milliseconds)

## Windows-Specific Optimizations

### System Optimizations (`bin/optimize-windows-for-load-tests.ps1`)

**TCP/IP Settings:**
```powershell
# Increase TCP port range
netsh int ipv4 set dynamicport tcp start=1024 num=64511

# Optimize TCP settings
netsh int tcp set global autotuninglevel=normal
netsh int tcp set global chimney=enabled
netsh int tcp set global rss=enabled
```

**Power Management:**
- High Performance power plan activation
- Processor power management optimization
- USB selective suspend disable

**PHP Configuration:**
- Optimized php.ini for load testing
- Increased memory limits and timeouts
- OPcache optimization for performance

**Windows Defender:**
- Project folder exclusions
- PHP executable exclusions
- Real-time scanning recommendations

### Performance Expectations

**Windows 11 Targets:**
- Connection Rate: ≥ 30 connections/second
- Concurrent Connections: ≥ 800
- Memory Usage: ≤ 768MB
- CPU Usage: ≤ 95%
- Error Rate: ≤ 5%
- Message Throughput: ≥ 800 messages/second
- Connection Stability: ≥ 85%

**Linux/Mac Targets:**
- Connection Rate: ≥ 50 connections/second
- Concurrent Connections: ≥ 1000
- Memory Usage: ≤ 512MB
- CPU Usage: ≤ 90%
- Error Rate: ≤ 3%
- Message Throughput: ≥ 1000 messages/second
- Connection Stability: ≥ 90%

## Usage Examples

### Basic Setup

```php
use Rephp\Core\ScalableWebSocketServer;
use React\EventLoop\Loop;

$loop = Loop::get();
$server = new ScalableWebSocketServer($loop, [
    'max_connections_per_pool' => 250,
    'max_pools' => 4,
    'enable_auto_scaling' => true,
]);

$server->onConnect(function($connection) {
    echo "New connection: " . $connection->getClientId() . "\n";
});

$server->onMessage(function($connection, $data) {
    // Handle incoming message
    $message = json_decode($data, true);
    // Process and respond
});

$server->start('127.0.0.1', 8080);
```

### Running Load Tests

```bash
# 1. Validate setup
php bin/validate-load-test-setup.php

# 2. Run Windows optimization (if on Windows)
powershell -ExecutionPolicy Bypass -File bin/optimize-windows-for-load-tests.ps1 -Apply

# 3. Run quick validation
php bin/run-load-tests.php --quick

# 4. Run full load test suite
php bin/run-load-tests.php --run

# 5. Analyze results
php bin/analyze-load-results.php results.json --threshold tests/Load/performance-thresholds.json
```

### Monitoring and Scaling

```php
// Get real-time statistics
$connectionStats = $server->getConnectionPool()->getOverallStats();
$resourceStats = $server->getResourceMonitor()->getCurrentMetrics();
$loadBalancerStats = $server->getLoadBalancer()->getStats();

// Monitor scaling events
$server->getResourceMonitor()->onEvent('alert_triggered', function($alert) {
    echo "Resource alert: {$alert['type']} - {$alert['data']['current']}%\n";
});

// Custom scaling logic
if ($connectionStats['overall_utilization'] > 0.8) {
    // Trigger manual scaling or alerting
}
```

## Integration with Framework

### CLI Integration

The load testing functionality is integrated into the main framework CLI:

```bash
# Using the main CLI
php bin/rephp load-test --type quick
php bin/rephp load-test --type benchmark --connections 500
php bin/rephp load-test --analyze results.json
```

### Development Workflow

1. **Development**: Use the scalable server components in your application
2. **Testing**: Run load tests during development to catch performance issues early
3. **Optimization**: Use the analyzer to identify bottlenecks and optimization opportunities
4. **Monitoring**: Deploy with monitoring enabled for production insights
5. **Scaling**: Configure automatic scaling based on your application's needs

## Performance Tuning Guide

### Connection Pool Tuning

```php
$config = [
    'max_connections_per_pool' => 200,  // Reduce for Windows
    'max_pools' => 6,                   // Increase for more parallelism
    'cleanup_interval' => 30,           // Connection cleanup frequency
    'idle_timeout' => 300,              // Idle connection timeout
    'enable_auto_scaling' => true,      // Enable automatic scaling
    'scale_up_threshold' => 0.8,        // Scale up at 80% capacity
    'scale_down_threshold' => 0.3,      // Scale down at 30% capacity
];
```

### Resource Monitor Tuning

```php
$config = [
    'monitoring_interval' => 5,         // Monitor every 5 seconds
    'cpu_alert_threshold' => 80,        // Alert at 80% CPU
    'memory_alert_threshold' => 85,     // Alert at 85% memory
    'enable_alerts' => true,            // Enable alerting
    'alert_cooldown' => 300,            // 5 minutes between alerts
];
```

### Load Balancer Tuning

```php
$config = [
    'health_check_interval' => 30,      // Health check frequency
    'max_response_time' => 5000,        // Max response time (ms)
    'max_error_rate' => 0.1,            // Max 10% error rate
    'failover_enabled' => true,         // Enable automatic failover
];
```

## Troubleshooting

### Common Issues

1. **Low Connection Rate**:
   - Run Windows optimization script
   - Increase TCP port range
   - Check system resources
   - Use SSD storage

2. **High Error Rate**:
   - Increase connection timeouts
   - Check server resources
   - Review error logs
   - Optimize connection handling

3. **Memory Issues**:
   - Increase PHP memory limit
   - Enable garbage collection
   - Optimize connection pooling
   - Monitor memory leaks

4. **CPU Bottlenecks**:
   - Enable High Performance power plan
   - Close background applications
   - Optimize code efficiency
   - Consider hardware upgrades

### Debug Mode

```bash
# Enable debug output
php -d display_errors=1 -d error_reporting=E_ALL bin/run-load-tests.php --run

# Verbose logging
php bin/run-load-tests.php --run -vvv

# Performance profiling
php -d xdebug.mode=profile bin/run-load-tests.php --run
```

## Conclusion

The concurrent connection handling implementation provides a robust, scalable solution for managing high-load WebSocket connections. With comprehensive testing, monitoring, and optimization tools, it enables the Reactive PHP Framework to handle enterprise-scale applications while maintaining performance and reliability.

The system has been thoroughly tested and optimized for both Windows and Unix-like systems, with specific attention to Windows performance characteristics and limitations. The extensive tooling and documentation ensure that developers can effectively use, monitor, and optimize the system for their specific use cases.