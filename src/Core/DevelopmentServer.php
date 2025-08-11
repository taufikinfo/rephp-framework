<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Socket\SocketServer;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Promise\Promise;
use React\Stream\WritableResourceStream;
use Psr\Http\Message\ServerRequestInterface;
use SplFileInfo;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;

/**
 * Development server with built-in WebSocket support and file watching
 */
class DevelopmentServer
{
    private LoopInterface $loop;
    private WebSocketServerInterface $webSocketServer;
    private ?HttpServer $httpServer = null;
    private ?SocketServer $socketServer = null;
    private array $watchedFiles = [];
    private array $fileModificationTimes = [];
    private array $connectedClients = [];
    private string $documentRoot;
    private int $httpPort;
    private int $wsPort;
    private bool $isRunning = false;
    private float $watchInterval = 1.0; // Check files every second

    public function __construct(
        string $documentRoot = '.',
        int $httpPort = 8080,
        int $wsPort = 8081,
        ?LoopInterface $loop = null,
        ?WebSocketServerInterface $webSocketServer = null
    ) {
        $this->documentRoot = realpath($documentRoot) ?: $documentRoot;
        $this->httpPort = $httpPort;
        $this->wsPort = $wsPort;
        $this->loop = $loop ?? Loop::get();
        $this->webSocketServer = $webSocketServer ?? new WebSocketServer($this->loop);
        
        $this->initializeFileWatching();
    }

    /**
     * Start the development server
     */
    public function start(): void
    {
        if ($this->isRunning) {
            throw new \RuntimeException('Development server is already running');
        }

        $this->startHttpServer();
        $this->startWebSocketServer();
        $this->startFileWatcher();
        
        $this->isRunning = true;
        
        echo "Development server started:\n";
        echo "HTTP Server: http://localhost:{$this->httpPort}\n";
        echo "WebSocket Server: ws://localhost:{$this->wsPort}\n";
        echo "Document Root: {$this->documentRoot}\n";
        echo "Watching for file changes...\n\n";
    }

    /**
     * Stop the development server
     */
    public function stop(): void
    {
        if (!$this->isRunning) {
            return;
        }

        if ($this->socketServer) {
            $this->socketServer->close();
        }
        
        $this->webSocketServer->stop();
        $this->isRunning = false;
        
        echo "Development server stopped.\n";
    }

    /**
     * Run the server (blocking)
     */
    public function run(): void
    {
        $this->start();
        $this->loop->run();
    }

    /**
     * Add a directory or file to watch for changes
     */
    public function addWatchPath(string $path): void
    {
        $realPath = realpath($path);
        if (!$realPath) {
            throw new \InvalidArgumentException("Path does not exist: {$path}");
        }

        if (is_dir($realPath)) {
            $this->addDirectoryToWatch($realPath);
        } else {
            $this->addFileToWatch($realPath);
        }
    }

    /**
     * Set the file watching interval in seconds
     */
    public function setWatchInterval(float $interval): void
    {
        if ($interval <= 0) {
            throw new \InvalidArgumentException('Watch interval must be positive');
        }
        $this->watchInterval = $interval;
    }

    /**
     * Get the list of connected WebSocket clients
     */
    public function getConnectedClients(): array
    {
        return $this->connectedClients;
    }

    /**
     * Broadcast a reload message to all connected clients
     */
    public function broadcastReload(string $reason = 'File changed'): void
    {
        $message = json_encode([
            'type' => 'reload',
            'reason' => $reason,
            'timestamp' => time()
        ]);

        foreach ($this->connectedClients as $clientId => $connection) {
            try {
                $connection->send($message);
            } catch (\Exception $e) {
                // Remove disconnected clients
                unset($this->connectedClients[$clientId]);
            }
        }

        echo "[" . date('H:i:s') . "] Broadcasted reload: {$reason}\n";
    }

    /**
     * Initialize file watching for common PHP and template files
     */
    private function initializeFileWatching(): void
    {
        // Watch common directories
        $watchPaths = [
            $this->documentRoot . '/src',
            $this->documentRoot . '/templates',
            $this->documentRoot . '/assets',
            $this->documentRoot . '/examples'
        ];

        foreach ($watchPaths as $path) {
            if (is_dir($path)) {
                $this->addDirectoryToWatch($path);
            }
        }

        // Watch individual config files
        $configFiles = [
            $this->documentRoot . '/composer.json',
            $this->documentRoot . '/phpunit.xml'
        ];

        foreach ($configFiles as $file) {
            if (file_exists($file)) {
                $this->addFileToWatch($file);
            }
        }
    }

    /**
     * Add a directory to the watch list recursively
     */
    private function addDirectoryToWatch(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $this->shouldWatchFile($file)) {
                $this->addFileToWatch($file->getRealPath());
            }
        }
    }

    /**
     * Add a single file to the watch list
     */
    private function addFileToWatch(string $filePath): void
    {
        if (!in_array($filePath, $this->watchedFiles)) {
            $this->watchedFiles[] = $filePath;
            $this->fileModificationTimes[$filePath] = filemtime($filePath) ?: 0;
        }
    }

    /**
     * Check if a file should be watched based on its extension
     */
    private function shouldWatchFile(SplFileInfo $file): bool
    {
        $watchedExtensions = ['php', 'html', 'css', 'js', 'json', 'xml', 'yml', 'yaml'];
        $extension = strtolower($file->getExtension());
        
        return in_array($extension, $watchedExtensions);
    }

    /**
     * Start the HTTP server for serving static files and handling requests
     */
    private function startHttpServer(): void
    {
        $this->socketServer = new SocketServer("0.0.0.0:{$this->httpPort}", [], $this->loop);
        
        $this->httpServer = new HttpServer($this->loop, function (ServerRequestInterface $request) {
            return $this->handleHttpRequest($request);
        });

        $this->httpServer->listen($this->socketServer);
    }

    /**
     * Handle HTTP requests
     */
    private function handleHttpRequest(ServerRequestInterface $request): Response
    {
        $path = $request->getUri()->getPath();
        
        // Serve hot reload script for development
        if ($path === '/rephp-dev.js') {
            return $this->serveHotReloadScript();
        }

        // Serve static files
        $filePath = $this->documentRoot . $path;
        
        if ($path === '/' || is_dir($filePath)) {
            $filePath = $this->documentRoot . '/index.html';
        }

        if (file_exists($filePath) && is_file($filePath)) {
            $content = file_get_contents($filePath);
            $mimeType = $this->getMimeType($filePath);
            
            // Inject hot reload script into HTML files
            if ($mimeType === 'text/html') {
                $content = $this->injectHotReloadScript($content);
            }
            
            return new Response(200, ['Content-Type' => $mimeType], $content);
        }

        return new Response(404, ['Content-Type' => 'text/plain'], 'Not Found');
    }

    /**
     * Serve the hot reload JavaScript client
     */
    private function serveHotReloadScript(): Response
    {
        $script = <<<JS
(function() {
    let ws;
    let reconnectAttempts = 0;
    const maxReconnectAttempts = 10;
    const reconnectDelay = 1000;

    function connect() {
        ws = new WebSocket('ws://localhost:{$this->wsPort}');
        
        ws.onopen = function() {
            console.log('[RePHP Dev] Connected to development server');
            reconnectAttempts = 0;
        };
        
        ws.onmessage = function(event) {
            try {
                const data = JSON.parse(event.data);
                if (data.type === 'reload') {
                    console.log('[RePHP Dev] Reloading page:', data.reason);
                    window.location.reload();
                }
            } catch (e) {
                console.error('[RePHP Dev] Error parsing message:', e);
            }
        };
        
        ws.onclose = function() {
            console.log('[RePHP Dev] Connection closed');
            if (reconnectAttempts < maxReconnectAttempts) {
                setTimeout(() => {
                    reconnectAttempts++;
                    console.log(`[RePHP Dev] Reconnecting... (attempt \${reconnectAttempts})`);
                    connect();
                }, reconnectDelay);
            }
        };
        
        ws.onerror = function(error) {
            console.error('[RePHP Dev] WebSocket error:', error);
        };
    }
    
    connect();
})();
JS;

        return new Response(200, ['Content-Type' => 'application/javascript'], $script);
    }

    /**
     * Inject hot reload script into HTML content
     */
    private function injectHotReloadScript(string $content): string
    {
        $script = '<script src="/rephp-dev.js"></script>';
        
        // Try to inject before closing body tag
        if (strpos($content, '</body>') !== false) {
            return str_replace('</body>', $script . "\n</body>", $content);
        }
        
        // Try to inject before closing html tag
        if (strpos($content, '</html>') !== false) {
            return str_replace('</html>', $script . "\n</html>", $content);
        }
        
        // Append to end if no body or html tags found
        return $content . "\n" . $script;
    }

    /**
     * Start the WebSocket server for hot reload communication
     */
    private function startWebSocketServer(): void
    {
        $this->webSocketServer->onConnect(function ($connection) {
            $clientId = uniqid('client_');
            $this->connectedClients[$clientId] = $connection;
            
            echo "[" . date('H:i:s') . "] Client connected: {$clientId}\n";
            
            $connection->onClose(function () use ($clientId) {
                unset($this->connectedClients[$clientId]);
                echo "[" . date('H:i:s') . "] Client disconnected: {$clientId}\n";
            });
        });

        $this->webSocketServer->start('0.0.0.0', $this->wsPort);
    }

    /**
     * Start the file watcher
     */
    private function startFileWatcher(): void
    {
        $this->loop->addPeriodicTimer($this->watchInterval, function () {
            $this->checkForFileChanges();
        });
    }

    /**
     * Check for file changes and trigger reload if necessary
     */
    private function checkForFileChanges(): void
    {
        $changedFiles = [];
        
        foreach ($this->watchedFiles as $filePath) {
            if (!file_exists($filePath)) {
                // File was deleted
                $changedFiles[] = $filePath;
                unset($this->fileModificationTimes[$filePath]);
                continue;
            }
            
            $currentMtime = filemtime($filePath);
            $lastMtime = $this->fileModificationTimes[$filePath] ?? 0;
            
            if ($currentMtime > $lastMtime) {
                $changedFiles[] = $filePath;
                $this->fileModificationTimes[$filePath] = $currentMtime;
            }
        }
        
        if (!empty($changedFiles)) {
            $fileNames = array_map('basename', $changedFiles);
            $reason = 'Files changed: ' . implode(', ', $fileNames);
            $this->broadcastReload($reason);
        }
    }

    /**
     * Get MIME type for a file
     */
    private function getMimeType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        $mimeTypes = [
            'html' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'php' => 'text/plain',
            'txt' => 'text/plain',
            'xml' => 'application/xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
        ];
        
        return $mimeTypes[$extension] ?? 'application/octet-stream';
    }
}