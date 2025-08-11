<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\WebSocketServer;
use Rephp\Core\AjaxFallbackServer;
use Rephp\Core\ConnectionFallbackManager;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\StateManager;

// Create the state management components
$stateManager = new StateManager();
$stateSynchronizer = new StateSynchronizer($stateManager);

// Create WebSocket server
$webSocketServer = new WebSocketServer();

// Create AJAX fallback server
$ajaxServer = new AjaxFallbackServer($stateSynchronizer, $stateManager);

// Create the fallback manager
$fallbackManager = new ConnectionFallbackManager(
    $webSocketServer,
    $ajaxServer,
    $stateSynchronizer,
    $stateManager
);

// Configure fallback behavior
$fallbackManager->configureFallback(3, 10); // 3 attempts, 10 second timeout

echo "Starting servers with automatic fallback capability...\n";
echo "WebSocket server will be on port 8080\n";
echo "AJAX fallback server will be on port 8081\n\n";

echo "You can test the fallback mechanism with these examples:\n\n";

echo "1. WebSocket Connection (primary):\n";
echo "   const ws = new WebSocket('ws://localhost:8080?session_id=test_session&client_id=client_1');\n";
echo "   ws.onmessage = (event) => console.log('WebSocket:', event.data);\n";
echo "   ws.send(JSON.stringify({type: 'ping', payload: {message: 'Hello WebSocket!'}}));\n\n";

echo "2. AJAX Fallback Connection:\n";
echo "   // Connect\n";
echo "   fetch('http://localhost:8081/ajax/connect?session_id=test_session&client_id=client_2', {\n";
echo "       method: 'GET',\n";
echo "       headers: {'X-Session-ID': 'test_session', 'X-Client-ID': 'client_2'}\n";
echo "   }).then(r => r.json()).then(console.log);\n\n";

echo "   // Send message\n";
echo "   fetch('http://localhost:8081/ajax/send?session_id=test_session&client_id=client_2', {\n";
echo "       method: 'POST',\n";
echo "       headers: {'Content-Type': 'application/json'},\n";
echo "       body: JSON.stringify({type: 'ping', payload: {message: 'Hello AJAX!'}})\n";
echo "   }).then(r => r.json()).then(console.log);\n\n";

echo "   // Poll for messages (short polling)\n";
echo "   fetch('http://localhost:8081/ajax/poll?session_id=test_session&client_id=client_2')\n";
echo "       .then(r => r.json()).then(console.log);\n\n";

echo "   // Long polling\n";
echo "   fetch('http://localhost:8081/ajax/poll?session_id=test_session&client_id=client_2&long_polling=true')\n";
echo "       .then(r => r.json()).then(console.log);\n\n";

echo "   // Health check\n";
echo "   fetch('http://localhost:8081/ajax/health').then(r => r.json()).then(console.log);\n\n";

echo "3. Automatic Fallback Test:\n";
echo "   - Connect via WebSocket first\n";
echo "   - Close WebSocket connection multiple times to trigger fallback\n";
echo "   - The system will suggest switching to AJAX after 3 failed attempts\n\n";

echo "Press Ctrl+C to stop the servers.\n\n";

// Add some test message handlers
$stateSynchronizer->registerMessageHandler('ping', function ($sessionId, $clientId, $message) {
    echo "Ping received from {$clientId} in session {$sessionId}\n";
    return new \Rephp\Core\SyncMessage('pong', [
        'message' => 'Pong from server!',
        'timestamp' => time(),
        'client_id' => $clientId
    ]);
});

try {
    // This would start both servers in a real implementation
    // For demonstration, we'll just show the configuration
    echo "Fallback manager configured and ready to start.\n";
    echo "In a real implementation, this would start both servers:\n";
    echo "- WebSocket server on localhost:8080\n";
    echo "- AJAX fallback server on localhost:8081\n";
    echo "- Automatic fallback detection enabled\n";
    echo "- Health checking every 30 seconds\n\n";
    
    $stats = $fallbackManager->getStats();
    echo "Current stats:\n";
    echo json_encode($stats, JSON_PRETTY_PRINT) . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}