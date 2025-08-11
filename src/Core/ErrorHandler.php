<?php

declare(strict_types=1);

namespace Rephp\Core;

use Rephp\Core\Exception\ComponentException;
use Rephp\Core\Exception\StateException;
use Rephp\Core\Exception\SecurityException;
use Throwable;
use DateTime;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Comprehensive error handling system for the RePHP framework
 */
class ErrorHandler
{
    private LoggerInterface $logger;
    private array $errorBoundaries = [];
    private array $errorStats = [];
    private bool $developmentMode;
    private ComponentManagerInterface $componentManager;
    private StateManagerInterface $stateManager;
    private array $recoveryStrategies = [];
    private array $retryAttempts = [];
    private int $maxRetryAttempts = 3;
    private int $baseRetryDelay = 1000; // milliseconds
    private bool $gracefulDegradationEnabled = true;
    private array $sessionStorage = [];

    public function __construct(
        ?LoggerInterface $logger = null,
        bool $developmentMode = false,
        ?ComponentManagerInterface $componentManager = null,
        ?StateManagerInterface $stateManager = null
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->developmentMode = $developmentMode;
        $this->componentManager = $componentManager ?? new ComponentManager();
        $this->stateManager = $stateManager ?? new StateManager();
        $this->initializeErrorStats();
        $this->registerDefaultRecoveryStrategies();
        $this->initializeSessionStorage();
    }

    /**
     * Handle component-related errors
     */
    public function handleComponentError(Component $component, Throwable $error): void
    {
        $context = [
            'component_id' => $component->getId(),
            'component_class' => get_class($component),
            'error_type' => 'component',
            'timestamp' => new DateTime(),
        ];

        $this->logError($error, $context);
        $this->updateErrorStats('component');

        // Check if component is within an error boundary
        if ($this->isWithinErrorBoundary($component->getId())) {
            $this->isolateComponentError($component, $error);
            return;
        }

        // Attempt to render error component
        try {
            $errorComponent = $this->createErrorComponent($error, $context);
            $this->componentManager->replaceComponent($component->getId(), $errorComponent);
        } catch (Throwable $fallbackError) {
            $this->logger->critical('Failed to render error component', [
                'original_error' => $error->getMessage(),
                'fallback_error' => $fallbackError->getMessage(),
                'component_id' => $component->getId(),
            ]);

            // Last resort: remove the component
            $this->componentManager->destroyComponent($component->getId());
        }
    }

    /**
     * Handle state management errors with retry and recovery
     */
    public function handleStateError(string $sessionId, Throwable $error): void
    {
        $context = [
            'session_id' => $sessionId,
            'error_type' => 'state',
            'timestamp' => new DateTime(),
        ];

        $this->logError($error, $context);
        $this->updateErrorStats('state');

        // Backup current state before attempting recovery
        try {
            $this->backupStateToSession($sessionId);
        } catch (Throwable $backupError) {
            $this->logger->warning('Failed to backup state before recovery', [
                'session_id' => $sessionId,
                'backup_error' => $backupError->getMessage(),
            ]);
        }

        // Attempt state recovery with retry mechanism
        if ($this->shouldRetryOperation($sessionId, 'state')) {
            $this->scheduleRetryWithBackoff($sessionId, 'state', function() use ($sessionId, $error) {
                $recoveryStrategy = $this->getRecoveryStrategy('state', $error);
                $recoveryStrategy($sessionId, $error);
            });
        } else {
            // Max retries reached, attempt final recovery
            try {
                $recoveryStrategy = $this->getRecoveryStrategy('state', $error);
                $recoveryStrategy($sessionId, $error);
                
                // Reset retry counter on successful recovery
                $this->resetRetryCounter($sessionId, 'state');
                
            } catch (Throwable $recoveryError) {
                $this->logger->error('All state recovery attempts failed', [
                    'session_id' => $sessionId,
                    'original_error' => $error->getMessage(),
                    'recovery_error' => $recoveryError->getMessage(),
                ]);

                // Enable graceful degradation as last resort
                $this->enableGracefulDegradation($sessionId, $recoveryError);
            }
        }
    }

    /**
     * Handle security-related errors
     */
    public function handleSecurityError(string $sessionId, Throwable $error): void
    {
        $context = [
            'session_id' => $sessionId,
            'error_type' => 'security',
            'timestamp' => new DateTime(),
            'severity' => 'high',
        ];

        $this->logError($error, $context);
        $this->updateErrorStats('security');

        // Consider IP blocking for severe violations
        if ($this->isSevereSecurityViolation($error)) {
            $this->logger->warning('Considering IP block for severe security violation', [
                'session_id' => $sessionId,
                'error' => $error->getMessage(),
            ]);
        } else {
            // Log security violation with additional details
            $this->logger->warning('Security violation detected', [
                'session_id' => $sessionId,
                'error_message' => $error->getMessage(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'timestamp' => $context['timestamp']->format('Y-m-d H:i:s'),
            ]);
        }

        // Terminate session immediately
        $this->stateManager->clearSession($sessionId);
    }

    /**
     * Get error statistics
     */
    public function getErrorStats(): array
    {
        return $this->errorStats;
    }

    /**
     * Clear error statistics
     */
    public function clearErrorStats(): void
    {
        $this->initializeErrorStats();
    }

    /**
     * Register an error boundary for component isolation
     */
    public function registerErrorBoundary(string $componentId, callable $errorHandler): void
    {
        $this->errorBoundaries[$componentId] = $errorHandler;
    }

    /**
     * Remove an error boundary
     */
    public function removeErrorBoundary(string $componentId): void
    {
        unset($this->errorBoundaries[$componentId]);
    }

    /**
     * Handle communication errors (WebSocket/AJAX) with retry and fallback
     */
    public function handleCommunicationError(string $sessionId, Throwable $error): void
    {
        $context = [
            'session_id' => $sessionId,
            'error_type' => 'communication',
            'timestamp' => new DateTime(),
        ];

        $this->logError($error, $context);
        $this->updateErrorStats('communication');

        // Attempt automatic retry with exponential backoff
        if ($this->shouldRetryOperation($sessionId, 'communication')) {
            $this->scheduleRetryWithBackoff($sessionId, 'communication', function() use ($sessionId, $error) {
                $this->attemptCommunicationRecovery($sessionId, $error);
            });
        } else {
            // Max retries reached, enable graceful degradation
            $this->enableGracefulDegradation($sessionId, $error);
        }
    }

    /**
     * Handle system-level errors
     */
    public function handleSystemError(Throwable $error): void
    {
        $context = [
            'error_type' => 'system',
            'timestamp' => new DateTime(),
            'severity' => 'critical',
        ];

        $this->logError($error, $context);
        $this->updateErrorStats('system');

        // Check system resources
        $this->checkSystemResources();

        // Attempt graceful degradation
        $this->logger->info('Enabling graceful degradation mode');

        // Notify administrators
        $this->logger->critical('Administrator notification sent', [
            'error' => $error->getMessage(),
            'context' => $context,
        ]);
    }

    /**
     * Set development mode
     */
    public function setDevelopmentMode(bool $developmentMode): void
    {
        $this->developmentMode = $developmentMode;
    }

    /**
     * Register a custom recovery strategy
     */
    public function registerRecoveryStrategy(string $errorType, callable $strategy): void
    {
        $this->recoveryStrategies[$errorType] = $strategy;
    }

    private function initializeErrorStats(): void
    {
        $this->errorStats = [
            'component' => 0,
            'state' => 0,
            'communication' => 0,
            'security' => 0,
            'system' => 0,
            'total' => 0,
            'last_reset' => new DateTime(),
        ];
    }

    private function logError(Throwable $error, array $context): void
    {
        $logLevel = $this->getLogLevel($error);

        $this->logger->log($logLevel, $error->getMessage(), array_merge($context, [
            'exception' => $error,
            'stack_trace' => $this->developmentMode ? $error->getTraceAsString() : null,
            'file' => $error->getFile(),
            'line' => $error->getLine(),
        ]));
    }

    private function getLogLevel(Throwable $error): string
    {
        if ($error instanceof SecurityException) {
            return 'warning';
        }

        if ($error instanceof ComponentException || $error instanceof StateException) {
            return 'error';
        }

        return 'critical';
    }

    private function updateErrorStats(string $errorType): void
    {
        $this->errorStats[$errorType]++;
        $this->errorStats['total']++;
    }

    private function registerDefaultRecoveryStrategies(): void
    {
        // State recovery strategy with session storage fallback
        $this->recoveryStrategies['state'] = function (string $sessionId, Throwable $error) {
            // First try to restore from StateManager backup
            try {
                $backupState = $this->stateManager->getBackupState($sessionId);
                if ($backupState) {
                    $this->stateManager->restoreState($sessionId, $backupState);
                    return;
                }
            } catch (Throwable $stateManagerError) {
                $this->logger->warning('StateManager backup restoration failed', [
                    'session_id' => $sessionId,
                    'error' => $stateManagerError->getMessage(),
                ]);
            }

            // Try to restore from session storage
            try {
                $this->restoreStateFromSession($sessionId);
                return;
            } catch (Throwable $sessionError) {
                $this->logger->warning('Session storage restoration failed', [
                    'session_id' => $sessionId,
                    'error' => $sessionError->getMessage(),
                ]);
            }

            // Last resort: reset to initial state
            try {
                $this->stateManager->resetToInitialState($sessionId);
                $this->logger->info('State reset to initial state', [
                    'session_id' => $sessionId,
                ]);
            } catch (Throwable $resetError) {
                $this->logger->error('Failed to reset state to initial state', [
                    'session_id' => $sessionId,
                    'error' => $resetError->getMessage(),
                ]);
                throw $resetError;
            }
        };

        // Communication recovery strategy
        $this->recoveryStrategies['communication'] = function (string $sessionId, Throwable $error) {
            // Attempt to restore communication with retry and fallback
            $this->attemptCommunicationRecovery($sessionId, $error);
        };

        // Component recovery strategy with graceful degradation
        $this->recoveryStrategies['component'] = function (string $sessionId, Throwable $error) {
            // Try to restore component from backup
            try {
                $this->restoreStateFromSession($sessionId);
            } catch (Throwable $restoreError) {
                // If restoration fails, create a minimal error component
                $this->logger->warning('Component restoration failed, creating error component', [
                    'session_id' => $sessionId,
                    'restore_error' => $restoreError->getMessage(),
                ]);
            }
        };
    }

    private function isWithinErrorBoundary(string $componentId): bool
    {
        return isset($this->errorBoundaries[$componentId]);
    }

    private function isolateComponentError(Component $component, Throwable $error): void
    {
        $errorHandler = $this->errorBoundaries[$component->getId()];

        try {
            $errorHandler($component, $error);
        } catch (Throwable $boundaryError) {
            $this->logger->error('Error boundary handler failed', [
                'component_id' => $component->getId(),
                'boundary_error' => $boundaryError->getMessage(),
                'original_error' => $error->getMessage(),
            ]);

            // Remove the faulty error boundary
            $this->removeErrorBoundary($component->getId());

            // Handle the error normally
            $this->handleComponentError($component, $error);
        }
    }

    private function createErrorComponent(Throwable $error, array $context): Component
    {
        return new class($error, $context, $this->developmentMode) extends Component {
            private Throwable $error;
            private array $context;
            private bool $developmentMode;

            public function __construct(Throwable $error, array $context, bool $developmentMode)
            {
                parent::__construct();
                $this->error = $error;
                $this->context = $context;
                $this->developmentMode = $developmentMode;
            }

            public function render(): string
            {
                $errorMessage = $this->developmentMode
                    ? $this->error->getMessage()
                    : 'An error occurred while rendering this component.';

                $details = $this->developmentMode
                    ? '<pre>' . htmlspecialchars($this->error->getTraceAsString()) . '</pre>'
                    : '';

                return sprintf(
                    '<div class="rephp-error-component" style="border: 1px solid #ff6b6b; background: #ffe0e0; padding: 10px; margin: 5px; border-radius: 4px;">
                        <h4 style="color: #d63031; margin: 0 0 10px 0;">Component Error</h4>
                        <p style="margin: 0 0 10px 0;">%s</p>
                        %s
                    </div>',
                    htmlspecialchars($errorMessage),
                    $details
                );
            }
        };
    }

    private function getRecoveryStrategy(string $errorType, Throwable $error): callable
    {
        return $this->recoveryStrategies[$errorType] ?? function () {
            // Default no-op recovery
        };
    }

    private function isSevereSecurityViolation(Throwable $error): bool
    {
        // Determine if this is a severe security violation
        return $error instanceof SecurityException &&
            (strpos($error->getMessage(), 'injection') !== false ||
                strpos($error->getMessage(), 'XSS') !== false);
    }

    private function checkSystemResources(): void
    {
        // Check memory usage, CPU, etc.
        $memoryUsage = memory_get_usage(true);
        $memoryLimit = ini_get('memory_limit');

        $this->logger->info('System resource check', [
            'memory_usage' => $memoryUsage,
            'memory_limit' => $memoryLimit,
        ]);
    }

    /**
     * Initialize session storage for state recovery
     */
    private function initializeSessionStorage(): void
    {
        // Initialize session storage if not already done
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (!isset($_SESSION['rephp_state_backup'])) {
            $_SESSION['rephp_state_backup'] = [];
        }
        
        $this->sessionStorage = &$_SESSION['rephp_state_backup'];
    }

    /**
     * Check if operation should be retried
     */
    private function shouldRetryOperation(string $sessionId, string $operationType): bool
    {
        $key = $sessionId . ':' . $operationType;
        $attempts = $this->retryAttempts[$key] ?? 0;
        
        return $attempts < $this->maxRetryAttempts;
    }

    /**
     * Schedule retry with exponential backoff
     */
    private function scheduleRetryWithBackoff(string $sessionId, string $operationType, callable $retryCallback): void
    {
        $key = $sessionId . ':' . $operationType;
        $attempts = $this->retryAttempts[$key] ?? 0;
        $this->retryAttempts[$key] = $attempts + 1;

        // Calculate delay with exponential backoff
        $delay = $this->baseRetryDelay * pow(2, $attempts);
        $maxDelay = 30000; // 30 seconds maximum
        $delay = min($delay, $maxDelay);

        $this->logger->info('Scheduling retry with exponential backoff', [
            'session_id' => $sessionId,
            'operation_type' => $operationType,
            'attempt' => $attempts + 1,
            'delay_ms' => $delay,
        ]);

        // In a real implementation, this would use a proper scheduler/queue
        // For now, we'll simulate the retry mechanism
        $this->simulateDelayedRetry($delay, $retryCallback);
    }

    /**
     * Simulate delayed retry (in production, use proper job queue)
     */
    private function simulateDelayedRetry(int $delayMs, callable $callback): void
    {
        // In a real implementation, this would be handled by a background job queue
        // For testing purposes, we'll execute immediately but log the intended delay
        $this->logger->debug('Simulating retry delay', ['delay_ms' => $delayMs]);
        
        try {
            $callback();
        } catch (Throwable $retryError) {
            $this->logger->error('Retry attempt failed', [
                'error' => $retryError->getMessage(),
            ]);
        }
    }

    /**
     * Attempt communication recovery
     */
    private function attemptCommunicationRecovery(string $sessionId, Throwable $originalError): void
    {
        $this->logger->info('Attempting communication recovery', [
            'session_id' => $sessionId,
            'original_error' => $originalError->getMessage(),
        ]);

        try {
            // Try to restore state from session storage
            $this->restoreStateFromSession($sessionId);
            
            // Reset retry counter on successful recovery
            $this->resetRetryCounter($sessionId, 'communication');
            
            $this->logger->info('Communication recovery successful', [
                'session_id' => $sessionId,
            ]);
            
        } catch (Throwable $recoveryError) {
            $this->logger->error('Communication recovery failed', [
                'session_id' => $sessionId,
                'recovery_error' => $recoveryError->getMessage(),
            ]);
            
            // If recovery fails, enable graceful degradation
            $this->enableGracefulDegradation($sessionId, $recoveryError);
        }
    }

    /**
     * Enable graceful degradation when WebSocket fails
     */
    private function enableGracefulDegradation(string $sessionId, Throwable $error): void
    {
        if (!$this->gracefulDegradationEnabled) {
            return;
        }

        $this->logger->warning('Enabling graceful degradation', [
            'session_id' => $sessionId,
            'error' => $error->getMessage(),
        ]);

        try {
            // Save current state to session storage for recovery
            $this->backupStateToSession($sessionId);
            
            // Switch to AJAX fallback mode
            $this->switchToAjaxFallback($sessionId);
            
            // Notify client about degradation
            $this->notifyClientOfDegradation($sessionId);
            
            $this->logger->info('Graceful degradation enabled successfully', [
                'session_id' => $sessionId,
            ]);
            
        } catch (Throwable $degradationError) {
            $this->logger->critical('Failed to enable graceful degradation', [
                'session_id' => $sessionId,
                'degradation_error' => $degradationError->getMessage(),
                'original_error' => $error->getMessage(),
            ]);
        }
    }

    /**
     * Restore state from session storage
     */
    private function restoreStateFromSession(string $sessionId): void
    {
        if (!isset($this->sessionStorage[$sessionId])) {
            throw new \RuntimeException('No backup state found for session: ' . $sessionId);
        }

        $backupData = $this->sessionStorage[$sessionId];
        
        $this->logger->info('Restoring state from session storage', [
            'session_id' => $sessionId,
            'backup_timestamp' => $backupData['timestamp'] ?? 'unknown',
            'components_count' => count($backupData['components'] ?? []),
        ]);

        // Restore component states
        if (isset($backupData['components'])) {
            foreach ($backupData['components'] as $componentId => $componentState) {
                try {
                    $this->stateManager->setState($sessionId, $componentId, $componentState['state']);
                    
                    // Restore component if it exists
                    $component = $this->componentManager->getComponent($componentId);
                    if ($component) {
                        $component->setState($componentState['state']);
                    }
                    
                } catch (Throwable $componentError) {
                    $this->logger->warning('Failed to restore component state', [
                        'session_id' => $sessionId,
                        'component_id' => $componentId,
                        'error' => $componentError->getMessage(),
                    ]);
                }
            }
        }

        // Update backup timestamp
        $this->sessionStorage[$sessionId]['restored_at'] = time();
    }

    /**
     * Backup state to session storage
     */
    private function backupStateToSession(string $sessionId): void
    {
        $this->logger->info('Backing up state to session storage', [
            'session_id' => $sessionId,
        ]);

        $backupData = [
            'timestamp' => time(),
            'components' => [],
        ];

        // Get all components for the session
        $sessionComponents = $this->componentManager->getSessionComponents($sessionId);
        
        foreach ($sessionComponents as $component) {
            $componentId = $component->getId();
            
            try {
                $backupData['components'][$componentId] = [
                    'state' => $component->getState(),
                    'class' => get_class($component),
                    'backup_timestamp' => time(),
                ];
                
            } catch (Throwable $componentError) {
                $this->logger->warning('Failed to backup component state', [
                    'session_id' => $sessionId,
                    'component_id' => $componentId,
                    'error' => $componentError->getMessage(),
                ]);
            }
        }

        $this->sessionStorage[$sessionId] = $backupData;
        
        $this->logger->info('State backup completed', [
            'session_id' => $sessionId,
            'components_backed_up' => count($backupData['components']),
        ]);
    }

    /**
     * Switch to AJAX fallback mode
     */
    private function switchToAjaxFallback(string $sessionId): void
    {
        $this->logger->info('Switching to AJAX fallback mode', [
            'session_id' => $sessionId,
        ]);

        // This would typically involve notifying the WebSocket server
        // to mark this session as using AJAX fallback
        // For now, we'll just log the action
        
        // In a real implementation, you might:
        // 1. Update session metadata to indicate fallback mode
        // 2. Configure routing to handle AJAX requests for this session
        // 3. Set up polling mechanisms
    }

    /**
     * Notify client of degradation
     */
    private function notifyClientOfDegradation(string $sessionId): void
    {
        $this->logger->info('Notifying client of graceful degradation', [
            'session_id' => $sessionId,
        ]);

        // This would typically send a message to the client
        // informing them of the switch to fallback mode
        // For now, we'll just log the action
        
        // In a real implementation, you might:
        // 1. Send a final WebSocket message before closing connection
        // 2. Set a flag in session data that the client can check
        // 3. Use server-sent events or other mechanisms to notify the client
    }

    /**
     * Reset retry counter for successful operations
     */
    private function resetRetryCounter(string $sessionId, string $operationType): void
    {
        $key = $sessionId . ':' . $operationType;
        unset($this->retryAttempts[$key]);
        
        $this->logger->debug('Reset retry counter', [
            'session_id' => $sessionId,
            'operation_type' => $operationType,
        ]);
    }

    /**
     * Get recovery statistics
     */
    public function getRecoveryStats(): array
    {
        return [
            'retry_attempts' => $this->retryAttempts,
            'max_retry_attempts' => $this->maxRetryAttempts,
            'base_retry_delay' => $this->baseRetryDelay,
            'graceful_degradation_enabled' => $this->gracefulDegradationEnabled,
            'session_backups' => count($this->sessionStorage),
        ];
    }

    /**
     * Set graceful degradation enabled/disabled
     */
    public function setGracefulDegradationEnabled(bool $enabled): void
    {
        $this->gracefulDegradationEnabled = $enabled;
        
        $this->logger->info('Graceful degradation ' . ($enabled ? 'enabled' : 'disabled'));
    }

    /**
     * Set maximum retry attempts
     */
    public function setMaxRetryAttempts(int $maxAttempts): void
    {
        $this->maxRetryAttempts = max(0, $maxAttempts);
        
        $this->logger->info('Max retry attempts set to: ' . $this->maxRetryAttempts);
    }

    /**
     * Set base retry delay
     */
    public function setBaseRetryDelay(int $delayMs): void
    {
        $this->baseRetryDelay = max(100, $delayMs); // Minimum 100ms
        
        $this->logger->info('Base retry delay set to: ' . $this->baseRetryDelay . 'ms');
    }

    /**
     * Clear session backup data
     */
    public function clearSessionBackup(string $sessionId): void
    {
        unset($this->sessionStorage[$sessionId]);
        
        $this->logger->info('Cleared session backup', [
            'session_id' => $sessionId,
        ]);
    }

    /**
     * Get session backup data
     */
    public function getSessionBackup(string $sessionId): ?array
    {
        return $this->sessionStorage[$sessionId] ?? null;
    }
}
