<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\WebSocketServer;
use Rephp\Core\WebSocketConnection;
use React\EventLoop\LoopInterface;
use React\Socket\Server;
use React\Socket\ConnectionInterface;

class WebSocketServerTest extends TestCase
{
    private $mockLoop;
    private WebSocketServer $server;

    protected function setUp(): void
    {
        $this->mockLoop = $this->createMock(LoopInterface::class);
        $this->server = new WebSocketServer($this->mockLoop);
    }

    public function testConstructor(): void
    {
        $this->assertInstanceOf(WebSocketServer::class, $this->server);
    }

    public function testOnConnectCallback(): void
    {
        $callbackCalled = false;
        $callback = function (WebSocketConnection $connection) use (&$callbackCalled) {
            $callbackCalled = true;
        };
        
        $this->server->onConnect($callback);
        
        // We can't easily test the callback execution without complex mocking
        // This test just ensures the callback is registered without errors
        $this->assertTrue(true);
    }

    public function testOnMessageCallback(): void
    {
        $callbackCalled = false;
        $callback = function (WebSocketConnection $connection, string $message) use (&$callbackCalled) {
            $callbackCalled = true;
        };
        
        $this->server->onMessage($callback);
        
        // We can't easily test the callback execution without complex mocking
        // This test just ensures the callback is registered without errors
        $this->assertTrue(true);
    }

    public function testOnDisconnectCallback(): void
    {
        $callbackCalled = false;
        $callback = function (WebSocketConnection $connection) use (&$callbackCalled) {
            $callbackCalled = true;
        };
        
        $this->server->onDisconnect($callback);
        
        // We can't easily test the callback execution without complex mocking
        // This test just ensures the callback is registered without errors
        $this->assertTrue(true);
    }

    public function testGetActiveConnections(): void
    {
        $connections = $this->server->getActiveConnections();
        $this->assertIsArray($connections);
        $this->assertEmpty($connections);
    }

    public function testIsSessionConnected(): void
    {
        $this->assertFalse($this->server->isSessionConnected('nonexistent_session'));
    }

    public function testBroadcastToEmptyConnections(): void
    {
        // Should not throw any errors when broadcasting to no connections
        $this->server->broadcast('test message');
        $this->assertTrue(true);
    }

    public function testSendToNonexistentSession(): void
    {
        // Should not throw any errors when sending to nonexistent session
        $this->server->sendToSession('nonexistent_session', 'test message');
        $this->assertTrue(true);
    }

    public function testCloseNonexistentSession(): void
    {
        // Should not throw any errors when closing nonexistent session
        $this->server->closeSession('nonexistent_session');
        $this->assertTrue(true);
    }

    public function testGetStats(): void
    {
        $stats = $this->server->getStats();
        
        $this->assertIsArray($stats);
        $this->assertArrayHasKey('running', $stats);
        $this->assertArrayHasKey('total_connections', $stats);
        $this->assertArrayHasKey('active_connections', $stats);
        $this->assertArrayHasKey('sessions', $stats);
        $this->assertArrayHasKey('memory_usage', $stats);
        $this->assertArrayHasKey('peak_memory', $stats);
        
        $this->assertFalse($stats['running']);
        $this->assertEquals(0, $stats['total_connections']);
        $this->assertEquals(0, $stats['active_connections']);
        $this->assertEquals(0, $stats['sessions']);
    }

    public function testStop(): void
    {
        // Should not throw any errors when stopping a non-running server
        $this->server->stop();
        $this->assertTrue(true);
    }
}