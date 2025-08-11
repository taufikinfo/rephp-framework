<?php

/**
 * AJAX Endpoint for WebSocket Fallback
 * 
 * This file should be accessible at /rephp/ajax/ to handle AJAX fallback requests.
 */

require_once __DIR__ . '/vendor/autoload.php';

use Rephp\Core\AjaxController;
use Rephp\Services\AjaxFallbackService;
use Rephp\Core\StateManager;
use Rephp\Core\ComponentManager;
use Rephp\Core\EventHandler;

// Initialize services (this would typically be done through a DI container)
$stateManager = new StateManager();
$componentManager = new ComponentManager();
$eventHandler = new EventHandler($componentManager, $stateManager);
$ajaxService = new AjaxFallbackService($stateManager, $componentManager, $eventHandler);
$controller = new AjaxController($ajaxService);

// Route the request based on the path
$path = $_SERVER['PATH_INFO'] ?? $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($path, PHP_URL_PATH);

// Remove base path if present
$basePath = '/rephp/ajax';
if (strpos($path, $basePath) === 0) {
    $path = substr($path, strlen($basePath));
}

// Route to appropriate handler
switch ($path) {
    case '/poll':
        $controller->handlePoll();
        break;
        
    case '/send':
        $controller->handleSend();
        break;
        
    case '/status':
        $controller->handleStatus();
        break;
        
    default:
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => 'Endpoint not found',
            'timestamp' => time()
        ]);
        break;
}