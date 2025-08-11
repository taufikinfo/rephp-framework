<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Router;
use Rephp\Core\Route;
use Rephp\Core\RouteMatch;
use Rephp\Core\Component;
use Rephp\Core\Exception\RouteNotFoundException;
use Rephp\Core\Exception\InvalidRouteException;

class RouterTestComponent extends Component
{
    public function render(): string
    {
        return '<div>Test Component</div>';
    }
}

class TestComponentWithParams extends Component
{
    public function render(): string
    {
        $id = $this->getProp('id', 'default');
        return "<div>Component ID: {$id}</div>";
    }
}

class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
    }

    public function testAddRoute(): void
    {
        $this->router->addRoute('GET', '/test', RouterTestComponent::class);
        
        $routes = $this->router->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertInstanceOf(Route::class, $routes[0]);
        $this->assertEquals('GET', $routes[0]->getMethod());
        $this->assertEquals('/test', $routes[0]->getPattern());
        $this->assertEquals(RouterTestComponent::class, $routes[0]->getComponentClass());
    }

    public function testAddRouteWithInvalidComponent(): void
    {
        $this->expectException(InvalidRouteException::class);
        $this->router->addRoute('GET', '/test', 'NonExistentClass');
    }

    public function testAddRouteWithNonComponentClass(): void
    {
        $this->expectException(InvalidRouteException::class);
        $this->router->addRoute('GET', '/test', \stdClass::class);
    }

    public function testGetRoute(): void
    {
        $this->router->get('/test', RouterTestComponent::class);
        
        $routes = $this->router->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertEquals('GET', $routes[0]->getMethod());
    }

    public function testPostRoute(): void
    {
        $this->router->post('/test', RouterTestComponent::class);
        
        $routes = $this->router->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertEquals('POST', $routes[0]->getMethod());
    }

    public function testPutRoute(): void
    {
        $this->router->put('/test', RouterTestComponent::class);
        
        $routes = $this->router->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertEquals('PUT', $routes[0]->getMethod());
    }

    public function testDeleteRoute(): void
    {
        $this->router->delete('/test', RouterTestComponent::class);
        
        $routes = $this->router->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertEquals('DELETE', $routes[0]->getMethod());
    }

    public function testMatchSimpleRoute(): void
    {
        $this->router->get('/test', RouterTestComponent::class);
        
        $match = $this->router->match('GET', '/test');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(RouterTestComponent::class, $match->getComponentClass());
        $this->assertEmpty($match->getParameters());
    }

    public function testMatchRouteWithParameters(): void
    {
        $this->router->get('/user/{id}', TestComponentWithParams::class);
        
        $match = $this->router->match('GET', '/user/123');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(TestComponentWithParams::class, $match->getComponentClass());
        $this->assertEquals(['id' => '123'], $match->getParameters());
        $this->assertEquals('123', $match->getParameter('id'));
        $this->assertTrue($match->hasParameter('id'));
        $this->assertFalse($match->hasParameter('name'));
    }

    public function testMatchRouteWithMultipleParameters(): void
    {
        $this->router->get('/user/{id}/post/{postId}', TestComponentWithParams::class);
        
        $match = $this->router->match('GET', '/user/123/post/456');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['id' => '123', 'postId' => '456'], $match->getParameters());
    }

    public function testMatchRouteWithOptionalParameters(): void
    {
        $this->router->get('/user/{id}/posts/{page?}', TestComponentWithParams::class);
        
        // Match without optional parameter
        $match = $this->router->match('GET', '/user/123/posts');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['id' => '123'], $match->getParameters());
        
        // Match with optional parameter
        $match = $this->router->match('GET', '/user/123/posts/2');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['id' => '123', 'page' => '2'], $match->getParameters());
    }

    public function testMatchNonExistentRoute(): void
    {
        $this->router->get('/test', RouterTestComponent::class);
        
        $match = $this->router->match('GET', '/nonexistent');
        
        $this->assertNull($match);
    }

    public function testMatchWrongMethod(): void
    {
        $this->router->get('/test', RouterTestComponent::class);
        
        $match = $this->router->match('POST', '/test');
        
        $this->assertNull($match);
    }

    public function testAddMiddleware(): void
    {
        $middleware = function($params, $sessionId) { return true; };
        $this->router->addMiddleware('auth', $middleware);
        
        $retrievedMiddleware = $this->router->getMiddleware('auth');
        $this->assertSame($middleware, $retrievedMiddleware);
    }

    public function testGetNonExistentMiddleware(): void
    {
        $middleware = $this->router->getMiddleware('nonexistent');
        $this->assertNull($middleware);
    }

    public function testRouteWithMiddleware(): void
    {
        $this->router->addMiddleware('auth', function($params, $sessionId) { return true; });
        $this->router->get('/protected', RouterTestComponent::class, ['auth']);
        
        $match = $this->router->match('GET', '/protected');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['auth'], $match->getMiddleware());
    }

    public function testAddNamedRoute(): void
    {
        $this->router->addNamedRoute('test.route', 'GET', '/test', RouterTestComponent::class);
        
        $routes = $this->router->getRoutes();
        $this->assertCount(1, $routes);
        $this->assertEquals('test.route', $routes[0]->getName());
    }

    public function testGenerateUrlForNamedRoute(): void
    {
        $this->router->addNamedRoute('user.show', 'GET', '/user/{id}', TestComponentWithParams::class);
        
        $url = $this->router->generateUrl('user.show', ['id' => '123']);
        
        $this->assertEquals('/user/123', $url);
    }

    public function testGenerateUrlForNonExistentRoute(): void
    {
        $this->expectException(RouteNotFoundException::class);
        $this->router->generateUrl('nonexistent');
    }

    public function testDispatchRoute(): void
    {
        $this->router->get('/user/{id}', TestComponentWithParams::class);
        $match = $this->router->match('GET', '/user/123');
        
        $component = $this->router->dispatch($match, 'session123');
        
        $this->assertInstanceOf(TestComponentWithParams::class, $component);
        $this->assertEquals('session123', $component->getSessionId());
        $this->assertEquals('123', $component->getProp('id'));
    }

    public function testDispatchRouteWithMiddleware(): void
    {
        $middlewareExecuted = false;
        $this->router->addMiddleware('test', function($params, $sessionId) use (&$middlewareExecuted) {
            $middlewareExecuted = true;
            return true;
        });
        
        $this->router->get('/test', RouterTestComponent::class, ['test']);
        $match = $this->router->match('GET', '/test');
        
        $component = $this->router->dispatch($match, 'session123');
        
        $this->assertTrue($middlewareExecuted);
        $this->assertInstanceOf(RouterTestComponent::class, $component);
    }

    public function testDispatchRouteWithRejectingMiddleware(): void
    {
        $this->router->addMiddleware('reject', function($params, $sessionId) {
            return false;
        });
        
        $this->router->get('/test', RouterTestComponent::class, ['reject']);
        $match = $this->router->match('GET', '/test');
        
        $this->expectException(\RuntimeException::class);
        $this->router->dispatch($match, 'session123');
    }

    public function testClearRoutes(): void
    {
        $this->router->get('/test1', RouterTestComponent::class);
        $this->router->get('/test2', RouterTestComponent::class);
        
        $this->assertEquals(2, $this->router->getRouteCount());
        
        $this->router->clearRoutes();
        
        $this->assertEquals(0, $this->router->getRouteCount());
        $this->assertEmpty($this->router->getRoutes());
    }

    public function testCaseInsensitiveMethodMatching(): void
    {
        $this->router->get('/test', RouterTestComponent::class);
        
        $match = $this->router->match('get', '/test');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
    }
}