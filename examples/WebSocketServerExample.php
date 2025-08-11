<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\WebSocketServer;
use Rephp\Core\WebSocketConnection;
use Rephp\Core\SyncMessage;

// Create WebSocket server
$server = new WebSocketServer();

// Handle new connections
$server->onConnect(function (WebSocketConnection $connection) {
    echo "New connection: {$connection->getClientId()} (Session: {$connection->getSessionId()})\n";
    
    // Send welcome message
    $welcomeMessage = new SyncMessage('welcome', [
        'message' => 'Welcome to the Reactive PHP Framework WebSocket server!',
        'client_id' => $connection->getClientId(),
        'session_id' => $connection->getSessionId()
    ]);
    
    $connection->send($welcomeMessage->toJson());
});

// Handle incoming messages
$server->onMessage(function (WebSocketConnection $connection, string $message) {
    echo "Message from {$connection->getClientId()}: $message\n";
    
    try {
        $syncMessage = SyncMessage::fromJson($message);
        
        switch ($syncMessage->getType()) {
            case 'ping':
                // Respond with pong
                $pongMessage = new SyncMessage('pong', [
                    'timestamp' => time(),
                    'original_message' => $syncMessage->getPayload()
                ]);
                $connection->send($pongMessage->toJson());
                break;
                
            case 'echo':
                // Echo the message back
                $echoMessage = new SyncMessage('echo_response', [
                    'original' => $syncMessage->getPayload(),
                    'timestamp' => time()
                ]);
                $connection->send($echoMessage->toJson());
                break;
                
            case 'broadcast':
                // Broadcast message to all connected clients
                $broadcastMessage = new SyncMessage('broadcast_message', [
                    'from' => $connection->getClientId(),
                    'message' => $syncMessage->getPayloadProperty('message', 'No message'),
                    'timestamp' => time()
                ]);
                $server->broadcast($broadcastMessage->toJson());
                break;
                
            default:
                // Unknown message type
                $errorMessage = new SyncMessage('error', [
                    'message' => 'Unknown message type: ' . $syncMessage->getType(),
                    'received_type' => $syncMessage->getType()
                ]);
                $connection->send($errorMessage->toJson());
                break;
        }
        
    } catch (Exception $e) {
        echo "Error processing message: " . $e->getMessage() . "\n";
        
        $errorMessage = new SyncMessage('error', [
            'message' => 'Invalid message format',
            'error' => $e->getMessage()
        ]);
        $connection->send($errorMessage->toJson());
    }
});

// Handle disconnections
$server->onDisconnect(function (WebSocketConnection $connection) {
    echo "Connection closed: {$connection->getClientId()} (Session: {$connection->getSessionId()})\n";
});

// Start server
echo "Starting WebSocket server on localhost:8080\n";
echo "You can test it with a WebSocket client or browser console:\n";
echo "  const ws = new WebSocket('ws://localhost:8080?session_id=test_session');\n";
echo "  ws.onmessage = (event) => console.log('Received:', event.data);\n";
echo "  ws.send(JSON.stringify({type: 'ping', payload: {message: 'Hello!'}}));\n";
echo "\nPress Ctrl+C to stop the server.\n\n";

try {
    $server->start('127.0.0.1', 8080);
} catch (Exception $e) {
    echo "Server error: " . $e->getMessage() . "\n";
}