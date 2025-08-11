<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\WebSocketConnection;
use React\Socket\ConnectionInterface;
use React\Stream\WritableResourceStream;

class WebSocketConnectionTest extends TestCase
{
    private $mockConnection;
    private WebSocketConnection $wsConnection;

    protected function setUp(): void
    {
        $this->mockConnection = $this->createMock(ConnectionInterface::class);
        $this->wsConnection = new WebSocketConnection('client_1', 'session_1', $this->mockConnection);
    }

    public function testConstructor(): void
    {
        $this->assertEquals('client_1', $this->wsConnection->getClientId());
        $this->assertEquals('session_1', $this->wsConnection->getSessionId());
        $this->assertTrue($this->wsConnection->isConnected());
        $this->assertFalse($this->wsConnection->isHandshakeCompleted());
    }

    public function testCompleteHandshake(): void
    {
        $headers = ['User-Agent' => 'Test Browser'];
        $this->wsConnection->completeHandshake($headers);
        
        $this->assertTrue($this->wsConnection->isHandshakeCompleted());
        $this->assertEquals($headers, $this->wsConnection->getHeaders());
    }

    public function testSendMessageBeforeHandshake(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot send message: connection not ready');
        
        $this->wsConnection->send('test message');
    }

    public function testSendMessageAfterHandshake(): void
    {
        $this->wsConnection->completeHandshake();
        
        $this->mockConnection
            ->expects($this->once())
            ->method('write')
            ->with($this->isType('string'));
        
        $this->wsConnection->send('test message');
    }

    public function testClose(): void
    {
        $this->wsConnection->completeHandshake();
        
        $this->mockConnection
            ->expects($this->once())
            ->method('write')
            ->with($this->isType('string')); // close frame
        
        $this->mockConnection
            ->expects($this->once())
            ->method('close');
        
        $this->wsConnection->close(1000, 'Normal closure');
        
        $this->assertFalse($this->wsConnection->isConnected());
    }

    public function testGetStats(): void
    {
        $this->wsConnection->completeHandshake(['User-Agent' => 'Test']);
        
        $stats = $this->wsConnection->getStats();
        
        $this->assertArrayHasKey('client_id', $stats);
        $this->assertArrayHasKey('session_id', $stats);
        $this->assertArrayHasKey('connected', $stats);
        $this->assertArrayHasKey('handshake_completed', $stats);
        $this->assertArrayHasKey('headers', $stats);
        
        $this->assertEquals('client_1', $stats['client_id']);
        $this->assertEquals('session_1', $stats['session_id']);
        $this->assertTrue($stats['connected']);
        $this->assertTrue($stats['handshake_completed']);
        $this->assertEquals(['User-Agent' => 'Test'], $stats['headers']);
    }

    public function testPingPong(): void
    {
        $this->wsConnection->completeHandshake();
        
        $this->mockConnection
            ->expects($this->exactly(2))
            ->method('write')
            ->with($this->isType('string'));
        
        $this->wsConnection->ping('ping data');
        $this->wsConnection->pong('pong data');
    }

    public function testGetConnection(): void
    {
        $this->assertSame($this->mockConnection, $this->wsConnection->getConnection());
    }
}