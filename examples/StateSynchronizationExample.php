<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\WebSocketServer;
use Rephp\Core\WebSocketStateSynchronizer;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\StateManager;
use Rephp\Core\SyncMessage;

// Create the state management components
$stateManager = new StateManager();
$stateSynchronizer = new StateSynchronizer($stateManager);

// Create WebSocket server
$webSocketServer = new WebSocketServer();

// Create the integrated synchronizer
$synchronizer = new WebSocketStateSynchronizer($webSocketServer, $stateSynchronizer, $stateManager);

// Add some custom message handlers
$stateSynchronizer->registerMessageHandler('counter_increment', function ($sessionId, $clientId, $message) use ($stateManager) {
    $componentId = $message->getPayloadProperty('component_id', 'counter');
    $currentState = $stateManager->getState($sessionId, $componentId);
    $currentValue = $currentState['value'] ?? 0;
    
    // Increment counter
    $newState = ['value' => $currentValue + 1, 'last_updated' => time()];
    $stateManager->setState($sessionId, $componentId, $newState);
    
    echo "Counter incremented for session {$sessionId}: {$currentValue} -> {$newState['value']}\n";
});

$stateSynchronizer->registerMessageHandler('todo_add', function ($sessionId, $clientId, $message) use ($stateManager) {
    $componentId = $message->getPayloadProperty('component_id', 'todo_list');
    $todoText = $message->getPayloadProperty('todo_text', '');
    
    if (empty($todoText)) {
        return;
    }
    
    $currentState = $stateManager->getState($sessionId, $componentId);
    $todos = $currentState['todos'] ?? [];
    
    // Add new todo
    $newTodo = [
        'id' => uniqid(),
        'text' => $todoText,
        'completed' => false,
        'created_at' => time()
    ];
    
    $todos[] = $newTodo;
    $newState = ['todos' => $todos, 'count' => count($todos)];
    $stateManager->setState($sessionId, $componentId, $newState);
    
    echo "Todo added for session {$sessionId}: '{$todoText}'\n";
});

$stateSynchronizer->registerMessageHandler('todo_toggle', function ($sessionId, $clientId, $message) use ($stateManager) {
    $componentId = $message->getPayloadProperty('component_id', 'todo_list');
    $todoId = $message->getPayloadProperty('todo_id');
    
    if (!$todoId) {
        return;
    }
    
    $currentState = $stateManager->getState($sessionId, $componentId);
    $todos = $currentState['todos'] ?? [];
    
    // Toggle todo completion
    foreach ($todos as &$todo) {
        if ($todo['id'] === $todoId) {
            $todo['completed'] = !$todo['completed'];
            break;
        }
    }
    
    $newState = ['todos' => $todos, 'count' => count($todos)];
    $stateManager->setState($sessionId, $componentId, $newState);
    
    echo "Todo toggled for session {$sessionId}: {$todoId}\n";
});

// Start the server
echo "Starting WebSocket server with real-time state synchronization on localhost:8080\n";
echo "\nYou can test it with multiple browser tabs using this JavaScript:\n\n";

echo "// Connect to WebSocket\n";
echo "const ws = new WebSocket('ws://localhost:8080?session_id=demo_session');\n";
echo "ws.onmessage = (event) => {\n";
echo "    const data = JSON.parse(event.data);\n";
echo "    console.log('Received:', data);\n";
echo "};\n\n";

echo "// Increment counter (will sync across all clients)\n";
echo "ws.send(JSON.stringify({\n";
echo "    type: 'counter_increment',\n";
echo "    payload: { component_id: 'counter' }\n";
echo "}));\n\n";

echo "// Add todo item (will sync across all clients)\n";
echo "ws.send(JSON.stringify({\n";
echo "    type: 'todo_add',\n";
echo "    payload: {\n";
echo "        component_id: 'todo_list',\n";
echo "        todo_text: 'Learn ReactPHP WebSockets'\n";
echo "    }\n";
echo "}));\n\n";

echo "// Request full state sync\n";
echo "ws.send(JSON.stringify({\n";
echo "    type: 'request_sync',\n";
echo "    payload: {}\n";
echo "}));\n\n";

echo "Press Ctrl+C to stop the server.\n\n";

try {
    $synchronizer->start('127.0.0.1', 8080);
} catch (Exception $e) {
    echo "Server error: " . $e->getMessage() . "\n";
}