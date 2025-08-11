<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\RouteMatch;

class RouteMatchTest extends TestCase
{
    public function testRouteMatchCreation(): void
    {
        $match = new RouteMatch(
            'TestComponent',
            ['id' => '123', 'name' => 'test'],
            ['auth', 'validate'],
            'test.route'
        );
        
        $this->assertEquals('TestComponent', $match->getComponentClass());
        $this->assertEquals(['id' => '123', 'name' => 'test'], $match->getParameters());
        $this->assertEquals(['auth', 'validate'], $match->getMiddleware());
        $this->assertEquals('test.route', $match->getName());
    }

    public function testGetParameter(): void
    {
        $match = new RouteMatch('TestComponent', ['id' => '123', 'name' => 'test']);
        
        $this->assertEquals('123', $match->getParameter('id'));
        $this->assertEquals('test', $match->getParameter('name'));
        $this->assertNull($match->getParameter('nonexistent'));
        $this->assertEquals('default', $match->getParameter('nonexistent', 'default'));
    }

    public function testHasParameter(): void
    {
        $match = new RouteMatch('TestComponent', ['id' => '123', 'name' => 'test']);
        
        $this->assertTrue($match->hasParameter('id'));
        $this->assertTrue($match->hasParameter('name'));
        $this->assertFalse($match->hasParameter('nonexistent'));
    }

    public function testEmptyRouteMatch(): void
    {
        $match = new RouteMatch('TestComponent');
        
        $this->assertEquals('TestComponent', $match->getComponentClass());
        $this->assertEmpty($match->getParameters());
        $this->assertEmpty($match->getMiddleware());
        $this->assertNull($match->getName());
    }
}