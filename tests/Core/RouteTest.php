<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Route;
use Rephp\Core\RouteMatch;

class RouteTest extends TestCase
{
    public function testRouteCreation(): void
    {
        $route = new Route('GET', '/test', 'TestComponent', ['auth'], 'test.route');
        
        $this->assertEquals('GET', $route->getMethod());
        $this->assertEquals('/test', $route->getPattern());
        $this->assertEquals('TestComponent', $route->getComponentClass());
        $this->assertEquals(['auth'], $route->getMiddleware());
        $this->assertEquals('test.route', $route->getName());
    }

    public function testSetName(): void
    {
        $route = new Route('GET', '/test', 'TestComponent');
        $this->assertNull($route->getName());
        
        $route->setName('test.route');
        $this->assertEquals('test.route', $route->getName());
    }

    public function testMatchSimplePattern(): void
    {
        $route = new Route('GET', '/test', 'TestComponent');
        
        $match = $route->match('/test');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals('TestComponent', $match->getComponentClass());
        $this->assertEmpty($match->getParameters());
    }

    public function testMatchPatternWithParameter(): void
    {
        $route = new Route('GET', '/user/{id}', 'UserComponent');
        
        $match = $route->match('/user/123');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['id' => '123'], $match->getParameters());
    }

    public function testMatchPatternWithMultipleParameters(): void
    {
        $route = new Route('GET', '/user/{id}/post/{postId}', 'PostComponent');
        
        $match = $route->match('/user/123/post/456');
        
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['id' => '123', 'postId' => '456'], $match->getParameters());
    }

    public function testMatchPatternWithOptionalParameter(): void
    {
        $route = new Route('GET', '/posts/{page?}', 'PostsComponent');
        
        // Match without optional parameter
        $match = $route->match('/posts');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEmpty($match->getParameters());
        
        // Match with optional parameter
        $match = $route->match('/posts/2');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['page' => '2'], $match->getParameters());
    }

    public function testMatchPatternWithMultipleOptionalParameters(): void
    {
        $route = new Route('GET', '/posts/{category?}/{page?}', 'PostsComponent');
        
        // Match without optional parameters
        $match = $route->match('/posts');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEmpty($match->getParameters());
        
        // Match with first optional parameter
        $match = $route->match('/posts/tech');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['category' => 'tech'], $match->getParameters());
        
        // Match with both optional parameters
        $match = $route->match('/posts/tech/2');
        $this->assertInstanceOf(RouteMatch::class, $match);
        $this->assertEquals(['category' => 'tech', 'page' => '2'], $match->getParameters());
    }

    public function testNoMatchForDifferentPattern(): void
    {
        $route = new Route('GET', '/test', 'TestComponent');
        
        $match = $route->match('/different');
        
        $this->assertNull($match);
    }

    public function testNoMatchForIncompletePattern(): void
    {
        $route = new Route('GET', '/user/{id}', 'UserComponent');
        
        $match = $route->match('/user');
        
        $this->assertNull($match);
    }

    public function testGenerateUrlSimple(): void
    {
        $route = new Route('GET', '/test', 'TestComponent');
        
        $url = $route->generateUrl();
        
        $this->assertEquals('/test', $url);
    }

    public function testGenerateUrlWithParameters(): void
    {
        $route = new Route('GET', '/user/{id}', 'UserComponent');
        
        $url = $route->generateUrl(['id' => '123']);
        
        $this->assertEquals('/user/123', $url);
    }

    public function testGenerateUrlWithOptionalParameters(): void
    {
        $route = new Route('GET', '/posts/{category?}/{page?}', 'PostsComponent');
        
        // Without optional parameters
        $url = $route->generateUrl();
        $this->assertEquals('/posts', $url);
        
        // With first optional parameter
        $url = $route->generateUrl(['category' => 'tech']);
        $this->assertEquals('/posts/tech', $url);
        
        // With both optional parameters
        $url = $route->generateUrl(['category' => 'tech', 'page' => '2']);
        $this->assertEquals('/posts/tech/2', $url);
    }

    public function testGenerateUrlWithMissingRequiredParameter(): void
    {
        $route = new Route('GET', '/user/{id}', 'UserComponent');
        
        $url = $route->generateUrl();
        
        // Should leave placeholder in URL when parameter is missing
        $this->assertEquals('/user/{id}', $url);
    }
}