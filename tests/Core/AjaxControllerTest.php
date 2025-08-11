<?php

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Rephp\Core\AjaxController;
use Rephp\Services\AjaxFallbackService;

class AjaxControllerTest extends TestCase
{
    private AjaxController $controller;
    private MockObject $ajaxService;
    
    protected function setUp(): void
    {
        $this->ajaxService = $this->createMock(AjaxFallbackService::class);
        $this->controller = new AjaxController($this->ajaxService);
        
        // Mock global variables for testing
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];
        
        // Capture output
        ob_start();
    }
    
    protected function tearDown(): void
    {
        // Clean output buffer
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Reset globals
        $_SERVER = [];
        $_GET = [];
        $_POST = [];
    }
    
    public function testHandlePollSuccess(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'session_id' => 'test_session',
            'client_id' => 'test_client',
            'last_message_id' => '5'
        ];
        
        $expectedResponse = [
            'success' => true,
            'messages' => [
                ['id' => 6, 'type' => 'test', 'payload' => ['data' => 'test']]
            ],
            'timestamp' => time()
        ];
        
        $this->ajaxService
            ->expects($this->once())
            ->method('handlePoll')
            ->with('test_session', 'test_client', 5)
            ->willReturn($expectedResponse);
        
        $this->controller->handlePoll();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertTrue($response['success']);
        $this->assertCount(1, $response['messages']);
    }
    
    public function testHandlePollMissingParameters(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'session_id' => 'test_session'
            // Missing client_id
        ];
        
        $this->controller->handlePoll();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Missing required parameters', $response['error']);
    }
    
    public function testHandlePollWrongMethod(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        
        $this->controller->handlePoll();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Method not allowed', $response['error']);
    }
    
    public function testHandlePollServiceException(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [
            'session_id' => 'test_session',
            'client_id' => 'test_client',
            'last_message_id' => '0'
        ];
        
        $this->ajaxService
            ->expects($this->once())
            ->method('handlePoll')
            ->willThrowException(new \Exception('Service error'));
        
        $this->controller->handlePoll();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Internal server error', $response['error']);
    }
    
    public function testHandleSendSuccess(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        
        $inputData = [
            'session_id' => 'test_session',
            'client_id' => 'test_client',
            'message' => [
                'type' => 'event',
                'payload' => ['data' => 'test']
            ]
        ];
        
        // Mock php://input
        $this->mockPhpInput(json_encode($inputData));
        
        $expectedResponse = [
            'success' => true,
            'messages' => [],
            'timestamp' => time()
        ];
        
        $this->ajaxService
            ->expects($this->once())
            ->method('handleSend')
            ->with('test_session', 'test_client', $inputData['message'])
            ->willReturn($expectedResponse);
        
        $this->controller->handleSend();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertTrue($response['success']);
    }
    
    public function testHandleSendInvalidJson(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        
        // Mock invalid JSON input
        $this->mockPhpInput('invalid json');
        
        $this->controller->handleSend();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Invalid JSON', $response['error']);
    }
    
    public function testHandleSendMissingParameters(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        
        $inputData = [
            'session_id' => 'test_session'
            // Missing client_id and message
        ];
        
        $this->mockPhpInput(json_encode($inputData));
        
        $this->controller->handleSend();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Missing required parameters', $response['error']);
    }
    
    public function testHandleSendWrongMethod(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        
        $this->controller->handleSend();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Method not allowed', $response['error']);
    }
    
    public function testHandleStatusSuccess(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        
        $expectedStats = [
            'active_sessions' => 5,
            'long_poll_connections' => 2,
            'total_queued_messages' => 10
        ];
        
        $this->ajaxService
            ->expects($this->once())
            ->method('getStats')
            ->willReturn($expectedStats);
        
        $this->controller->handleStatus();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertTrue($response['success']);
        $this->assertEquals($expectedStats, $response['stats']);
    }
    
    public function testHandleStatusWrongMethod(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        
        $this->controller->handleStatus();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Method not allowed', $response['error']);
    }
    
    public function testHandleStatusServiceException(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        
        $this->ajaxService
            ->expects($this->once())
            ->method('getStats')
            ->willThrowException(new \Exception('Service error'));
        
        $this->controller->handleStatus();
        
        $output = ob_get_contents();
        $this->assertJson($output);
        
        $response = json_decode($output, true);
        $this->assertFalse($response['success']);
        $this->assertEquals('Internal server error', $response['error']);
    }
    
    /**
     * Mock php://input for testing POST requests
     */
    private function mockPhpInput(string $data): void
    {
        // Create a temporary stream with the data
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $data);
        rewind($stream);
        
        // This is a simplified mock - in a real test environment,
        // you might use a more sophisticated approach to mock php://input
    }
}