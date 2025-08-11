# Load Testing Performance Guide

This guide provides specific recommendations for improving load test performance based on common issues identified by the results analyzer.

## Quick Start

1. **Run Windows Optimization** (Windows only):
   ```powershell
   # Run as Administrator
   .\bin\optimize-windows-for-load-tests.ps1 -Apply
   ```

2. **Run Load Tests**:
   ```bash
   # Quick validation
   php bin/run-load-tests.php --quick
   
   # Full load test
   php bin/run-load-tests.php --run
   ```

3. **Analyze Results**:
   ```bash
   php bin/analyze-load-results.php results.json --threshold tests/Load/performance-thresholds.json
   ```

## Common Performance Issues and Solutions

### 1. Low Connection Rate (< 30 connections/second)

**Symptoms:**
- `connections_per_second` below threshold
- Slow connection establishment
- Test timeouts

**Solutions:**

#### Windows-Specific:
```powershell
# Run optimization script
.\bin\optimize-windows-for-load-tests.ps1 -Apply

# Manually increase TCP port range
netsh int ipv4 set dynamicport tcp start=1024 num=64511
netsh int ipv6 set dynamicport tcp start=1024 num=64511

# Optimize TCP settings
netsh int tcp set global autotuninglevel=normal
netsh int tcp set global chimney=enabled
netsh int tcp set global rss=enabled
```

#### General:
- Use SSD storage for better I/O performance
- Close unnecessary background applications
- Increase PHP memory limit: `php -d memory_limit=1G`
- Use optimized PHP configuration: `php -c php-load-test.ini`

### 2. High Error Rate (> 5%)

**Symptoms:**
- `error_rate` above threshold
- Connection failures
- Timeout errors

**Solutions:**

#### Connection Settings:
```php
// Increase connection timeouts
ini_set('default_socket_timeout', 60);

// Optimize connection pooling
$config = [
    'max_connections_per_pool' => 200,
    'connection_timeout' => 30,
    'idle_timeout' => 300,
];
```

#### System Resources:
- Monitor CPU and memory usage during tests
- Increase server resources if consistently high
- Check error logs for specific failure patterns
- Implement better error recovery mechanisms

### 3. Insufficient Concurrent Connections

**Symptoms:**
- `concurrent_connections` below target
- Cannot establish all target connections
- Memory or resource exhaustion

**Solutions:**

#### Connection Pool Optimization:
```php
$connectionPool = new ConnectionPool($loop, [
    'max_connections_per_pool' => 250,
    'max_pools' => 6,
    'enable_auto_scaling' => true,
    'scale_up_threshold' => 0.8,
]);
```

#### System Limits:
```bash
# Linux: Increase file descriptor limits
ulimit -n 65536

# Windows: Increase connection limits via registry
# (Handled by optimization script)
```

### 4. High Memory Usage (> 768MB on Windows)

**Symptoms:**
- `memory_usage_mb` above threshold
- System slowdown
- Out of memory errors

**Solutions:**

#### PHP Configuration:
```ini
; Increase memory limit
memory_limit = 1G

; Enable garbage collection
zend.enable_gc = 1

; Optimize opcache
opcache.enable = 1
opcache.memory_consumption = 256
```

#### Code Optimization:
- Use connection pooling to reuse connections
- Implement proper cleanup in test teardown
- Monitor memory usage patterns
- Use memory profiling tools

### 5. High CPU Usage (> 95%)

**Symptoms:**
- `cpu_usage` above threshold
- System unresponsiveness
- Thermal throttling

**Solutions:**

#### Windows Power Settings:
```powershell
# Set High Performance power plan
powercfg /setactive 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c

# Disable CPU throttling
powercfg /setacvalueindex SCHEME_CURRENT SUB_PROCESSOR PROCTHROTTLEMAX 100
```

#### System Optimization:
- Close unnecessary applications
- Disable Windows Defender real-time scanning temporarily
- Use Task Manager to identify CPU-intensive processes
- Consider upgrading to a multi-core system

### 6. High Response Time (> 150ms)

**Symptoms:**
- `response_time_ms` above threshold
- Slow message processing
- Network latency issues

**Solutions:**

#### Network Optimization:
```bash
# Optimize network buffer sizes
echo 'net.core.rmem_max = 16777216' >> /etc/sysctl.conf
echo 'net.core.wmem_max = 16777216' >> /etc/sysctl.conf
```

#### Application Optimization:
- Use connection pooling
- Implement message batching
- Optimize serialization/deserialization
- Use faster storage (SSD)

### 7. Low Message Throughput (< 800 msg/sec)

**Symptoms:**
- `message_throughput` below threshold
- Slow message processing
- Bottlenecks in message handling

**Solutions:**

#### Message Processing:
```php
// Optimize message handling
$server->onMessage(function($connection, $data) {
    // Use efficient JSON parsing
    $message = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
    
    // Batch message processing
    $this->messageQueue[] = $message;
    if (count($this->messageQueue) >= 10) {
        $this->processBatch($this->messageQueue);
        $this->messageQueue = [];
    }
});
```

#### System Optimization:
- Increase buffer sizes
- Use asynchronous processing
- Implement message queuing
- Optimize database operations

### 8. Low Connection Stability (< 85%)

**Symptoms:**
- `connection_stability` below threshold
- Frequent disconnections
- Connection drops over time

**Solutions:**

#### Connection Management:
```php
// Implement heartbeat mechanism
$heartbeatTimer = $loop->addPeriodicTimer(30, function() {
    foreach ($connections as $connection) {
        $connection->send(json_encode(['type' => 'heartbeat']));
    }
});

// Implement reconnection logic
$connection->on('close', function() use ($connectionId) {
    $this->reconnectWithBackoff($connectionId);
});
```

#### Network Stability:
- Check network hardware
- Monitor network latency
- Implement connection recovery
- Use connection pooling with health checks

## Performance Monitoring

### Real-Time Monitoring

```bash
# Monitor system resources during tests
# Windows
Get-Counter "\Processor(_Total)\% Processor Time","\Memory\Available MBytes"

# Linux
top -p $(pgrep php)
```

### Performance Profiling

```php
// Enable performance profiling
$profiler = new PerformanceProfiler($debugConsole);
$profiler->setEnabled(true);

// Profile specific operations
$timerId = $profiler->startTimer('connection_handling');
// ... operation code ...
$profiler->stopTimer($timerId);
```

## Environment-Specific Optimizations

### Windows 11 Optimizations

1. **Run Optimization Script**:
   ```powershell
   .\bin\optimize-windows-for-load-tests.ps1 -Apply
   ```

2. **Manual Optimizations**:
   - Set High Performance power plan
   - Add project to Windows Defender exclusions
   - Increase TCP port range
   - Optimize virtual memory settings

3. **Expected Performance** (Windows):
   - Connection Rate: > 30/sec
   - Concurrent Connections: > 800
   - Memory Usage: < 768MB
   - CPU Usage: < 95%
   - Error Rate: < 5%

### Linux/Mac Optimizations

1. **System Limits**:
   ```bash
   # Increase file descriptor limits
   ulimit -n 65536
   
   # Increase network buffers
   echo 'net.core.rmem_max = 16777216' | sudo tee -a /etc/sysctl.conf
   echo 'net.core.wmem_max = 16777216' | sudo tee -a /etc/sysctl.conf
   sudo sysctl -p
   ```

2. **Expected Performance** (Linux/Mac):
   - Connection Rate: > 50/sec
   - Concurrent Connections: > 1000
   - Memory Usage: < 512MB
   - CPU Usage: < 90%
   - Error Rate: < 3%

## Troubleshooting

### Common Issues

1. **"Access Denied" Errors**:
   - Run PowerShell as Administrator
   - Check Windows Defender exclusions
   - Verify file permissions

2. **Memory Limit Errors**:
   - Increase PHP memory limit
   - Use optimized PHP configuration
   - Monitor memory usage patterns

3. **Connection Timeout Errors**:
   - Increase timeout values
   - Check network connectivity
   - Verify server is running

4. **Port Exhaustion**:
   - Increase TCP port range
   - Implement connection pooling
   - Use connection reuse

### Debug Mode

```bash
# Run tests with debug output
php -d display_errors=1 -d error_reporting=E_ALL bin/run-load-tests.php --run

# Enable verbose logging
php bin/run-load-tests.php --run -vvv
```

### Performance Analysis

```bash
# Generate detailed analysis report
php bin/analyze-load-results.php results.json \
  --threshold tests/Load/performance-thresholds.json \
  --detailed \
  --format html \
  --output performance-report.html
```

## Best Practices

1. **Test Environment**:
   - Use dedicated hardware for testing
   - Close unnecessary applications
   - Monitor system resources
   - Use consistent test conditions

2. **Test Design**:
   - Start with small connection counts
   - Gradually increase load
   - Monitor for bottlenecks
   - Use realistic test scenarios

3. **Performance Monitoring**:
   - Collect baseline metrics
   - Monitor trends over time
   - Set appropriate thresholds
   - Automate performance regression detection

4. **Optimization Process**:
   - Identify bottlenecks first
   - Apply targeted optimizations
   - Measure impact of changes
   - Document successful optimizations

## Integration with CI/CD

```yaml
# Example GitHub Actions workflow
name: Load Testing
on: [push, pull_request]

jobs:
  load-test:
    runs-on: windows-latest
    steps:
      - uses: actions/checkout@v2
      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
      - name: Install dependencies
        run: composer install
      - name: Optimize Windows
        run: .\bin\optimize-windows-for-load-tests.ps1 -Apply
      - name: Run load tests
        run: php bin/run-load-tests.php --quick
      - name: Analyze results
        run: php bin/analyze-load-results.php results.json --threshold tests/Load/performance-thresholds.json
```

This guide should help users identify and resolve common performance issues when running load tests with the Reactive PHP Framework.