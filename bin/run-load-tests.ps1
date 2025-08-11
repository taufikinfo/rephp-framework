# Load Test Runner for Windows PowerShell
# This script provides comprehensive load testing functionality with Windows optimizations

param(
    [switch]$Run,
    [switch]$Individual,
    [switch]$Benchmark,
    [switch]$Quick,
    [switch]$Analyze,
    [string]$Connections,
    [string]$Timeout,
    [string]$Output,
    [string]$ResultsFile
)

# Function to display header
function Show-Header {
    Write-Host "========================================" -ForegroundColor Cyan
    Write-Host "Reactive PHP Framework - Load Test Runner" -ForegroundColor Cyan
    Write-Host "========================================" -ForegroundColor Cyan
    Write-Host ""
}

# Function to check prerequisites
function Test-Prerequisites {
    Write-Host "Checking prerequisites..." -ForegroundColor Yellow
    
    # Check PHP
    try {
        $phpVersion = php --version 2>$null
        if ($LASTEXITCODE -ne 0) {
            throw "PHP not found"
        }
        Write-Host "✓ PHP is available" -ForegroundColor Green
    }
    catch {
        Write-Host "✗ PHP is not available in PATH" -ForegroundColor Red
        Write-Host "Please install PHP or add it to your PATH" -ForegroundColor Red
        exit 1
    }
    
    # Check Composer dependencies
    if (-not (Test-Path "vendor\autoload.php")) {
        Write-Host "✗ Composer dependencies not found" -ForegroundColor Red
        Write-Host "Please run: composer install" -ForegroundColor Red
        exit 1
    }
    Write-Host "✓ Composer dependencies found" -ForegroundColor Green
    
    # Check Windows optimizations
    if (-not (Test-Path ".windows-optimized")) {
        Write-Host "⚠ Windows optimizations not detected" -ForegroundColor Yellow
        Write-Host "For best performance, run: .\bin\optimize-windows-for-load-tests.ps1" -ForegroundColor Yellow
        
        $continue = Read-Host "Continue anyway? (y/N)"
        if ($continue -ne "y" -and $continue -ne "Y") {
            exit 0
        }
    } else {
        Write-Host "✓ Windows optimizations applied" -ForegroundColor Green
    }
    
    Write-Host ""
}

# Function to show system information
function Show-SystemInfo {
    Write-Host "System Information:" -ForegroundColor Cyan
    Write-Host "==================" -ForegroundColor Cyan
    
    $os = Get-WmiObject -Class Win32_OperatingSystem
    $cpu = Get-WmiObject -Class Win32_Processor
    $memory = Get-WmiObject -Class Win32_ComputerSystem
    
    Write-Host "OS: $($os.Caption) $($os.Version)" -ForegroundColor White
    Write-Host "CPU: $($cpu.Name)" -ForegroundColor White
    Write-Host "CPU Cores: $($cpu.NumberOfCores)" -ForegroundColor White
    Write-Host "Total Memory: $([math]::Round($memory.TotalPhysicalMemory / 1GB, 2)) GB" -ForegroundColor White
    Write-Host "PHP Version: $(php --version | Select-Object -First 1)" -ForegroundColor White
    Write-Host ""
}

# Function to show interactive menu
function Show-Menu {
    Write-Host "Please select an option:" -ForegroundColor Cyan
    Write-Host ""
    Write-Host "1. Run all load tests" -ForegroundColor White
    Write-Host "2. Run individual test selection" -ForegroundColor White
    Write-Host "3. Run performance benchmark" -ForegroundColor White
    Write-Host "4. Run quick validation tests" -ForegroundColor White
    Write-Host "5. Analyze results" -ForegroundColor White
    Write-Host "6. Exit" -ForegroundColor White
    Write-Host ""
    
    do {
        $choice = Read-Host "Enter your choice (1-6)"
    } while ($choice -notmatch '^[1-6]$')
    
    return $choice
}

# Function to build and execute command
function Invoke-LoadTest {
    param(
        [string]$Mode,
        [string]$Connections,
        [string]$Timeout,
        [string]$Output,
        [string]$ResultsFile
    )
    
    $cmd = "php -d memory_limit=1G bin\run-load-tests.php"
    
    switch ($Mode) {
        "run" { $cmd += " --run" }
        "individual" { $cmd += " --individual" }
        "benchmark" { $cmd += " --benchmark" }
        "quick" { $cmd += " --quick" }
        "analyze" { 
            if (-not $ResultsFile) {
                $ResultsFile = Read-Host "Enter results file path"
            }
            $cmd += " --analyze `"$ResultsFile`""
        }
    }
    
    if ($Connections) { $cmd += " --connections $Connections" }
    if ($Timeout) { $cmd += " --timeout $Timeout" }
    if ($Output) { $cmd += " --output `"$Output`"" }
    
    Write-Host ""
    Write-Host "Executing: $cmd" -ForegroundColor Yellow
    Write-Host ""
    
    # Execute the command
    Invoke-Expression $cmd
    $exitCode = $LASTEXITCODE
    
    Write-Host ""
    if ($exitCode -eq 0) {
        Write-Host "Load tests completed successfully!" -ForegroundColor Green
    } else {
        Write-Host "Load tests failed with exit code: $exitCode" -ForegroundColor Red
    }
    
    return $exitCode
}

# Function to run performance monitoring
function Start-PerformanceMonitoring {
    Write-Host "Starting performance monitoring..." -ForegroundColor Yellow
    
    # Start performance counters in background
    $job = Start-Job -ScriptBlock {
        $counters = @(
            "\Processor(_Total)\% Processor Time",
            "\Memory\Available MBytes",
            "\Process(php)\Working Set",
            "\TCPv4\Connections Established"
        )
        
        while ($true) {
            $timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
            $data = Get-Counter -Counter $counters -ErrorAction SilentlyContinue
            
            if ($data) {
                $cpuUsage = [math]::Round($data.CounterSamples[0].CookedValue, 2)
                $availableMemory = [math]::Round($data.CounterSamples[1].CookedValue, 0)
                $phpMemory = [math]::Round($data.CounterSamples[2].CookedValue / 1MB, 2)
                $tcpConnections = [math]::Round($data.CounterSamples[3].CookedValue, 0)
                
                Write-Output "$timestamp - CPU: $cpuUsage%, Available Memory: $availableMemory MB, PHP Memory: $phpMemory MB, TCP Connections: $tcpConnections"
            }
            
            Start-Sleep -Seconds 5
        }
    }
    
    return $job
}

# Main execution
Show-Header
Test-Prerequisites
Show-SystemInfo

# Determine mode
$mode = ""
if ($Run) { $mode = "run" }
elseif ($Individual) { $mode = "individual" }
elseif ($Benchmark) { $mode = "benchmark" }
elseif ($Quick) { $mode = "quick" }
elseif ($Analyze) { $mode = "analyze" }
else {
    $choice = Show-Menu
    switch ($choice) {
        "1" { $mode = "run" }
        "2" { $mode = "individual" }
        "3" { $mode = "benchmark" }
        "4" { $mode = "quick" }
        "5" { $mode = "analyze" }
        "6" { exit 0 }
    }
}

# Start performance monitoring for intensive tests
$monitoringJob = $null
if ($mode -in @("run", "benchmark")) {
    Write-Host "Starting performance monitoring..." -ForegroundColor Yellow
    $monitoringJob = Start-PerformanceMonitoring
}

try {
    # Execute the load test
    $exitCode = Invoke-LoadTest -Mode $mode -Connections $Connections -Timeout $Timeout -Output $Output -ResultsFile $ResultsFile
    
    # Wait for user input before closing
    Write-Host ""
    Read-Host "Press Enter to exit"
    
    exit $exitCode
}
finally {
    # Clean up monitoring job
    if ($monitoringJob) {
        Write-Host "Stopping performance monitoring..." -ForegroundColor Yellow
        Stop-Job $monitoringJob -ErrorAction SilentlyContinue
        Remove-Job $monitoringJob -ErrorAction SilentlyContinue
    }
}