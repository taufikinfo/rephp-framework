<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\Router;
use Rephp\Core\Component;
use Rephp\Core\Middleware\AuthenticationMiddleware;

// Example components
class HomeComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>Welcome to the Home Page</h1></div>';
    }
}

class UserComponent extends Component
{
    public function render(): string
    {
        $userId = $this->getProp('id', 'unknown');
        return "<div><h1>User Profile</h1><p>User ID: {$userId}</p></div>";
    }
}

class PostComponent extends Component
{
    public function render(): string
    {
        $userId = $this->getProp('userId', 'unknown');
        $postId = $this->getProp('postId', 'unknown');
        return "<div><h1>Post Details</h1><p>User ID: {$userId}</p><p>Post ID: {$postId}</p></div>";
    }
}

class PostsComponent extends Component
{
    public function render(): string
    {
        $category = $this->getProp('category', 'all');
        $page = $this->getProp('page', '1');
        return "<div><h1>Posts</h1><p>Category: {$category}</p><p>Page: {$page}</p></div>";
    }
}

class ProtectedComponent extends Component
{
    public function render(): string
    {
        return '<div><h1>Protected Content</h1><p>You are authenticated!</p></div>';
    }
}

// Create router instance
$router = new Router();

// Add authentication middleware
$authMiddleware = new AuthenticationMiddleware(['authenticated_session_123']);
$router->addMiddleware('auth', [$authMiddleware, 'execute']);

// Define routes
$router->get('/', HomeComponent::class);
$router->get('/user/{id}', UserComponent::class);
$router->get('/user/{userId}/post/{postId}', PostComponent::class);
$router->get('/posts/{category?}/{page?}', PostsComponent::class);
$router->get('/protected', ProtectedComponent::class, ['auth']);

// Add named routes
$router->addNamedRoute('user.profile', 'GET', '/profile/{id}', UserComponent::class);

// Example usage
echo "=== Routing System Example ===\n\n";

// Test route matching
$testRoutes = [
    ['GET', '/'],
    ['GET', '/user/123'],
    ['GET', '/user/456/post/789'],
    ['GET', '/posts'],
    ['GET', '/posts/tech'],
    ['GET', '/posts/tech/2'],
    ['GET', '/protected'],
    ['GET', '/nonexistent']
];

foreach ($testRoutes as [$method, $url]) {
    echo "Testing: {$method} {$url}\n";
    
    $match = $router->match($method, $url);
    
    if ($match) {
        echo "  ✓ Matched: {$match->getComponentClass()}\n";
        
        if (!empty($match->getParameters())) {
            echo "  Parameters: " . json_encode($match->getParameters()) . "\n";
        }
        
        if (!empty($match->getMiddleware())) {
            echo "  Middleware: " . implode(', ', $match->getMiddleware()) . "\n";
        }
        
        try {
            // Try to dispatch the route
            $sessionId = in_array($url, ['/protected']) ? 'authenticated_session_123' : 'regular_session';
            $component = $router->dispatch($match, $sessionId);
            echo "  Component created successfully\n";
            echo "  Rendered: " . $component->render() . "\n";
        } catch (Exception $e) {
            echo "  ✗ Dispatch failed: " . $e->getMessage() . "\n";
        }
    } else {
        echo "  ✗ No match found\n";
    }
    
    echo "\n";
}

// Test URL generation
echo "=== URL Generation ===\n\n";

try {
    $userUrl = $router->generateUrl('user.profile', ['id' => '123']);
    echo "Generated URL for 'user.profile': {$userUrl}\n";
} catch (Exception $e) {
    echo "URL generation failed: " . $e->getMessage() . "\n";
}

echo "\n=== Router Statistics ===\n";
echo "Total routes: " . $router->getRouteCount() . "\n";
echo "Routes registered:\n";

foreach ($router->getRoutes() as $route) {
    $name = $route->getName() ? " (name: {$route->getName()})" : '';
    $middleware = !empty($route->getMiddleware()) ? ' [' . implode(', ', $route->getMiddleware()) . ']' : '';
    echo "  {$route->getMethod()} {$route->getPattern()} -> {$route->getComponentClass()}{$name}{$middleware}\n";
}