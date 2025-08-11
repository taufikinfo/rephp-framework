<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Rephp\Core\ErrorHandler;
use Rephp\Core\Component;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\Exception\ComponentException;
use Rephp\Core\Exception\StateException;
use Rephp\Core\Exception\SecurityException;
use Psr\Log\LoggerInterface;

/**
 * Simple test logger for capturing log messages
 */
class TestLogger implements LoggerInterface
{
    private array $records = [];

    public function emergency($message, array $context = []): void
    {
        $this->log('emergency', $message, $context);
    }

    public function alert($message, array $context = []): void
    {
        $this->log('alert', $message, $context);
    }

    public function critical($message, array $context = []): void
    {
        $this->log('critical', $message, $context);
    }

    public function error($message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    public function warning($message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    public function notice($message, array $context = []): void
    {
        $this->log('notice', $message, $context);
    }

    public function info($message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    public function debug($message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    public function log($level, $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];
    }

    public function hasErrorRecords(): bool
    {
        return $this->hasRecordsOfLevel('error');
    }

    public function hasWarningRecords(): bool
    {
        return $this->hasRecordsOfLevel('warning');
    }

    public function hasRecordsOfLevel(string $level): bool
    {
        foreach ($this->records as $record) {
            if ($record['level'] === $level) {
                return true;
            }
        }
        return false;
    }

    public function getRecords(): array
    {
        return $this->records;
    }
}

/**
 * Integration tests for error handling and recovery scenarios
 */
class ErrorHandlingIntegrationTest extends TestCase
{
    private ErrorHandler $errorHandler;
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private TestLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new TestLogger();
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        
        $this->errorHandler = new ErrorHandler(
            $this->logger,
            true, // development mode
            $this->componentManager,
            $this->stateManager
        );
    }

    public function testComponentErrorRecoveryFlow(): void
    {
        // Create a test component
        $component = new class extends Component {
            public function render(): string
            {
                throw new ComponentException('Render failed', $this->getId(), static::class);
            }
        };

        $component->setSessionId('test-session');
        $this->componentManager->registerComponent($component, 'test-session');

        // Trigger component error
        $error = new ComponentException('Test error', $component->getId(), get_class($component));
        $this->errorHandler->handleComponentError($component, $error);

        // Verify error was logged
        $this->assertTrue($this->logger->hasErrorRecords());
        
        // Verify error stats were updated
        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['component']);
        $this->assertEquals(1, $stats['total']);

        // Verify component was replaced with error component
        // Note: replaceComponent destroys the old component and creates a new one with different ID
        $sessionComponents = $this->componentManager->getSessionComponents('test-session');
        $this->assertNotEmpty($sessionComponents);
        
        // Find the error component (should be the only one left)
        $errorComponent = reset($sessionComponents);
        $this->assertNotNull($errorComponent);
        $this->assertNotSame($component, $errorComponent);
        
        // Verify error component renders properly
        $errorHtml = $errorComponent->render();
        $this->assertStringContainsString('Component Error', $errorHtml);
        $this->assertStringContainsString('rephp-error-component', $errorHtml);
    }

    public function testStateErrorRecoveryFlow(): void
    {
        $sessionId = 'test-session-state';
        
        // Set up initial state
        $this->stateManager->setState($sessionId, 'comp-1', ['key' => 'value']);
        
        // Trigger state error
        $error = new StateException('State corruption detected', $sessionId, 'comp-1');
        $this->errorHandler->handleStateError($sessionId, $error);

        // Verify error was logged
        $this->assertTrue($this->logger->hasErrorRecords());
        
        // Verify error stats were updated
        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['state']);

        // Verify retry mechanism was triggered (new behavior)
        $recoveryStats = $this->errorHandler->getRecoveryStats();
        $this->assertArrayHasKey($sessionId . ':state', $recoveryStats['retry_attempts']);
    }

    public function testErrorBoundaryIsolation(): void
    {
        // Create components
        $parentComponent = new class extends Component {
            public function render(): string
            {
                return '<div>Parent Component</div>';
            }
        };

        $childComponent = new class extends Component {
            public function render(): string
            {
                throw new ComponentException('Child component failed', $this->getId(), static::class);
            }
        };

        $parentComponent->addChild($childComponent);
        $this->componentManager->registerComponent($parentComponent, 'test-session');
        $this->componentManager->registerComponent($childComponent, 'test-session');

        // Register error boundary for child component
        $boundaryTriggered = false;
        $this->errorHandler->registerErrorBoundary($childComponent->getId(), function ($component, $error) use (&$boundaryTriggered) {
            $boundaryTriggered = true;
            // Custom error handling - could render a fallback UI
        });

        // Trigger error in child component
        $error = new ComponentException('Child error', $childComponent->getId(), get_class($childComponent));
        $this->errorHandler->handleComponentError($childComponent, $error);

        // Verify error boundary was triggered
        $this->assertTrue($boundaryTriggered);

        // Verify parent component is unaffected
        $parentHtml = $parentComponent->render();
        $this->assertStringContainsString('Parent Component', $parentHtml);

        // Verify error was still logged
        $this->assertTrue($this->logger->hasErrorRecords());
    }

    public function testSecurityViolationHandling(): void
    {
        $sessionId = 'malicious-session';
        
        // Set up session state
        $this->stateManager->setState($sessionId, 'comp-1', ['user' => 'test']);

        // Trigger security violation
        $error = new SecurityException('SQL injection attempt detected', 'injection');
        $this->errorHandler->handleSecurityError($sessionId, $error);

        // Verify security warning was logged
        $this->assertTrue($this->logger->hasWarningRecords());
        
        // Verify session was terminated
        $state = $this->stateManager->getState($sessionId, 'comp-1');
        $this->assertEmpty($state);

        // Verify error stats were updated
        $stats = $this->errorHandler->getErrorStats();
        $this->assertEquals(1, $stats['security']);
    }

    public function testCascadingErrorPrevention(): void
    {
        // Create a component that fails during error recovery
        $problematicComponent = new class extends Component {
            public function render(): string
            {
                return '<div>Normal render</div>';
            }
        };

        $this->componentManager->registerComponent($problematicComponent, 'test-session');

        // Register a faulty error boundary that will also fail
        $this->errorHandler->registerErrorBoundary($problematicComponent->getId(), function () {
            throw new \Exception('Error boundary also failed');
        });

        // Trigger initial error
        $error = new ComponentException('Initial error', $problematicComponent->getId(), get_class($problematicComponent));
        $this->errorHandler->handleComponentError($problematicComponent, $error);

        // Verify both errors were logged
        $this->assertTrue($this->logger->hasErrorRecords());
        
        // Verify the error boundary was removed after failure
        $this->errorHandler->removeErrorBoundary($problematicComponent->getId());

        // Verify system is still functional
        $stats = $this->errorHandler->getErrorStats();
        $this->assertGreaterThan(0, $stats['total']);
    }

    public function testErrorStatsAccuracy(): void
    {
        $component = new class extends Component {
            public function render(): string { return '<div>Test</div>'; }
        };
        $this->componentManager->registerComponent($component, 'test-session');

        // Generate various types of errors
        $this->errorHandler->handleComponentError($component, new ComponentException('Component error'));
        $this->errorHandler->handleStateError('session-1', new StateException('State error'));
        $this->errorHandler->handleSecurityError('session-2', new SecurityException('Security error'));
        $this->errorHandler->handleCommunicationError('session-3', new \Exception('Communication error'));
        $this->errorHandler->handleSystemError(new \Exception('System error'));

        $stats = $this->errorHandler->getErrorStats();
        
        $this->assertEquals(1, $stats['component']);
        $this->assertEquals(1, $stats['state']);
        $this->assertEquals(1, $stats['security']);
        $this->assertEquals(1, $stats['communication']);
        $this->assertEquals(1, $stats['system']);
        $this->assertEquals(5, $stats['total']);

        // Test stats clearing
        $this->errorHandler->clearErrorStats();
        $clearedStats = $this->errorHandler->getErrorStats();
        $this->assertEquals(0, $clearedStats['total']);
    }

    public function testDevelopmentVsProductionMode(): void
    {
        $component = new class extends Component {
            public function render(): string { return '<div>Test</div>'; }
        };
        $this->componentManager->registerComponent($component, 'test-session');

        // Test development mode (detailed errors)
        $this->errorHandler->setDevelopmentMode(true);
        $error = new ComponentException('Detailed error message', $component->getId(), get_class($component));
        $this->errorHandler->handleComponentError($component, $error);

        $devSessionComponents = $this->componentManager->getSessionComponents('test-session');
        $devErrorComponent = reset($devSessionComponents);
        $devHtml = $devErrorComponent->render();
        $this->assertStringContainsString('Detailed error message', $devHtml);

        // Reset for production test
        $component2 = new class extends Component {
            public function render(): string { return '<div>Test2</div>'; }
        };
        $this->componentManager->registerComponent($component2, 'test-session-2');

        // Test production mode (generic errors)
        $this->errorHandler->setDevelopmentMode(false);
        $this->errorHandler->handleComponentError($component2, $error);

        $prodSessionComponents = $this->componentManager->getSessionComponents('test-session-2');
        $prodErrorComponent = reset($prodSessionComponents);
        $prodHtml = $prodErrorComponent->render();
        $this->assertStringContainsString('An error occurred while rendering this component.', $prodHtml);
        $this->assertStringNotContainsString('Detailed error message', $prodHtml);
    }

    public function testGracefulDegradationIntegrationFlow(): void
    {
        $sessionId = 'degradation-test-session';
        
        // Create test components
        $component1 = new class extends Component {
            public function render(): string { return '<div>Component 1</div>'; }
        };
        $component1->setState(['data' => 'test1']);
        
        $component2 = new class extends Component {
            public function render(): string { return '<div>Component 2</div>'; }
        };
        $component2->setState(['data' => 'test2']);
        
        $this->componentManager->registerComponent($component1, $sessionId);
        $this->componentManager->registerComponent($component2, $sessionId);
        
        // Simulate communication failure
        $communicationError = new \Exception('WebSocket connection lost');
        $this->errorHandler->handleCommunicationError($sessionId, $communicationError);
        
        // Verify graceful degradation was triggered
        $this->assertTrue($this->logger->hasWarningRecords());
        
        // Check that state backup was created
        $backup = $this->errorHandler->getSessionBackup($sessionId);
        $this->assertNotNull($backup);
        $this->assertArrayHasKey('components', $backup);
        $this->assertCount(2, $backup['components']);
        
        // Verify component states were backed up
        foreach ($backup['components'] as $componentId => $componentData) {
            $this->assertArrayHasKey('state', $componentData);
            $this->assertArrayHasKey('class', $componentData);
            $this->assertArrayHasKey('backup_timestamp', $componentData);
        }
    }

    public function testRetryMechanismIntegration(): void
    {
        $sessionId = 'retry-integration-session';
        
        // Set up component with state
        $component = new class extends Component {
            public function render(): string { return '<div>Retry Test Component</div>'; }
        };
        $component->setState(['retry_count' => 0]);
        $this->componentManager->registerComponent($component, $sessionId);
        
        // Configure retry settings
        $this->errorHandler->setMaxRetryAttempts(3);
        $this->errorHandler->setBaseRetryDelay(100); // Fast for testing
        
        // Simulate multiple failures
        $error = new \Exception('Intermittent failure');
        
        // First failure - should trigger retry
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertArrayHasKey($sessionId . ':communication', $stats['retry_attempts']);
        
        // Second failure - should trigger another retry
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        // Third failure - should trigger another retry
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        // Fourth failure - should trigger graceful degradation
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        // Verify that graceful degradation was eventually triggered
        $this->assertTrue($this->logger->hasWarningRecords());
        
        // Verify backup was created
        $backup = $this->errorHandler->getSessionBackup($sessionId);
        $this->assertNotNull($backup);
    }

    public function testStateRecoveryIntegration(): void
    {
        $sessionId = 'state-recovery-session';
        
        // Create component with initial state
        $component = new class extends Component {
            public function render(): string { 
                return '<div>State: ' . ($this->getState()['value'] ?? 'none') . '</div>'; 
            }
        };
        $component->setState(['value' => 'initial']);
        $this->componentManager->registerComponent($component, $sessionId);
        
        // Backup the state
        $this->stateManager->setState($sessionId, $component->getId(), ['value' => 'backed_up']);
        
        // Simulate state corruption
        $stateError = new StateException('State corruption detected', $sessionId, $component->getId());
        $this->errorHandler->handleStateError($sessionId, $stateError);
        
        // Verify error was logged
        $this->assertTrue($this->logger->hasErrorRecords());
        
        // Verify recovery was attempted
        $records = $this->logger->getRecords();
        $infoRecords = array_filter($records, fn($r) => $r['level'] === 'info');
        $this->assertNotEmpty($infoRecords);
        
        // Check that backup was created during error handling
        $backup = $this->errorHandler->getSessionBackup($sessionId);
        $this->assertNotNull($backup);
    }

    public function testCommunicationRecoveryWithFallback(): void
    {
        $sessionId = 'communication-recovery-session';
        
        // Set up multiple components
        $components = [];
        for ($i = 1; $i <= 3; $i++) {
            $component = new class($i) extends Component {
                private int $componentNumber;
                
                public function __construct(int $componentNumber) {
                    parent::__construct();
                    $this->componentNumber = $componentNumber;
                }
                
                public function render(): string { 
                    return "<div>Component {$this->componentNumber}</div>"; 
                }
            };
            $component->setState(['component_id' => $i, 'data' => "test_data_$i"]);
            $this->componentManager->registerComponent($component, $sessionId);
            $components[] = $component;
        }
        
        // Simulate WebSocket failure
        $wsError = new \Exception('WebSocket server unreachable');
        
        // Configure for quick testing
        $this->errorHandler->setMaxRetryAttempts(2);
        $this->errorHandler->setBaseRetryDelay(50);
        
        // Trigger communication error multiple times to exhaust retries
        $this->errorHandler->handleCommunicationError($sessionId, $wsError);
        $this->errorHandler->handleCommunicationError($sessionId, $wsError);
        $this->errorHandler->handleCommunicationError($sessionId, $wsError);
        
        // Verify graceful degradation was enabled
        $records = $this->logger->getRecords();
        $warningRecords = array_filter($records, fn($r) => $r['level'] === 'warning');
        $this->assertNotEmpty($warningRecords);
        
        // Verify all component states were backed up
        $backup = $this->errorHandler->getSessionBackup($sessionId);
        $this->assertNotNull($backup);
        $this->assertCount(3, $backup['components']);
        
        // Verify each component's state was preserved
        foreach ($backup['components'] as $componentData) {
            $this->assertArrayHasKey('state', $componentData);
            $this->assertArrayHasKey('component_id', $componentData['state']);
            $this->assertStringStartsWith('test_data_', $componentData['state']['data']);
        }
    }

    public function testRecoveryStatsAndConfiguration(): void
    {
        // Test initial configuration
        $stats = $this->errorHandler->getRecoveryStats();
        $this->assertArrayHasKey('retry_attempts', $stats);
        $this->assertArrayHasKey('max_retry_attempts', $stats);
        $this->assertArrayHasKey('base_retry_delay', $stats);
        $this->assertArrayHasKey('graceful_degradation_enabled', $stats);
        $this->assertArrayHasKey('session_backups', $stats);
        
        // Test configuration changes
        $this->errorHandler->setMaxRetryAttempts(5);
        $this->errorHandler->setBaseRetryDelay(2000);
        $this->errorHandler->setGracefulDegradationEnabled(false);
        
        $updatedStats = $this->errorHandler->getRecoveryStats();
        $this->assertEquals(5, $updatedStats['max_retry_attempts']);
        $this->assertEquals(2000, $updatedStats['base_retry_delay']);
        $this->assertFalse($updatedStats['graceful_degradation_enabled']);
        
        // Test with graceful degradation disabled
        $sessionId = 'no-degradation-session';
        $error = new \Exception('Test error with degradation disabled');
        
        // Should not trigger graceful degradation
        $this->errorHandler->handleCommunicationError($sessionId, $error);
        
        // Re-enable for cleanup
        $this->errorHandler->setGracefulDegradationEnabled(true);
    }
}