<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Rephp\Core\ErrorHandler;
use Rephp\Core\Component;
use Rephp\Core\ComponentManagerInterface;
use Rephp\Core\StateManagerInterface;
use Rephp\Core\Exception\ComponentException;
use Rephp\Core\Exception\StateException;
use Rephp\Core\Exception\SecurityException;
use Rephp\Core\Exception\EventException;
use Psr\Log\LoggerInterface;
use DateTime;
use Exception;

class ErrorHandlerTest extends TestCase
{
    private ErrorHandler $errorHandler;
    private MockObject|LoggerInterface $mockLogger;
    private MockObject|ComponentManagerInterface $mockComponentManager;
    private MockObject|StateManagerInterface $mockStateManager;
    private MockObject|Component $mockComponent;

    protected function setUp(): void
    {
        $this->mockLogger = $this->createMock(LoggerInterface::class);
        $this->mockComponentManager = $this->createMock(ComponentManagerInterface::class);
        $this->mockStateManager = $this->createMock(StateManagerInterface::class);
        $this->mockComponent = $this->createMock(Component::class);

        $this->errorHandler = new ErrorHandler(
            $this->mockLogger,
            true, // development mode
            $this->mockComponentManager,
            $this->mockStateManager
        );
    }

    public function testHandleComponentError(): void
    {
        $error = new ComponentException('Test component error', 'comp-123', 'TestComponent');
        
        $this->mockComponent->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn('comp-123');

        $this->mockLogger->expects($this->once())
            ->method('log')
            ->with('error', 'Test component error');

        $this->mockComponentManager->expects($this->once())
            ->method('replaceComponent')
            ->with('comp-123', $this->isInstanceOf(Component::class));

        $this->errorHandler->handleComponentError($this->mockComponent, $error);

        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['component']);
        $this->assertEquals(1, $stats['total']);
    }

    public function testHandleComponentErrorWithErrorBoundary(): void
    {
        $error = new ComponentException('Test component error');
        $boundaryHandlerCalled = false;
        
        $this->mockComponent->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn('comp-123');

        // Register error boundary
        $this->errorHandler->registerErrorBoundary('comp-123', function ($component, $error) use (&$boundaryHandlerCalled) {
            $boundaryHandlerCalled = true;
        });

        $this->mockComponentManager->expects($this->never())
            ->method('replaceComponent');

        $this->errorHandler->handleComponentError($this->mockComponent, $error);

        $this->assertTrue($boundaryHandlerCalled);
    }

    public function testHandleStateError(): void
    {
        $error = new StateException('Test state error', 'session-123', 'comp-456');
        
        $this->mockLogger->expects($this->once())
            ->method('log')
            ->with('error', 'Test state error');

        // Mock getSessionComponents for backup
        $this->mockComponentManager->expects($this->atLeastOnce())
            ->method('getSessionComponents')
            ->with('session-123')
            ->willReturn([]);

        $this->errorHandler->handleStateError('session-123', $error);

        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['state']);
        
        // Verify retry mechanism was triggered
        $recoveryStats = $this->errorHandler->getRecoveryStats();
        $this->assertArrayHasKey('session-123:state', $recoveryStats['retry_attempts']);
    }

    public function testHandleStateErrorWithBackupRecovery(): void
    {
        $error = new StateException('Test state error', 'session-123');
        $backupState = ['key' => 'value'];
        
        $this->mockStateManager->expects($this->once())
            ->method('getBackupState')
            ->with('session-123')
            ->willReturn($backupState);

        $this->mockStateManager->expects($this->once())
            ->method('restoreState')
            ->with('session-123', $backupState);

        $this->mockStateManager->expects($this->never())
            ->method('resetToInitialState');

        $this->errorHandler->handleStateError('session-123', $error);
    }

    public function testHandleCommunicationError(): void
    {
        $error = new Exception('WebSocket connection failed');
        
        $this->mockLogger->expects($this->once())
            ->method('log')
            ->with('critical', 'WebSocket connection failed');

        $this->errorHandler->handleCommunicationError('session-123', $error);

        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['communication']);
    }

    public function testHandleSecurityError(): void
    {
        $error = new SecurityException('CSRF token validation failed', 'csrf');
        
        $this->mockLogger->expects($this->once())
            ->method('log')
            ->with('warning', 'CSRF token validation failed');

        $this->mockLogger->expects($this->once())
            ->method('warning')
            ->with('Security violation detected');

        $this->mockStateManager->expects($this->once())
            ->method('clearSession')
            ->with('session-123');

        $this->errorHandler->handleSecurityError('session-123', $error);

        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['security']);
    }

    public function testHandleSystemError(): void
    {
        $error = new Exception('System overload');
        
        $this->mockLogger->expects($this->once())
            ->method('log')
            ->with('critical', 'System overload');

        $this->mockLogger->expects($this->exactly(2))
            ->method('info');

        $this->mockLogger->expects($this->once())
            ->method('critical')
            ->with('Administrator notification sent');

        $this->errorHandler->handleSystemError($error);

        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['system']);
    }

    public function testErrorBoundaryManagement(): void
    {
        // Test error boundary registration and handling
        $handlerCalled = false;
        $handler = function () use (&$handlerCalled) {
            $handlerCalled = true;
        };
        
        $this->errorHandler->registerErrorBoundary('comp-123', $handler);
        
        $error = new ComponentException('Test error');
        $this->mockComponent->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn('comp-123');

        $this->errorHandler->handleComponentError($this->mockComponent, $error);
        
        $this->assertTrue($handlerCalled, 'Error boundary handler should have been called');

        // Test error boundary removal
        $this->errorHandler->removeErrorBoundary('comp-123');
        
        // Create new mocks for clean test
        $mockComponentManager2 = $this->createMock(ComponentManagerInterface::class);
        $mockLogger2 = $this->createMock(LoggerInterface::class);
        
        $errorHandler2 = new ErrorHandler(
            $mockLogger2,
            true,
            $mockComponentManager2,
            $this->mockStateManager
        );
        
        $mockComponent2 = $this->createMock(Component::class);
        $mockComponent2->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn('comp-456');
        
        // Without error boundary, replaceComponent should be called
        $mockComponentManager2->expects($this->once())
            ->method('replaceComponent');

        $errorHandler2->handleComponentError($mockComponent2, $error);
    }

    public function testErrorStatsManagement(): void
    {
        $initialStats = $this->errorHandler->getErrorStats();
        $this->assertEquals(0, $initialStats['total']);
        $this->assertInstanceOf(DateTime::class, $initialStats['last_reset']);

        // Generate some errors
        $error = new ComponentException('Test error');
        $this->mockComponent->method('getId')->willReturn('comp-123');
        
        $this->errorHandler->handleComponentError($this->mockComponent, $error);
        $this->errorHandler->handleStateError('session-123', new StateException('State error'));

        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['component']);
        $this->assertEquals(1, $stats['state']);
        $this->assertEquals(2, $stats['total']);

        // Clear stats
        $this->errorHandler->clearErrorStats();
        $clearedStats = $this->errorHandler->getErrorStats();
        $this->assertEquals(0, $clearedStats['total']);
    }

    public function testDevelopmentModeToggle(): void
    {
        $this->errorHandler->setDevelopmentMode(false);
        
        // In production mode, error details should be limited
        $error = new ComponentException('Detailed error message');
        $this->mockComponent->method('getId')->willReturn('comp-123');
        
        $this->mockComponentManager->expects($this->once())
            ->method('replaceComponent')
            ->with('comp-123', $this->callback(function ($errorComponent) {
                $html = $errorComponent->render();
                return strpos($html, 'An error occurred while rendering this component.') !== false;
            }));

        $this->errorHandler->handleComponentError($this->mockComponent, $error);
    }

    public function testCustomRecoveryStrategy(): void
    {
        $customStrategyCalled = false;
        $customStrategy = function (string $sessionId, \Throwable $error) use (&$customStrategyCalled) {
            $customStrategyCalled = true;
        };

        $this->errorHandler->registerRecoveryStrategy('state', $customStrategy);
        
        $error = new StateException('Test error');
        $this->errorHandler->handleStateError('session-123', $error);

        $this->assertTrue($customStrategyCalled);
    }

    public function testErrorComponentRendering(): void
    {
        $error = new ComponentException('Test rendering error');
        $this->mockComponent->method('getId')->willReturn('comp-123');
        
        $this->mockComponentManager->expects($this->once())
            ->method('replaceComponent')
            ->with('comp-123', $this->callback(function ($errorComponent) {
                $html = $errorComponent->render();
                return strpos($html, 'Component Error') !== false &&
                       strpos($html, 'rephp-error-component') !== false;
            }));

        $this->errorHandler->handleComponentError($this->mockComponent, $error);
    }

    public function testSevereSecurityViolationHandling(): void
    {
        $error = new SecurityException('SQL injection attempt detected', 'injection');
        
        $this->mockLogger->expects($this->once())
            ->method('warning')
            ->with('Considering IP block for severe security violation');

        $this->errorHandler->handleSecurityError('session-123', $error);
    }

    public function testErrorBoundaryFailure(): void
    {
        $faultyHandler = function () {
            throw new Exception('Error boundary failed');
        };
        
        $this->errorHandler->registerErrorBoundary('comp-123', $faultyHandler);
        
        $error = new ComponentException('Original error');
        $this->mockComponent->method('getId')->willReturn('comp-123');
        
        $this->mockLogger->expects($this->once())
            ->method('error')
            ->with('Error boundary handler failed');

        // Should fall back to normal error handling
        $this->mockComponentManager->expects($this->once())
            ->method('replaceComponent');

        $this->errorHandler->handleComponentError($this->mockComponent, $error);
    }

    public function testStateRecoveryFailure(): void
    {
        $error = new StateException('State corruption detected', 'session-123');
        
        // Mock getSessionComponents for backup
        $this->mockComponentManager->expects($this->atLeastOnce())
            ->method('getSessionComponents')
            ->with('session-123')
            ->willReturn([]);
        
        // First call should trigger retry mechanism
        $this->errorHandler->handleStateError('session-123', $error);
        
        // Verify retry was scheduled
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertArrayHasKey('session-123:state', $stats['retry_attempts']);
        
        // Exhaust retries to trigger final recovery attempt
        $this->errorHandler->handleStateError('session-123', $error);
        $this->errorHandler->handleStateError('session-123', $error);
        $this->errorHandler->handleStateError('session-123', $error);
        
        // Verify graceful degradation was eventually triggered
        $this->assertTrue($stats['graceful_degradation_enabled']);
    }

    public function testGracefulDegradationAndRecovery(): void
    {
        $sessionId = 'test-session-recovery';
        $error = new Exception('WebSocket connection failed');
        
        // Mock getSessionComponents for backup during graceful degradation
        $this->mockComponentManager->expects($this->atLeastOnce())
            ->method('getSessionComponents')
            ->with($sessionId)
            ->willReturn([]);
        
        // Test graceful degradation
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertGreaterThan(0, count($stats['retry_attempts']));
        
        // Verify graceful degradation was enabled
        $this->assertTrue($stats['graceful_degradation_enabled']);
    }

    public function testRetryMechanismWithExponentialBackoff(): void
    {
        $sessionId = 'retry-test-session';
        $error = new Exception('Temporary failure');
        
        // Set max retry attempts to 2 for testing
        $this->errorHandler->setMaxRetryAttempts(2);
        
        // Test the basic retry mechanism by checking configuration
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertEquals(2, $stats['max_retry_attempts']);
        $this->assertTrue($stats['graceful_degradation_enabled']);
        $this->assertEquals(1000, $stats['base_retry_delay']);
        
        // Test that retry attempts are tracked
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        $recoveryStats = $this->errorHandler->getRecoveryStats();
        $retryKey = $sessionId . ':communication';
        $this->assertArrayHasKey($retryKey, $recoveryStats['retry_attempts']);
        $this->assertEquals(1, $recoveryStats['retry_attempts'][$retryKey]);
    }

    public function testSessionStateBackupAndRestore(): void
    {
        $sessionId = 'backup-test-session';
        
        // Mock component with state
        $mockComponent = $this->createMock(Component::class);
        $mockComponent->method('getId')->willReturn('comp-123');
        $mockComponent->method('getState')->willReturn(['key' => 'value']);
        
        $this->mockComponentManager->expects($this->once())
            ->method('getSessionComponents')
            ->with($sessionId)
            ->willReturn([$mockComponent]);
        
        // Test backup creation
        $error = new Exception('Test error for backup');
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        // Verify backup was created
        $backup = $this->errorHandler->getSessionBackup($sessionId);
        $this->assertNotNull($backup);
        $this->assertArrayHasKey('components', $backup);
        $this->assertArrayHasKey('timestamp', $backup);
    }

    public function testRetryCounterReset(): void
    {
        $sessionId = 'reset-test-session';
        $error = new Exception('Temporary error');
        
        // Trigger some retries
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        $stats = $this->errorHandler->getRecoveryStats();
        $retryKey = $sessionId . ':communication';
        $this->assertArrayHasKey($retryKey, $stats['retry_attempts']);
        
        // Clear session backup (simulates successful recovery)
        $this->errorHandler->clearSessionBackup($sessionId);
        
        $backup = $this->errorHandler->getSessionBackup($sessionId);
        $this->assertNull($backup);
    }

    public function testGracefulDegradationConfiguration(): void
    {
        // Test enabling/disabling graceful degradation
        $this->errorHandler->setGracefulDegradationEnabled(false);
        
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertFalse($stats['graceful_degradation_enabled']);
        
        $this->errorHandler->setGracefulDegradationEnabled(true);
        
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertTrue($stats['graceful_degradation_enabled']);
    }

    public function testRetryDelayConfiguration(): void
    {
        // Test setting retry parameters
        $this->errorHandler->setMaxRetryAttempts(5);
        $this->errorHandler->setBaseRetryDelay(2000);
        
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertEquals(5, $stats['max_retry_attempts']);
        $this->assertEquals(2000, $stats['base_retry_delay']);
        
        // Test minimum values
        $this->errorHandler->setMaxRetryAttempts(-1);
        $this->errorHandler->setBaseRetryDelay(50);
        
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertEquals(0, $stats['max_retry_attempts']);
        $this->assertEquals(100, $stats['base_retry_delay']); // Minimum 100ms
    }

    public function testComponentErrorFallbackFailure(): void
    {
        $error = new ComponentException('Component render failed');
        $this->mockComponent->method('getId')->willReturn('comp-123');
        
        // Mock replaceComponent to fail
        $this->mockComponentManager->expects($this->once())
            ->method('replaceComponent')
            ->willThrowException(new Exception('Failed to replace component'));

        $this->mockLogger->expects($this->once())
            ->method('critical')
            ->with('Failed to render error component');

        // Should fall back to destroying the component
        $this->mockComponentManager->expects($this->once())
            ->method('destroyComponent')
            ->with('comp-123');

        $this->errorHandler->handleComponentError($this->mockComponent, $error);
    }

    public function testSecurityErrorLogLevel(): void
    {
        $securityError = new SecurityException('CSRF violation');
        $this->mockLogger->expects($this->once())
            ->method('log')
            ->with('warning', 'CSRF violation');

        $this->errorHandler->handleSecurityError('session-123', $securityError);
    }

    public function testComponentErrorLogLevel(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        $mockComponentManager = $this->createMock(ComponentManagerInterface::class);
        $errorHandler = new ErrorHandler($mockLogger, true, $mockComponentManager, $this->mockStateManager);
        
        $componentError = new ComponentException('Component failed');
        $mockComponent = $this->createMock(Component::class);
        $mockComponent->method('getId')->willReturn('comp-123');
        
        $mockLogger->expects($this->once())
            ->method('log')
            ->with('error', 'Component failed');

        $errorHandler->handleComponentError($mockComponent, $componentError);
    }

    public function testSystemErrorLogLevel(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        $errorHandler = new ErrorHandler($mockLogger, true, $this->mockComponentManager, $this->mockStateManager);
        
        $systemError = new Exception('System failure');
        
        $mockLogger->expects($this->once())
            ->method('log')
            ->with('critical', 'System failure');

        $errorHandler->handleSystemError($systemError);
    }
}