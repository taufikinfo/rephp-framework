<?php

declare(strict_types=1);

namespace Rephp\Services;

use Rephp\Core\Exception\SecurityException;

/**
 * CSRF (Cross-Site Request Forgery) protection service
 */
class CsrfProtectionService
{
    private const TOKEN_LENGTH = 32;
    private const TOKEN_LIFETIME = 3600; // 1 hour
    
    private array $tokens = [];
    private array $tokenTimestamps = [];

    /**
     * Generate a new CSRF token for a session
     */
    public function generateToken(string $sessionId): string
    {
        $token = bin2hex(random_bytes(self::TOKEN_LENGTH));
        $this->tokens[$sessionId] = $token;
        $this->tokenTimestamps[$sessionId] = time();
        
        return $token;
    }

    /**
     * Get the current CSRF token for a session
     */
    public function getToken(string $sessionId): ?string
    {
        // Clean up expired tokens first
        $this->cleanupExpiredTokens();
        
        return $this->tokens[$sessionId] ?? null;
    }

    /**
     * Validate a CSRF token for a session
     */
    public function validateToken(string $sessionId, string $providedToken): bool
    {
        // Clean up expired tokens first
        $this->cleanupExpiredTokens();
        
        $expectedToken = $this->tokens[$sessionId] ?? null;
        
        if ($expectedToken === null) {
            return false;
        }
        
        // Use hash_equals to prevent timing attacks
        return hash_equals($expectedToken, $providedToken);
    }

    /**
     * Validate and consume a CSRF token (one-time use)
     */
    public function validateAndConsumeToken(string $sessionId, string $providedToken): bool
    {
        $isValid = $this->validateToken($sessionId, $providedToken);
        
        if ($isValid) {
            // Generate a new token for the next request
            $this->generateToken($sessionId);
        }
        
        return $isValid;
    }

    /**
     * Invalidate all tokens for a session
     */
    public function invalidateSession(string $sessionId): void
    {
        unset($this->tokens[$sessionId]);
        unset($this->tokenTimestamps[$sessionId]);
    }

    /**
     * Invalidate all tokens (useful for security incidents)
     */
    public function invalidateAllTokens(): void
    {
        $this->tokens = [];
        $this->tokenTimestamps = [];
    }

    /**
     * Check if a session has a valid token
     */
    public function hasValidToken(string $sessionId): bool
    {
        $this->cleanupExpiredTokens();
        return isset($this->tokens[$sessionId]);
    }

    /**
     * Get token expiration time for a session
     */
    public function getTokenExpiration(string $sessionId): ?int
    {
        if (!isset($this->tokenTimestamps[$sessionId])) {
            return null;
        }
        
        return $this->tokenTimestamps[$sessionId] + self::TOKEN_LIFETIME;
    }

    /**
     * Check if a token is expired
     */
    public function isTokenExpired(string $sessionId): bool
    {
        if (!isset($this->tokenTimestamps[$sessionId])) {
            return true;
        }
        
        return (time() - $this->tokenTimestamps[$sessionId]) > self::TOKEN_LIFETIME;
    }

    /**
     * Refresh a token (extend its lifetime)
     */
    public function refreshToken(string $sessionId): bool
    {
        if (!isset($this->tokens[$sessionId])) {
            return false;
        }
        
        $this->tokenTimestamps[$sessionId] = time();
        return true;
    }

    /**
     * Get statistics about CSRF tokens
     */
    public function getStats(): array
    {
        $this->cleanupExpiredTokens();
        
        $activeTokens = count($this->tokens);
        $expiredCount = 0;
        $oldestToken = null;
        $newestToken = null;
        
        foreach ($this->tokenTimestamps as $timestamp) {
            if ($oldestToken === null || $timestamp < $oldestToken) {
                $oldestToken = $timestamp;
            }
            if ($newestToken === null || $timestamp > $newestToken) {
                $newestToken = $timestamp;
            }
        }
        
        return [
            'active_tokens' => $activeTokens,
            'token_lifetime' => self::TOKEN_LIFETIME,
            'oldest_token_age' => $oldestToken ? (time() - $oldestToken) : null,
            'newest_token_age' => $newestToken ? (time() - $newestToken) : null
        ];
    }

    /**
     * Clean up expired tokens
     */
    private function cleanupExpiredTokens(): void
    {
        $currentTime = time();
        
        foreach ($this->tokenTimestamps as $sessionId => $timestamp) {
            if (($currentTime - $timestamp) > self::TOKEN_LIFETIME) {
                unset($this->tokens[$sessionId]);
                unset($this->tokenTimestamps[$sessionId]);
            }
        }
    }

    /**
     * Generate a secure double-submit cookie token
     */
    public function generateDoubleSubmitToken(string $sessionId): array
    {
        $token = $this->generateToken($sessionId);
        
        // Create a hash of the token for the cookie
        $cookieValue = hash_hmac('sha256', $token, $sessionId);
        
        return [
            'form_token' => $token,
            'cookie_value' => $cookieValue
        ];
    }

    /**
     * Validate double-submit cookie token
     */
    public function validateDoubleSubmitToken(string $sessionId, string $formToken, string $cookieValue): bool
    {
        // First validate the form token
        if (!$this->validateToken($sessionId, $formToken)) {
            return false;
        }
        
        // Then validate that the cookie value matches
        $expectedCookieValue = hash_hmac('sha256', $formToken, $sessionId);
        
        return hash_equals($expectedCookieValue, $cookieValue);
    }

    /**
     * Create CSRF token for inclusion in forms
     */
    public function createFormToken(string $sessionId, string $action = ''): string
    {
        $token = $this->generateToken($sessionId);
        
        // If action is specified, create action-specific token
        if ($action !== '') {
            $token = hash_hmac('sha256', $token . $action, $sessionId);
        }
        
        return $token;
    }

    /**
     * Validate action-specific CSRF token
     */
    public function validateFormToken(string $sessionId, string $providedToken, string $action = ''): bool
    {
        $baseToken = $this->getToken($sessionId);
        
        if ($baseToken === null) {
            return false;
        }
        
        $expectedToken = $baseToken;
        if ($action !== '') {
            $expectedToken = hash_hmac('sha256', $baseToken . $action, $sessionId);
        }
        
        return hash_equals($expectedToken, $providedToken);
    }

    /**
     * Get token information for debugging
     */
    public function getTokenInfo(string $sessionId): array
    {
        return [
            'has_token' => isset($this->tokens[$sessionId]),
            'token_age' => isset($this->tokenTimestamps[$sessionId]) 
                ? (time() - $this->tokenTimestamps[$sessionId]) 
                : null,
            'is_expired' => $this->isTokenExpired($sessionId),
            'expires_at' => $this->getTokenExpiration($sessionId)
        ];
    }
}