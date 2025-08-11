<?php

declare(strict_types=1);

namespace Tests\Services;

use PHPUnit\Framework\TestCase;
use Rephp\Services\SessionSecurityService;
use Rephp\Core\Exception\SecurityException;

class SessionSecurityServiceTest extends TestCase
{
    private SessionSecurityService $sessionService;

    protected function setUp(): void
    {
        $this->sessionService = new SessionSecurityService();
    }

    public function testCreateSession(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        $this->assertIsString($sessionId);
        $this->assertEquals(64, strlen($sessionId)); // 32 bytes = 64 hex chars
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $sessionId);
    }

    public function testValidateSession(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        // Valid session
        $this->assertTrue($this->sessionService->validateSession($sessionId, '192.168.1.1', 'Mozilla/5.0'));
        
        // Invalid session ID
        $this->assertFalse($this->sessionService->validateSession('invalid_session', '192.168.1.1', 'Mozilla/5.0'));
    }

    public function testValidateSessionIpMismatch(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        // IP address mismatch should throw exception
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Session IP address mismatch');
        $this->sessionService->validateSession($sessionId, '192.168.1.2', 'Mozilla/5.0');
    }

    public function testValidateSessionUserAgentMismatch(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        // User agent mismatch should throw exception
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Session user agent mismatch');
        $this->sessionService->validateSession($sessionId, '192.168.1.1', 'Chrome/90.0');
    }

    public function testDestroySession(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        $this->assertTrue($this->sessionService->validateSession($sessionId, '192.168.1.1', 'Mozilla/5.0'));
        
        $this->sessionService->destroySession($sessionId);
        
        $this->assertFalse($this->sessionService->validateSession($sessionId, '192.168.1.1', 'Mozilla/5.0'));
    }

    public function testRegenerateSession(): void
    {
        $oldSessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $this->sessionService->setSessionData($oldSessionId, 'test_key', 'test_value');
        
        $newSessionId = $this->sessionService->regenerateSession($oldSessionId);
        
        $this->assertNotEquals($oldSessionId, $newSessionId);
        $this->assertFalse($this->sessionService->validateSession($oldSessionId, '192.168.1.1', 'Mozilla/5.0'));
        $this->assertTrue($this->sessionService->validateSession($newSessionId, '192.168.1.1', 'Mozilla/5.0'));
        
        // Session data should be preserved
        $this->assertEquals('test_value', $this->sessionService->getSessionData($newSessionId, 'test_key'));
    }

    public function testRegenerateNonExistentSession(): void
    {
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Session not found');
        $this->sessionService->regenerateSession('non_existent_session');
    }

    public function testSessionData(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        // Set session data
        $this->sessionService->setSessionData($sessionId, 'username', 'john_doe');
        $this->sessionService->setSessionData($sessionId, 'role', 'admin');
        
        // Get specific data
        $this->assertEquals('john_doe', $this->sessionService->getSessionData($sessionId, 'username'));
        $this->assertEquals('admin', $this->sessionService->getSessionData($sessionId, 'role'));
        $this->assertNull($this->sessionService->getSessionData($sessionId, 'non_existent'));
        
        // Get all data
        $allData = $this->sessionService->getSessionData($sessionId);
        $this->assertIsArray($allData);
        $this->assertEquals('john_doe', $allData['username']);
        $this->assertEquals('admin', $allData['role']);
    }

    public function testSetSessionDataInvalidSession(): void
    {
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Invalid session');
        $this->sessionService->setSessionData('invalid_session', 'key', 'value');
    }

    public function testGetSessionDataInvalidSession(): void
    {
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Invalid session');
        $this->sessionService->getSessionData('invalid_session', 'key');
    }

    public function testAuthenticateSession(): void
    {
        $sessionId = $this->sessionService->createSession(null, '192.168.1.1', 'Mozilla/5.0');
        
        $this->assertFalse($this->sessionService->isAuthenticated($sessionId));
        
        // authenticateSession returns the new session ID after regeneration
        $newSessionId = $this->sessionService->authenticateSession($sessionId, 'user123');
        
        $this->assertTrue($this->sessionService->isAuthenticated($newSessionId));
        $this->assertNotEquals($sessionId, $newSessionId);
    }

    public function testAuthenticateNonExistentSession(): void
    {
        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Session not found');
        $this->sessionService->authenticateSession('non_existent_session', 'user123');
    }

    public function testGetUserSessions(): void
    {
        $sessionId1 = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $sessionId2 = $this->sessionService->createSession('user123', '192.168.1.2', 'Chrome/90.0');
        $sessionId3 = $this->sessionService->createSession('user456', '192.168.1.3', 'Safari/14.0');
        
        $user123Sessions = $this->sessionService->getUserSessions('user123');
        $user456Sessions = $this->sessionService->getUserSessions('user456');
        
        $this->assertCount(2, $user123Sessions);
        $this->assertCount(1, $user456Sessions);
        $this->assertContains($sessionId1, $user123Sessions);
        $this->assertContains($sessionId2, $user123Sessions);
        $this->assertContains($sessionId3, $user456Sessions);
    }

    public function testDestroyUserSessions(): void
    {
        $sessionId1 = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $sessionId2 = $this->sessionService->createSession('user123', '192.168.1.2', 'Chrome/90.0');
        $sessionId3 = $this->sessionService->createSession('user456', '192.168.1.3', 'Safari/14.0');
        
        $this->sessionService->destroyUserSessions('user123');
        
        $this->assertEmpty($this->sessionService->getUserSessions('user123'));
        $this->assertCount(1, $this->sessionService->getUserSessions('user456'));
        
        $this->assertFalse($this->sessionService->validateSession($sessionId1, '192.168.1.1', 'Mozilla/5.0'));
        $this->assertFalse($this->sessionService->validateSession($sessionId2, '192.168.1.2', 'Chrome/90.0'));
        $this->assertTrue($this->sessionService->validateSession($sessionId3, '192.168.1.3', 'Safari/14.0'));
    }

    public function testLockSession(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        // Should be able to lock initially
        $this->assertTrue($this->sessionService->lockSession($sessionId));
        
        // Should not be able to lock again
        $this->assertFalse($this->sessionService->lockSession($sessionId));
        
        // Unlock and try again
        $this->sessionService->unlockSession($sessionId);
        $this->assertTrue($this->sessionService->lockSession($sessionId));
    }

    public function testGetSessionInfo(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        $info = $this->sessionService->getSessionInfo($sessionId);
        
        $this->assertIsArray($info);
        $this->assertEquals($sessionId, $info['id']);
        $this->assertEquals('user123', $info['user_id']);
        $this->assertIsInt($info['created_at']);
        $this->assertIsInt($info['last_activity']);
        $this->assertIsInt($info['last_regeneration']);
        $this->assertIsBool($info['is_authenticated']);
        $this->assertIsString($info['security_level']);
        $this->assertIsInt($info['age']);
        $this->assertIsInt($info['idle_time']);
        $this->assertIsBool($info['is_expired']);
        $this->assertIsBool($info['needs_regeneration']);
        
        // Non-existent session
        $this->assertNull($this->sessionService->getSessionInfo('non_existent'));
    }

    public function testGetSecurityStats(): void
    {
        $sessionId1 = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $sessionId2 = $this->sessionService->createSession(null, '192.168.1.2', 'Chrome/90.0');
        $this->sessionService->authenticateSession($sessionId1, 'user123');
        
        $stats = $this->sessionService->getSecurityStats();
        
        $this->assertIsArray($stats);
        $this->assertEquals(2, $stats['total_sessions']);
        $this->assertEquals(1, $stats['authenticated_sessions']);
        $this->assertEquals(1, $stats['anonymous_sessions']);
        $this->assertEquals(0, $stats['locked_sessions']);
        $this->assertEquals(1, $stats['unique_users']);
        $this->assertIsInt($stats['session_lifetime']);
        $this->assertIsInt($stats['regeneration_interval']);
    }

    public function testSessionUniqueness(): void
    {
        $sessionId1 = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        $sessionId2 = $this->sessionService->createSession('user123', '192.168.1.2', 'Chrome/90.0');
        $sessionId3 = $this->sessionService->createSession('user456', '192.168.1.3', 'Safari/14.0');
        
        $this->assertNotEquals($sessionId1, $sessionId2);
        $this->assertNotEquals($sessionId1, $sessionId3);
        $this->assertNotEquals($sessionId2, $sessionId3);
    }

    public function testAnonymousSession(): void
    {
        $sessionId = $this->sessionService->createSession();
        
        $this->assertIsString($sessionId);
        $this->assertTrue($this->sessionService->validateSession($sessionId));
        $this->assertFalse($this->sessionService->isAuthenticated($sessionId));
        
        $info = $this->sessionService->getSessionInfo($sessionId);
        $this->assertNull($info['user_id']);
        $this->assertFalse($info['is_authenticated']);
    }

    public function testSessionDataPersistenceAfterRegeneration(): void
    {
        $sessionId = $this->sessionService->createSession('user123', '192.168.1.1', 'Mozilla/5.0');
        
        // Set multiple data items
        $this->sessionService->setSessionData($sessionId, 'username', 'john_doe');
        $this->sessionService->setSessionData($sessionId, 'preferences', ['theme' => 'dark', 'lang' => 'en']);
        $this->sessionService->setSessionData($sessionId, 'cart', ['item1', 'item2']);
        
        $newSessionId = $this->sessionService->regenerateSession($sessionId);
        
        // All data should be preserved
        $this->assertEquals('john_doe', $this->sessionService->getSessionData($newSessionId, 'username'));
        $this->assertEquals(['theme' => 'dark', 'lang' => 'en'], $this->sessionService->getSessionData($newSessionId, 'preferences'));
        $this->assertEquals(['item1', 'item2'], $this->sessionService->getSessionData($newSessionId, 'cart'));
    }
}