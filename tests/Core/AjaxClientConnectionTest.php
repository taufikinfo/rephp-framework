<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\AjaxClientConnection;
use Rephp\Core\AjaxFallbackServer;

class AjaxClientConnectionTest extends TestCase
{
    private AjaxClientConnection $connection;

    protected function setUp(): void
    {
        $this->connection = new AjaxClientConnection('client_1', 'session_1');
    }

    public function testConstructor(): void
    {
        $this->assertEquals('client_1', $this->connection->getClientId());
        $this->assertEquals('session_1', $this->connection->getSessionId());
        $this->assertTrue($this->connection->isConnected());
    }

    public function testSetServer(): void
    {
        $mockServer = $this->createMock(AjaxFallbackServer::class);
        $this->connection->setServer($mockServer);
        
        $stats = $this->connection->getStats();
        $this->assertTrue($stats['server_attached']);
    }

    public function testSendWithoutServer(): void
    {
        // Should not throw error when server is not set
        $this->connection->send('test message');
        $this->assertTrue(true);
    }

    public function testSendWithServer(): void
    {
        $mockServer = $this->createMock(AjaxFallbackServer::class);
        $mockServer
            ->expects($this->once())
            ->method('queueMessage')
            ->with('session_1', 'client_1', 'test message');
        
        $this->connection->setServer($mockServer);
        $this->connection->send('test message');
    }

    public function testSendWhenDisconnected(): void
    {
        $this->connection->close();
        
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot send message: connection not active');
        
        $this->connection->send('test message');
    }

    public function testClose(): void
    {
        $this->connection->close();
        $this->assertFalse($this->connection->isConnected());
    }

    public function testGetStats(): void
    {
        $stats = $this->connection->getStats();
        
        $this->assertArrayHasKey('client_id', $stats);
        $this->assertArrayHasKey('session_id', $stats);
        $this->assertArrayHasKey('connected', $stats);
        $this->assertArrayHasKey('connection_type', $stats);
        $this->assertArrayHasKey('server_attached', $stats);
        
        $this->assertEquals('client_1', $stats['client_id']);
        $this->assertEquals('session_1', $stats['session_id']);
        $this->assertTrue($stats['connected']);
        $this->assertEquals('ajax', $stats['connection_type']);
        $this->assertFalse($stats['server_attached']);
    }
}