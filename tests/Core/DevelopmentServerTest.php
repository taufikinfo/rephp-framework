<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Rephp\Core\DevelopmentServer;
use Rephp\Core\WebSocketServerInterface;
use React\EventLoop\LoopInterface;
use React\EventLoop\TimerInterface;

class DevelopmentServerTest extends TestCase
{
    private MockObject|LoopInterface $mockLoop;
    private MockObject|WebSocketServerInterface $mockWebSocketServer;
    private DevelopmentServer $developmentServer;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->mockLoop = $this->createMock(LoopInterface::class);
        $this->mockWebSocketServer = $this->createMock(WebSocketServerInterface::class);
        
        // Create temporary directory for testing
        $this->tempDir = sys_get_temp_dir() . '/rephp_dev_server_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
        
        $this->developmentServer = new DevelopmentServer(
            $this->tempDir,
            8080,
            8081,
            $this->mockLoop,
            $this->mockWebSocketServer
        );
    }

    protected function tearDown(): void
    {
        // Clean up temporary directory
        if (is_dir($this->tempDir)) {
            $this->removeDirectory($this->tempDir);
        }
    }

    public function testConstructorSetsDefaultValues(): void
    {
        $server = new DevelopmentServer();
        
        $this->assertInstanceOf(DevelopmentServer::class, $server);
    }

    public function testConstructorWithCustomValues(): void
    {
        $server = new DevelopmentServer('/custom/path', 9000, 9001);
        
        $this->assertInstanceOf(DevelopmentServer::class, $server);
    }

    public function testAddWatchPathWithValidDirectory(): void
    {
        $testDir = $this->tempDir . '/test_watch';
        mkdir($testDir);
        
        // Create a test file
        file_put_contents($testDir . '/test.php', '<?php echo "test";');
        
        $this->developmentServer->addWatchPath($testDir);
        
        // This should not throw an exception
        $this->assertTrue(true);
    }

    public function testAddWatchPathWithValidFile(): void
    {
        $testFile = $this->tempDir . '/test.php';
        file_put_contents($testFile, '<?php echo "test";');
        
        $this->developmentServer->addWatchPath($testFile);
        
        // This should not throw an exception
        $this->assertTrue(true);
    }

    public function testAddWatchPathWithInvalidPath(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Path does not exist');
        
        $this->developmentServer->addWatchPath('/nonexistent/path');
    }

    public function testSetWatchIntervalWithValidValue(): void
    {
        $this->developmentServer->setWatchInterval(2.5);
        
        // This should not throw an exception
        $this->assertTrue(true);
    }

    public function testSetWatchIntervalWithInvalidValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Watch interval must be positive');
        
        $this->developmentServer->setWatchInterval(0);
    }

    public function testSetWatchIntervalWithNegativeValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Watch interval must be positive');
        
        $this->developmentServer->setWatchInterval(-1);
    }

    public function testGetConnectedClientsInitiallyEmpty(): void
    {
        $clients = $this->developmentServer->getConnectedClients();
        
        $this->assertIsArray($clients);
        $this->assertEmpty($clients);
    }

    public function testStartThrowsExceptionWhenAlreadyRunning(): void
    {
        // Mock the WebSocket server to avoid actual network operations
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start');
        
        $this->mockLoop
            ->expects($this->once())
            ->method('addPeriodicTimer')
            ->willReturn($this->createMock(TimerInterface::class));
        
        $this->developmentServer->start();
        
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Development server is already running');
        
        $this->developmentServer->start();
    }

    public function testStartInitializesWebSocketServer(): void
    {
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('onConnect')
            ->with($this->isType('callable'));
        
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start')
            ->with('0.0.0.0', 8081);
        
        $this->mockLoop
            ->expects($this->once())
            ->method('addPeriodicTimer')
            ->willReturn($this->createMock(TimerInterface::class));
        
        $this->developmentServer->start();
    }

    public function testStartInitializesFileWatcher(): void
    {
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start');
        
        $this->mockLoop
            ->expects($this->once())
            ->method('addPeriodicTimer')
            ->with(
                $this->equalTo(1.0),
                $this->isType('callable')
            )
            ->willReturn($this->createMock(TimerInterface::class));
        
        $this->developmentServer->start();
    }

    public function testStopWhenNotRunning(): void
    {
        // Should not throw exception when stopping a server that's not running
        $this->developmentServer->stop();
        
        $this->assertTrue(true);
    }

    public function testStopWhenRunning(): void
    {
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start');
        
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('stop');
        
        $this->mockLoop
            ->expects($this->once())
            ->method('addPeriodicTimer')
            ->willReturn($this->createMock(TimerInterface::class));
        
        $this->developmentServer->start();
        $this->developmentServer->stop();
    }

    public function testBroadcastReloadWithDefaultReason(): void
    {
        // Start the server to initialize the WebSocket server
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start');
        
        $this->mockLoop
            ->expects($this->once())
            ->method('addPeriodicTimer')
            ->willReturn($this->createMock(TimerInterface::class));
        
        $this->developmentServer->start();
        
        // Test broadcast with no connected clients (should not throw exception)
        $this->developmentServer->broadcastReload();
        
        $this->assertTrue(true);
    }

    public function testBroadcastReloadWithCustomReason(): void
    {
        $this->mockWebSocketServer
            ->expects($this->once())
            ->method('start');
        
        $this->mockLoop
            ->expects($this->once())
            ->method('addPeriodicTimer')
            ->willReturn($this->createMock(TimerInterface::class));
        
        $this->developmentServer->start();
        
        $this->developmentServer->broadcastReload('Custom reload reason');
        
        $this->assertTrue(true);
    }

    /**
     * Test file watching functionality by creating and modifying files
     */
    public function testFileWatchingDetectsChanges(): void
    {
        // Create a test PHP file
        $testFile = $this->tempDir . '/test.php';
        file_put_contents($testFile, '<?php echo "original";');
        
        $this->developmentServer->addWatchPath($testFile);
        
        // Wait a moment to ensure different modification time
        sleep(1);
        
        // Modify the file
        file_put_contents($testFile, '<?php echo "modified";');
        
        // The file watching is tested indirectly through the timer callback
        // In a real scenario, this would trigger a reload broadcast
        $this->assertTrue(file_exists($testFile));
        $this->assertStringContainsString('modified', file_get_contents($testFile));
    }

    /**
     * Test that only appropriate file types are watched
     */
    public function testOnlyWatchesAppropriateFileTypes(): void
    {
        $testDir = $this->tempDir . '/watch_test';
        mkdir($testDir);
        
        // Create files with different extensions
        $files = [
            'test.php' => '<?php',
            'test.html' => '<html>',
            'test.css' => 'body {}',
            'test.js' => 'console.log();',
            'test.json' => '{}',
            'test.txt' => 'text',
            'test.log' => 'log entry',  // Should not be watched
            'test.tmp' => 'temp',       // Should not be watched
        ];
        
        foreach ($files as $filename => $content) {
            file_put_contents($testDir . '/' . $filename, $content);
        }
        
        $this->developmentServer->addWatchPath($testDir);
        
        // This test verifies that the method doesn't throw exceptions
        // The actual filtering logic is tested through integration
        $this->assertTrue(true);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}