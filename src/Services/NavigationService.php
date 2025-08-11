<?php

declare(strict_types=1);

namespace Rephp\Services;

use Rephp\Core\NavigationHandler;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\SyncMessage;

/**
 * Navigation service that integrates navigation handling with the state synchronizer
 */
class NavigationService
{
    private NavigationHandler $navigationHandler;
    private StateSynchronizer $stateSynchronizer;

    public function __construct(
        NavigationHandler $navigationHandler,
        StateSynchronizer $stateSynchronizer
    ) {
        $this->navigationHandler = $navigationHandler;
        $this->stateSynchronizer = $stateSynchronizer;
        
        $this->registerNavigationHandlers();
    }

    /**
     * Register navigation message handlers with the state synchronizer
     */
    private function registerNavigationHandlers(): void
    {
        // Handle navigation requests
        $this->stateSynchronizer->registerMessageHandler(
            'navigation_request',
            [$this, 'handleNavigationRequest']
        );

        // Handle route change notifications
        $this->stateSynchronizer->registerMessageHandler(
            'route_change',
            [$this, 'handleRouteChange']
        );

        // Handle form submissions that may trigger navigation
        $this->stateSynchronizer->registerMessageHandler(
            'form_submit',
            [$this, 'handleFormSubmit']
        );
    }

    /**
     * Handle navigation request from client
     */
    public function handleNavigationRequest(string $sessionId, string $clientId, SyncMessage $message): void
    {
        $payload = $message->getPayload();
        
        // Process navigation request
        $response = $this->navigationHandler->handleNavigationRequest($payload, $sessionId);
        
        // Send response back to client
        $responseMessage = new SyncMessage('navigation_response', $response);
        $this->stateSynchronizer->sendToClient($sessionId, $clientId, $responseMessage);
        
        // If navigation was successful, update DOM for all clients in session
        if ($response['success']) {
            $this->broadcastNavigationUpdate($sessionId, $response);
        }
    }

    /**
     * Handle route change notification from client
     */
    public function handleRouteChange(string $sessionId, string $clientId, SyncMessage $message): void
    {
        $payload = $message->getPayload();
        
        // Process route change
        $this->navigationHandler->handleRouteChange($payload, $sessionId);
        
        // Send acknowledgment
        $ackMessage = new SyncMessage('route_change_ack', [
            'url' => $payload['url'] ?? '/',
            'timestamp' => time()
        ]);
        $this->stateSynchronizer->sendToClient($sessionId, $clientId, $ackMessage);
    }

    /**
     * Handle form submission that may trigger navigation
     */
    public function handleFormSubmit(string $sessionId, string $clientId, SyncMessage $message): void
    {
        $payload = $message->getPayload();
        
        $action = $payload['action'] ?? '/';
        $method = $payload['method'] ?? 'POST';
        $data = $payload['data'] ?? [];
        
        // Convert form submission to navigation request
        $navigationPayload = [
            'url' => $action,
            'method' => $method,
            'data' => $data,
            'preserve_state' => true
        ];
        
        // Process as navigation request
        $response = $this->navigationHandler->handleNavigationRequest($navigationPayload, $sessionId);
        
        // Send response back to client
        $responseMessage = new SyncMessage('navigation_response', $response);
        $this->stateSynchronizer->sendToClient($sessionId, $clientId, $responseMessage);
        
        // If navigation was successful, update DOM for all clients in session
        if ($response['success']) {
            $this->broadcastNavigationUpdate($sessionId, $response);
        }
    }

    /**
     * Initiate server-side navigation
     */
    public function navigateTo(string $sessionId, string $url, array $options = []): void
    {
        $navigationMessage = $this->navigationHandler->initiateNavigation($sessionId, $url, $options);
        
        // Send to all clients in the session
        $message = new SyncMessage($navigationMessage['type'], $navigationMessage['payload']);
        $this->stateSynchronizer->broadcastToSession($sessionId, $message);
    }

    /**
     * Replace current URL without adding to history
     */
    public function replaceUrl(string $sessionId, string $url, array $options = []): void
    {
        $replaceMessage = $this->navigationHandler->replaceUrl($sessionId, $url, $options);
        
        // Send to all clients in the session
        $message = new SyncMessage($replaceMessage['type'], $replaceMessage['payload']);
        $this->stateSynchronizer->broadcastToSession($sessionId, $message);
    }

    /**
     * Broadcast navigation update to all clients in session
     */
    private function broadcastNavigationUpdate(string $sessionId, array $navigationResponse): void
    {
        // Create DOM update message
        $domUpdateMessage = new SyncMessage('dom_update', [
            'type' => 'navigation',
            'html' => $navigationResponse['html'],
            'title' => $navigationResponse['title'],
            'url' => $navigationResponse['url'],
            'component_id' => $navigationResponse['component_id'],
            'component_class' => $navigationResponse['component_class']
        ]);
        
        $this->stateSynchronizer->broadcastToSession($sessionId, $domUpdateMessage);
    }

    /**
     * Get navigation statistics for a session
     */
    public function getNavigationStats(string $sessionId): array
    {
        return $this->navigationHandler->getNavigationStats($sessionId);
    }

    /**
     * Clear preserved navigation states for a session
     */
    public function clearNavigationStates(string $sessionId): void
    {
        $this->navigationHandler->clearPreservedStates($sessionId);
    }
}