<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\DevelopmentServer;

/**
 * Example of using the Development Server programmatically
 */

echo "RePHP Development Server Example\n";
echo "================================\n\n";

// Create development server instance
$server = new DevelopmentServer(
    documentRoot: __DIR__, // Serve files from examples directory
    httpPort: 8080,
    wsPort: 8081
);

// Add additional watch paths
$server->addWatchPath(__DIR__ . '/../src');
$server->addWatchPath(__DIR__ . '/../templates');

// Set custom watch interval (check for changes every 0.5 seconds)
$server->setWatchInterval(0.5);

echo "Starting development server...\n";
echo "Open http://localhost:8080/dev-server-demo.html in your browser\n";
echo "Try editing the HTML file to see hot reload in action!\n";
echo "Press Ctrl+C to stop the server\n\n";

// Handle graceful shutdown
if (function_exists('pcntl_signal')) {
    pcntl_signal(SIGINT, function () use ($server) {
        echo "\nShutting down development server...\n";
        $server->stop();
        exit(0);
    });
}

try {
    // Start the server (this will block)
    $server->run();
} catch (Exception $e) {
    echo "Error starting development server: " . $e->getMessage() . "\n";
    exit(1);
}