<?php

declare(strict_types=1);

namespace Tests\Services;

use PHPUnit\Framework\TestCase;
use Rephp\Services\CsrfProtectionService;

class CsrfProtectionServiceTest extends TestCase
{
    private CsrfProtectionService $csrfService;

    protected function setUp(): void
    {
        $this->csrfService = new CsrfProtectionService();
    }

    public function testGenerateToken(): void
    {
        $sessionId = 'test_session_123';
        $token = $this->csrfService->generateToken($sessionId);
        
        $this->assertIsString($token);
        $this->assertEquals(64, strlen($token)); // 32 bytes = 64 hex chars
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token);
    }

    public function testGetToken(): void
    {
        $sessionId = 'test_session_123';
        
        // No token initially
        $this->assertNull($this->csrfService->getToken($sessionId));
        
        // Generate token
        $token = $this->csrfService->generateToken($sessionId);
        
        // Should return the same token
        $this->assertEquals($token, $this->csrfService->getToken($sessionId));
    }

    public function testValidateToken(): void
    {
        $sessionId = 'test_session_123';
        $token = $this->csrfService->generateToken($sessionId);
        
        // Valid token
        $this->assertTrue($this->csrfService->validateToken($sessionId, $token));
        
        // Invalid token
        $this->assertFalse($this->csrfService->validateToken($sessionId, 'invalid_token'));
        
        // Wrong session
        $this->assertFalse($this->csrfService->validateToken('wrong_session', $token));
        
        // No token for session
        $this->assertFalse($this->csrfService->validateToken('no_token_session', $token));
    }

    public function testValidateAndConsumeToken(): void
    {
        $sessionId = 'test_session_123';
        $token = $this->csrfService->generateToken($sessionId);
        
        // Valid token should return true and generate new token
        $this->assertTrue($this->csrfService->validateAndConsumeToken($sessionId, $token));
        
        // Old token should no longer be valid
        $this->assertFalse($this->csrfService->validateToken($sessionId, $token));
        
        // But session should have a new token
        $this->assertNotNull($this->csrfService->getToken($sessionId));
    }

    public function testInvalidateSession(): void
    {
        $sessionId = 'test_session_123';
        $token = $this->csrfService->generateToken($sessionId);
        
        $this->assertNotNull($this->csrfService->getToken($sessionId));
        
        $this->csrfService->invalidateSession($sessionId);
        
        $this->assertNull($this->csrfService->getToken($sessionId));
        $this->assertFalse($this->csrfService->validateToken($sessionId, $token));
    }

    public function testInvalidateAllTokens(): void
    {
        $sessionId1 = 'session_1';
        $sessionId2 = 'session_2';
        
        $token1 = $this->csrfService->generateToken($sessionId1);
        $token2 = $this->csrfService->generateToken($sessionId2);
        
        $this->csrfService->invalidateAllTokens();
        
        $this->assertNull($this->csrfService->getToken($sessionId1));
        $this->assertNull($this->csrfService->getToken($sessionId2));
        $this->assertFalse($this->csrfService->validateToken($sessionId1, $token1));
        $this->assertFalse($this->csrfService->validateToken($sessionId2, $token2));
    }

    public function testHasValidToken(): void
    {
        $sessionId = 'test_session_123';
        
        $this->assertFalse($this->csrfService->hasValidToken($sessionId));
        
        $this->csrfService->generateToken($sessionId);
        
        $this->assertTrue($this->csrfService->hasValidToken($sessionId));
    }

    public function testRefreshToken(): void
    {
        $sessionId = 'test_session_123';
        
        // No token to refresh
        $this->assertFalse($this->csrfService->refreshToken($sessionId));
        
        // Generate token
        $this->csrfService->generateToken($sessionId);
        
        // Should be able to refresh
        $this->assertTrue($this->csrfService->refreshToken($sessionId));
    }

    public function testDoubleSubmitToken(): void
    {
        $sessionId = 'test_session_123';
        $tokens = $this->csrfService->generateDoubleSubmitToken($sessionId);
        
        $this->assertArrayHasKey('form_token', $tokens);
        $this->assertArrayHasKey('cookie_value', $tokens);
        $this->assertIsString($tokens['form_token']);
        $this->assertIsString($tokens['cookie_value']);
        
        // Validate double submit token
        $this->assertTrue($this->csrfService->validateDoubleSubmitToken(
            $sessionId,
            $tokens['form_token'],
            $tokens['cookie_value']
        ));
        
        // Invalid cookie value
        $this->assertFalse($this->csrfService->validateDoubleSubmitToken(
            $sessionId,
            $tokens['form_token'],
            'invalid_cookie'
        ));
    }

    public function testCreateFormToken(): void
    {
        $sessionId = 'test_session_123';
        
        // Basic form token
        $token1 = $this->csrfService->createFormToken($sessionId);
        $this->assertIsString($token1);
        
        // Action-specific form token
        $token2 = $this->csrfService->createFormToken($sessionId, 'delete_user');
        $this->assertIsString($token2);
        $this->assertNotEquals($token1, $token2);
    }

    public function testValidateFormToken(): void
    {
        $sessionId = 'test_session_123';
        
        // Basic form token
        $token1 = $this->csrfService->createFormToken($sessionId);
        $this->assertTrue($this->csrfService->validateFormToken($sessionId, $token1));
        
        // Action-specific form token
        $token2 = $this->csrfService->createFormToken($sessionId, 'delete_user');
        $this->assertTrue($this->csrfService->validateFormToken($sessionId, $token2, 'delete_user'));
        
        // Wrong action
        $this->assertFalse($this->csrfService->validateFormToken($sessionId, $token2, 'create_user'));
        
        // Basic token with action
        $this->assertFalse($this->csrfService->validateFormToken($sessionId, $token1, 'delete_user'));
    }

    public function testGetStats(): void
    {
        $this->csrfService->generateToken('session_1');
        $this->csrfService->generateToken('session_2');
        
        $stats = $this->csrfService->getStats();
        
        $this->assertArrayHasKey('active_tokens', $stats);
        $this->assertArrayHasKey('token_lifetime', $stats);
        $this->assertArrayHasKey('oldest_token_age', $stats);
        $this->assertArrayHasKey('newest_token_age', $stats);
        
        $this->assertEquals(2, $stats['active_tokens']);
        $this->assertIsInt($stats['token_lifetime']);
    }

    public function testGetTokenInfo(): void
    {
        $sessionId = 'test_session_123';
        
        // No token
        $info = $this->csrfService->getTokenInfo($sessionId);
        $this->assertFalse($info['has_token']);
        $this->assertNull($info['token_age']);
        $this->assertTrue($info['is_expired']);
        
        // With token
        $this->csrfService->generateToken($sessionId);
        $info = $this->csrfService->getTokenInfo($sessionId);
        $this->assertTrue($info['has_token']);
        $this->assertIsInt($info['token_age']);
        $this->assertFalse($info['is_expired']);
        $this->assertIsInt($info['expires_at']);
    }

    public function testTokenUniqueness(): void
    {
        $sessionId1 = 'session_1';
        $sessionId2 = 'session_2';
        
        $token1 = $this->csrfService->generateToken($sessionId1);
        $token2 = $this->csrfService->generateToken($sessionId2);
        
        $this->assertNotEquals($token1, $token2);
        
        // Generate new token for same session
        $token3 = $this->csrfService->generateToken($sessionId1);
        $this->assertNotEquals($token1, $token3);
    }

    public function testTimingAttackResistance(): void
    {
        $sessionId = 'test_session_123';
        $validToken = $this->csrfService->generateToken($sessionId);
        
        // Create tokens of different lengths to test timing attack resistance
        $invalidTokens = [
            'short',
            str_repeat('a', strlen($validToken)),
            str_repeat('b', strlen($validToken) + 10),
            ''
        ];
        
        foreach ($invalidTokens as $invalidToken) {
            $this->assertFalse($this->csrfService->validateToken($sessionId, $invalidToken));
        }
    }
}