<?php

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Rephp\Services\AjaxFallbackService;
use Rephp\Core\StateManager;
use Rephp\Core\ComponentManager;
use Rephp\Core\EventHandler;
use Rephp\Core\Component;

class AjaxFallbackServiceTest extends TestCase
{
    private AjaxFallbackService $ajaxService;
    private MockObject $stateManager;
    private MockObject $componentManager;
    private MockObject $eventHandler;
    
    protected function setUp(): void
    {
        $this->stateManager = $this->createMock(StateManager::class);
        $this->componentManager = $this->createMock(ComponentManager::class);
        $this->eventHandler = $this->createMock(EventHandler::class);
        
        $this->ajaxService = new AjaxFallbackService(
            $this->stateManager,
            $this->componentManager,
            $this->eventHandler
        );
    }
    
    public function testHandlePollWithNoMessages(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        $lastMessageId = 0;
        
        $result = $this->ajaxService->handlePoll($sessionId, $clientId, $lastMessageId);
        
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEmpty($result['messages']);
        $this->assertArrayHasKey('timestamp', $result);
    }
    
    public function testHandlePollWithQueuedMessages(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        
        // Queue some messages first
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'test',
            'payload' => ['data' => 'test1']
        ]);
        
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'test',
            'payload' => ['data' => 'test2']
        ]);
        
        $result = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['messages']);
        $this->assertEquals('test', $result['messages'][0]['type']);
        $this->assertEquals('test1', $result['messages'][0]['payload']['data']);
        $this->assertArrayHasKey('id', $result['messages'][0]);
        $this->assertArrayHasKey('timestamp', $result['messages'][0]);
    }
    
    public function testHandlePollWithLastMessageId(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        
        // Queue messages
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'test1',
            'payload' => ['data' => 'first']
        ]);
        
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'test2',
            'payload' => ['data' => 'second']
        ]);
        
        // Poll with last message ID = 1 (should only get second message)
        $result = $this->ajaxService->handlePoll($sessionId, $clientId, 1);
        
        $this->assertCount(1, $result['messages']);
        $this->assertEquals('test2', $result['messages'][0]['type']);
        $this->assertEquals('second', $result['messages'][0]['payload']['data']);
    }
    
    public function testHandleSendWithEventMessage(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        $componentId = 'test_component';
        
        // Mock component
        $mockComponent = $this->createMock(Component::class);
        $mockComponent->method('render')->willReturn('<div>Updated content</div>');
        
        $this->componentManager
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($mockComponent);
        
        // Set up event handler expectation BEFORE calling the method
        $this->eventHandler
            ->expects($this->once())
            ->method('handleEvent')
            ->with($sessionId, $componentId, 'click', ['button' => 'left']);
        
        $message = [
            'type' => 'event',
            'payload' => [
                'component_id' => $componentId,
                'event_type' => 'click',
                'handler' => 'handleClick',
                'event_data' => ['button' => 'left']
            ]
        ];
        
        $result = $this->ajaxService->handleSend($sessionId, $clientId, $message);
        
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('messages', $result);
    }
    
    public function testHandleSendWithPingMessage(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        
        $message = [
            'type' => 'ping',
            'payload' => ['timestamp' => time()]
        ];
        
        $result = $this->ajaxService->handleSend($sessionId, $clientId, $message);
        
        $this->assertTrue($result['success']);
        
        // Check that a pong message was queued
        $pollResult = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        $this->assertCount(1, $pollResult['messages']);
        $this->assertEquals('pong', $pollResult['messages'][0]['type']);
    }
    
    public function testHandleSendWithInvalidMessage(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        
        $message = [
            'type' => 'invalid_type',
            'payload' => [
                'invalid' => 'data'
            ]
        ];
        
        // This should succeed at the service level but not process anything meaningful
        $result = $this->ajaxService->handleSend($sessionId, $clientId, $message);
        
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('messages', $result);
    }
    
    public function testQueueMessage(): void
    {
        $sessionId = 'test_session';
        $message = [
            'type' => 'test',
            'payload' => ['data' => 'test']
        ];
        
        $this->ajaxService->queueMessage($sessionId, $message);
        
        $result = $this->ajaxService->handlePoll($sessionId, 'client', 0);
        
        $this->assertCount(1, $result['messages']);
        $this->assertEquals('test', $result['messages'][0]['type']);
        $this->assertArrayHasKey('id', $result['messages'][0]);
        $this->assertArrayHasKey('timestamp', $result['messages'][0]);
    }
    
    public function testQueueMessageLimitSize(): void
    {
        $sessionId = 'test_session';
        
        // Queue more than 100 messages
        for ($i = 0; $i < 105; $i++) {
            $this->ajaxService->queueMessage($sessionId, [
                'type' => 'test',
                'payload' => ['index' => $i]
            ]);
        }
        
        $result = $this->ajaxService->handlePoll($sessionId, 'client', 0);
        
        // Should only have 100 messages (oldest ones removed)
        $this->assertCount(100, $result['messages']);
        
        // First message should be index 5 (0-4 were removed)
        $this->assertEquals(5, $result['messages'][0]['payload']['index']);
    }
    
    public function testGetStats(): void
    {
        $sessionId1 = 'session1';
        $sessionId2 = 'session2';
        
        // Queue messages for different sessions
        $this->ajaxService->queueMessage($sessionId1, ['type' => 'test1']);
        $this->ajaxService->queueMessage($sessionId1, ['type' => 'test2']);
        $this->ajaxService->queueMessage($sessionId2, ['type' => 'test3']);
        
        $stats = $this->ajaxService->getStats();
        
        $this->assertArrayHasKey('active_sessions', $stats);
        $this->assertArrayHasKey('long_poll_connections', $stats);
        $this->assertArrayHasKey('total_queued_messages', $stats);
        
        $this->assertEquals(2, $stats['active_sessions']);
        $this->assertEquals(3, $stats['total_queued_messages']);
    }
    
    public function testCleanup(): void
    {
        // This test would require more complex mocking to test time-based cleanup
        // For now, just verify the method exists and doesn't throw
        $this->ajaxService->cleanup();
        $this->assertTrue(true); // If we get here, cleanup didn't throw
    }
    
    public function testHandleEventMessageWithMissingComponent(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        
        $this->componentManager
            ->method('getComponent')
            ->willReturn(null);
        
        $message = [
            'type' => 'event',
            'payload' => [
                'component_id' => 'missing_component',
                'event_type' => 'click',
                'handler' => 'handleClick'
            ]
        ];
        
        // Should not throw exception, but should handle gracefully
        $result = $this->ajaxService->handleSend($sessionId, $clientId, $message);
        
        $this->assertTrue($result['success']);
    }
    
    public function testHandleEventMessageWithRenderError(): void
    {
        $sessionId = 'test_session';
        $clientId = 'test_client';
        $componentId = 'test_component';
        
        // Mock component that throws during render
        $mockComponent = $this->createMock(Component::class);
        $mockComponent->method('render')->willThrowException(new \Exception('Render failed'));
        
        $this->componentManager
            ->method('getComponent')
            ->with($componentId)
            ->willReturn($mockComponent);
        
        $message = [
            'type' => 'event',
            'payload' => [
                'component_id' => $componentId,
                'event_type' => 'click',
                'handler' => 'handleClick'
            ]
        ];
        
        $result = $this->ajaxService->handleSend($sessionId, $clientId, $message);
        
        // Should still succeed at the service level
        $this->assertTrue($result['success']);
    }
}