<?php

declare(strict_types=1);

namespace Rephp\Core;

use Rephp\Core\Exception\RouteNotFoundException;

/**
 * Navigation handler for client-side navigation requests
 */
class NavigationHandler
{
    private RouterInterface $router;
    private ComponentManagerInterface $componentManager;
    private StateManagerInterface $stateManager;
    private array $preservedStates = [];
    private array $currentRoutes = []; // For testing purposes

    public function __construct(
        RouterInterface $router,
        ComponentManagerInterface $componentManager,
        StateManagerInterface $stateManager
    ) {
        $this->router = $router;
        $this->componentManager = $componentManager;
        $this->stateManager = $stateManager;
    }

    /**
     * Handle navigation request from client
     */
    public function handleNavigationRequest(array $payload, string $sessionId): array
    {
        $url = $payload['url'] ?? '/';
        $method = strtoupper($payload['method'] ?? 'GET');
        $preserveState = $payload['preserve_state'] ?? true;

        try {
            // Store current state if requested (before changing route)
            if ($preserveState) {
                $this->preserveCurrentState($sessionId);
            }

            // Update current route BEFORE processing the new route
            $this->updateSessionRoute($sessionId, $url);

            // Match route
            $match = $this->router->match($method, $url);
            if (!$match) {
                throw new RouteNotFoundException("No route found for {$method} {$url}");
            }

            // Dispatch route to create component
            $component = $this->router->dispatch($match, $sessionId);

            // Render component
            $html = $component->render();

            // Get component state
            $state = $component->getState();

            // Store new component state
            $this->stateManager->setState($sessionId, $component->getId(), $state);
            
            return [
                'success' => true,
                'url' => $url,
                'title' => $this->extractTitle($html),
                'html' => $html,
                'state' => $state,
                'component_id' => $component->getId(),
                'component_class' => get_class($component)
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'url' => $url
            ];
        }
    }

    /**
     * Handle route change notification from client
     */
    public function handleRouteChange(array $payload, string $sessionId): void
    {
        $url = $payload['url'] ?? '/';
        $isPopstate = $payload['is_popstate'] ?? false;
        $state = $payload['state'] ?? null;

        // If this is a popstate event, restore preserved state
        if ($isPopstate && $state && isset($this->preservedStates[$sessionId][$url])) {
            $preservedState = $this->preservedStates[$sessionId][$url];

            // Restore component states
            foreach ($preservedState['components'] as $componentId => $componentState) {
                $this->stateManager->setState($sessionId, $componentId, $componentState);
            }
        }

        // Update current route in session
        $this->updateSessionRoute($sessionId, $url);
    }

    /**
     * Handle server-initiated navigation
     */
    public function initiateNavigation(string $sessionId, string $url, array $options = []): array
    {
        $redirect = $options['redirect'] ?? true;
        $pushState = $options['push_state'] ?? true;
        $preserveState = $options['preserve_state'] ?? true;
        $title = $options['title'] ?? null;

        return [
            'type' => 'navigation',
            'payload' => [
                'redirect' => $redirect,
                'url' => $url,
                'push_state' => $pushState,
                'preserve_state' => $preserveState,
                'title' => $title
            ]
        ];
    }

    /**
     * Handle URL replacement (without adding to history)
     */
    public function replaceUrl(string $sessionId, string $url, array $options = []): array
    {
        $title = $options['title'] ?? null;
        $state = $options['state'] ?? [];

        return [
            'type' => 'navigation',
            'payload' => [
                'replace' => true,
                'url' => $url,
                'title' => $title,
                'state' => $state
            ]
        ];
    }

    /**
     * Preserve current state for potential restoration
     */
    private function preserveCurrentState(string $sessionId): void
    {
        if (!isset($this->preservedStates[$sessionId])) {
            $this->preservedStates[$sessionId] = [];
        }

        $currentUrl = $this->getCurrentSessionRoute($sessionId);
        if (!$currentUrl) {
            return;
        }

        // Get all component states for this session
        $components = $this->componentManager->getSessionComponents($sessionId);
        $componentStates = [];

        foreach ($components as $component) {
            $componentStates[$component->getId()] = $component->getState();
        }

        $this->preservedStates[$sessionId][$currentUrl] = [
            'timestamp' => time(),
            'components' => $componentStates
        ];

        // Clean up old preserved states (keep only last 10)
        if (count($this->preservedStates[$sessionId]) > 10) {
            $sorted = $this->preservedStates[$sessionId];
            uasort($sorted, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);
            $this->preservedStates[$sessionId] = array_slice($sorted, 0, 10, true);
        }
    }

    /**
     * Extract page title from HTML
     */
    private function extractTitle(string $html): ?string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/i', $html, $matches)) {
            return html_entity_decode(trim($matches[1]));
        }

        // Try to extract from h1 tag
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/i', $html, $matches)) {
            return html_entity_decode(strip_tags(trim($matches[1])));
        }

        return null;
    }

    /**
     * Update current route in session
     */
    private function updateSessionRoute(string $sessionId, string $url): void
    {
        // Store in both session and instance variable
        if (!isset($_SESSION['rephp_current_route'])) {
            $_SESSION['rephp_current_route'] = [];
        }
        $_SESSION['rephp_current_route'][$sessionId] = $url;
        $this->currentRoutes[$sessionId] = $url;
    }

    /**
     * Get current route from session
     */
    private function getCurrentSessionRoute(string $sessionId): ?string
    {
        // Try instance variable first, then session
        return $this->currentRoutes[$sessionId] ?? $_SESSION['rephp_current_route'][$sessionId] ?? null;
    }

    /**
     * Clear preserved states for a session
     */
    public function clearPreservedStates(string $sessionId): void
    {
        unset($this->preservedStates[$sessionId]);
        unset($_SESSION['rephp_current_route'][$sessionId]);
        unset($this->currentRoutes[$sessionId]);
    }

    /**
     * Get navigation statistics
     */
    public function getNavigationStats(string $sessionId): array
    {
        return [
            'current_route' => $this->getCurrentSessionRoute($sessionId),
            'preserved_states_count' => count($this->preservedStates[$sessionId] ?? []),
            'session_components' => count($this->componentManager->getSessionComponents($sessionId))
        ];
    }
}
