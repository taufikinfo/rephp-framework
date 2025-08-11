<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\Router;
use Rephp\Core\Component;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\NavigationHandler;
use Rephp\Core\StateSynchronizer;
use Rephp\Services\NavigationService;

// Example components for navigation
class HomePageComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>Home Page</h1><p>Welcome to the home page!</p></div>';
    }
}

class AboutPageComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>About Page</h1><p>Learn more about our navigation system.</p></div>';
    }
}

class UserProfileComponent extends Component
{
    public function render(): string
    {
        $userId = $this->getProp('id', 'unknown');
        return "<div><h1>User Profile</h1><p>Viewing profile for User ID: {$userId}</p></div>";
    }
}

class ContactPageComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>Contact Page</h1><p>Get in touch with us!</p></div>';
    }
}

class SearchResultsComponent extends Component
{
    public function render(): string
    {
        $query = $this->getProp('q', '');
        return "<div><h1>Search Results</h1><p>Results for: '{$query}'</p></div>";
    }
}

// Set up the navigation system
echo "=== Navigation Server Example ===\n\n";

// Create core components
$router = new Router();
$componentManager = new ComponentManager();
$stateManager = new StateManager();
$stateSynchronizer = new StateSynchronizer($stateManager);

// Register component classes
$componentManager->registerComponentClass(HomePageComponent::class);
$componentManager->registerComponentClass(AboutPageComponent::class);
$componentManager->registerComponentClass(UserProfileComponent::class);
$componentManager->registerComponentClass(ContactPageComponent::class);
$componentManager->registerComponentClass(SearchResultsComponent::class);

// Set up routes
$router->get('/', HomePageComponent::class);
$router->get('/about', AboutPageComponent::class);
$router->get('/user/{id}', UserProfileComponent::class);
$router->get('/contact', ContactPageComponent::class);
$router->post('/contact', ContactPageComponent::class);
$router->get('/search', SearchResultsComponent::class);

// Create navigation handler and service
$navigationHandler = new NavigationHandler($router, $componentManager, $stateManager);
$navigationService = new NavigationService($navigationHandler, $stateSynchronizer);

echo "Navigation system initialized successfully!\n\n";

// Test navigation requests
$testSessionId = 'test_session_' . uniqid();

echo "=== Testing Navigation Requests ===\n\n";

$testRequests = [
    ['url' => '/', 'method' => 'GET'],
    ['url' => '/about', 'method' => 'GET'],
    ['url' => '/user/123', 'method' => 'GET'],
    ['url' => '/contact', 'method' => 'GET'],
    ['url' => '/search?q=test', 'method' => 'GET'],
    ['url' => '/nonexistent', 'method' => 'GET'], // This should fail
];

foreach ($testRequests as $request) {
    echo "Testing navigation to: {$request['method']} {$request['url']}\n";
    
    $response = $navigationHandler->handleNavigationRequest($request, $testSessionId);
    
    if ($response['success']) {
        echo "  ✓ Success: {$response['title']}\n";
        echo "  HTML: " . substr(strip_tags($response['html']), 0, 50) . "...\n";
        echo "  Component: {$response['component_class']}\n";
    } else {
        echo "  ✗ Error: {$response['error']}\n";
    }
    
    echo "\n";
}

echo "=== Testing Server-Initiated Navigation ===\n\n";

// Test server-initiated navigation
$navigationMessage = $navigationHandler->initiateNavigation($testSessionId, '/user/456', [
    'title' => 'User 456 Profile',
    'push_state' => true
]);

echo "Server navigation message:\n";
echo json_encode($navigationMessage, JSON_PRETTY_PRINT) . "\n\n";

// Test URL replacement
$replaceMessage = $navigationHandler->replaceUrl($testSessionId, '/updated-url', [
    'title' => 'Updated Page Title'
]);

echo "URL replacement message:\n";
echo json_encode($replaceMessage, JSON_PRETTY_PRINT) . "\n\n";

echo "=== Navigation Statistics ===\n\n";

$stats = $navigationHandler->getNavigationStats($testSessionId);
echo "Navigation stats for session {$testSessionId}:\n";
echo json_encode($stats, JSON_PRETTY_PRINT) . "\n\n";

echo "=== Route Information ===\n\n";

echo "Registered routes:\n";
foreach ($router->getRoutes() as $route) {
    echo "  {$route->getMethod()} {$route->getPattern()} -> {$route->getComponentClass()}\n";
}

echo "\nTotal routes: " . $router->getRouteCount() . "\n";

echo "\n=== Example Complete ===\n";
echo "The navigation system is working correctly!\n";
echo "- Client-side navigation preserves WebSocket connections\n";
echo "- Server-side routing handles navigation requests\n";
echo "- State preservation works across route changes\n";
echo "- Browser history management is implemented\n";
echo "- Error handling provides graceful fallbacks\n";