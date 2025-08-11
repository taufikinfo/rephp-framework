<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\ConnectionFallbackManager;
use Rephp\Core\WebSocketServerInterface;
use Rephp\Core\AjaxFallbackServer;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\StateManagerInterface;
use React\EventLoop\LoopInterface;

class ConnectionFallbackManagerTest extends TestCase
{
    private $mockWebSocketServer;
    private $mockAjaxServer;
    private $mockStateSynchronizer;
    private $mockStateManager;
    private $mockLoop;
    private ConnectionFallbackManager $manager;

    protected function setUp(): void
    {
        $this->mockWebSocketServer = $this->createMock(WebSocketServerInterface::class);
        $this->mockAjaxServer = $this->createMock(AjaxFallbackServer::class);
        $this->mockStateSynchronizer = $this->createMock(StateSynchronizer::class);
        $this->mockStateManager = $this->createMock(StateManagerInterface::class);
        $this->mockLoop = $this->createMock(LoopInterface::class);
        
        $this->manager = new ConnectionFallbackManager(
            $this->mockWebSocketServer,
            $this->mockAjaxServer,
            $this->mockStateSynchronizer,
            $this->mockStateManager,
            $this->mockLoop
        );
    }

    public function testConstructor(): void
    {
        $this->assertInstanceOf(ConnectionFallbackManager::class, $this->manager);
    }

    public function testGetStats(): void
    {
        $this->mockWebSocketServer
            ->method('getStats')
            ->willReturn(['running' => true, 'connections' => 5]);
        
        $this->mockAjaxServer
            ->method('getStats')
            ->willReturn(['running' => true, 'connections' => 2]);
        
        $stats = $this->manager->getStats();
        
        $this->assertIsArray($stats);
        $this->assertArrayHasKey('websocket_enabled', $stats);
        $this->assertArrayHasKey('ajax_enabled', $stats);
        $this->assertArrayHasKey('websocket_stats', $stats);
        $this->assertArrayHasKey('ajax_stats', $stats);
        $this->assertArrayHasKey('fallback_clients', $stats);
        $this->assertArrayHasKey('connection_attempts', $stats);
        $this->assertArrayHasKey('max_connection_attempts', $stats);
        $this->assertArrayHasKey('connection_timeout', $stats);
        
        $this->assertTrue($stats['websocket_enabled']);
        $this->assertTrue($stats['ajax_enabled']);
        $this->assertEquals(0, $stats['fallback_clients']);
    }

    public function testConfigureFallback(): void
    {
        $this->manager->configureFallback(5, 20);
        
        $stats = $this->manager->getStats();
        $this->assertEquals(5, $stats['max_connection_attempts']);
        $this->assertEquals(20, $stats['connection_timeout']);
    }

    public function testConfigureFallbackWithLimits(): void
    {
        // Test minimum limits
        $this->manager->configureFallback(0, 3);
        $stats = $this->manager->getStats();
        $this->assertEquals(1, $stats['max_connection_attempts']); // minimum 1
        $this->assertEquals(5, $stats['connection_timeout']); // minimum 5
    }

    public function testIsUsingFallback(): void
    {
        $this->assertFalse($this->manager->isUsingFallback('session1', 'client1'));
    }

    public function testHandleAjaxFallback(): void
    {
        $this->mockStateSynchronizer
            ->expects($this->once())
            ->method('registerClient')
            ->with('session1', 'client1', $this->isInstanceOf(\Rephp\Core\AjaxClientConnection::class));
        
        $this->mockStateSynchronizer
            ->expects($this->once())
            ->method('requestFullSync')
            ->with('session1', 'client1');
        
        $this->manager->handleAjaxFallback('session1', 'client1');
        
        $this->assertTrue($this->manager->isUsingFallback('session1', 'client1'));
    }

    public function testStop(): void
    {
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('stop');
        
        $this->mockAjaxServer
            ->expects($this->once())
            ->method('stop');
        
        $this->manager->stop();
    }
}