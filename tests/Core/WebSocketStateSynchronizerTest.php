<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\WebSocketStateSynchronizer;
use Rephp\Core\WebSocketServerInterface;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\StateManagerInterface;
use Rephp\Core\WebSocketConnection;
use Rephp\Core\SyncMessage;

class WebSocketStateSynchronizerTest extends TestCase
{
    private $mockWebSocketServer;
    private $mockStateSynchronizer;
    private $mockStateManager;
    private WebSocketStateSynchronizer $synchronizer;

    protected function setUp(): void
    {
        $this->mockWebSocketServer = $this->createMock(WebSocketServerInterface::class);
        $this->mockStateSynchronizer = $this->createMock(StateSynchronizer::class);
        $this->mockStateManager = $this->createMock(StateManagerInterface::class);
        
        $this->synchronizer = new WebSocketStateSynchronizer(
            $this->mockWebSocketServer,
            $this->mockStateSynchronizer,
            $this->mockStateManager
        );
    }

    public function testConstructor(): void
    {
        $this->assertInstanceOf(WebSocketStateSynchronizer::class, $this->synchronizer);
    }

    public function testSetupWebSocketHandlers(): void
    {
        // Verify that the constructor sets up the WebSocket handlers
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('onConnect');
        
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('onMessage');
        
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('onDisconnect');

        // Create a new instance to trigger the setup
        new WebSocketStateSynchronizer(
            $this->mockWebSocketServer,
            $this->mockStateSynchronizer,
            $this->mockStateManager
        );
    }

    public function testGetStats(): void
    {
        $stats = $this->synchronizer->getStats();

        $this->assertIsArray($stats);
        $this->assertArrayHasKey('websocket_stats', $stats);
        $this->assertArrayHasKey('synchronizer_stats', $stats);
        $this->assertArrayHasKey('state_manager_stats', $stats);
        $this->assertArrayHasKey('recovery_info', $stats);
    }

    public function testSendHeartbeat(): void
    {
        $mockConnection = $this->createMock(WebSocketConnection::class);
        $mockConnection
            ->expects($this->once())
            ->method('send')
            ->with($this->isType('string'));

        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('getActiveConnections')
            ->willReturn([$mockConnection]);

        $this->synchronizer->sendHeartbeat();
    }

    public function testStart(): void
    {
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start')
            ->with('localhost', 8080);

        $this->synchronizer->start('localhost', 8080);
    }

    public function testStop(): void
    {
        // Mock the WebSocketServerInterface to include stop method
        $mockServer = $this->createMock(WebSocketServerInterface::class);
        $mockServer->method('onConnect');
        $mockServer->method('onMessage');
        $mockServer->method('onDisconnect');
        $mockServer->expects($this->once())->method('stop');

        $synchronizer = new WebSocketStateSynchronizer(
            $mockServer,
            $this->mockStateSynchronizer,
            $this->mockStateManager
        );

        $synchronizer->stop();
    }
}