<?php

declare(strict_types=1);

namespace Rephp\Core;

use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Socket\Server;
use React\Socket\ConnectionInterface;
use React\Stream\WritableResourceStream;
use Ratchet\RFC6455\Handshake\ServerNegotiator;
use Ratchet\RFC6455\Handshake\RequestVerifier;
use Ratchet\RFC6455\Messaging\MessageBuffer;
use Ratchet\RFC6455\Messaging\Frame;
use Ratchet\RFC6455\Messaging\CloseFrameChecker;
use Psr\Http\Message\RequestInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * WebSocket server implementation using ReactPHP and Ratchet RFC6455
 */
class WebSocketServer implements WebSocketServerInterface
{
    private LoopInterface $loop;
    private ?Server $server = null;
    private ServerNegotiator $negotiator;
    private RequestVerifier $verifier;
    private array $connections = [];
    private array $sessionConnections = [];
    private array $callbacks = [
        'connect' => [],
        'message' => [],
        'disconnect' => []
    ];
    private bool $running = false;
    private int $connectionIdCounter = 0;

    public function __construct(?LoopInterface $loop = null)
    {
        $this->loop = $loop ?? Loop::get();
        $this->negotiator = new ServerNegotiator(new RequestVerifier());
        $this->verifier = new RequestVerifier();
    }

    /**
     * Start the WebSocket server
     */
    public function start(string $host, int $port): void
    {
        if ($this->running) {
            throw new RuntimeException('Server is already running');
        }

        try {
            $this->server = new Server("$host:$port", $this->loop);
            $this->server->on('connection', [$this, 'handleConnection']);
            
            $this->running = true;
            
            echo "WebSocket server started on $host:$port\n";
            
            // Start the event loop
            $this->loop->run();
            
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to start WebSocket server: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Stop the WebSocket server
     */
    public function stop(): void
    {
        if (!$this->running) {
            return;
        }

        // Close all connections
        foreach ($this->connections as $connection) {
            $connection->close();
        }

        if ($this->server) {
            $this->server->close();
        }

        $this->running = false;
        $this->connections = [];
        $this->sessionConnections = [];
    }

    /**
     * Handle new connection
     */
    public function handleConnection(ConnectionInterface $connection): void
    {
        $connectionId = ++$this->connectionIdCounter;
        $buffer = new MessageBuffer(
            new CloseFrameChecker(),
            function ($message) use (&$wsConnection) {
                if ($wsConnection) {
                    $this->handleWebSocketMessage($message, $wsConnection);
                }
            },
            function ($code, $reason) use (&$wsConnection) {
                if ($wsConnection) {
                    $wsConnection->close($code, $reason);
                }
            }
        );
        $handshakeCompleted = false;
        $wsConnection = null;

        $connection->on('data', function ($data) use ($connection, $buffer, &$handshakeCompleted, &$wsConnection, $connectionId) {
            if (!$handshakeCompleted) {
                // Handle WebSocket handshake
                $this->handleHandshake($connection, $data, $handshakeCompleted, $wsConnection, $connectionId);
            } else {
                // Handle WebSocket frames
                $this->handleWebSocketData($buffer, $data, $wsConnection);
            }
        });

        $connection->on('close', function () use ($connectionId, &$wsConnection) {
            $this->handleDisconnection($connectionId, $wsConnection);
        });

        $connection->on('error', function (Throwable $error) use ($connectionId, &$wsConnection) {
            echo "Connection error: " . $error->getMessage() . "\n";
            $this->handleDisconnection($connectionId, $wsConnection);
        });
    }

    /**
     * Handle WebSocket handshake
     */
    private function handleHandshake(
        ConnectionInterface $connection, 
        string $data, 
        bool &$handshakeCompleted, 
        ?WebSocketConnection &$wsConnection, 
        int $connectionId
    ): void {
        try {
            // Parse HTTP request
            $request = $this->parseHttpRequest($data);
            
            if (!$request) {
                $connection->close();
                return;
            }

            // Verify WebSocket request
            if (!$this->verifier->verifyAll($request)) {
                $connection->write("HTTP/1.1 400 Bad Request\r\n\r\n");
                $connection->close();
                return;
            }

            // Generate handshake response
            $response = $this->negotiator->handshake($request);
            $connection->write($response->toString());

            // Extract session information from query parameters or headers
            $sessionId = $this->extractSessionId($request);
            $clientId = $this->generateClientId($connectionId, $sessionId);

            // Create WebSocket connection wrapper
            $wsConnection = new WebSocketConnection($clientId, $sessionId, $connection);
            $wsConnection->completeHandshake($request->getHeaders());

            // Store connection
            $this->connections[$connectionId] = $wsConnection;
            $this->sessionConnections[$sessionId][$connectionId] = $wsConnection;

            $handshakeCompleted = true;

            // Trigger connect callbacks
            $this->triggerCallbacks('connect', $wsConnection);

        } catch (Throwable $e) {
            echo "Handshake error: " . $e->getMessage() . "\n";
            $connection->write("HTTP/1.1 500 Internal Server Error\r\n\r\n");
            $connection->close();
        }
    }

    /**
     * Handle WebSocket frame data
     */
    private function handleWebSocketData(MessageBuffer $buffer, string $data, ?WebSocketConnection $wsConnection): void
    {
        if (!$wsConnection) {
            return;
        }

        try {
            $buffer->onData($data);
        } catch (Throwable $e) {
            echo "WebSocket data error: " . $e->getMessage() . "\n";
            if ($wsConnection) {
                $wsConnection->close(1011, 'Internal server error');
            }
        }
    }

    /**
     * Handle WebSocket message
     */
    private function handleWebSocketMessage($message, WebSocketConnection $wsConnection): void
    {
        $opcode = $message->getOpcode();

        switch ($opcode) {
            case Frame::OP_TEXT:
                $payload = $message->getPayload();
                $this->triggerCallbacks('message', $wsConnection, $payload);
                break;

            case Frame::OP_PING:
                $wsConnection->pong($message->getPayload());
                break;

            case Frame::OP_PONG:
                // Handle pong if needed
                break;

            case Frame::OP_CLOSE:
                $wsConnection->close();
                break;
        }
    }

    /**
     * Handle connection disconnection
     */
    private function handleDisconnection(int $connectionId, ?WebSocketConnection $wsConnection): void
    {
        if (isset($this->connections[$connectionId])) {
            unset($this->connections[$connectionId]);
        }

        if ($wsConnection) {
            $sessionId = $wsConnection->getSessionId();
            if (isset($this->sessionConnections[$sessionId][$connectionId])) {
                unset($this->sessionConnections[$sessionId][$connectionId]);
                
                // Clean up empty session arrays
                if (empty($this->sessionConnections[$sessionId])) {
                    unset($this->sessionConnections[$sessionId]);
                }
            }

            $this->triggerCallbacks('disconnect', $wsConnection);
        }
    }

    /**
     * Parse HTTP request from raw data
     */
    private function parseHttpRequest(string $data): ?RequestInterface
    {
        // This is a simplified HTTP request parser
        // In production, you might want to use a more robust parser
        $lines = explode("\r\n", $data);
        if (empty($lines)) {
            return null;
        }

        $requestLine = array_shift($lines);
        $parts = explode(' ', $requestLine);
        
        if (count($parts) < 3) {
            return null;
        }

        [$method, $uri, $version] = $parts;
        
        $headers = [];
        foreach ($lines as $line) {
            if (empty($line)) {
                break;
            }
            
            if (strpos($line, ':') !== false) {
                [$name, $value] = explode(':', $line, 2);
                $headers[trim($name)] = trim($value);
            }
        }

        // Create a simple request object
        return new class($method, $uri, $headers) implements RequestInterface {
            private string $method;
            private string $uri;
            private array $headers;

            public function __construct(string $method, string $uri, array $headers)
            {
                $this->method = $method;
                $this->uri = $uri;
                $this->headers = $headers;
            }

            public function getRequestTarget(): string { return $this->uri; }
            public function withRequestTarget($requestTarget) { return $this; }
            public function getMethod(): string { return $this->method; }
            public function withMethod($method) { return $this; }
            public function getUri() { return $this->uri; }
            public function withUri($uri, $preserveHost = false) { return $this; }
            public function getProtocolVersion(): string { return '1.1'; }
            public function withProtocolVersion($version) { return $this; }
            public function getHeaders(): array { return $this->headers; }
            public function hasHeader($name): bool { return isset($this->headers[$name]); }
            public function getHeader($name): array { return isset($this->headers[$name]) ? [$this->headers[$name]] : []; }
            public function getHeaderLine($name): string { return $this->headers[$name] ?? ''; }
            public function withHeader($name, $value) { return $this; }
            public function withAddedHeader($name, $value) { return $this; }
            public function withoutHeader($name) { return $this; }
            public function getBody() { return null; }
            public function withBody($body) { return $this; }
        };
    }

    /**
     * Extract session ID from request
     */
    private function extractSessionId(RequestInterface $request): string
    {
        // Try to get session ID from query parameters
        $uri = $request->getRequestTarget();
        if (strpos($uri, '?') !== false) {
            $query = parse_url($uri, PHP_URL_QUERY);
            if ($query) {
                parse_str($query, $params);
                if (isset($params['session_id'])) {
                    return $params['session_id'];
                }
            }
        }

        // Try to get from headers
        $sessionHeader = $request->getHeaderLine('X-Session-ID');
        if ($sessionHeader) {
            return $sessionHeader;
        }

        // Generate a new session ID
        return uniqid('session_', true);
    }

    /**
     * Generate client ID
     */
    private function generateClientId(int $connectionId, string $sessionId): string
    {
        return "client_{$connectionId}_{$sessionId}";
    }

    /**
     * Broadcast a message to multiple sessions
     */
    public function broadcast(string $message, array $sessionIds = []): void
    {
        if (empty($sessionIds)) {
            // Broadcast to all sessions
            foreach ($this->connections as $connection) {
                if ($connection->isConnected() && $connection->isHandshakeCompleted()) {
                    try {
                        $connection->send($message);
                    } catch (Throwable $e) {
                        echo "Broadcast error: " . $e->getMessage() . "\n";
                    }
                }
            }
        } else {
            // Broadcast to specific sessions
            foreach ($sessionIds as $sessionId) {
                $this->sendToSession($sessionId, $message);
            }
        }
    }

    /**
     * Send a message to a specific session
     */
    public function sendToSession(string $sessionId, string $message): void
    {
        if (!isset($this->sessionConnections[$sessionId])) {
            return;
        }

        foreach ($this->sessionConnections[$sessionId] as $connection) {
            if ($connection->isConnected() && $connection->isHandshakeCompleted()) {
                try {
                    $connection->send($message);
                } catch (Throwable $e) {
                    echo "Send to session error: " . $e->getMessage() . "\n";
                }
            }
        }
    }

    /**
     * Register a callback for new connections
     */
    public function onConnect(callable $callback): void
    {
        $this->callbacks['connect'][] = $callback;
    }

    /**
     * Register a callback for incoming messages
     */
    public function onMessage(callable $callback): void
    {
        $this->callbacks['message'][] = $callback;
    }

    /**
     * Register a callback for disconnections
     */
    public function onDisconnect(callable $callback): void
    {
        $this->callbacks['disconnect'][] = $callback;
    }

    /**
     * Get all active connections
     */
    public function getActiveConnections(): array
    {
        return array_filter($this->connections, function ($connection) {
            return $connection->isConnected();
        });
    }

    /**
     * Check if a session is connected
     */
    public function isSessionConnected(string $sessionId): bool
    {
        if (!isset($this->sessionConnections[$sessionId])) {
            return false;
        }

        foreach ($this->sessionConnections[$sessionId] as $connection) {
            if ($connection->isConnected()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Close a connection for a session
     */
    public function closeSession(string $sessionId): void
    {
        if (!isset($this->sessionConnections[$sessionId])) {
            return;
        }

        foreach ($this->sessionConnections[$sessionId] as $connection) {
            $connection->close();
        }
    }

    /**
     * Trigger callbacks
     */
    private function triggerCallbacks(string $event, WebSocketConnection $connection, string $data = ''): void
    {
        foreach ($this->callbacks[$event] as $callback) {
            try {
                if ($event === 'message') {
                    $callback($connection, $data);
                } else {
                    $callback($connection);
                }
            } catch (Throwable $e) {
                echo "Callback error: " . $e->getMessage() . "\n";
            }
        }
    }

    /**
     * Get server statistics
     */
    public function getStats(): array
    {
        return [
            'running' => $this->running,
            'total_connections' => count($this->connections),
            'active_connections' => count($this->getActiveConnections()),
            'sessions' => count($this->sessionConnections),
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true)
        ];
    }
}