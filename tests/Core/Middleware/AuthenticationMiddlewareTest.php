<?php

declare(strict_types=1);

namespace Tests\Core\Middleware;

use PHPUnit\Framework\TestCase;
use Rephp\Core\Middleware\AuthenticationMiddleware;

class AuthenticationMiddlewareTest extends TestCase
{
    private AuthenticationMiddleware $middleware;

    protected function setUp(): void
    {
        $this->middleware = new AuthenticationMiddleware();
    }

    public function testExecuteWithUnauthenticatedSession(): void
    {
        $result = $this->middleware->execute([], 'session123');
        
        $this->assertFalse($result);
    }

    public function testExecuteWithAuthenticatedSession(): void
    {
        $this->middleware->addAuthenticatedSession('session123');
        
        $result = $this->middleware->execute([], 'session123');
        
        $this->assertTrue($result);
    }

    public function testAddAuthenticatedSession(): void
    {
        $this->assertFalse($this->middleware->isAuthenticated('session123'));
        
        $this->middleware->addAuthenticatedSession('session123');
        
        $this->assertTrue($this->middleware->isAuthenticated('session123'));
    }

    public function testAddDuplicateAuthenticatedSession(): void
    {
        $this->middleware->addAuthenticatedSession('session123');
        $this->middleware->addAuthenticatedSession('session123');
        
        // Should not add duplicates
        $this->assertTrue($this->middleware->isAuthenticated('session123'));
    }

    public function testRemoveAuthenticatedSession(): void
    {
        $this->middleware->addAuthenticatedSession('session123');
        $this->assertTrue($this->middleware->isAuthenticated('session123'));
        
        $this->middleware->removeAuthenticatedSession('session123');
        
        $this->assertFalse($this->middleware->isAuthenticated('session123'));
    }

    public function testRemoveNonExistentSession(): void
    {
        // Should not throw error when removing non-existent session
        $this->middleware->removeAuthenticatedSession('nonexistent');
        
        $this->assertFalse($this->middleware->isAuthenticated('nonexistent'));
    }

    public function testIsAuthenticated(): void
    {
        $this->assertFalse($this->middleware->isAuthenticated('session123'));
        
        $this->middleware->addAuthenticatedSession('session123');
        
        $this->assertTrue($this->middleware->isAuthenticated('session123'));
        $this->assertFalse($this->middleware->isAuthenticated('session456'));
    }

    public function testConstructorWithPreAuthenticatedSessions(): void
    {
        $middleware = new AuthenticationMiddleware(['session123', 'session456']);
        
        $this->assertTrue($middleware->isAuthenticated('session123'));
        $this->assertTrue($middleware->isAuthenticated('session456'));
        $this->assertFalse($middleware->isAuthenticated('session789'));
    }
}