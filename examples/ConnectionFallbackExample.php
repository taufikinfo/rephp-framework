<?php

/**
 * Connection Management and Fallback Example
 * 
 * This example demonstrates how the reactive PHP framework handles
 * WebSocket connection failures and automatically falls back to AJAX polling.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\Component;
use Rephp\Services\AjaxFallbackService;
use Rephp\Core\AjaxController;
use Rephp\Core\StateManager;
use Rephp\Core\ComponentManager;
use Rephp\Core\EventHandler;

/**
 * Example component that demonstrates connection status
 */
class ConnectionStatusComponent extends Component
{
    protected array $state = [
        'connection_status' => 'unknown',
        'message_count' => 0,
        'last_message' => '',
        'fallback_active' => false
    ];
    
    public function render(): string
    {
        $statusClass = match($this->state['connection_status']) {
            'connected' => 'status-connected',
            'reconnecting' => 'status-reconnecting',
            'fallback' => 'status-fallback',
            default => 'status-disconnected'
        };
        
        $statusText = match($this->state['connection_status']) {
            'connected' => 'Connected via WebSocket',
            'reconnecting' => 'Reconnecting...',
            'fallback' => 'Connected via AJAX Fallback',
            default => 'Disconnected'
        };
        
        return <<<HTML
        <div class="connection-demo" data-component-id="{$this->getId()}">
            <h2>Connection Management Demo</h2>
            
            <div class="connection-status {$statusClass}">
                <div class="status-indicator"></div>
                <span class="status-text">{$statusText}</span>
            </div>
            
            <div class="connection-info">
                <p><strong>Messages Received:</strong> {$this->state['message_count']}</p>
                <p><strong>Last Message:</strong> {$this->state['last_message']}</p>
                <p><strong>Fallback Mode:</strong> {$this->getBooleanText($this->state['fallback_active'])}</p>
            </div>
            
            <div class="controls">
                <button rephp-click="sendTestMessage" class="btn btn-primary">
                    Send Test Message
                </button>
                <button rephp-click="simulateDisconnection" class="btn btn-warning">
                    Simulate Disconnection
                </button>
                <button rephp-click="forceReconnect" class="btn btn-success">
                    Force Reconnect
                </button>
            </div>
            
            <div class="message-log">
                <h3>Connection Events Log</h3>
                <div id="event-log" class="log-container">
                    <!-- Events will be logged here -->
                </div>
            </div>
            
            <style>
                .connection-demo {
                    max-width: 600px;
                    margin: 20px auto;
                    padding: 20px;
                    border: 1px solid #ddd;
                    border-radius: 8px;
                    font-family: Arial, sans-serif;
                }
                
                .connection-status {
                    display: flex;
                    align-items: center;
                    padding: 15px;
                    border-radius: 5px;
                    margin-bottom: 20px;
                }
                
                .status-indicator {
                    width: 12px;
                    height: 12px;
                    border-radius: 50%;
                    margin-right: 10px;
                }
                
                .status-connected {
                    background-color: #d4edda;
                    border: 1px solid #c3e6cb;
                    color: #155724;
                }
                
                .status-connected .status-indicator {
                    background-color: #28a745;
                }
                
                .status-reconnecting {
                    background-color: #fff3cd;
                    border: 1px solid #ffeaa7;
                    color: #856404;
                }
                
                .status-reconnecting .status-indicator {
                    background-color: #ffc107;
                    animation: pulse 1s infinite;
                }
                
                .status-fallback {
                    background-color: #d1ecf1;
                    border: 1px solid #bee5eb;
                    color: #0c5460;
                }
                
                .status-fallback .status-indicator {
                    background-color: #17a2b8;
                }
                
                .status-disconnected {
                    background-color: #f8d7da;
                    border: 1px solid #f5c6cb;
                    color: #721c24;
                }
                
                .status-disconnected .status-indicator {
                    background-color: #dc3545;
                }
                
                @keyframes pulse {
                    0% { opacity: 1; }
                    50% { opacity: 0.5; }
                    100% { opacity: 1; }
                }
                
                .connection-info {
                    background-color: #f8f9fa;
                    padding: 15px;
                    border-radius: 5px;
                    margin-bottom: 20px;
                }
                
                .controls {
                    margin-bottom: 20px;
                }
                
                .btn {
                    padding: 8px 16px;
                    margin-right: 10px;
                    border: none;
                    border-radius: 4px;
                    cursor: pointer;
                    font-size: 14px;
                }
                
                .btn-primary {
                    background-color: #007bff;
                    color: white;
                }
                
                .btn-warning {
                    background-color: #ffc107;
                    color: #212529;
                }
                
                .btn-success {
                    background-color: #28a745;
                    color: white;
                }
                
                .btn:hover {
                    opacity: 0.8;
                }
                
                .log-container {
                    max-height: 200px;
                    overflow-y: auto;
                    background-color: #f8f9fa;
                    border: 1px solid #dee2e6;
                    border-radius: 4px;
                    padding: 10px;
                    font-family: monospace;
                    font-size: 12px;
                }
            </style>
        </div>
        HTML;
    }
    
    public function sendTestMessage(): void
    {
        $this->state['message_count']++;
        $this->state['last_message'] = 'Test message sent at ' . date('H:i:s');
        
        // Log the event
        $this->logEvent('Test message sent');
    }
    
    public function simulateDisconnection(): void
    {
        $this->state['connection_status'] = 'reconnecting';
        $this->logEvent('Simulating connection loss...');
        
        // In a real scenario, this would trigger the client-side disconnection
        // For demo purposes, we'll simulate the fallback activation
        $this->activateFallback();
    }
    
    public function forceReconnect(): void
    {
        $this->state['connection_status'] = 'connected';
        $this->state['fallback_active'] = false;
        $this->logEvent('Forced reconnection successful');
    }
    
    public function updateConnectionStatus(string $status, bool $fallbackActive = false): void
    {
        $this->state['connection_status'] = $status;
        $this->state['fallback_active'] = $fallbackActive;
        
        $this->logEvent("Connection status changed to: {$status}" . 
                       ($fallbackActive ? ' (fallback mode)' : ''));
    }
    
    private function activateFallback(): void
    {
        $this->state['connection_status'] = 'fallback';
        $this->state['fallback_active'] = true;
        $this->logEvent('AJAX fallback activated');
    }
    
    private function logEvent(string $message): void
    {
        // In a real implementation, this would add to a log array
        // and update the DOM via JavaScript
        error_log("[ConnectionDemo] {$message}");
    }
    
    private function getBooleanText(bool $value): string
    {
        return $value ? 'Yes' : 'No';
    }
}

// Example usage and setup
if (php_sapi_name() === 'cli') {
    echo "Connection Management and Fallback Example\n";
    echo "=========================================\n\n";
    
    // Initialize services
    $stateManager = new StateManager();
    $componentManager = new ComponentManager();
    $eventHandler = new EventHandler($componentManager, $stateManager);
    $ajaxService = new AjaxFallbackService($stateManager, $componentManager, $eventHandler);
    
    // Create example component
    $component = new ConnectionStatusComponent();
    $componentManager->registerComponent($component);
    
    echo "Component created with ID: " . $component->getId() . "\n";
    echo "Initial render:\n";
    echo $component->render() . "\n\n";
    
    // Simulate some connection events
    echo "Simulating connection events...\n";
    
    $component->updateConnectionStatus('connected');
    echo "Status: Connected\n";
    
    $component->sendTestMessage();
    echo "Test message sent\n";
    
    $component->simulateDisconnection();
    echo "Status: Fallback mode activated\n";
    
    $component->forceReconnect();
    echo "Status: Reconnected\n";
    
    echo "\nFinal component state:\n";
    print_r($component->getState());
    
} else {
    // Web interface
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Connection Management Demo</title>
    </head>
    <body>
        <?php
        // Initialize services
        $stateManager = new StateManager();
        $componentManager = new ComponentManager();
        $eventHandler = new EventHandler($componentManager, $stateManager);
        
        // Create and render component
        $component = new ConnectionStatusComponent();
        $componentManager->registerComponent($component);
        
        echo $component->render();
        ?>
        
        <script>
            // Initialize the RephpClient with connection management
            const client = new RephpClient({
                wsUrl: 'ws://localhost:8080',
                ajaxUrl: '/rephp/ajax',
                debug: true,
                showConnectionStatus: true,
                reconnectAttempts: 3,
                reconnectDelay: 1000,
                maxReconnectDelay: 10000
            });
            
            // Log connection events
            const logContainer = document.getElementById('event-log');
            
            function logEvent(message) {
                const timestamp = new Date().toLocaleTimeString();
                const logEntry = document.createElement('div');
                logEntry.textContent = `[${timestamp}] ${message}`;
                logContainer.appendChild(logEntry);
                logContainer.scrollTop = logContainer.scrollHeight;
            }
            
            // Listen for connection events
            client.on('onConnect', () => {
                logEvent('WebSocket connected');
            });
            
            client.on('onDisconnect', () => {
                logEvent('WebSocket disconnected');
            });
            
            client.on('onError', (error) => {
                logEvent('Connection error: ' + error.message);
            });
            
            client.on('onStatusChange', (data) => {
                logEvent(`Status changed: ${data.oldStatus} → ${data.newStatus}`);
            });
            
            // Listen for custom events
            document.addEventListener('rephp:dom-event', (event) => {
                logEvent('DOM event captured: ' + event.detail.message.payload.handler);
            });
            
            document.addEventListener('rephp:server-error', (event) => {
                logEvent('Server error: ' + event.detail.message);
            });
            
            // Add connection testing buttons
            document.addEventListener('DOMContentLoaded', () => {
                const controls = document.querySelector('.controls');
                
                const testConnectionBtn = document.createElement('button');
                testConnectionBtn.textContent = 'Test Connection';
                testConnectionBtn.className = 'btn btn-info';
                testConnectionBtn.onclick = () => {
                    client.testConnection()
                        .then(() => logEvent('Connection test: PASSED'))
                        .catch(() => logEvent('Connection test: FAILED'));
                };
                
                const getStatusBtn = document.createElement('button');
                getStatusBtn.textContent = 'Get Status';
                getStatusBtn.className = 'btn btn-secondary';
                getStatusBtn.onclick = () => {
                    const status = client.getConnectionStatus();
                    logEvent(`Status: ${JSON.stringify(status)}`);
                };
                
                controls.appendChild(testConnectionBtn);
                controls.appendChild(getStatusBtn);
            });
        </script>
    </body>
    </html>
    <?php
}
?>