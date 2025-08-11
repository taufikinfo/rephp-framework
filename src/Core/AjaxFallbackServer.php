<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\Server;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use Psr\Http\Message\ServerRequestInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * AJAX fallback server for when WebSocket connections are not available
 */
class AjaxFallbackServer
{
    private LoopInterface $loop;
    private ?HttpServer $httpServer = null;
    private ?Server $socketServer = null;
    private StateSynchronizer $stateSynchronizer;
    private StateManagerInterface $stateManager;
    private array $longPollingConnections = [];
    private array $messageQueue = [];
    private bool $running = false;
    private int $longPollingTimeout = 30; // seconds
    private int $pollingInterval = 1; // seconds

    public function __construct(
        StateSynchronizer $stateSynchronizer,
        StateManagerInterface $stateManager,
        ?LoopInterface $loop = null
    ) {
        $this->loop = $loop ?? Loop::get();
        $this->stateSynchronizer = $stateSynchronizer;
        $this->stateManager = $stateManager;
        
        $this->setupHttpServer();
    }

    /**
     * Setup HTTP server for AJAX requests
     */
    private function setupHttpServer(): void
    {
        $this->httpServer = new HttpServer(
            $this->loop,
            function (ServerRequestInterface $request) {
                return $this->handleHttpRequest($request);
            }
        );
    }

    /**
     * Start the AJAX fallback server
     */
    public function start(string $host, int $port): void
    {
        if ($this->running) {
            throw new RuntimeException('AJAX fallback server is already running');
        }

        try {
            $this->socketServer = new Server("$host:$port", $this->loop);
            $this->httpServer->listen($this->socketServer);
            
            $this->running = true;
            
            echo "AJAX fallback server started on $host:$port\n";
            
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to start AJAX fallback server: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Stop the AJAX fallback server
     */
    public function stop(): void
    {
        if (!$this->running) {
            return;
        }

        // Close all long polling connections
        foreach ($this->longPollingConnections as $connection) {
            if (isset($connection['deferred'])) {
                $connection['deferred']->resolve(new Response(200, [], '{"type":"server_shutdown"}'));
            }
        }

        if ($this->socketServer) {
            $this->socketServer->close();
        }

        $this->running = false;
        $this->longPollingConnections = [];
        $this->messageQueue = [];
    }

    /**
     * Handle HTTP request
     */
    private function handleHttpRequest(ServerRequestInterface $request): Response
    {
        try {
            // Add CORS headers
            $headers = [
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, X-Session-ID, X-Client-ID',
                'Content-Type' => 'application/json'
            ];

            // Handle preflight OPTIONS request
            if ($request->getMethod() === 'OPTIONS') {
                return new Response(200, $headers, '');
            }

            $path = $request->getUri()->getPath();
            $method = $request->getMethod();

            switch ($path) {
                case '/ajax/connect':
                    return $this->handleConnect($request, $headers);
                    
                case '/ajax/poll':
                    return $this->handlePoll($request, $headers);
                    
                case '/ajax/send':
                    return $this->handleSend($request, $headers);
                    
                case '/ajax/disconnect':
                    return $this->handleDisconnect($request, $headers);
                    
                case '/ajax/health':
                    return $this->handleHealthCheck($request, $headers);
                    
                default:
                    return new Response(404, $headers, json_encode(['error' => 'Endpoint not found']));
            }

        } catch (Throwable $e) {
            $headers['Content-Type'] = 'application/json';
            return new Response(500, $headers, json_encode([
                'error' => 'Internal server error',
                'message' => $e->getMessage()
            ]));
        }
    }

    /**
     * Handle connection establishment
     */
    private function handleConnect(ServerRequestInterface $request, array $headers): Response
    {
        $sessionId = $this->extractSessionId($request);
        $clientId = $this->extractClientId($request);

        if (!$sessionId || !$clientId) {
            return new Response(400, $headers, json_encode([
                'error' => 'Missing session_id or client_id'
            ]));
        }

        // Create a mock client connection for AJAX
        $ajaxConnection = new AjaxClientConnection($clientId, $sessionId);
        
        // Register with state synchronizer
        $this->stateSynchronizer->registerClient($sessionId, $clientId, $ajaxConnection);

        // Initialize message queue for this client
        if (!isset($this->messageQueue[$sessionId])) {
            $this->messageQueue[$sessionId] = [];
        }
        if (!isset($this->messageQueue[$sessionId][$clientId])) {
            $this->messageQueue[$sessionId][$clientId] = [];
        }

        return new Response(200, $headers, json_encode([
            'status' => 'connected',
            'client_id' => $clientId,
            'session_id' => $sessionId,
            'polling_interval' => $this->pollingInterval,
            'long_polling_timeout' => $this->longPollingTimeout
        ]));
    }

    /**
     * Handle polling for messages (both short and long polling)
     */
    private function handlePoll(ServerRequestInterface $request, array $headers): Response
    {
        $sessionId = $this->extractSessionId($request);
        $clientId = $this->extractClientId($request);
        $longPolling = $request->getQueryParams()['long_polling'] ?? 'false';

        if (!$sessionId || !$clientId) {
            return new Response(400, $headers, json_encode([
                'error' => 'Missing session_id or client_id'
            ]));
        }

        // Check for queued messages
        $messages = $this->getQueuedMessages($sessionId, $clientId);
        
        if (!empty($messages) || $longPolling !== 'true') {
            // Return immediately if we have messages or not using long polling
            return new Response(200, $headers, json_encode([
                'messages' => $messages,
                'timestamp' => time()
            ]));
        }

        // Long polling - wait for messages
        return $this->handleLongPolling($sessionId, $clientId, $headers);
    }

    /**
     * Handle long polling request
     */
    private function handleLongPolling(string $sessionId, string $clientId, array $headers): Response
    {
        $connectionId = $sessionId . '_' . $clientId;
        
        // Create a promise that will be resolved when messages arrive or timeout occurs
        $deferred = new \React\Promise\Deferred();
        
        // Store the connection for later resolution
        $this->longPollingConnections[$connectionId] = [
            'session_id' => $sessionId,
            'client_id' => $clientId,
            'deferred' => $deferred,
            'start_time' => time()
        ];

        // Set timeout
        $this->loop->addTimer($this->longPollingTimeout, function () use ($connectionId, $deferred) {
            if (isset($this->longPollingConnections[$connectionId])) {
                unset($this->longPollingConnections[$connectionId]);
                $deferred->resolve(new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'messages' => [],
                    'timeout' => true,
                    'timestamp' => time()
                ])));
            }
        });

        return $deferred->promise();
    }

    /**
     * Handle sending messages from client
     */
    private function handleSend(ServerRequestInterface $request, array $headers): Response
    {
        if ($request->getMethod() !== 'POST') {
            return new Response(405, $headers, json_encode(['error' => 'Method not allowed']));
        }

        $sessionId = $this->extractSessionId($request);
        $clientId = $this->extractClientId($request);
        $body = (string) $request->getBody();

        if (!$sessionId || !$clientId) {
            return new Response(400, $headers, json_encode([
                'error' => 'Missing session_id or client_id'
            ]));
        }

        if (empty($body)) {
            return new Response(400, $headers, json_encode(['error' => 'Empty message body']));
        }

        try {
            // Process the message through the state synchronizer
            $this->stateSynchronizer->processClientMessage($sessionId, $clientId, $body);

            return new Response(200, $headers, json_encode([
                'status' => 'message_sent',
                'timestamp' => time()
            ]));

        } catch (Throwable $e) {
            return new Response(400, $headers, json_encode([
                'error' => 'Failed to process message',
                'message' => $e->getMessage()
            ]));
        }
    }

    /**
     * Handle client disconnection
     */
    private function handleDisconnect(ServerRequestInterface $request, array $headers): Response
    {
        $sessionId = $this->extractSessionId($request);
        $clientId = $this->extractClientId($request);

        if (!$sessionId || !$clientId) {
            return new Response(400, $headers, json_encode([
                'error' => 'Missing session_id or client_id'
            ]));
        }

        // Unregister client
        $this->stateSynchronizer->unregisterClient($sessionId, $clientId);

        // Clean up long polling connection if exists
        $connectionId = $sessionId . '_' . $clientId;
        if (isset($this->longPollingConnections[$connectionId])) {
            $connection = $this->longPollingConnections[$connectionId];
            if (isset($connection['deferred'])) {
                $connection['deferred']->resolve(new Response(200, [], '{"type":"disconnected"}'));
            }
            unset($this->longPollingConnections[$connectionId]);
        }

        // Clean up message queue
        if (isset($this->messageQueue[$sessionId][$clientId])) {
            unset($this->messageQueue[$sessionId][$clientId]);
        }

        return new Response(200, $headers, json_encode([
            'status' => 'disconnected',
            'timestamp' => time()
        ]));
    }

    /**
     * Handle health check
     */
    private function handleHealthCheck(ServerRequestInterface $request, array $headers): Response
    {
        return new Response(200, $headers, json_encode([
            'status' => 'healthy',
            'server_type' => 'ajax_fallback',
            'timestamp' => time(),
            'stats' => $this->getStats()
        ]));
    }

    /**
     * Extract session ID from request
     */
    private function extractSessionId(ServerRequestInterface $request): ?string
    {
        // Try header first
        $sessionHeader = $request->getHeaderLine('X-Session-ID');
        if ($sessionHeader) {
            return $sessionHeader;
        }

        // Try query parameter
        $queryParams = $request->getQueryParams();
        return $queryParams['session_id'] ?? null;
    }

    /**
     * Extract client ID from request
     */
    private function extractClientId(ServerRequestInterface $request): ?string
    {
        // Try header first
        $clientHeader = $request->getHeaderLine('X-Client-ID');
        if ($clientHeader) {
            return $clientHeader;
        }

        // Try query parameter
        $queryParams = $request->getQueryParams();
        return $queryParams['client_id'] ?? null;
    }

    /**
     * Get queued messages for a client
     */
    private function getQueuedMessages(string $sessionId, string $clientId): array
    {
        if (!isset($this->messageQueue[$sessionId][$clientId])) {
            return [];
        }

        $messages = $this->messageQueue[$sessionId][$clientId];
        $this->messageQueue[$sessionId][$clientId] = []; // Clear queue

        return $messages;
    }

    /**
     * Queue a message for a client (called by AjaxClientConnection)
     */
    public function queueMessage(string $sessionId, string $clientId, string $message): void
    {
        if (!isset($this->messageQueue[$sessionId])) {
            $this->messageQueue[$sessionId] = [];
        }
        if (!isset($this->messageQueue[$sessionId][$clientId])) {
            $this->messageQueue[$sessionId][$clientId] = [];
        }

        $this->messageQueue[$sessionId][$clientId][] = $message;

        // Check if there's a long polling connection waiting for this client
        $connectionId = $sessionId . '_' . $clientId;
        if (isset($this->longPollingConnections[$connectionId])) {
            $connection = $this->longPollingConnections[$connectionId];
            $messages = $this->getQueuedMessages($sessionId, $clientId);
            
            $connection['deferred']->resolve(new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'messages' => $messages,
                'timestamp' => time()
            ])));
            
            unset($this->longPollingConnections[$connectionId]);
        }

        // Limit queue size
        $maxQueueSize = 100;
        if (count($this->messageQueue[$sessionId][$clientId]) > $maxQueueSize) {
            array_shift($this->messageQueue[$sessionId][$clientId]);
        }
    }

    /**
     * Get server statistics
     */
    public function getStats(): array
    {
        $totalQueuedMessages = 0;
        foreach ($this->messageQueue as $sessionMessages) {
            foreach ($sessionMessages as $clientMessages) {
                $totalQueuedMessages += count($clientMessages);
            }
        }

        return [
            'running' => $this->running,
            'long_polling_connections' => count($this->longPollingConnections),
            'total_queued_messages' => $totalQueuedMessages,
            'polling_interval' => $this->pollingInterval,
            'long_polling_timeout' => $this->longPollingTimeout,
            'memory_usage' => memory_get_usage(true)
        ];
    }

    /**
     * Set polling configuration
     */
    public function setPollingConfig(int $pollingInterval, int $longPollingTimeout): void
    {
        $this->pollingInterval = max(1, $pollingInterval);
        $this->longPollingTimeout = max(5, min(60, $longPollingTimeout));
    }
}