<?php

namespace Rephp\Services;

use Rephp\Core\StateManager;
use Rephp\Core\ComponentManager;
use Rephp\Core\EventHandler;

/**
 * AJAX Fallback Service
 * 
 * Provides AJAX-based communication when WebSocket connections fail.
 * Implements long-polling and message queuing for reliable fallback.
 */
class AjaxFallbackService
{
    private StateManager $stateManager;
    private ComponentManager $componentManager;
    private EventHandler $eventHandler;
    private array $messageQueues = [];
    private array $longPollConnections = [];
    private int $messageIdCounter = 0;
    
    public function __construct(
        StateManager $stateManager,
        ComponentManager $componentManager,
        EventHandler $eventHandler
    ) {
        $this->stateManager = $stateManager;
        $this->componentManager = $componentManager;
        $this->eventHandler = $eventHandler;
    }
    
    /**
     * Handle AJAX poll request
     */
    public function handlePoll(string $sessionId, string $clientId, int $lastMessageId = 0): array
    {
        // Initialize message queue for session if not exists
        if (!isset($this->messageQueues[$sessionId])) {
            $this->messageQueues[$sessionId] = [];
        }
        
        // Get new messages since last poll
        $messages = $this->getNewMessages($sessionId, $lastMessageId);
        
        if (!empty($messages)) {
            return [
                'success' => true,
                'messages' => $messages,
                'timestamp' => time()
            ];
        }
        
        // If no messages, implement long-polling
        return $this->handleLongPoll($sessionId, $clientId, $lastMessageId);
    }
    
    /**
     * Handle AJAX send request
     */
    public function handleSend(string $sessionId, string $clientId, array $message): array
    {
        try {
            // Process the message (similar to WebSocket message handling)
            $response = $this->processMessage($sessionId, $message);
            
            // Get any immediate response messages
            $responseMessages = $this->getNewMessages($sessionId, 0);
            
            return [
                'success' => true,
                'messages' => $responseMessages,
                'timestamp' => time()
            ];
            
        } catch (\Exception $e) {
            error_log("AJAX send error: " . $e->getMessage());
            
            return [
                'success' => false,
                'error' => 'Failed to process message',
                'timestamp' => time()
            ];
        }
    }
    
    /**
     * Handle long-polling request
     */
    private function handleLongPoll(string $sessionId, string $clientId, int $lastMessageId): array
    {
        $startTime = time();
        $timeout = 30; // 30 seconds timeout
        
        // Store connection info for potential message delivery
        $this->longPollConnections[$sessionId] = [
            'client_id' => $clientId,
            'last_message_id' => $lastMessageId,
            'start_time' => $startTime
        ];
        
        // Poll for messages with timeout
        while ((time() - $startTime) < $timeout) {
            $messages = $this->getNewMessages($sessionId, $lastMessageId);
            
            if (!empty($messages)) {
                unset($this->longPollConnections[$sessionId]);
                return [
                    'success' => true,
                    'messages' => $messages,
                    'timestamp' => time()
                ];
            }
            
            // Check if connection should be terminated
            if (!isset($this->longPollConnections[$sessionId])) {
                break;
            }
            
            // Sleep briefly to avoid busy waiting
            usleep(100000); // 100ms
        }
        
        // Timeout reached
        unset($this->longPollConnections[$sessionId]);
        
        return [
            'success' => true,
            'messages' => [],
            'timestamp' => time(),
            'timeout' => true
        ];
    }
    
    /**
     * Get new messages for a session since last message ID
     */
    private function getNewMessages(string $sessionId, int $lastMessageId): array
    {
        if (!isset($this->messageQueues[$sessionId])) {
            return [];
        }
        
        $messages = [];
        foreach ($this->messageQueues[$sessionId] as $message) {
            if ($message['id'] > $lastMessageId) {
                $messages[] = $message;
            }
        }
        
        return $messages;
    }
    
    /**
     * Process incoming message
     */
    private function processMessage(string $sessionId, array $message): void
    {
        switch ($message['type'] ?? '') {
            case 'event':
                $this->handleEventMessage($sessionId, $message['payload'] ?? []);
                break;
                
            case 'ping':
                $this->queueMessage($sessionId, [
                    'type' => 'pong',
                    'payload' => [
                        'timestamp' => time()
                    ]
                ]);
                break;
                
            default:
                error_log("Unknown AJAX message type: " . ($message['type'] ?? 'null'));
                break;
        }
    }
    
    /**
     * Handle event message
     */
    private function handleEventMessage(string $sessionId, array $payload): void
    {
        $componentId = $payload['component_id'] ?? 'default';
        $eventType = $payload['event_type'] ?? '';
        $handler = $payload['handler'] ?? '';
        $eventData = $payload['event_data'] ?? [];
        
        if (empty($eventType) || empty($handler)) {
            error_log("Invalid event message: missing event_type or handler");
            return;
        }
        
        try {
            // Get component instance
            $component = $this->componentManager->getComponent($componentId);
            if (!$component) {
                error_log("Component not found: $componentId");
                return;
            }
            
            // Handle the event
            $this->eventHandler->handleEvent($sessionId, $componentId, $eventType, $eventData);
            
            // Check for state changes and queue updates
            $this->checkForStateUpdates($sessionId, $componentId);
            
        } catch (\Exception $e) {
            error_log("Error handling event: " . $e->getMessage());
            
            $this->queueMessage($sessionId, [
                'type' => 'error',
                'payload' => [
                    'message' => 'Failed to handle event',
                    'component_id' => $componentId
                ]
            ]);
        }
    }
    
    /**
     * Check for state updates and queue DOM updates
     */
    private function checkForStateUpdates(string $sessionId, string $componentId): void
    {
        // Get component and check if it needs re-rendering
        $component = $this->componentManager->getComponent($componentId);
        if (!$component) {
            return;
        }
        
        try {
            // Re-render component
            $newHtml = $component->render();
            
            // Queue DOM update message
            $this->queueMessage($sessionId, [
                'type' => 'dom_update',
                'payload' => [
                    'component_id' => $componentId,
                    'html' => $newHtml
                ]
            ]);
            
        } catch (\Exception $e) {
            error_log("Error rendering component: " . $e->getMessage());
        }
    }
    
    /**
     * Queue a message for a session
     */
    public function queueMessage(string $sessionId, array $message): void
    {
        if (!isset($this->messageQueues[$sessionId])) {
            $this->messageQueues[$sessionId] = [];
        }
        
        // Add message ID and timestamp
        $message['id'] = ++$this->messageIdCounter;
        $message['timestamp'] = time();
        
        $this->messageQueues[$sessionId][] = $message;
        
        // Limit queue size to prevent memory issues
        if (count($this->messageQueues[$sessionId]) > 100) {
            array_shift($this->messageQueues[$sessionId]);
        }
        
        // If there's a long-poll connection waiting, we could notify it here
        // For simplicity, we'll let the polling loop pick it up
    }
    
    /**
     * Clean up old message queues and connections
     */
    public function cleanup(): void
    {
        $currentTime = time();
        
        // Clean up old long-poll connections (older than 1 minute)
        foreach ($this->longPollConnections as $sessionId => $connection) {
            if (($currentTime - $connection['start_time']) > 60) {
                unset($this->longPollConnections[$sessionId]);
            }
        }
        
        // Clean up old message queues (older than 5 minutes with no activity)
        // This would typically be based on session activity, but for simplicity:
        foreach ($this->messageQueues as $sessionId => $messages) {
            if (empty($messages)) {
                continue;
            }
            
            $lastMessage = end($messages);
            if (($currentTime - $lastMessage['timestamp']) > 300) {
                unset($this->messageQueues[$sessionId]);
            }
        }
    }
    
    /**
     * Get connection statistics
     */
    public function getStats(): array
    {
        return [
            'active_sessions' => count($this->messageQueues),
            'long_poll_connections' => count($this->longPollConnections),
            'total_queued_messages' => array_sum(array_map('count', $this->messageQueues))
        ];
    }
}