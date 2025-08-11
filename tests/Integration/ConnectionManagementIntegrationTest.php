<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Rephp\Services\AjaxFallbackService;
use Rephp\Core\AjaxController;
use Rephp\Core\StateManager;
use Rephp\Core\ComponentManager;
use Rephp\Core\EventHandler;

/**
 * Integration tests for connection management and fallback functionality
 */
class ConnectionManagementIntegrationTest extends TestCase
{
    private AjaxFallbackService $ajaxService;
    private AjaxController $controller;
    private StateManager $stateManager;
    private ComponentManager $componentManager;
    private EventHandler $eventHandler;
    
    protected function setUp(): void
    {
        $this->stateManager = new StateManager();
        $this->componentManager = new ComponentManager();
        $this->eventHandler = new EventHandler($this->componentManager, $this->stateManager);
        $this->ajaxService = new AjaxFallbackService(
            $this->stateManager,
            $this->componentManager,
            $this->eventHandler
        );
        $this->controller = new AjaxController($this->ajaxService);
        
        // Start output buffering for HTTP response testing
        ob_start();
    }
    
    protected function tearDown(): void
    {
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Reset globals
        $_SERVER = [];
        $_GET = [];
        $_POST = [];
    }
    
    public function testCompleteAjaxFallbackFlow(): void
    {
        $sessionId = 'integration_test_session';
        $clientId = 'integration_test_client';
        
        // Step 1: Initial poll should return empty messages
        $result = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        
        $this->assertTrue($result['success']);
        $this->assertEmpty($result['messages']);
        
        // Step 2: Send a ping message
        $pingMessage = [
            'type' => 'ping',
            'payload' => ['timestamp' => time()]
        ];
        
        $sendResult = $this->ajaxService->handleSend($sessionId, $clientId, $pingMessage);
        
        $this->assertTrue($sendResult['success']);
        
        // Step 3: Poll again should return pong message
        $pollResult = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        
        $this->assertTrue($pollResult['success']);
        $this->assertCount(1, $pollResult['messages']);
        $this->assertEquals('pong', $pollResult['messages'][0]['type']);
        
        // Step 4: Poll with last message ID should return no new messages
        $lastMessageId = $pollResult['messages'][0]['id'];
        $finalPoll = $this->ajaxService->handlePoll($sessionId, $clientId, $lastMessageId);
        
        $this->assertTrue($finalPoll['success']);
        $this->assertEmpty($finalPoll['messages']);
    }
    
    public function testMultipleSessionIsolation(): void
    {
        $session1 = 'session_1';
        $session2 = 'session_2';
        $client1 = 'client_1';
        $client2 = 'client_2';
        
        // Queue different messages for each session
        $this->ajaxService->queueMessage($session1, [
            'type' => 'test',
            'payload' => ['session' => 'one']
        ]);
        
        $this->ajaxService->queueMessage($session2, [
            'type' => 'test',
            'payload' => ['session' => 'two']
        ]);
        
        // Poll session 1
        $result1 = $this->ajaxService->handlePoll($session1, $client1, 0);
        $this->assertCount(1, $result1['messages']);
        $this->assertEquals('one', $result1['messages'][0]['payload']['session']);
        
        // Poll session 2
        $result2 = $this->ajaxService->handlePoll($session2, $client2, 0);
        $this->assertCount(1, $result2['messages']);
        $this->assertEquals('two', $result2['messages'][0]['payload']['session']);
    }
    
    public function testMessageQueueOrdering(): void
    {
        $sessionId = 'queue_test_session';
        $clientId = 'queue_test_client';
        
        // Queue messages in order
        for ($i = 1; $i <= 5; $i++) {
            $this->ajaxService->queueMessage($sessionId, [
                'type' => 'ordered_test',
                'payload' => ['order' => $i]
            ]);
        }
        
        // Poll all messages
        $result = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        
        $this->assertCount(5, $result['messages']);
        
        // Verify order is maintained
        for ($i = 0; $i < 5; $i++) {
            $this->assertEquals($i + 1, $result['messages'][$i]['payload']['order']);
            $this->assertGreaterThan(0, $result['messages'][$i]['id']);
            
            // Verify IDs are sequential
            if ($i > 0) {
                $this->assertGreaterThan(
                    $result['messages'][$i - 1]['id'],
                    $result['messages'][$i]['id']
                );
            }
        }
    }
    
    public function testHttpControllerIntegration(): void
    {
        // Test poll endpoint
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'session_id' => 'http_test_session',
            'client_id' => 'http_test_client',
            'last_message_id' => '0'
        ];
        
        $this->controller->handlePoll();
        
        $output = ob_get_contents();
        ob_clean(); // Clear buffer for next test
        
        $this->assertJson($output);
        $response = json_decode($output, true);
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('messages', $response);
        
        // Test send endpoint
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = []; // Clear GET params
        
        // Mock POST input
        $postData = [
            'session_id' => 'http_test_session',
            'client_id' => 'http_test_client',
            'message' => [
                'type' => 'ping',
                'payload' => ['timestamp' => time()]
            ]
        ];
        
        // Simulate POST input (in real test, you'd mock php://input)
        $sendResult = $this->ajaxService->handleSend(
            $postData['session_id'],
            $postData['client_id'],
            $postData['message']
        );
        
        $this->assertTrue($sendResult['success']);
    }
    
    public function testConnectionReliabilityScenario(): void
    {
        $sessionId = 'reliability_test';
        $clientId = 'reliability_client';
        
        // Simulate a scenario where client disconnects and reconnects
        
        // 1. Client sends some messages
        $this->ajaxService->handleSend($sessionId, $clientId, [
            'type' => 'event',
            'payload' => ['action' => 'button_click']
        ]);
        
        // 2. Queue some server-side updates
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'state_update',
            'payload' => ['component_id' => 'test', 'state' => ['count' => 1]]
        ]);
        
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'state_update',
            'payload' => ['component_id' => 'test', 'state' => ['count' => 2]]
        ]);
        
        // 3. Client reconnects and polls for missed messages
        $result = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        
        $this->assertTrue($result['success']);
        $this->assertGreaterThanOrEqual(2, count($result['messages']));
        
        // 4. Verify client can continue from last received message
        $lastId = end($result['messages'])['id'];
        
        // Queue another message
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'state_update',
            'payload' => ['component_id' => 'test', 'state' => ['count' => 3]]
        ]);
        
        // Poll with last ID
        $incrementalResult = $this->ajaxService->handlePoll($sessionId, $clientId, $lastId);
        
        $this->assertTrue($incrementalResult['success']);
        $this->assertCount(1, $incrementalResult['messages']);
        $this->assertEquals(3, $incrementalResult['messages'][0]['payload']['state']['count']);
    }
    
    public function testErrorHandlingAndRecovery(): void
    {
        $sessionId = 'error_test_session';
        $clientId = 'error_test_client';
        
        // Test handling of malformed event message
        $malformedMessage = [
            'type' => 'event',
            'payload' => [
                // Missing required fields
                'incomplete' => 'data'
            ]
        ];
        
        $result = $this->ajaxService->handleSend($sessionId, $clientId, $malformedMessage);
        
        // Should handle gracefully without throwing
        $this->assertTrue($result['success']);
        
        // Test that service continues to work after error
        $validMessage = [
            'type' => 'ping',
            'payload' => ['timestamp' => time()]
        ];
        
        $validResult = $this->ajaxService->handleSend($sessionId, $clientId, $validMessage);
        $this->assertTrue($validResult['success']);
        
        // Verify pong was queued
        $pollResult = $this->ajaxService->handlePoll($sessionId, $clientId, 0);
        $this->assertCount(1, $pollResult['messages']);
        $this->assertEquals('pong', $pollResult['messages'][0]['type']);
    }
    
    public function testServiceStatistics(): void
    {
        // Create activity across multiple sessions
        $sessions = ['stats_session_1', 'stats_session_2', 'stats_session_3'];
        
        foreach ($sessions as $sessionId) {
            $this->ajaxService->queueMessage($sessionId, [
                'type' => 'test',
                'payload' => ['session' => $sessionId]
            ]);
        }
        
        $stats = $this->ajaxService->getStats();
        
        $this->assertArrayHasKey('active_sessions', $stats);
        $this->assertArrayHasKey('long_poll_connections', $stats);
        $this->assertArrayHasKey('total_queued_messages', $stats);
        
        $this->assertEquals(3, $stats['active_sessions']);
        $this->assertEquals(3, $stats['total_queued_messages']);
        $this->assertEquals(0, $stats['long_poll_connections']); // No active long polls in this test
    }
    
    public function testCleanupFunctionality(): void
    {
        $sessionId = 'cleanup_test_session';
        
        // Add some messages
        $this->ajaxService->queueMessage($sessionId, [
            'type' => 'test',
            'payload' => ['data' => 'test']
        ]);
        
        // Verify messages exist
        $beforeStats = $this->ajaxService->getStats();
        $this->assertGreaterThan(0, $beforeStats['total_queued_messages']);
        
        // Run cleanup (in real scenario, this would clean based on time)
        $this->ajaxService->cleanup();
        
        // Verify cleanup ran without errors
        $afterStats = $this->ajaxService->getStats();
        $this->assertIsArray($afterStats);
    }
}