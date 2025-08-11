<?php

declare(strict_types=1);

namespace Rephp\Services;

use Rephp\Core\Exception\SecurityException;
use Rephp\Core\WebSocketConnectionInterface;

/**
 * WebSocket authentication and authorization service
 */
class WebSocketAuthenticationService
{
    private SessionSecurityService $sessionService;
    private CsrfProtectionService $csrfService;
    private array $connectionSessions = []; // connection_id => session_id
    private array $sessionConnections = []; // session_id => [connection_ids]
    private array $connectionInfo = []; // connection_id => connection_info
    private array $authenticatedConnections = [];
    private array $connectionAttempts = []; // ip => [timestamps]
    private const MAX_CONNECTION_ATTEMPTS = 5;
    private const CONNECTION_ATTEMPT_WINDOW = 300; // 5 minutes

    public function __construct(
        ?SessionSecurityService $sessionService = null,
        ?CsrfProtectionService $csrfService = null
    ) {
        $this->sessionService = $sessionService ?? new SessionSecurityService();
        $this->csrfService = $csrfService ?? new CsrfProtectionService();
    }

    /**
     * Authenticate a WebSocket connection
     */
    public function authenticateConnection(WebSocketConnectionInterface $connection, array $authData): bool
    {
        $connectionId = $this->getConnectionId($connection);
        $ipAddress = $this->getConnectionIpAddress($connection);
        
        // Check rate limiting
        if (!$this->checkConnectionRateLimit($ipAddress)) {
            throw new SecurityException('Too many connection attempts from this IP');
        }
        
        // Validate required authentication data
        if (!isset($authData['session_id']) || !isset($authData['csrf_token'])) {
            $this->recordFailedAttempt($ipAddress);
            return false;
        }
        
        $sessionId = $authData['session_id'];
        $csrfToken = $authData['csrf_token'];
        $userAgent = $authData['user_agent'] ?? null;
        
        try {
            // Validate session
            if (!$this->sessionService->validateSession($sessionId, $ipAddress, $userAgent)) {
                $this->recordFailedAttempt($ipAddress);
                return false;
            }
            
            // Validate CSRF token
            if (!$this->csrfService->validateToken($sessionId, $csrfToken)) {
                $this->recordFailedAttempt($ipAddress);
                return false;
            }
            
            // Store connection information
            $this->connectionSessions[$connectionId] = $sessionId;
            
            if (!isset($this->sessionConnections[$sessionId])) {
                $this->sessionConnections[$sessionId] = [];
            }
            $this->sessionConnections[$sessionId][] = $connectionId;
            
            $this->connectionInfo[$connectionId] = [
                'session_id' => $sessionId,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'connected_at' => time(),
                'last_activity' => time(),
                'is_authenticated' => $this->sessionService->isAuthenticated($sessionId)
            ];
            
            if ($this->connectionInfo[$connectionId]['is_authenticated']) {
                $this->authenticatedConnections[$connectionId] = true;
            }
            
            return true;
            
        } catch (SecurityException $e) {
            $this->recordFailedAttempt($ipAddress);
            throw $e;
        }
    }

    /**
     * Authorize a connection for a specific action
     */
    public function authorizeAction(WebSocketConnectionInterface $connection, string $action, array $data = []): bool
    {
        $connectionId = $this->getConnectionId($connection);
        
        if (!isset($this->connectionSessions[$connectionId])) {
            return false;
        }
        
        $sessionId = $this->connectionSessions[$connectionId];
        
        // Update connection activity
        $this->updateConnectionActivity($connectionId);
        
        // Validate session is still valid
        try {
            $connectionInfo = $this->connectionInfo[$connectionId];
            if (!$this->sessionService->validateSession(
                $sessionId, 
                $connectionInfo['ip_address'], 
                $connectionInfo['user_agent']
            )) {
                $this->disconnectConnection($connection);
                return false;
            }
        } catch (SecurityException $e) {
            $this->disconnectConnection($connection);
            return false;
        }
        
        // Check action-specific authorization
        return $this->checkActionPermission($sessionId, $action, $data);
    }

    /**
     * Disconnect a connection
     */
    public function disconnectConnection(WebSocketConnectionInterface $connection): void
    {
        $connectionId = $this->getConnectionId($connection);
        
        if (isset($this->connectionSessions[$connectionId])) {
            $sessionId = $this->connectionSessions[$connectionId];
            
            // Remove from session connections
            if (isset($this->sessionConnections[$sessionId])) {
                $this->sessionConnections[$sessionId] = array_filter(
                    $this->sessionConnections[$sessionId],
                    fn($id) => $id !== $connectionId
                );
                
                if (empty($this->sessionConnections[$sessionId])) {
                    unset($this->sessionConnections[$sessionId]);
                }
            }
        }
        
        // Clean up connection data
        unset($this->connectionSessions[$connectionId]);
        unset($this->connectionInfo[$connectionId]);
        unset($this->authenticatedConnections[$connectionId]);
    }

    /**
     * Get session ID for a connection
     */
    public function getConnectionSession(WebSocketConnectionInterface $connection): ?string
    {
        $connectionId = $this->getConnectionId($connection);
        return $this->connectionSessions[$connectionId] ?? null;
    }

    /**
     * Check if connection is authenticated
     */
    public function isConnectionAuthenticated(WebSocketConnectionInterface $connection): bool
    {
        $connectionId = $this->getConnectionId($connection);
        return isset($this->authenticatedConnections[$connectionId]);
    }

    /**
     * Get all connections for a session
     */
    public function getSessionConnections(string $sessionId): array
    {
        return $this->sessionConnections[$sessionId] ?? [];
    }

    /**
     * Broadcast message to all connections of a session
     */
    public function broadcastToSession(string $sessionId, string $message): void
    {
        $connectionIds = $this->getSessionConnections($sessionId);
        
        foreach ($connectionIds as $connectionId) {
            // In a real implementation, you would send the message to the connection
            // This is a placeholder for the broadcasting logic
        }
    }

    /**
     * Validate WebSocket message
     */
    public function validateMessage(WebSocketConnectionInterface $connection, array $message): bool
    {
        $connectionId = $this->getConnectionId($connection);
        
        if (!isset($this->connectionSessions[$connectionId])) {
            return false;
        }
        
        $sessionId = $this->connectionSessions[$connectionId];
        
        // Check for required fields
        if (!isset($message['type']) || !isset($message['data'])) {
            return false;
        }
        
        // Validate CSRF token for state-changing messages
        if ($this->isStateChangingMessage($message['type'])) {
            if (!isset($message['csrf_token'])) {
                return false;
            }
            
            if (!$this->csrfService->validateToken($sessionId, $message['csrf_token'])) {
                return false;
            }
        }
        
        // Update connection activity
        $this->updateConnectionActivity($connectionId);
        
        return true;
    }

    /**
     * Get connection statistics
     */
    public function getConnectionStats(): array
    {
        $totalConnections = count($this->connectionInfo);
        $authenticatedConnections = count($this->authenticatedConnections);
        $uniqueSessions = count($this->sessionConnections);
        
        $connectionsByIp = [];
        foreach ($this->connectionInfo as $info) {
            $ip = $info['ip_address'];
            $connectionsByIp[$ip] = ($connectionsByIp[$ip] ?? 0) + 1;
        }
        
        return [
            'total_connections' => $totalConnections,
            'authenticated_connections' => $authenticatedConnections,
            'anonymous_connections' => $totalConnections - $authenticatedConnections,
            'unique_sessions' => $uniqueSessions,
            'connections_by_ip' => $connectionsByIp,
            'failed_attempts' => array_sum(array_map('count', $this->connectionAttempts))
        ];
    }

    /**
     * Clean up expired connections and attempts
     */
    public function cleanup(): void
    {
        $currentTime = time();
        
        // Clean up old connection attempts
        foreach ($this->connectionAttempts as $ip => $attempts) {
            $this->connectionAttempts[$ip] = array_filter(
                $attempts,
                fn($timestamp) => ($currentTime - $timestamp) < self::CONNECTION_ATTEMPT_WINDOW
            );
            
            if (empty($this->connectionAttempts[$ip])) {
                unset($this->connectionAttempts[$ip]);
            }
        }
        
        // Clean up stale connections (connections that haven't been active)
        $staleConnections = [];
        foreach ($this->connectionInfo as $connectionId => $info) {
            if (($currentTime - $info['last_activity']) > 300) { // 5 minutes
                $staleConnections[] = $connectionId;
            }
        }
        
        foreach ($staleConnections as $connectionId) {
            // In a real implementation, you would close the actual connection
            unset($this->connectionInfo[$connectionId]);
            unset($this->connectionSessions[$connectionId]);
            unset($this->authenticatedConnections[$connectionId]);
        }
    }

    /**
     * Get connection ID from ConnectionInterface
     */
    private function getConnectionId(WebSocketConnectionInterface $connection): string
    {
        return spl_object_hash($connection);
    }

    /**
     * Get IP address from connection
     */
    private function getConnectionIpAddress(WebSocketConnectionInterface $connection): string
    {
        // In a real implementation, you would extract the IP from the connection
        // This is a placeholder
        return $connection->getRemoteAddress() ?? '127.0.0.1';
    }

    /**
     * Check connection rate limiting
     */
    private function checkConnectionRateLimit(string $ipAddress): bool
    {
        $currentTime = time();
        
        if (!isset($this->connectionAttempts[$ipAddress])) {
            $this->connectionAttempts[$ipAddress] = [];
        }
        
        // Clean up old attempts
        $this->connectionAttempts[$ipAddress] = array_filter(
            $this->connectionAttempts[$ipAddress],
            fn($timestamp) => ($currentTime - $timestamp) < self::CONNECTION_ATTEMPT_WINDOW
        );
        
        return count($this->connectionAttempts[$ipAddress]) < self::MAX_CONNECTION_ATTEMPTS;
    }

    /**
     * Record failed connection attempt
     */
    private function recordFailedAttempt(string $ipAddress): void
    {
        if (!isset($this->connectionAttempts[$ipAddress])) {
            $this->connectionAttempts[$ipAddress] = [];
        }
        
        $this->connectionAttempts[$ipAddress][] = time();
    }

    /**
     * Update connection activity timestamp
     */
    private function updateConnectionActivity(string $connectionId): void
    {
        if (isset($this->connectionInfo[$connectionId])) {
            $this->connectionInfo[$connectionId]['last_activity'] = time();
        }
    }

    /**
     * Check if message type requires state changes
     */
    private function isStateChangingMessage(string $messageType): bool
    {
        $stateChangingTypes = ['event', 'state_update', 'component_action'];
        return in_array($messageType, $stateChangingTypes, true);
    }

    /**
     * Check action-specific permissions
     */
    private function checkActionPermission(string $sessionId, string $action, array $data): bool
    {
        // Basic permission checking - can be extended based on requirements
        $restrictedActions = ['admin_action', 'delete_user', 'modify_system'];
        
        if (in_array($action, $restrictedActions, true)) {
            return $this->sessionService->isAuthenticated($sessionId);
        }
        
        return true;
    }

    /**
     * Get connection information
     */
    public function getConnectionInfo(WebSocketConnectionInterface $connection): ?array
    {
        $connectionId = $this->getConnectionId($connection);
        return $this->connectionInfo[$connectionId] ?? null;
    }

    /**
     * Force disconnect all connections for a session
     */
    public function disconnectSession(string $sessionId): void
    {
        $connectionIds = $this->getSessionConnections($sessionId);
        
        foreach ($connectionIds as $connectionId) {
            // In a real implementation, you would close the actual connections
            unset($this->connectionInfo[$connectionId]);
            unset($this->connectionSessions[$connectionId]);
            unset($this->authenticatedConnections[$connectionId]);
        }
        
        unset($this->sessionConnections[$sessionId]);
    }
}