@echo off
REM Optimized Load Test Runner for Windows 11

echo Setting process priority to HIGH...
wmic process where name="php.exe" CALL setpriority "high priority" >nul 2>&1

echo Running load tests with optimized settings...
php -c php-load-test.ini -d memory_limit=1G bin/run-load-tests.php --run

echo Restoring normal process priority...
wmic process where name="php.exe" CALL setpriority "normal" >nul 2>&1

pause
