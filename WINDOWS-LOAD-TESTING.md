# Windows 11 Load Testing Quick Start Guide

## 🚀 Quick Start (5 minutes)

1. **Open PowerShell as Administrator**
2. **Run system optimization**:
   ```powershell
   .\bin\optimize-windows-for-load-tests.ps1
   ```
3. **Run load tests**:
   ```powershell
   .\bin\run-load-tests.ps1
   ```

## 📋 Prerequisites Checklist

- [ ] Windows 11 (or Windows 10 version 1903+)
- [ ] PHP 8.1+ installed and in PATH
- [ ] 8GB+ RAM recommended (4GB minimum)
- [ ] SSD storage for better performance
- [ ] Administrator privileges for optimization

## 🔧 Windows-Specific Optimizations

### Automatic Optimization Script
The optimization script configures your Windows system for optimal load testing:

```powershell
# Run as Administrator
.\bin\optimize-windows-for-load-tests.ps1
```

**What it does:**
- ✅ Increases TCP dynamic port range
- ✅ Optimizes TCP settings for high connection loads
- ✅ Sets High Performance power plan
- ✅ Creates optimized PHP configuration
- ✅ Provides Windows Defender recommendations

### Manual Optimizations

1. **Windows Defender**:
   ```powershell
   # Add project to exclusions
   Add-MpPreference -ExclusionPath "C:\path\to\your\project"
   
   # Temporarily disable real-time protection (optional)
   Set-MpPreference -DisableRealtimeMonitoring $true
   ```

2. **Power Settings**:
   ```cmd
   # Set High Performance power plan
   powercfg /setactive 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c
   ```

3. **Network Settings**:
   ```cmd
   # Increase TCP port range
   netsh int ipv4 set dynamicport tcp start=1024 num=64511
   ```

## 🎯 Windows-Adjusted Targets

| Metric | Windows 11 Target | Linux/Mac Target |
|--------|------------------|------------------|
| Concurrent Connections | 800 | 1000 |
| Connection Rate | 30+ conn/s | 50+ conn/s |
| Success Rate | 90%+ | 95%+ |
| Memory Usage | < 768MB | < 512MB |
| Message Throughput | 800+ msg/s | 1000+ msg/s |
| Connection Stability | 85%+ | 90%+ |

## 🏃‍♂️ Running Tests

### Option 1: PowerShell (Recommended)
```powershell
# Full test suite
.\bin\run-load-tests.ps1

# Individual tests
.\bin\run-load-tests.ps1 -Individual

# Quick benchmark
.\bin\run-load-tests.ps1 -Benchmark

# Reduced targets for slower systems
.\bin\run-load-tests.ps1 -Quick

# Analyze previous results
.\bin\run-load-tests.ps1 -Analyze
```

### Option 2: Batch File
```cmd
# Full test suite
bin\run-load-tests.bat

# Individual tests
bin\run-load-tests.bat --individual

# Quick benchmark
bin\run-load-tests.bat --benchmark

# Reduced targets
bin\run-load-tests.bat --quick
```

### Option 3: Direct PHPUnit
```cmd
# With optimized settings
php -c php-load-test.ini -d memory_limit=1G vendor\bin\phpunit --group=load

# Specific test
php -c php-load-test.ini vendor\bin\phpunit tests\Load\ConcurrentConnectionTest.php::testThousandConcurrentConnections
```

## 📊 Monitoring During Tests

### Task Manager
- Monitor CPU and memory usage
- Check network activity
- Watch for memory leaks

### Resource Monitor
- Track TCP connections
- Monitor disk I/O
- Check network utilization

### PowerShell Monitoring
```powershell
# Monitor PHP processes
Get-Process php | Select-Object Name, CPU, WorkingSet, Handles

# Check TCP connections
Get-NetTCPConnection | Where-Object State -eq "Established" | Measure-Object

# Monitor memory usage
Get-Counter "\Memory\Available MBytes"
```

## 🐛 Common Windows Issues & Solutions

### Issue: "Access Denied" or Permission Errors
**Solution:**
- Run PowerShell as Administrator
- Check Windows Defender exclusions
- Verify PHP has necessary permissions

### Issue: Low Connection Limits
**Solution:**
```cmd
# Run as Administrator
netsh int ipv4 set dynamicport tcp start=1024 num=64511
netsh int tcp set global autotuninglevel=normal
```

### Issue: High Memory Usage
**Solution:**
- Close unnecessary applications
- Use optimized PHP configuration
- Monitor for memory leaks in Task Manager

### Issue: Slow Performance
**Solution:**
- Disable Windows Defender real-time scanning temporarily
- Set High Performance power plan
- Close background applications
- Use SSD storage

### Issue: Network Timeouts
**Solution:**
```cmd
# Increase TCP timeouts
netsh int tcp set global initialRto=3000
netsh int tcp set global rss=enabled
```

## 📈 Performance Tips for Windows

1. **Before Testing:**
   - Close browsers and unnecessary applications
   - Disable Windows Update temporarily
   - Use wired network connection
   - Run optimization script as Administrator

2. **During Testing:**
   - Monitor Task Manager for resource usage
   - Don't run other intensive applications
   - Keep system cool and well-ventilated

3. **After Testing:**
   - Re-enable Windows Defender if disabled
   - Restore normal power plan if desired
   - Clean up temporary files

## 📋 Test Results Analysis

### Automatic Analysis
```powershell
# Analyze results with detailed report
.\bin\run-load-tests.ps1 -Analyze -ResultsFile "load-test-results.json"
```

### Manual Analysis
```powershell
# View results file
Get-Content load-test-results.json | ConvertFrom-Json | Format-List

# Check for errors in PHP error log
Get-Content php_errors.log | Select-Object -Last 50
```

## 🔄 Continuous Integration on Windows

### GitHub Actions Example
```yaml
name: Windows Load Tests
on: [push, pull_request]
jobs:
  load-test:
    runs-on: windows-latest
    steps:
      - uses: actions/checkout@v3
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.1'
          extensions: sockets
      - run: composer install
      - run: .\bin\optimize-windows-for-load-tests.ps1
      - run: .\bin\run-load-tests.ps1 -Quick
```

### Azure DevOps Example
```yaml
trigger:
- main

pool:
  vmImage: 'windows-latest'

steps:
- task: PowerShell@2
  displayName: 'Optimize Windows for Load Testing'
  inputs:
    filePath: 'bin/optimize-windows-for-load-tests.ps1'

- task: PowerShell@2
  displayName: 'Run Load Tests'
  inputs:
    filePath: 'bin/run-load-tests.ps1'
    arguments: '-Quick'
```

## 📞 Support

If you encounter issues with Windows load testing:

1. Check the troubleshooting section above
2. Review Windows Event Viewer for system errors
3. Ensure all prerequisites are met
4. Try running with reduced targets using `-Quick` option

## 🎉 Success Indicators

Your Windows load testing setup is working correctly if you see:

- ✅ Tests complete without critical errors
- ✅ Connection success rate > 90%
- ✅ Memory usage stays under 768MB
- ✅ No system crashes or freezes
- ✅ Performance metrics meet Windows targets

---

**Note:** Windows performance may vary based on system configuration, background processes, and hardware specifications. The targets and optimizations in this guide are designed for typical Windows 11 development environments.