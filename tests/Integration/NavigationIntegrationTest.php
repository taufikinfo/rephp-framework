<?php

declare(strict_types=1);

namespace Rephp\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Router;
use Rephp\Core\Component;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\NavigationHandler;
use Rephp\Core\StateSynchronizer;
use Rephp\Services\NavigationService;
use Rephp\Core\SyncMessage;

/**
 * Integration tests for navigation and state preservation
 */
class NavigationIntegrationTest extends TestCase
{
    private Router $router;
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private NavigationHandler $navigationHandler;
    private StateSynchronizer $stateSynchronizer;
    private NavigationService $navigationService;
    private string $testSessionId;

    protected function setUp(): void
    {
        // Initialize session for tests
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }

        $this->router = new Router();
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $this->navigationHandler = new NavigationHandler(
            $this->router,
            $this->componentManager,
            $this->stateManager
        );
        $this->stateSynchronizer = new StateSynchronizer($this->stateManager);
        $this->navigationService = new NavigationService(
            $this->navigationHandler,
            $this->stateSynchronizer
        );

        $this->testSessionId = 'test_session_' . uniqid();

        $this->setupTestRoutes();
    }

    private function setupTestRoutes(): void
    {
        $this->router->get('/', NavigationTestHomeComponent::class);
        $this->router->get('/about', NavigationTestAboutComponent::class);
        $this->router->get('/user/{id}', NavigationTestUserComponent::class);
        $this->router->post('/contact', NavigationTestContactComponent::class);
    }

    public function testClientSideNavigationWithoutPageReload(): void
    {
        // Simulate navigation request from client
        $navigationPayload = [
            'url' => '/about',
            'method' => 'GET',
            'preserve_state' => true
        ];

        $response = $this->navigationHandler->handleNavigationRequest(
            $navigationPayload,
            $this->testSessionId
        );

        $this->assertTrue($response['success']);
        $this->assertEquals('/about', $response['url']);
        $this->assertStringContainsString('About Page', $response['html']);
        $this->assertNotNull($response['component_id']);
        $this->assertEquals(NavigationTestAboutComponent::class, $response['component_class']);
    }

    public function testWebSocketConnectionPreservationAcrossRoutes(): void
    {
        $clientId = 'test_client_' . uniqid();

        // Register client connection (mock connection)
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $mockConnection->method('isConnected')->willReturn(true);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Verify client is initially connected
        $this->assertTrue($this->stateSynchronizer->isClientConnected($this->testSessionId, $clientId));

        // Navigate to first route
        $message1 = new SyncMessage('navigation_request', [
            'url' => '/about',
            'method' => 'GET',
            'preserve_state' => true
        ]);

        $this->navigationService->handleNavigationRequest($this->testSessionId, $clientId, $message1);

        // Verify client is still connected after first navigation
        $this->assertTrue($this->stateSynchronizer->isClientConnected($this->testSessionId, $clientId));

        // Navigate to second route
        $message2 = new SyncMessage('navigation_request', [
            'url' => '/user/123',
            'method' => 'GET',
            'preserve_state' => true
        ]);

        $this->navigationService->handleNavigationRequest($this->testSessionId, $clientId, $message2);

        // Verify client is still connected after navigation
        $this->assertTrue($this->stateSynchronizer->isClientConnected($this->testSessionId, $clientId));
    }

    public function testBrowserHistoryManagement(): void
    {
        $clientId = 'test_client_' . uniqid();
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Navigate forward
        $forwardMessage = new SyncMessage('navigation_request', [
            'url' => '/about',
            'method' => 'GET',
            'preserve_state' => true
        ]);

        $this->navigationService->handleNavigationRequest($this->testSessionId, $clientId, $forwardMessage);

        // Simulate browser back button (popstate event)
        $backMessage = new SyncMessage('route_change', [
            'url' => '/',
            'is_popstate' => true,
            'state' => ['timestamp' => time()]
        ]);

        $this->navigationService->handleRouteChange($this->testSessionId, $clientId, $backMessage);

        // Verify route change was handled
        $stats = $this->navigationService->getNavigationStats($this->testSessionId);
        $this->assertEquals('/', $stats['current_route']);
    }

    public function testStatePreservationDuringNavigation(): void
    {
        $clientId = 'test_client_' . uniqid();
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Create a component with state
        $component = new NavigationTestStatefulComponent(['counter' => 5]);
        $component->setSessionId($this->testSessionId);
        $component->setState(['counter' => 5]); // Explicitly set the state
        $this->componentManager->registerComponent($component, $this->testSessionId);
        $this->stateManager->setState($this->testSessionId, $component->getId(), ['counter' => 5]);

        // Navigate away
        $navigationMessage = new SyncMessage('navigation_request', [
            'url' => '/about',
            'method' => 'GET',
            'preserve_state' => true
        ]);

        $this->navigationService->handleNavigationRequest($this->testSessionId, $clientId, $navigationMessage);

        // Navigate back (simulating browser back)
        $backMessage = new SyncMessage('route_change', [
            'url' => '/',
            'is_popstate' => true,
            'state' => ['timestamp' => time()]
        ]);

        $this->navigationService->handleRouteChange($this->testSessionId, $clientId, $backMessage);

        // Verify state was preserved
        $preservedState = $this->stateManager->getState($this->testSessionId, $component->getId());
        $this->assertEquals(5, $preservedState['counter']);
    }

    public function testFormSubmissionNavigation(): void
    {
        // Initialize session
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }

        $clientId = 'test_client_' . uniqid();
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Set initial route
        $_SESSION['rephp_current_route'][$this->testSessionId] = '/';

        // Simulate form submission
        $formMessage = new SyncMessage('form_submit', [
            'action' => '/contact',
            'method' => 'POST',
            'data' => [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'message' => 'Hello world'
            ]
        ]);

        // Test form submission through NavigationService
        $formMessage = new SyncMessage('form_submit', [
            'action' => '/contact',
            'method' => 'POST',
            'data' => [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'message' => 'Hello world'
            ]
        ]);

        // Capture the navigation response by mocking the state synchronizer
        $capturedMessages = [];
        $mockStateSynchronizer = $this->createMock(\Rephp\Core\StateSynchronizer::class);
        $mockStateSynchronizer->method('sendToClient')
            ->willReturnCallback(function ($sessionId, $clientId, $message) use (&$capturedMessages) {
                $capturedMessages[] = $message;
            });

        // Create a new navigation service with the mock
        $testNavigationService = new NavigationService($this->navigationHandler, $mockStateSynchronizer);

        // Handle form submission
        $testNavigationService->handleFormSubmit($this->testSessionId, $clientId, $formMessage);

        // Verify that a navigation response was sent
        $this->assertNotEmpty($capturedMessages, 'Navigation response should be sent');

        // Find the navigation response message
        $navigationResponse = null;
        foreach ($capturedMessages as $message) {
            if ($message->getType() === 'navigation_response') {
                $navigationResponse = $message->getPayload();
                break;
            }
        }

        $this->assertNotNull($navigationResponse, 'Navigation response should be found');
        $this->assertTrue($navigationResponse['success'], 'Navigation should be successful');
        $this->assertEquals('/contact', $navigationResponse['url'], 'Navigation should be to /contact');
    }

    public function testServerInitiatedNavigation(): void
    {
        $clientId = 'test_client_' . uniqid();
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Mock the state synchronizer to capture messages
        $sentMessages = [];
        $mockStateSynchronizer = $this->createMock(\Rephp\Core\StateSynchronizer::class);
        $mockStateSynchronizer->method('broadcastToSession')
            ->willReturnCallback(function ($sessionId, $message) use (&$sentMessages) {
                $sentMessages[] = $message;
            });

        // Create navigation service with mocked synchronizer
        $navigationService = new NavigationService(
            $this->navigationHandler,
            $mockStateSynchronizer
        );

        // Initiate server-side navigation
        $navigationService->navigateTo($this->testSessionId, '/user/456', [
            'title' => 'User Profile',
            'push_state' => true
        ]);

        // Verify navigation message was sent
        $this->assertNotEmpty($sentMessages);
        $navigationMessage = end($sentMessages);
        $this->assertEquals('navigation', $navigationMessage->getType());
        $this->assertEquals('/user/456', $navigationMessage->getPayloadProperty('url'));
        $this->assertEquals('User Profile', $navigationMessage->getPayloadProperty('title'));
    }

    public function testNavigationWithRouteParameters(): void
    {
        $navigationPayload = [
            'url' => '/user/123',
            'method' => 'GET',
            'preserve_state' => true
        ];

        $response = $this->navigationHandler->handleNavigationRequest(
            $navigationPayload,
            $this->testSessionId
        );

        $this->assertTrue($response['success']);
        $this->assertEquals('/user/123', $response['url']);
        $this->assertStringContainsString('User ID: 123', $response['html']);
    }

    public function testNavigationErrorHandling(): void
    {
        // Try to navigate to non-existent route
        $navigationPayload = [
            'url' => '/nonexistent',
            'method' => 'GET',
            'preserve_state' => true
        ];

        $response = $this->navigationHandler->handleNavigationRequest(
            $navigationPayload,
            $this->testSessionId
        );

        $this->assertFalse($response['success']);
        $this->assertStringContainsString('No route found', $response['error']);
        $this->assertEquals('/nonexistent', $response['url']);
    }

    public function testNavigationStatsTracking(): void
    {
        // Initialize session
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }

        $clientId = 'test_client_' . uniqid();
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Set initial route
        $_SESSION['rephp_current_route'][$this->testSessionId] = '/';

        // Perform several navigations
        $urls = ['/about', '/user/123', '/'];

        foreach ($urls as $url) {
            $message = new SyncMessage('navigation_request', [
                'url' => $url,
                'method' => 'GET',
                'preserve_state' => true
            ]);

            $this->navigationService->handleNavigationRequest($this->testSessionId, $clientId, $message);
        }

        $stats = $this->navigationService->getNavigationStats($this->testSessionId);

        $this->assertEquals('/', $stats['current_route']);
        $this->assertGreaterThan(0, $stats['preserved_states_count']);
        $this->assertIsInt($stats['session_components']);
    }

    public function testNavigationStateCleanup(): void
    {
        // Initialize session
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }

        $clientId = 'test_client_' . uniqid();
        $mockConnection = $this->createMock(\Rephp\Core\ClientConnection::class);
        $this->stateSynchronizer->registerClient($this->testSessionId, $clientId, $mockConnection);

        // Set initial route to create preserved states
        $_SESSION['rephp_current_route'][$this->testSessionId] = '/';

        // Perform navigation to create preserved states
        $message = new SyncMessage('navigation_request', [
            'url' => '/about',
            'method' => 'GET',
            'preserve_state' => true
        ]);

        $this->navigationService->handleNavigationRequest($this->testSessionId, $clientId, $message);

        // Verify states exist
        $statsBefore = $this->navigationService->getNavigationStats($this->testSessionId);
        $this->assertGreaterThan(0, $statsBefore['preserved_states_count']);

        // Clear navigation states
        $this->navigationService->clearNavigationStates($this->testSessionId);

        // Verify states were cleared
        $statsAfter = $this->navigationService->getNavigationStats($this->testSessionId);
        $this->assertEquals(0, $statsAfter['preserved_states_count']);
        $this->assertNull($statsAfter['current_route']);
    }
}

// Test components for navigation testing
class NavigationTestHomeComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>Home Page</h1><p>Welcome to the home page</p></div>';
    }
}

class NavigationTestAboutComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>About Page</h1><p>This is the about page</p></div>';
    }
}

class NavigationTestUserComponent extends Component
{
    public function render(): string
    {
        $userId = $this->getProp('id', 'unknown');
        return "<div><h1>User Profile</h1><p>User ID: {$userId}</p></div>";
    }
}

class NavigationTestContactComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>Contact Form</h1><p>Thank you for your message!</p></div>';
    }
}

class NavigationTestStatefulComponent extends Component
{
    public function render(): string
    {
        $counter = $this->getState()['counter'] ?? 0;
        return "<div><h1>Stateful Component</h1><p>Counter: {$counter}</p></div>";
    }
}
