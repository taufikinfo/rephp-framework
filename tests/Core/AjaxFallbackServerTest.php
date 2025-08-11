<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\AjaxFallbackServer;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\StateManagerInterface;

class AjaxFallbackServerTest extends TestCase
{
    private $mockStateSynchronizer;
    private $mockStateManager;
    private AjaxFallbackServer $server;

    protected function setUp(): void
    {
        $this->mockStateSynchronizer = $this->createMock(StateSynchronizer::class);
        $this->mockStateManager = $this->createMock(StateManagerInterface::class);
        
        $this->server = new AjaxFallbackServer(
            $this->mockStateSynchronizer,
            $this->mockStateManager
        );
    }

    public function testConstructor(): void
    {
        $this->assertInstanceOf(AjaxFallbackServer::class, $this->server);
    }

    public function testGetStats(): void
    {
        $stats = $this->server->getStats();
        
        $this->assertIsArray($stats);
        $this->assertArrayHasKey('running', $stats);
        $this->assertArrayHasKey('long_polling_connections', $stats);
        $this->assertArrayHasKey('total_queued_messages', $stats);
        $this->assertArrayHasKey('polling_interval', $stats);
        $this->assertArrayHasKey('long_polling_timeout', $stats);
        $this->assertArrayHasKey('memory_usage', $stats);
        
        $this->assertFalse($stats['running']);
        $this->assertEquals(0, $stats['long_polling_connections']);
        $this->assertEquals(0, $stats['total_queued_messages']);
    }

    public function testSetPollingConfig(): void
    {
        $this->server->setPollingConfig(2, 45);
        
        $stats = $this->server->getStats();
        $this->assertEquals(2, $stats['polling_interval']);
        $this->assertEquals(45, $stats['long_polling_timeout']);
    }

    public function testSetPollingConfigWithLimits(): void
    {
        // Test minimum limits
        $this->server->setPollingConfig(0, 3);
        $stats = $this->server->getStats();
        $this->assertEquals(1, $stats['polling_interval']); // minimum 1
        $this->assertEquals(5, $stats['long_polling_timeout']); // minimum 5
        
        // Test maximum limits
        $this->server->setPollingConfig(10, 100);
        $stats = $this->server->getStats();
        $this->assertEquals(10, $stats['polling_interval']);
        $this->assertEquals(60, $stats['long_polling_timeout']); // maximum 60
    }

    public function testQueueMessage(): void
    {
        $this->server->queueMessage('session1', 'client1', 'test message');
        
        $stats = $this->server->getStats();
        $this->assertEquals(1, $stats['total_queued_messages']);
    }

    public function testStop(): void
    {
        // Should not throw any errors when stopping a non-running server
        $this->server->stop();
        $this->assertTrue(true);
    }
}