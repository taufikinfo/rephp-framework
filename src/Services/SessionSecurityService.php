<?php

declare(strict_types=1);

namespace Rephp\Services;

use Rephp\Core\Exception\SecurityException;

/**
 * Session security service for secure session management
 */
class SessionSecurityService
{
    private const SESSION_LIFETIME = 3600; // 1 hour
    private const SESSION_REGENERATE_INTERVAL = 300; // 5 minutes
    private const MAX_SESSIONS_PER_USER = 5;
    private const SESSION_LOCK_TIMEOUT = 30; // 30 seconds
    
    private array $sessions = [];
    private array $sessionData = [];
    private array $sessionTimestamps = [];
    private array $sessionIpAddresses = [];
    private array $sessionUserAgents = [];
    private array $sessionFingerprints = [];
    private array $userSessions = []; // user_id => [session_ids]
    private array $sessionLocks = [];

    /**
     * Create a new secure session
     */
    public function createSession(string $userId = null, string $ipAddress = null, string $userAgent = null): string
    {
        $sessionId = $this->generateSecureSessionId();
        $currentTime = time();
        
        $this->sessions[$sessionId] = [
            'id' => $sessionId,
            'user_id' => $userId,
            'created_at' => $currentTime,
            'last_activity' => $currentTime,
            'last_regeneration' => $currentTime,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'is_authenticated' => false,
            'security_level' => 'normal'
        ];
        
        $this->sessionData[$sessionId] = [];
        $this->sessionTimestamps[$sessionId] = $currentTime;
        $this->sessionIpAddresses[$sessionId] = $ipAddress;
        $this->sessionUserAgents[$sessionId] = $userAgent;
        $this->sessionFingerprints[$sessionId] = $this->generateSessionFingerprint($ipAddress, $userAgent);
        
        // Track user sessions
        if ($userId !== null) {
            if (!isset($this->userSessions[$userId])) {
                $this->userSessions[$userId] = [];
            }
            $this->userSessions[$userId][] = $sessionId;
            
            // Enforce session limit per user
            $this->enforceSessionLimit($userId);
        }
        
        return $sessionId;
    }

    /**
     * Validate a session
     */
    public function validateSession(string $sessionId, string $ipAddress = null, string $userAgent = null): bool
    {
        // Clean up expired sessions first
        $this->cleanupExpiredSessions();
        
        if (!isset($this->sessions[$sessionId])) {
            return false;
        }
        
        $session = $this->sessions[$sessionId];
        
        // Check if session is expired
        if ($this->isSessionExpired($sessionId)) {
            $this->destroySession($sessionId);
            return false;
        }
        
        // Validate IP address if provided and session has IP recorded
        if ($ipAddress !== null && $session['ip_address'] !== null) {
            if ($session['ip_address'] !== $ipAddress) {
                // IP address changed - potential session hijacking
                $this->destroySession($sessionId);
                throw new SecurityException('Session IP address mismatch');
            }
        }
        
        // Validate user agent if provided and session has user agent recorded
        if ($userAgent !== null && $session['user_agent'] !== null) {
            if ($session['user_agent'] !== $userAgent) {
                // User agent changed - potential session hijacking
                $this->destroySession($sessionId);
                throw new SecurityException('Session user agent mismatch');
            }
        }
        
        // Update last activity
        $this->updateSessionActivity($sessionId);
        
        // Check if session needs regeneration
        if ($this->shouldRegenerateSession($sessionId)) {
            $this->regenerateSession($sessionId);
        }
        
        return true;
    }

    /**
     * Destroy a session
     */
    public function destroySession(string $sessionId): void
    {
        if (!isset($this->sessions[$sessionId])) {
            return;
        }
        
        $session = $this->sessions[$sessionId];
        
        // Remove from user sessions tracking
        if ($session['user_id'] !== null) {
            $userId = $session['user_id'];
            if (isset($this->userSessions[$userId])) {
                $this->userSessions[$userId] = array_filter(
                    $this->userSessions[$userId],
                    fn($id) => $id !== $sessionId
                );
                
                if (empty($this->userSessions[$userId])) {
                    unset($this->userSessions[$userId]);
                }
            }
        }
        
        // Remove all session data
        unset($this->sessions[$sessionId]);
        unset($this->sessionData[$sessionId]);
        unset($this->sessionTimestamps[$sessionId]);
        unset($this->sessionIpAddresses[$sessionId]);
        unset($this->sessionUserAgents[$sessionId]);
        unset($this->sessionFingerprints[$sessionId]);
        unset($this->sessionLocks[$sessionId]);
    }

    /**
     * Regenerate session ID
     */
    public function regenerateSession(string $oldSessionId): string
    {
        if (!isset($this->sessions[$oldSessionId])) {
            throw new SecurityException('Session not found');
        }
        
        $newSessionId = $this->generateSecureSessionId();
        $currentTime = time();
        
        // Copy session data to new ID
        $this->sessions[$newSessionId] = $this->sessions[$oldSessionId];
        $this->sessions[$newSessionId]['id'] = $newSessionId;
        $this->sessions[$newSessionId]['last_regeneration'] = $currentTime;
        
        $this->sessionData[$newSessionId] = $this->sessionData[$oldSessionId];
        $this->sessionTimestamps[$newSessionId] = $this->sessionTimestamps[$oldSessionId];
        $this->sessionIpAddresses[$newSessionId] = $this->sessionIpAddresses[$oldSessionId];
        $this->sessionUserAgents[$newSessionId] = $this->sessionUserAgents[$oldSessionId];
        $this->sessionFingerprints[$newSessionId] = $this->sessionFingerprints[$oldSessionId];
        
        // Update user sessions tracking
        $userId = $this->sessions[$oldSessionId]['user_id'];
        if ($userId !== null && isset($this->userSessions[$userId])) {
            $key = array_search($oldSessionId, $this->userSessions[$userId]);
            if ($key !== false) {
                $this->userSessions[$userId][$key] = $newSessionId;
            }
        }
        
        // Remove old session
        unset($this->sessions[$oldSessionId]);
        unset($this->sessionData[$oldSessionId]);
        unset($this->sessionTimestamps[$oldSessionId]);
        unset($this->sessionIpAddresses[$oldSessionId]);
        unset($this->sessionUserAgents[$oldSessionId]);
        unset($this->sessionFingerprints[$oldSessionId]);
        unset($this->sessionLocks[$oldSessionId]);
        
        return $newSessionId;
    }

    /**
     * Set session data
     */
    public function setSessionData(string $sessionId, string $key, mixed $value): void
    {
        if (!$this->validateSession($sessionId)) {
            throw new SecurityException('Invalid session');
        }
        
        if (!isset($this->sessionData[$sessionId])) {
            $this->sessionData[$sessionId] = [];
        }
        
        $this->sessionData[$sessionId][$key] = $value;
    }

    /**
     * Get session data
     */
    public function getSessionData(string $sessionId, string $key = null): mixed
    {
        if (!$this->validateSession($sessionId)) {
            throw new SecurityException('Invalid session');
        }
        
        if ($key === null) {
            return $this->sessionData[$sessionId] ?? [];
        }
        
        return $this->sessionData[$sessionId][$key] ?? null;
    }

    /**
     * Authenticate a session
     */
    public function authenticateSession(string $sessionId, string $userId): string
    {
        if (!isset($this->sessions[$sessionId])) {
            throw new SecurityException('Session not found');
        }
        
        $this->sessions[$sessionId]['user_id'] = $userId;
        $this->sessions[$sessionId]['is_authenticated'] = true;
        $this->sessions[$sessionId]['security_level'] = 'authenticated';
        
        // Track user sessions
        if (!isset($this->userSessions[$userId])) {
            $this->userSessions[$userId] = [];
        }
        $this->userSessions[$userId][] = $sessionId;
        
        // Enforce session limit
        $this->enforceSessionLimit($userId);
        
        // Regenerate session ID after authentication
        return $this->regenerateSession($sessionId);
    }

    /**
     * Check if session is authenticated
     */
    public function isAuthenticated(string $sessionId): bool
    {
        return $this->sessions[$sessionId]['is_authenticated'] ?? false;
    }

    /**
     * Get all sessions for a user
     */
    public function getUserSessions(string $userId): array
    {
        $this->cleanupExpiredSessions();
        return $this->userSessions[$userId] ?? [];
    }

    /**
     * Destroy all sessions for a user
     */
    public function destroyUserSessions(string $userId): void
    {
        $sessionIds = $this->getUserSessions($userId);
        
        foreach ($sessionIds as $sessionId) {
            $this->destroySession($sessionId);
        }
    }

    /**
     * Lock a session for exclusive access
     */
    public function lockSession(string $sessionId): bool
    {
        if (isset($this->sessionLocks[$sessionId])) {
            $lockTime = $this->sessionLocks[$sessionId];
            if ((time() - $lockTime) < self::SESSION_LOCK_TIMEOUT) {
                return false; // Session is locked
            }
        }
        
        $this->sessionLocks[$sessionId] = time();
        return true;
    }

    /**
     * Unlock a session
     */
    public function unlockSession(string $sessionId): void
    {
        unset($this->sessionLocks[$sessionId]);
    }

    /**
     * Get session information
     */
    public function getSessionInfo(string $sessionId): ?array
    {
        if (!isset($this->sessions[$sessionId])) {
            return null;
        }
        
        $session = $this->sessions[$sessionId];
        
        return [
            'id' => $session['id'],
            'user_id' => $session['user_id'],
            'created_at' => $session['created_at'],
            'last_activity' => $session['last_activity'],
            'last_regeneration' => $session['last_regeneration'],
            'is_authenticated' => $session['is_authenticated'],
            'security_level' => $session['security_level'],
            'age' => time() - $session['created_at'],
            'idle_time' => time() - $session['last_activity'],
            'is_expired' => $this->isSessionExpired($sessionId),
            'needs_regeneration' => $this->shouldRegenerateSession($sessionId)
        ];
    }

    /**
     * Get security statistics
     */
    public function getSecurityStats(): array
    {
        $this->cleanupExpiredSessions();
        
        $totalSessions = count($this->sessions);
        $authenticatedSessions = 0;
        $expiredSessions = 0;
        $lockedSessions = count($this->sessionLocks);
        
        foreach ($this->sessions as $session) {
            if ($session['is_authenticated']) {
                $authenticatedSessions++;
            }
        }
        
        return [
            'total_sessions' => $totalSessions,
            'authenticated_sessions' => $authenticatedSessions,
            'anonymous_sessions' => $totalSessions - $authenticatedSessions,
            'locked_sessions' => $lockedSessions,
            'unique_users' => count($this->userSessions),
            'session_lifetime' => self::SESSION_LIFETIME,
            'regeneration_interval' => self::SESSION_REGENERATE_INTERVAL
        ];
    }

    /**
     * Generate a secure session ID
     */
    private function generateSecureSessionId(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Generate session fingerprint
     */
    private function generateSessionFingerprint(string $ipAddress = null, string $userAgent = null): string
    {
        $data = ($ipAddress ?? '') . '|' . ($userAgent ?? '') . '|' . time();
        return hash('sha256', $data);
    }

    /**
     * Check if session is expired
     */
    private function isSessionExpired(string $sessionId): bool
    {
        if (!isset($this->sessionTimestamps[$sessionId])) {
            return true;
        }
        
        return (time() - $this->sessionTimestamps[$sessionId]) > self::SESSION_LIFETIME;
    }

    /**
     * Check if session should be regenerated
     */
    private function shouldRegenerateSession(string $sessionId): bool
    {
        if (!isset($this->sessions[$sessionId])) {
            return false;
        }
        
        $lastRegeneration = $this->sessions[$sessionId]['last_regeneration'];
        return (time() - $lastRegeneration) > self::SESSION_REGENERATE_INTERVAL;
    }

    /**
     * Update session activity timestamp
     */
    private function updateSessionActivity(string $sessionId): void
    {
        $currentTime = time();
        $this->sessionTimestamps[$sessionId] = $currentTime;
        $this->sessions[$sessionId]['last_activity'] = $currentTime;
    }

    /**
     * Enforce session limit per user
     */
    private function enforceSessionLimit(string $userId): void
    {
        if (!isset($this->userSessions[$userId])) {
            return;
        }
        
        $sessionIds = $this->userSessions[$userId];
        
        if (count($sessionIds) > self::MAX_SESSIONS_PER_USER) {
            // Sort by last activity and remove oldest sessions
            usort($sessionIds, function($a, $b) {
                $timeA = $this->sessions[$a]['last_activity'] ?? 0;
                $timeB = $this->sessions[$b]['last_activity'] ?? 0;
                return $timeA - $timeB;
            });
            
            $sessionsToRemove = array_slice($sessionIds, 0, count($sessionIds) - self::MAX_SESSIONS_PER_USER);
            
            foreach ($sessionsToRemove as $sessionId) {
                $this->destroySession($sessionId);
            }
        }
    }

    /**
     * Clean up expired sessions
     */
    private function cleanupExpiredSessions(): void
    {
        $expiredSessions = [];
        
        foreach ($this->sessions as $sessionId => $session) {
            if ($this->isSessionExpired($sessionId)) {
                $expiredSessions[] = $sessionId;
            }
        }
        
        foreach ($expiredSessions as $sessionId) {
            $this->destroySession($sessionId);
        }
        
        // Clean up expired locks
        $currentTime = time();
        foreach ($this->sessionLocks as $sessionId => $lockTime) {
            if (($currentTime - $lockTime) > self::SESSION_LOCK_TIMEOUT) {
                unset($this->sessionLocks[$sessionId]);
            }
        }
    }
}