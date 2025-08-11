# Windows Optimization Script for Load Testing
# This script optimizes Windows 11 for high-performance load testing

#Requires -RunAsAdministrator

param(
    [switch]$Apply,
    [switch]$Revert,
    [switch]$Check
)

# Function to display header
function Show-Header {
    Write-Host "========================================" -ForegroundColor Cyan
    Write-Host "Windows Load Testing Optimization Script" -ForegroundColor Cyan
    Write-Host "========================================" -ForegroundColor Cyan
    Write-Host ""
}

# Function to check if running as administrator
function Test-Administrator {
    $currentUser = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = New-Object Security.Principal.WindowsPrincipal($currentUser)
    return $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

# Function to backup current settings
function Backup-Settings {
    Write-Host "Creating backup of current settings..." -ForegroundColor Yellow
    
    $backupPath = ".\load-test-backup.json"
    $backup = @{}
    
    try {
        # Backup TCP settings
        $tcpSettings = Get-NetTCPSetting -SettingName "*"
        $backup.TCPSettings = $tcpSettings
        
        # Backup power plan
        $currentPowerPlan = powercfg /getactivescheme
        $backup.PowerPlan = $currentPowerPlan
        
        # Backup PHP settings
        if (Test-Path "php.ini") {
            $backup.PHPIni = Get-Content "php.ini"
        }
        
        $backup | ConvertTo-Json -Depth 10 | Out-File $backupPath
        Write-Host "✓ Settings backed up to $backupPath" -ForegroundColor Green
    }
    catch {
        Write-Host "⚠ Could not create complete backup: $($_.Exception.Message)" -ForegroundColor Yellow
    }
}

# Function to optimize TCP/IP settings
function Optimize-TCPSettings {
    Write-Host "Optimizing TCP/IP settings..." -ForegroundColor Yellow
    
    try {
        # Increase TCP port range
        netsh int ipv4 set dynamicport tcp start=1024 num=64511
        netsh int ipv6 set dynamicport tcp start=1024 num=64511
        
        # Optimize TCP settings for high connection loads
        netsh int tcp set global autotuninglevel=normal
        netsh int tcp set global chimney=enabled
        netsh int tcp set global rss=enabled
        netsh int tcp set global netdma=enabled
        netsh int tcp set global dca=enabled
        netsh int tcp set global ecncapability=enabled
        
        # Increase connection limits
        reg add "HKEY_LOCAL_MACHINE\SYSTEM\CurrentControlSet\Services\Tcpip\Parameters" /v MaxUserPort /t REG_DWORD /d 65534 /f
        reg add "HKEY_LOCAL_MACHINE\SYSTEM\CurrentControlSet\Services\Tcpip\Parameters" /v TcpTimedWaitDelay /t REG_DWORD /d 30 /f
        
        Write-Host "✓ TCP/IP settings optimized" -ForegroundColor Green
    }
    catch {
        Write-Host "✗ Failed to optimize TCP/IP settings: $($_.Exception.Message)" -ForegroundColor Red
    }
}

# Function to set high performance power plan
function Set-HighPerformancePowerPlan {
    Write-Host "Setting High Performance power plan..." -ForegroundColor Yellow
    
    try {
        # Enable High Performance power plan
        powercfg /setactive 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c
        
        # Disable USB selective suspend
        powercfg /setacvalueindex 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c 2a737441-1930-4402-8d77-b2bebba308a3 48e6b7a6-50f5-4782-a5d4-53bb8f07e226 0
        powercfg /setdcvalueindex 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c 2a737441-1930-4402-8d77-b2bebba308a3 48e6b7a6-50f5-4782-a5d4-53bb8f07e226 0
        
        # Set processor power management to maximum performance
        powercfg /setacvalueindex 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c 54533251-82be-4824-96c1-47b60b740d00 bc5038f7-23e0-4960-96da-33abaf5935ec 100
        powercfg /setdcvalueindex 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c 54533251-82be-4824-96c1-47b60b740d00 bc5038f7-23e0-4960-96da-33abaf5935ec 100
        
        powercfg /setactive 8c5e7fda-e8bf-4a96-9a85-a6e23a8c635c
        
        Write-Host "✓ High Performance power plan activated" -ForegroundColor Green
    }
    catch {
        Write-Host "✗ Failed to set High Performance power plan: $($_.Exception.Message)" -ForegroundColor Red
    }
}

# Function to create optimized PHP configuration
function Create-OptimizedPHPConfig {
    Write-Host "Creating optimized PHP configuration..." -ForegroundColor Yellow
    
    $phpIniContent = @"
; Optimized PHP configuration for load testing
memory_limit = 1G
max_execution_time = 300
max_input_time = 300
post_max_size = 100M
upload_max_filesize = 100M
max_file_uploads = 100

; Process control
pcntl.enabled = 1

; Socket settings
default_socket_timeout = 60

; Error reporting
error_reporting = E_ALL & ~E_DEPRECATED & ~E_STRICT
display_errors = Off
log_errors = On
error_log = load-test-errors.log

; Performance optimizations
opcache.enable = 1
opcache.enable_cli = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 10000
opcache.validate_timestamps = 0
opcache.save_comments = 0
opcache.fast_shutdown = 1

; Realpath cache
realpath_cache_size = 4096K
realpath_cache_ttl = 600

; Session settings
session.gc_maxlifetime = 3600
session.gc_probability = 0

; Output buffering
output_buffering = 4096
"@

    try {
        $phpIniContent | Out-File "php-load-test.ini" -Encoding UTF8
        Write-Host "✓ Optimized PHP configuration created: php-load-test.ini" -ForegroundColor Green
        Write-Host "  Use with: php -c php-load-test.ini" -ForegroundColor Cyan
    }
    catch {
        Write-Host "✗ Failed to create PHP configuration: $($_.Exception.Message)" -ForegroundColor Red
    }
}

# Function to configure Windows Defender exclusions
function Configure-DefenderExclusions {
    Write-Host "Configuring Windows Defender exclusions..." -ForegroundColor Yellow
    
    try {
        $projectPath = (Get-Location).Path
        
        # Add project folder to exclusions
        Add-MpPreference -ExclusionPath $projectPath
        
        # Add PHP executable to exclusions
        $phpPath = (Get-Command php -ErrorAction SilentlyContinue).Source
        if ($phpPath) {
            Add-MpPreference -ExclusionProcess $phpPath
        }
        
        # Add common PHP processes
        Add-MpPreference -ExclusionProcess "php.exe"
        Add-MpPreference -ExclusionProcess "php-cgi.exe"
        
        Write-Host "✓ Windows Defender exclusions configured" -ForegroundColor Green
        Write-Host "  Project path excluded: $projectPath" -ForegroundColor Cyan
    }
    catch {
        Write-Host "⚠ Could not configure Windows Defender exclusions: $($_.Exception.Message)" -ForegroundColor Yellow
        Write-Host "  Please manually add the project folder to Windows Defender exclusions" -ForegroundColor Yellow
    }
}

# Function to optimize system settings
function Optimize-SystemSettings {
    Write-Host "Optimizing system settings..." -ForegroundColor Yellow
    
    try {
        # Disable Windows Update during testing
        reg add "HKEY_LOCAL_MACHINE\SOFTWARE\Policies\Microsoft\Windows\WindowsUpdate\AU" /v NoAutoUpdate /t REG_DWORD /d 1 /f
        
        # Optimize virtual memory
        $ram = (Get-WmiObject -Class Win32_ComputerSystem).TotalPhysicalMemory / 1GB
        $pagefile = [math]::Round($ram * 1.5, 0)
        
        # Set visual effects to best performance
        reg add "HKEY_CURRENT_USER\Software\Microsoft\Windows\CurrentVersion\Explorer\VisualEffects" /v VisualFXSetting /t REG_DWORD /d 2 /f
        
        Write-Host "✓ System settings optimized" -ForegroundColor Green
    }
    catch {
        Write-Host "⚠ Some system optimizations failed: $($_.Exception.Message)" -ForegroundColor Yellow
    }
}

# Function to create test runners
function Create-TestRunners {
    Write-Host "Creating optimized test runners..." -ForegroundColor Yellow
    
    # Create optimized batch file
    $batchContent = @"
@echo off
REM Optimized Load Test Runner
echo Starting optimized load test environment...

REM Set high priority
wmic process where name="cmd.exe" CALL setpriority "high priority"

REM Run with optimized PHP configuration
php -c php-load-test.ini -d memory_limit=1G bin\run-load-tests.php %*

pause
"@

    $batchContent | Out-File "run-optimized-load-tests.bat" -Encoding ASCII
    
    # Create optimized PowerShell script
    $psContent = @"
# Optimized Load Test Runner
Write-Host "Starting optimized load test environment..." -ForegroundColor Green

# Set process priority
`$process = Get-Process -Id `$PID
`$process.PriorityClass = "High"

# Run with optimized configuration
& php -c php-load-test.ini -d memory_limit=1G bin\run-load-tests.php @args
"@

    $psContent | Out-File "run-optimized-load-tests.ps1" -Encoding UTF8
    
    Write-Host "✓ Optimized test runners created" -ForegroundColor Green
}

# Function to check current optimizations
function Check-Optimizations {
    Write-Host "Checking current optimizations..." -ForegroundColor Yellow
    Write-Host ""
    
    # Check power plan
    $currentPowerPlan = powercfg /getactivescheme
    if ($currentPowerPlan -match "High performance") {
        Write-Host "✓ High Performance power plan is active" -ForegroundColor Green
    } else {
        Write-Host "✗ High Performance power plan is not active" -ForegroundColor Red
    }
    
    # Check TCP settings
    try {
        $portRange = netsh int ipv4 show dynamicport tcp
        if ($portRange -match "64511") {
            Write-Host "✓ TCP port range is optimized" -ForegroundColor Green
        } else {
            Write-Host "✗ TCP port range is not optimized" -ForegroundColor Red
        }
    }
    catch {
        Write-Host "⚠ Could not check TCP settings" -ForegroundColor Yellow
    }
    
    # Check PHP configuration
    if (Test-Path "php-load-test.ini") {
        Write-Host "✓ Optimized PHP configuration exists" -ForegroundColor Green
    } else {
        Write-Host "✗ Optimized PHP configuration not found" -ForegroundColor Red
    }
    
    # Check optimization marker
    if (Test-Path ".windows-optimized") {
        Write-Host "✓ Optimization marker exists" -ForegroundColor Green
    } else {
        Write-Host "✗ Optimization marker not found" -ForegroundColor Red
    }
    
    Write-Host ""
}

# Function to apply all optimizations
function Apply-Optimizations {
    Write-Host "Applying Windows optimizations for load testing..." -ForegroundColor Cyan
    Write-Host ""
    
    Backup-Settings
    Optimize-TCPSettings
    Set-HighPerformancePowerPlan
    Create-OptimizedPHPConfig
    Configure-DefenderExclusions
    Optimize-SystemSettings
    Create-TestRunners
    
    # Create optimization marker
    "Windows optimizations applied on $(Get-Date)" | Out-File ".windows-optimized"
    
    Write-Host ""
    Write-Host "========================================" -ForegroundColor Green
    Write-Host "Optimizations Applied Successfully!" -ForegroundColor Green
    Write-Host "========================================" -ForegroundColor Green
    Write-Host ""
    Write-Host "Next steps:" -ForegroundColor Cyan
    Write-Host "1. Restart your computer to ensure all changes take effect" -ForegroundColor White
    Write-Host "2. Use the optimized test runners:" -ForegroundColor White
    Write-Host "   - run-optimized-load-tests.bat" -ForegroundColor Yellow
    Write-Host "   - run-optimized-load-tests.ps1" -ForegroundColor Yellow
    Write-Host "3. Monitor system performance during tests" -ForegroundColor White
    Write-Host ""
}

# Function to revert optimizations
function Revert-Optimizations {
    Write-Host "Reverting Windows optimizations..." -ForegroundColor Yellow
    
    $backupPath = ".\load-test-backup.json"
    
    if (Test-Path $backupPath) {
        Write-Host "Restoring from backup..." -ForegroundColor Yellow
        # TODO: Implement backup restoration
        Write-Host "⚠ Backup restoration not fully implemented" -ForegroundColor Yellow
    }
    
    # Remove optimization files
    Remove-Item ".windows-optimized" -ErrorAction SilentlyContinue
    Remove-Item "php-load-test.ini" -ErrorAction SilentlyContinue
    Remove-Item "run-optimized-load-tests.bat" -ErrorAction SilentlyContinue
    Remove-Item "run-optimized-load-tests.ps1" -ErrorAction SilentlyContinue
    
    Write-Host "✓ Optimization files removed" -ForegroundColor Green
    Write-Host "Please manually revert system settings if needed" -ForegroundColor Yellow
}

# Main execution
Show-Header

if (-not (Test-Administrator)) {
    Write-Host "This script requires administrator privileges." -ForegroundColor Red
    Write-Host "Please run PowerShell as Administrator and try again." -ForegroundColor Red
    exit 1
}

if ($Check) {
    Check-Optimizations
}
elseif ($Revert) {
    Revert-Optimizations
}
elseif ($Apply) {
    Apply-Optimizations
}
else {
    Write-Host "Please specify an action:" -ForegroundColor Cyan
    Write-Host ""
    Write-Host "-Apply   : Apply all optimizations" -ForegroundColor White
    Write-Host "-Check   : Check current optimization status" -ForegroundColor White
    Write-Host "-Revert  : Revert optimizations" -ForegroundColor White
    Write-Host ""
    Write-Host "Example: .\optimize-windows-for-load-tests.ps1 -Apply" -ForegroundColor Yellow
}

Write-Host ""
Write-Host "Press any key to exit..."
$null = $Host.UI.RawUI.ReadKey("NoEcho,IncludeKeyDown")