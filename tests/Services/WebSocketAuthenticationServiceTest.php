<?php

declare(strict_types=1);

namespace Tests\Services;

use PHPUnit\Framework\TestCase;
use Rephp\Services\WebSocketAuthenticationService;
use Rephp\Services\SessionSecurityService;
use Rephp\Services\CsrfProtectionService;
use Rephp\Core\Exception\SecurityException;
use Rephp\Core\WebSocketConnectionInterface;

class WebSocketAuthenticationServiceTest extends TestCase
{
    private WebSocketAuthenticationService $wsAuthService;
    private SessionSecurityService $sessionService;
    private CsrfProtectionService $csrfService;
    private $mockConnection;

    protected function setUp(): void
    {
        $this->sessionService = new SessionSecurityService();
        $this->csrfService = new CsrfProtectionService();
        $this->wsAuthService = new WebSocketAuthenticationService($this->sessionService, $this->csrfService);
        
        // Create mock connection
        $this->mockConnection = $this->createMock(WebSocketConnectionInterface::class);
        $this->mockConnection->method('getRemoteAddress')->willReturn('192.168.1.1');
    }

    public function testAuthenticateConnectionSuccess(): void
    {
        // Create session and CSRF token
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $result = $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $this->assertTrue($result);
        $this->assertEquals($sessionId, $this->wsAuthService->getConnectionSession($this->mockConnection));
    }

    public function testAuthenticateConnectionMissingData(): void
    {
        $authData = [
            'session_id' => 'test_session'
            // Missing csrf_token
        ];
        
        $result = $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $this->assertFalse($result);
    }

    public function testAuthenticateConnectionInvalidSession(): void
    {
        $authData = [
            'session_id' => 'invalid_session',
            'csrf_token' => 'some_token',
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $result = $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $this->assertFalse($result);
    }

    public function testAuthenticateConnectionInvalidCsrfToken(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => 'invalid_token',
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $result = $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $this->assertFalse($result);
    }

    public function testAuthorizeAction(): void
    {
        // Setup authenticated connection
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        // Test authorization
        $this->assertTrue($this->wsAuthService->authorizeAction($this->mockConnection, 'normal_action'));
        
        // Test restricted action (should require authentication)
        $this->assertFalse($this->wsAuthService->authorizeAction($this->mockConnection, 'admin_action'));
        
        // Authenticate session and try again
        $newSessionId = $this->sessionService->authenticateSession($sessionId, 'user123');
        
        // Need to reconnect with the new session ID
        $this->wsAuthService->disconnectConnection($this->mockConnection);
        $newCsrfToken = $this->csrfService->generateToken($newSessionId);
        $newAuthData = [
            'session_id' => $newSessionId,
            'csrf_token' => $newCsrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        $this->wsAuthService->authenticateConnection($this->mockConnection, $newAuthData);
        
        $this->assertTrue($this->wsAuthService->authorizeAction($this->mockConnection, 'admin_action'));
    }

    public function testAuthorizeActionUnauthenticatedConnection(): void
    {
        $result = $this->wsAuthService->authorizeAction($this->mockConnection, 'any_action');
        
        $this->assertFalse($result);
    }

    public function testDisconnectConnection(): void
    {
        // Setup authenticated connection
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $this->assertEquals($sessionId, $this->wsAuthService->getConnectionSession($this->mockConnection));
        
        $this->wsAuthService->disconnectConnection($this->mockConnection);
        
        $this->assertNull($this->wsAuthService->getConnectionSession($this->mockConnection));
    }

    public function testIsConnectionAuthenticated(): void
    {
        // Create unauthenticated session
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $this->assertFalse($this->wsAuthService->isConnectionAuthenticated($this->mockConnection));
        
        // Authenticate session
        $newSessionId = $this->sessionService->authenticateSession($sessionId, 'user123');
        
        // Reconnect to update authentication status with new session ID
        $this->wsAuthService->disconnectConnection($this->mockConnection);
        $newCsrfToken = $this->csrfService->generateToken($newSessionId);
        $newAuthData = [
            'session_id' => $newSessionId,
            'csrf_token' => $newCsrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        $this->wsAuthService->authenticateConnection($this->mockConnection, $newAuthData);
        
        $this->assertTrue($this->wsAuthService->isConnectionAuthenticated($this->mockConnection));
    }

    public function testValidateMessage(): void
    {
        // Setup authenticated connection
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        // Valid message
        $validMessage = [
            'type' => 'ping',
            'data' => ['timestamp' => time()]
        ];
        
        $this->assertTrue($this->wsAuthService->validateMessage($this->mockConnection, $validMessage));
        
        // Invalid message - missing type
        $invalidMessage1 = [
            'data' => ['timestamp' => time()]
        ];
        
        $this->assertFalse($this->wsAuthService->validateMessage($this->mockConnection, $invalidMessage1));
        
        // Invalid message - missing data
        $invalidMessage2 = [
            'type' => 'ping'
        ];
        
        $this->assertFalse($this->wsAuthService->validateMessage($this->mockConnection, $invalidMessage2));
    }

    public function testValidateMessageWithCsrfToken(): void
    {
        // Setup authenticated connection
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        // State-changing message with valid CSRF token
        $validMessage = [
            'type' => 'event',
            'data' => ['action' => 'click'],
            'csrf_token' => $csrfToken
        ];
        
        $this->assertTrue($this->wsAuthService->validateMessage($this->mockConnection, $validMessage));
        
        // State-changing message without CSRF token
        $invalidMessage = [
            'type' => 'event',
            'data' => ['action' => 'click']
        ];
        
        $this->assertFalse($this->wsAuthService->validateMessage($this->mockConnection, $invalidMessage));
        
        // State-changing message with invalid CSRF token
        $invalidMessage2 = [
            'type' => 'event',
            'data' => ['action' => 'click'],
            'csrf_token' => 'invalid_token'
        ];
        
        $this->assertFalse($this->wsAuthService->validateMessage($this->mockConnection, $invalidMessage2));
    }

    public function testGetConnectionStats(): void
    {
        // Create multiple connections
        $mockConnection2 = $this->createMock(WebSocketConnectionInterface::class);
        $mockConnection2->method('getRemoteAddress')->willReturn('192.168.1.2');
        
        $sessionId1 = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $sessionId2 = $this->sessionService->createSession('user456', '192.168.1.2', 'Chrome/90.0');
        
        $csrfToken1 = $this->csrfService->generateToken($sessionId1);
        $csrfToken2 = $this->csrfService->generateToken($sessionId2);
        
        // Authenticate first session
        $newSessionId1 = $this->sessionService->authenticateSession($sessionId1, 'user123');
        $newCsrfToken1 = $this->csrfService->generateToken($newSessionId1);
        
        $authData1 = [
            'session_id' => $newSessionId1,
            'csrf_token' => $newCsrfToken1,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $authData2 = [
            'session_id' => $sessionId2,
            'csrf_token' => $csrfToken2,
            'user_agent' => 'Chrome/90.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData1);
        $this->wsAuthService->authenticateConnection($mockConnection2, $authData2);
        
        $stats = $this->wsAuthService->getConnectionStats();
        
        $this->assertIsArray($stats);
        $this->assertEquals(2, $stats['total_connections']);
        $this->assertEquals(1, $stats['authenticated_connections']);
        $this->assertEquals(1, $stats['anonymous_connections']);
        $this->assertEquals(2, $stats['unique_sessions']);
        $this->assertIsArray($stats['connections_by_ip']);
        $this->assertIsInt($stats['failed_attempts']);
    }

    public function testGetConnectionInfo(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $csrfToken = $this->csrfService->generateToken($sessionId);
        
        $authData = [
            'session_id' => $sessionId,
            'csrf_token' => $csrfToken,
            'user_agent' => 'Mozilla/5.0'
        ];
        
        $this->wsAuthService->authenticateConnection($this->mockConnection, $authData);
        
        $info = $this->wsAuthService->getConnectionInfo($this->mockConnection);
        
        $this->assertIsArray($info);
        $this->assertEquals($sessionId, $info['session_id']);
        $this->assertEquals('192.168.1.1', $info['ip_address']);
        $this->assertEquals('Mozilla/5.0', $info['user_agent']);
        $this->assertIsInt($info['connected_at']);
        $this->assertIsInt($info['last_activity']);
        $this->assertIsBool($info['is_authenticated']);
    }

    public function testRateLimiting(): void
    {
        // Create multiple mock connections from same IP
        $connections = [];
        for ($i = 0; $i < 10; $i++) {
            $connection = $this->createMock(WebSocketConnectionInterface::class);
            $connection->method('getRemoteAddress')->willReturn('192.168.1.1'); // Same IP
            $connections[] = $connection;
        }
        
        $authData = [
            'session_id' => 'invalid_session',
            'csrf_token' => 'invalid_token'
        ];
        
        // First few attempts should fail normally (up to the limit)
        for ($i = 0; $i < 5; $i++) {
            $result = $this->wsAuthService->authenticateConnection($connections[$i], $authData);
            $this->assertFalse($result);
        }
        
        // After too many attempts, should throw rate limit exception
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Too many connection attempts from this IP');
        $this->wsAuthService->authenticateConnection($connections[5], $authData);
    }

    public function testCleanup(): void
    {
        // This test mainly ensures the cleanup method runs without errors
        // In a real implementation, you would test that stale connections are removed
        $this->wsAuthService->cleanup();
        
        // Should not throw any exceptions
        $this->assertTrue(true);
    }
}