<?php

declare(strict_types=1);

namespace Rephp\Core;

/**
 * Integration layer for connecting debug console with existing components
 */
class DebugIntegration
{
    private DebugConsole $debugConsole;
    private ComponentInspector $componentInspector;
    private PerformanceProfiler $profiler;
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private WebSocketServer $webSocketServer;

    public function __construct(
        DebugConsole $debugConsole,
        ComponentInspector $componentInspector,
        PerformanceProfiler $profiler,
        ComponentManager $componentManager,
        StateManager $stateManager,
        WebSocketServer $webSocketServer
    ) {
        $this->debugConsole = $debugConsole;
        $this->componentInspector = $componentInspector;
        $this->profiler = $profiler;
        $this->componentManager = $componentManager;
        $this->stateManager = $stateManager;
        $this->webSocketServer = $webSocketServer;
    }

    /**
     * Initialize debug integration
     */
    public function initialize(): void
    {
        $this->setupStateManagerIntegration();
        $this->setupComponentManagerIntegration();
        $this->setupWebSocketIntegration();
    }

    /**
     * Setup state manager integration for debug logging
     */
    private function setupStateManagerIntegration(): void
    {
        // Subscribe to state changes for logging
        $this->stateManager->subscribeToChanges('*', function($componentId, $oldState, $newState, $diff) {
            // Extract session ID from component if possible
            $component = $this->componentManager->getComponent($componentId);
            $sessionId = $component ? $component->getSessionId() : 'unknown';
            
            $this->debugConsole->logStateChange($sessionId, $componentId, $oldState, $newState);
            $this->debugConsole->logEvent('state_change', $sessionId, $componentId, [
                'changes' => count($diff['added']) + count($diff['modified']) + count($diff['removed']),
                'state_size' => strlen(json_encode($newState))
            ]);
        });
    }

    /**
     * Setup component manager integration for debug logging
     */
    private function setupComponentManagerIntegration(): void
    {
        // We'll need to modify ComponentManager to support hooks
        // For now, we'll create wrapper methods
    }

    /**
     * Setup WebSocket server integration for debug logging
     */
    private function setupWebSocketIntegration(): void
    {
        $this->webSocketServer->onConnect(function(WebSocketConnection $connection) {
            $this->debugConsole->logEvent('websocket_connect', $connection->getSessionId(), '', [
                'client_id' => $connection->getClientId(),
                'connection_time' => date('Y-m-d H:i:s')
            ]);
        });

        $this->webSocketServer->onDisconnect(function(WebSocketConnection $connection) {
            $this->debugConsole->logEvent('websocket_disconnect', $connection->getSessionId(), '', [
                'client_id' => $connection->getClientId(),
                'disconnect_time' => date('Y-m-d H:i:s')
            ]);
        });

        $this->webSocketServer->onMessage(function(WebSocketConnection $connection, string $message) {
            $this->debugConsole->logEvent('websocket_message', $connection->getSessionId(), '', [
                'client_id' => $connection->getClientId(),
                'message_size' => strlen($message),
                'message_preview' => substr($message, 0, 100)
            ]);
        });
    }

    /**
     * Wrap component creation with debug logging
     */
    public function createComponentWithDebug(string $className, string $sessionId, array $props = []): Component
    {
        $timerId = $this->profiler->startTimer('component_create', [
            'className' => $className,
            'sessionId' => $sessionId,
            'props_size' => strlen(json_encode($props))
        ]);

        try {
            $component = $this->componentManager->createAndRegister($className, $sessionId, $props);
            
            $this->debugConsole->logEvent('component_created', $sessionId, $component->getId(), [
                'class' => $className,
                'props' => $props
            ]);

            return $component;
        } finally {
            $this->profiler->stopTimer($timerId);
        }
    }

    /**
     * Wrap component rendering with debug logging and profiling
     */
    public function renderComponentWithDebug(Component $component): string
    {
        $sessionId = $component->getSessionId() ?? 'unknown';
        $componentId = $component->getId();

        return $this->profiler->profileComponentRender($component, function() use ($component, $sessionId, $componentId) {
            $this->debugConsole->logEvent('component_render_start', $sessionId, $componentId, [
                'class' => get_class($component),
                'state_size' => strlen(json_encode($component->getState()))
            ]);

            $html = $component->render();

            $this->debugConsole->logEvent('component_render_complete', $sessionId, $componentId, [
                'html_size' => strlen($html)
            ]);

            return $html;
        });
    }

    /**
     * Wrap event handling with debug logging
     */
    public function handleEventWithDebug(Component $component, string $event, array $data): void
    {
        $sessionId = $component->getSessionId() ?? 'unknown';
        $componentId = $component->getId();

        $timerId = $this->profiler->startTimer('event_handling', [
            'event' => $event,
            'componentId' => $componentId,
            'sessionId' => $sessionId,
            'data_size' => strlen(json_encode($data))
        ]);

        $this->debugConsole->logEvent('event_received', $sessionId, $componentId, [
            'event' => $event,
            'data' => $data
        ]);

        try {
            $component->handleEvent($event, $data);
            
            $this->debugConsole->logEvent('event_handled', $sessionId, $componentId, [
                'event' => $event,
                'success' => true
            ]);
        } catch (\Throwable $e) {
            $this->debugConsole->logEvent('event_error', $sessionId, $componentId, [
                'event' => $event,
                'error' => $e->getMessage(),
                'success' => false
            ]);
            throw $e;
        } finally {
            $this->profiler->stopTimer($timerId);
        }
    }

    /**
     * Wrap state operations with debug logging
     */
    public function setStateWithDebug(string $sessionId, string $componentId, array $state): void
    {
        $this->profiler->profileStateOperation('set', $sessionId, $componentId, function() use ($sessionId, $componentId, $state) {
            $this->stateManager->setState($sessionId, $componentId, $state);
        });
    }

    /**
     * Get debug data for a session
     */
    public function getSessionDebugData(string $sessionId): array
    {
        return [
            'component_tree' => $this->debugConsole->getComponentTree($sessionId),
            'events' => $this->debugConsole->getEventLog(['sessionId' => $sessionId]),
            'state_history' => $this->getSessionStateHistory($sessionId),
            'performance' => $this->getSessionPerformanceData($sessionId),
            'stats' => $this->debugConsole->getStats()
        ];
    }

    /**
     * Get state history for all components in a session
     */
    private function getSessionStateHistory(string $sessionId): array
    {
        $components = $this->componentManager->getSessionComponents($sessionId);
        $stateHistory = [];

        foreach ($components as $componentId => $component) {
            $stateHistory[$componentId] = $this->debugConsole->getStateHistory($sessionId, $componentId);
        }

        return $stateHistory;
    }

    /**
     * Get performance data for a session
     */
    private function getSessionPerformanceData(string $sessionId): array
    {
        $allMetrics = $this->debugConsole->getPerformanceMetrics();
        
        // Filter metrics for this session
        $sessionMetrics = array_filter($allMetrics, function($metric) use ($sessionId) {
            return isset($metric['context']['sessionId']) && 
                   $metric['context']['sessionId'] === $sessionId;
        });

        return array_values($sessionMetrics);
    }

    /**
     * Enable debug mode
     */
    public function enableDebug(): void
    {
        $this->debugConsole->setEnabled(true);
        $this->profiler->setEnabled(true);
        
        $this->debugConsole->logEvent('debug_enabled', 'system', '', [
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Disable debug mode
     */
    public function disableDebug(): void
    {
        $this->debugConsole->logEvent('debug_disabled', 'system', '', [
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        
        $this->debugConsole->setEnabled(false);
        $this->profiler->setEnabled(false);
    }

    /**
     * Check if debug mode is enabled
     */
    public function isDebugEnabled(): bool
    {
        return $this->debugConsole->isEnabled();
    }

    /**
     * Clear debug data for a session
     */
    public function clearSessionDebugData(string $sessionId): void
    {
        $this->debugConsole->clearSession($sessionId);
        $this->debugConsole->logEvent('debug_cleared', $sessionId, '', [
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Export debug data for a session
     */
    public function exportSessionDebugData(string $sessionId): string
    {
        return $this->debugConsole->exportData($sessionId);
    }

    /**
     * Get debug console instance
     */
    public function getDebugConsole(): DebugConsole
    {
        return $this->debugConsole;
    }

    /**
     * Get component inspector instance
     */
    public function getComponentInspector(): ComponentInspector
    {
        return $this->componentInspector;
    }

    /**
     * Get performance profiler instance
     */
    public function getPerformanceProfiler(): PerformanceProfiler
    {
        return $this->profiler;
    }

    /**
     * Monitor system resources
     */
    public function monitorSystemResources(): array
    {
        $this->profiler->takeMemorySnapshot('system_monitor');
        
        return [
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'memory_limit' => ini_get('memory_limit'),
            'active_connections' => count($this->webSocketServer->getActiveConnections()),
            'total_components' => count($this->componentManager->getAllComponents()),
            'debug_stats' => $this->debugConsole->getStats(),
            'profiler_stats' => $this->profiler->getStats()
        ];
    }
}