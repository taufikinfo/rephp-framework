<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Component;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\EventHandler;
use Rephp\Core\TemplateEngine;
use Rephp\Core\WebSocketServer;
use Rephp\Core\Router;
use Rephp\Services\SecurityService;

/**
 * Integration tests for complete user workflows
 * Tests end-to-end user interactions from component creation to state updates
 * 
 * Requirements: 10.3 - Browser compatibility and modern PHP features
 * Requirements: 10.1 - Performance requirements (sub-100ms response times)
 */
class CompleteUserWorkflowTest extends TestCase
{
    private ComponentManager $componentManager;
    private StateManager $stateManager;
    private EventHandler $eventHandler;
    private TemplateEngine $templateEngine;
    private Router $router;
    private SecurityService $securityService;
    private string $testSessionId;

    protected function setUp(): void
    {
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
        $this->eventHandler = new EventHandler($this->componentManager, $this->stateManager);
        $this->templateEngine = new TemplateEngine();
        $this->router = new Router();
        $this->securityService = new SecurityService();
        $this->testSessionId = 'test_session_' . uniqid();
    }

    /**
     * Test complete user workflow: Component creation -> State binding -> Event handling -> DOM update
     * Requirements: 1.1, 1.2, 2.1, 2.2, 3.1, 3.4, 4.4
     */
    public function testCompleteComponentLifecycleWorkflow(): void
    {
        $startTime = microtime(true);

        // Step 1: Create a test component
        $component = $this->createTestComponent();
        $this->assertInstanceOf(Component::class, $component);

        // Step 2: Register component with manager
        $componentId = $this->componentManager->createComponent(TestComponent::class, [
            'title' => 'Test Component',
            'count' => 0
        ]);
        $this->assertNotEmpty($componentId);

        // Step 3: Verify initial state is set
        $initialState = $this->stateManager->getState($this->testSessionId, $componentId);
        $this->assertEquals('Test Component', $initialState['title']);
        $this->assertEquals(0, $initialState['count']);

        // Step 4: Render component template
        $renderedHtml = $this->templateEngine->render($component);
        $this->assertStringContainsString('Test Component', $renderedHtml);
        $this->assertStringContainsString('onclick="handleClick"', $renderedHtml);

        // Step 5: Simulate user event (button click)
        $eventData = [
            'type' => 'click',
            'target' => 'increment-button',
            'data' => []
        ];

        $this->eventHandler->handleEvent($this->testSessionId, $componentId, 'handleClick', $eventData);

        // Step 6: Verify state was updated
        $updatedState = $this->stateManager->getState($this->testSessionId, $componentId);
        $this->assertEquals(1, $updatedState['count']);

        // Step 7: Verify component re-renders with new state
        $updatedComponent = $this->componentManager->getComponent($componentId);
        $updatedHtml = $this->templateEngine->render($updatedComponent);
        $this->assertStringContainsString('Count: 1', $updatedHtml);

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000; // Convert to milliseconds

        // Requirement 10.1: Response time should be under 100ms
        $this->assertLessThan(100, $responseTime, 'Complete workflow should complete in under 100ms');
    }

    /**
     * Test multi-component interaction workflow
     * Requirements: 2.4, 4.3, 6.2
     */
    public function testMultiComponentInteractionWorkflow(): void
    {
        $startTime = microtime(true);

        // Create parent and child components
        $parentId = $this->componentManager->createComponent(ParentComponent::class, [
            'message' => 'Hello from parent'
        ]);
        
        $childId = $this->componentManager->createComponent(ChildComponent::class, [
            'parentId' => $parentId,
            'value' => 'Initial value'
        ]);

        // Simulate child component updating parent state
        $this->eventHandler->handleEvent($this->testSessionId, $childId, 'updateParent', [
            'newMessage' => 'Updated by child'
        ]);

        // Verify parent state was updated
        $parentState = $this->stateManager->getState($this->testSessionId, $parentId);
        $this->assertEquals('Updated by child', $parentState['message']);

        // Verify state synchronization between components
        $childState = $this->stateManager->getState($this->testSessionId, $childId);
        $this->assertEquals($parentId, $childState['parentId']);

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000;
        $this->assertLessThan(100, $responseTime, 'Multi-component interaction should complete in under 100ms');
    }

    /**
     * Test routing and navigation workflow
     * Requirements: 5.1, 5.2, 5.3, 5.5
     */
    public function testRoutingNavigationWorkflow(): void
    {
        $startTime = microtime(true);

        // Register routes
        $this->router->addRoute('/home', HomeComponent::class);
        $this->router->addRoute('/profile/{id}', ProfileComponent::class);

        // Test route matching
        $homeMatch = $this->router->match('/home');
        $this->assertEquals(HomeComponent::class, $homeMatch['component']);

        $profileMatch = $this->router->match('/profile/123');
        $this->assertEquals(ProfileComponent::class, $profileMatch['component']);
        $this->assertEquals('123', $profileMatch['params']['id']);

        // Test component instantiation from route
        $homeComponentId = $this->componentManager->createComponent($homeMatch['component']);
        $this->assertNotEmpty($homeComponentId);

        $profileComponentId = $this->componentManager->createComponent(
            $profileMatch['component'], 
            $profileMatch['params']
        );
        $this->assertNotEmpty($profileComponentId);

        // Verify route parameters are passed to component
        $profileState = $this->stateManager->getState($this->testSessionId, $profileComponentId);
        $this->assertEquals('123', $profileState['id']);

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000;
        $this->assertLessThan(100, $responseTime, 'Routing workflow should complete in under 100ms');
    }

    /**
     * Test security workflow with input validation and CSRF protection
     * Requirements: 9.1, 9.2, 9.4
     */
    public function testSecurityWorkflow(): void
    {
        $startTime = microtime(true);

        // Create component with security-sensitive operations
        $componentId = $this->componentManager->createComponent(SecureComponent::class);

        // Test input sanitization
        $maliciousInput = '<script>alert("xss")</script>';
        $sanitizedInput = $this->securityService->sanitizeInput($maliciousInput);
        $this->assertStringNotContainsString('<script>', $sanitizedInput);

        // Test CSRF token validation
        $csrfToken = $this->securityService->generateCsrfToken($this->testSessionId);
        $this->assertTrue($this->securityService->validateCsrfToken($this->testSessionId, $csrfToken));

        // Test secure event handling
        $eventData = [
            'type' => 'submit',
            'data' => ['input' => $sanitizedInput],
            'csrfToken' => $csrfToken
        ];

        $this->eventHandler->handleEvent($this->testSessionId, $componentId, 'handleSecureSubmit', $eventData);

        // Verify secure data was processed
        $componentState = $this->stateManager->getState($this->testSessionId, $componentId);
        $this->assertStringNotContainsString('<script>', $componentState['processedInput']);

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000;
        $this->assertLessThan(100, $responseTime, 'Security workflow should complete in under 100ms');
    }

    /**
     * Test session management and state persistence workflow
     * Requirements: 6.1, 6.2, 6.3
     */
    public function testSessionStateWorkflow(): void
    {
        $startTime = microtime(true);

        // Create component with persistent state
        $componentId = $this->componentManager->createComponent(StatefulComponent::class, [
            'data' => ['key1' => 'value1', 'key2' => 'value2']
        ]);

        // Modify state
        $this->stateManager->setState($this->testSessionId, $componentId, [
            'data' => ['key1' => 'updated_value1', 'key3' => 'value3']
        ]);

        // Simulate session disconnect and reconnect
        $this->stateManager->persistSession($this->testSessionId);
        $restoredState = $this->stateManager->restoreSession($this->testSessionId);

        // Verify state persistence
        $this->assertArrayHasKey($componentId, $restoredState);
        $this->assertEquals('updated_value1', $restoredState[$componentId]['data']['key1']);
        $this->assertEquals('value3', $restoredState[$componentId]['data']['key3']);

        // Test state cleanup on session expiry
        $this->stateManager->expireSession($this->testSessionId);
        $expiredState = $this->stateManager->getState($this->testSessionId, $componentId);
        $this->assertEmpty($expiredState);

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000;
        $this->assertLessThan(100, $responseTime, 'Session state workflow should complete in under 100ms');
    }

    private function createTestComponent(): Component
    {
        return new class extends Component {
            protected array $state = [
                'title' => 'Test Component',
                'count' => 0
            ];

            public function render(): string
            {
                return sprintf(
                    '<div><h1>%s</h1><p>Count: %d</p><button onclick="handleClick">Increment</button></div>',
                    $this->state['title'],
                    $this->state['count']
                );
            }

            public function handleClick(): void
            {
                $this->setState(['count' => $this->state['count'] + 1]);
            }
        };
    }
}

// Test component classes
class TestComponent extends Component
{
    protected array $state = ['title' => '', 'count' => 0];

    public function render(): string
    {
        return sprintf(
            '<div><h1>%s</h1><p>Count: %d</p><button onclick="handleClick">Increment</button></div>',
            $this->state['title'],
            $this->state['count']
        );
    }

    public function handleClick(): void
    {
        $this->setState(['count' => $this->state['count'] + 1]);
    }
}

class ParentComponent extends Component
{
    protected array $state = ['message' => ''];

    public function render(): string
    {
        return sprintf('<div class="parent">%s</div>', $this->state['message']);
    }
}

class ChildComponent extends Component
{
    protected array $state = ['parentId' => '', 'value' => ''];

    public function render(): string
    {
        return sprintf('<div class="child">%s</div>', $this->state['value']);
    }

    public function updateParent(array $data): void
    {
        // Logic to update parent component would go here
        $this->setState(['value' => 'Updated parent']);
    }
}

class HomeComponent extends Component
{
    public function render(): string
    {
        return '<div class="home">Welcome Home</div>';
    }
}

class ProfileComponent extends Component
{
    protected array $state = ['id' => ''];

    public function render(): string
    {
        return sprintf('<div class="profile">Profile ID: %s</div>', $this->state['id']);
    }
}

class SecureComponent extends Component
{
    protected array $state = ['processedInput' => ''];

    public function render(): string
    {
        return sprintf('<div class="secure">%s</div>', $this->state['processedInput']);
    }

    public function handleSecureSubmit(array $data): void
    {
        $this->setState(['processedInput' => $data['data']['input']]);
    }
}

class StatefulComponent extends Component
{
    protected array $state = ['data' => []];

    public function render(): string
    {
        return '<div class="stateful">' . json_encode($this->state['data']) . '</div>';
    }
}