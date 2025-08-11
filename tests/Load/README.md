# Load Testing Setup

## Quick Start

### Running All Load Tests

```bash
# Using the test runner script
php bin/run-load-tests.php --run

# Using PHPUnit
vendor/bin/phpunit --group=load
```

### Running Individual Tests

```bash
# 1000 concurrent connections
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testThousandConcurrentConnections

# Connection pool scaling
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testConnectionPoolScaling

# Resource monitoring
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testResourceMonitoringUnderLoad

# Load balancer performance
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testLoadBalancerPerformance

# Message throughput
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testMessageThroughputUnderLoad

# Connection stability
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testConnectionStabilityOverTime

# Performance benchmark
vendor/bin/phpunit tests/Load/ConcurrentConnectionTest.php::testPerformanceBenchmark
```

### Analyzing Results

```bash
# Analyze test results
php bin/analyze-load-results.php --analyze results.json

# Generate detailed report
php bin/analyze-load-results.php --analyze results.json --report detailed-report.json
```

## Prerequisites

1. **System Requirements**:
   - PHP 8.1+
   - 4GB+ RAM (8GB+ recommended for Windows)
   - Multi-core CPU
   - SSD storage recommended

2. **Windows 11 Setup**:
   ```cmd
   # Run system optimization (as Administrator)
   powershell -ExecutionPolicy Bypass -File bin/optimize-windows-for-load-tests.ps1
   
   # Run load tests with Windows batch file
   bin/run-load-tests.bat
   
   # Or use PowerShell
   powershell -ExecutionPolicy Bypass -File bin/run-load-tests.ps1
   ```

3. **Windows Performance Optimization**:
   - Run as Administrator for best performance
   - Close unnecessary applications
   - Disable Windows Defender real-time scanning temporarily
   - Use High Performance power plan
   - Add project folder to Defender exclusions

4. **Linux/Mac Setup**:
   ```bash
   # Increase file descriptor limit
   ulimit -n 65536
   
   # Run with increased memory
   php -d memory_limit=1G bin/run-load-tests.php --run
   ```

## Configuration

Edit `tests/Load/load-test-config.php` to customize:

- Connection targets and thresholds
- Resource monitoring settings
- Performance benchmarks
- Server configuration

## Test Results

Load tests generate comprehensive metrics including:

- Connection establishment rates
- Resource usage (CPU, memory)
- Message throughput
- Connection stability
- Error rates and response times

## Troubleshooting

### Common Issues

1. **Memory Limit**: Increase PHP memory limit
2. **Connection Limits**: Increase system file descriptor limits
3. **Port Exhaustion**: Configure port ranges
4. **Test Timeouts**: Adjust timeout values in config

### Performance Tips

1. Run tests on dedicated hardware
2. Close unnecessary applications
3. Monitor system resources during tests
4. Use SSD storage for better I/O performance

## Expected Results

### Windows 11 Targets (800 concurrent connections):
- **Connection Rate**: > 30 connections/second
- **Success Rate**: > 90%
- **Memory Usage**: < 768MB
- **CPU Usage**: < 95%
- **Message Throughput**: > 800 messages/second
- **Stability**: > 85% connection retention

### Linux/Mac Targets (1000 concurrent connections):
- **Connection Rate**: > 50 connections/second
- **Success Rate**: > 95%
- **Memory Usage**: < 512MB
- **CPU Usage**: < 90%
- **Message Throughput**: > 1000 messages/second
- **Stability**: > 90% connection retention

## Integration

Load tests can be integrated into CI/CD pipelines for continuous performance monitoring and regression detection.
##
 Windows 11 Specific Features

### Automated Windows Optimization
```powershell
# Run system optimization script
.\bin\optimize-windows-for-load-tests.ps1
```

This script will:
- Configure TCP/IP settings for high connection loads
- Set High Performance power plan
- Create optimized PHP configuration
- Provide Windows Defender recommendations
- Generate optimized test runners

### Windows-Specific Test Runners

1. **Batch File Runner**:
   ```cmd
   bin\run-load-tests.bat
   bin\run-load-tests.bat --individual
   bin\run-load-tests.bat --benchmark
   bin\run-load-tests.bat --quick
   ```

2. **PowerShell Runner**:
   ```powershell
   .\bin\run-load-tests.ps1
   .\bin\run-load-tests.ps1 -Individual
   .\bin\run-load-tests.ps1 -Benchmark
   .\bin\run-load-tests.ps1 -Quick
   .\bin\run-load-tests.ps1 -Analyze
   ```

### Windows Performance Considerations

- **Reduced Targets**: Connection targets are automatically reduced on Windows for stability
- **Longer Timeouts**: Network timeouts are increased to account for Windows networking overhead
- **Memory Management**: Higher memory limits and thresholds for Windows processes
- **Batch Sizes**: Smaller connection batch sizes to prevent overwhelming Windows networking stack

### Windows Troubleshooting

1. **"Access Denied" Errors**:
   - Run PowerShell as Administrator
   - Check Windows Defender exclusions

2. **Network Connection Limits**:
   - Run the optimization script to increase TCP port range
   - Check Windows firewall settings

3. **Memory Issues**:
   - Close unnecessary applications
   - Use the optimized PHP configuration
   - Monitor Task Manager during tests

4. **Performance Issues**:
   - Disable Windows Defender real-time scanning
   - Use High Performance power plan
   - Close background applications
   - Use SSD storage

### Windows-Specific Monitoring

The load tests include Windows-specific monitoring for:
- Windows Performance Counters
- Process memory usage
- TCP connection states
- Windows event logs
- Resource utilization

### Integration with Windows Tools

- **Task Manager**: Monitor resource usage during tests
- **Resource Monitor**: Track network and disk I/O
- **Performance Monitor**: Collect detailed performance counters
- **Event Viewer**: Check for system errors during tests