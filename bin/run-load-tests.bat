@echo off
REM Load Test Runner for Windows
REM This batch file provides easy access to load testing functionality

setlocal enabledelayedexpansion

echo ========================================
echo Reactive PHP Framework - Load Test Runner
echo ========================================
echo.

REM Check if PHP is available
php --version >nul 2>&1
if errorlevel 1 (
    echo Error: PHP is not available in PATH
    echo Please install PHP or add it to your PATH
    pause
    exit /b 1
)

REM Check if Composer dependencies are installed
if not exist "vendor\autoload.php" (
    echo Error: Composer dependencies not found
    echo Please run: composer install
    pause
    exit /b 1
)

REM Parse command line arguments
set "MODE="
set "CONNECTIONS="
set "TIMEOUT="
set "OUTPUT="

:parse_args
if "%~1"=="" goto :args_done
if "%~1"=="--run" set "MODE=run"
if "%~1"=="--individual" set "MODE=individual"
if "%~1"=="--benchmark" set "MODE=benchmark"
if "%~1"=="--quick" set "MODE=quick"
if "%~1"=="--analyze" set "MODE=analyze"
if "%~1"=="--connections" (
    shift
    set "CONNECTIONS=%~1"
)
if "%~1"=="--timeout" (
    shift
    set "TIMEOUT=%~1"
)
if "%~1"=="--output" (
    shift
    set "OUTPUT=%~1"
)
shift
goto :parse_args

:args_done

REM Show menu if no mode specified
if "%MODE%"=="" (
    echo Please select an option:
    echo.
    echo 1. Run all load tests
    echo 2. Run individual test selection
    echo 3. Run performance benchmark
    echo 4. Run quick validation tests
    echo 5. Analyze results
    echo 6. Exit
    echo.
    set /p "choice=Enter your choice (1-6): "
    
    if "!choice!"=="1" set "MODE=run"
    if "!choice!"=="2" set "MODE=individual"
    if "!choice!"=="3" set "MODE=benchmark"
    if "!choice!"=="4" set "MODE=quick"
    if "!choice!"=="5" set "MODE=analyze"
    if "!choice!"=="6" exit /b 0
    
    if "!MODE!"=="" (
        echo Invalid choice. Exiting.
        pause
        exit /b 1
    )
)

REM Check for Windows optimizations
if not exist ".windows-optimized" (
    echo.
    echo WARNING: Windows optimizations not detected
    echo For best performance, run: powershell -ExecutionPolicy Bypass -File bin\optimize-windows-for-load-tests.ps1
    echo.
    set /p "continue=Continue anyway? (y/N): "
    if /i not "!continue!"=="y" exit /b 0
)

REM Build command
set "CMD=php -d memory_limit=1G bin\run-load-tests.php"

if "%MODE%"=="run" set "CMD=!CMD! --run"
if "%MODE%"=="individual" set "CMD=!CMD! --individual"
if "%MODE%"=="benchmark" set "CMD=!CMD! --benchmark"
if "%MODE%"=="quick" set "CMD=!CMD! --quick"
if "%MODE%"=="analyze" (
    if "%OUTPUT%"=="" (
        set /p "OUTPUT=Enter results file path: "
    )
    set "CMD=!CMD! --analyze !OUTPUT!"
)

if not "%CONNECTIONS%"=="" set "CMD=!CMD! --connections !CONNECTIONS!"
if not "%TIMEOUT%"=="" set "CMD=!CMD! --timeout !TIMEOUT!"
if not "%OUTPUT%"=="" set "CMD=!CMD! --output !OUTPUT!"

echo.
echo Running: !CMD!
echo.

REM Execute the command
!CMD!

set "EXIT_CODE=!ERRORLEVEL!"

echo.
if !EXIT_CODE! equ 0 (
    echo Load tests completed successfully!
) else (
    echo Load tests failed with exit code: !EXIT_CODE!
)

pause
exit /b !EXIT_CODE!