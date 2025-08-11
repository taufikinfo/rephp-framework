# Load Testing Documentation

## Overview

The Reactive PHP Framework includes comprehensive load testing capabilities to ensure it can handle 1000+ concurrent connections while maintaining performance and stability. This document describes the load testing suite and how to use it.

## Test Suite Components

### 1. ConcurrentConnectionTest

The main load testing class that includes the following test scenarios:

#### Test Methods

- **testThousandConcurrentConnections**: Tests establishing 1000 concurrent WebSocket connections
- **testConnectionPoolScaling**: Verifies automatic connection pool scaling under load
- **testResourceMonitoringUnderLoad**: Tests system resource monitoring during high load
- **testLoadBalancerPerformance**: Evaluates load balancer performance with multiple server instances
- **testMessageThroughputUnderLoad**: Measures message processing throughput
- **testConnectionStabilityOverTime**: Tests connection stability over extended periods
- **testPerformanceBenchmark**: Comprehensive performance benchmarking across different connection counts

### 2. Load Test Configuration

Configuration file at `tests/Load/load-test-config.php` contains:

- Connection test parameters
- Pool scaling thresholds
- Resource monitoring settings
- Performance benchmarks
- Server configuration for testing

### 3. Test Runner Script

The `bin/run-load-tests.php` script provides:

- Automated test execution
- Progress reporting
- Results summary
- Individual test execution

## Running Load Tests

### Prerequisites

1. **System Requirements**:
   - PHP 8.1 or higher
   - At least 4GB RAM
   - Multi-core CPU recommended
   - Sufficient file descriptors (ulimit -n 65536)

2. **Dependencies**:
   ```bash
   composer install
   ```

3. **System Configuration**:
   ```bash
   # Increase file descriptor limit
   ulimit -n 65536
   
   # Increase PHP memory limit
   php -d memory_limit=1G
   ```

### Running All Tests

```bash
# Using the test runner script
php bin/run-load-tests.php --run

# Using PHPUnit with load group
vendor/bin/phpunit --group=load
```

### Running Individual Tests

```bash
# 1000 concurrent connections test
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testThousandConcurrentConnections

# Connection pool scaling test
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testConnectionPoolScaling

# Resource monitoring test
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testResourceMonitoringUnderLoad

# Load balancer performance test
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testLoadBalancerPerformance

# Message throughput test
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testMessageThroughputUnderLoad

# Connection stability test
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testConnectionStabilityOverTime

# Performance benchmark
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testPerformanceBenchmark
```

## Test Scenarios

### 1. Thousand Concurrent Connections Test

**Purpose**: Verify the framework can establish and maintain 1000 concurrent WebSocket connections.

**Process**:
1. Start scalable WebSocket server
2. Establish connections in batches of 50 with 100ms delays
3. Monitor connection success rate and establishment time
4. Verify server stability under load

**Success Criteria**:
- 95%+ connection success rate
- All connections established within 60 seconds
- Less than 5% connection errors

### 2. Connection Pool Scaling Test

**Purpose**: Test automatic connection pool scaling based on load.

**Process**:
1. Start with single connection pool
2. Gradually establish 500 connections
3. Monitor pool creation and utilization
4. Verify scaling triggers and thresholds

**Success Criteria**:
- Multiple pools created automatically
- Pool utilization above 70%
- Error rate below 5%

### 3. Resource Monitoring Under Load Test

**Purpose**: Verify system resource monitoring during high load conditions.

**Process**:
1. Establish 800 concurrent connections
2. Send continuous messages at 100 msg/sec
3. Monitor CPU, memory, and system resources
4. Check alert triggering for resource thresholds

**Success Criteria**:
- Resource metrics collected continuously
- Alerts triggered when thresholds exceeded
- System remains stable under load

### 4. Load Balancer Performance Test

**Purpose**: Test load balancer performance with multiple server instances.

**Process**:
1. Configure multiple server instances
2. Simulate 1000 requests with various response times
3. Monitor request distribution and error rates
4. Verify failover and health checking

**Success Criteria**:
- Requests distributed across servers
- Error rate below 10%
- Average response time under 500ms

### 5. Message Throughput Test

**Purpose**: Measure message processing throughput under concurrent load.

**Process**:
1. Establish 500 concurrent connections
2. Send 10 messages per connection simultaneously
3. Measure message delivery rate and throughput
4. Verify message ordering and integrity

**Success Criteria**:
- Throughput above 1000 messages/second
- Message delivery rate above 95%
- No message corruption or loss

### 6. Connection Stability Test

**Purpose**: Test connection stability over extended time periods.

**Process**:
1. Establish 300 concurrent connections
2. Maintain connections for 60 seconds
3. Send periodic heartbeat messages
4. Monitor connection drops and reconnections

**Success Criteria**:
- Connection stability rate above 90%
- Connection drop rate below 10%
- Successful reconnection handling

### 7. Performance Benchmark Test

**Purpose**: Comprehensive performance benchmarking across different loads.

**Process**:
1. Test with 100, 250, 500, 750, and 1000 connections
2. Measure establishment time, memory usage, and throughput
3. Generate performance report
4. Compare against baseline metrics

**Success Criteria**:
- Consistent performance across load levels
- Memory usage within acceptable limits
- Connection rates meet minimum thresholds

## Performance Metrics

### Key Performance Indicators (KPIs)

1. **Connection Metrics**:
   - Connections per second: > 50
   - Connection success rate: > 95%
   - Maximum concurrent connections: 1000+

2. **Message Metrics**:
   - Message throughput: > 1000 msg/sec
   - Message delivery rate: > 95%
   - Average response time: < 100ms

3. **Resource Metrics**:
   - Memory usage: < 512MB for 1000 connections
   - CPU usage: < 90% under full load
   - Connection pool utilization: 70-90%

4. **Stability Metrics**:
   - Uptime: > 99%
   - Connection stability: > 90%
   - Error rate: < 5%

### Monitoring and Alerting

The load tests include built-in monitoring for:

- System resource usage (CPU, memory, disk)
- Connection pool statistics
- Load balancer performance
- Message throughput and latency
- Error rates and connection drops

Alerts are triggered when:
- CPU usage exceeds 80%
- Memory usage exceeds 85%
- Error rate exceeds 5%
- Response time exceeds 500ms

## Troubleshooting

### Common Issues

1. **Connection Limit Reached**:
   ```bash
   # Increase system limits
   ulimit -n 65536
   echo "fs.file-max = 65536" >> /etc/sysctl.conf
   ```

2. **Memory Exhaustion**:
   ```bash
   # Increase PHP memory limit
   php -d memory_limit=1G bin/run-load-tests.php --run
   ```

3. **Port Exhaustion**:
   ```bash
   # Increase port range
   echo "net.ipv4.ip_local_port_range = 1024 65535" >> /etc/sysctl.conf
   ```

4. **Test Timeouts**:
   - Increase test timeout values in configuration
   - Reduce connection batch sizes
   - Add delays between operations

### Performance Optimization

1. **Server Configuration**:
   - Increase connection pool sizes
   - Enable auto-scaling
   - Optimize resource thresholds

2. **System Tuning**:
   - Increase file descriptor limits
   - Optimize TCP settings
   - Configure swap and memory

3. **Application Tuning**:
   - Optimize message processing
   - Reduce memory allocations
   - Implement connection pooling

## Results Interpretation

### Success Indicators

- All tests pass with green status
- Performance metrics meet or exceed thresholds
- No critical errors or exceptions
- Resource usage within acceptable limits

### Warning Signs

- Connection success rate below 95%
- High memory usage or memory leaks
- Frequent connection drops
- Response times above thresholds

### Failure Conditions

- Tests timeout or crash
- Connection establishment fails
- Resource exhaustion occurs
- Critical errors in server logs

## Continuous Integration

### Automated Testing

Load tests can be integrated into CI/CD pipelines:

```yaml
# GitHub Actions example
- name: Run Load Tests
  run: |
    ulimit -n 65536
    php -d memory_limit=1G bin/run-load-tests.php --run
```

### Performance Regression Detection

- Compare results against baseline metrics
- Alert on performance degradation
- Track performance trends over time
- Generate performance reports

## Best Practices

1. **Test Environment**:
   - Use dedicated test servers
   - Isolate from production traffic
   - Monitor system resources
   - Clean up after tests

2. **Test Execution**:
   - Run tests during off-peak hours
   - Allow sufficient warm-up time
   - Monitor for resource leaks
   - Validate test results

3. **Result Analysis**:
   - Compare against baselines
   - Identify performance bottlenecks
   - Document findings and improvements
   - Share results with team

## Conclusion

The comprehensive load testing suite ensures the Reactive PHP Framework can handle high concurrent loads while maintaining performance and stability. Regular execution of these tests helps identify performance regressions and validates scalability improvements.

For questions or issues with load testing, please refer to the project documentation or contact the development team.