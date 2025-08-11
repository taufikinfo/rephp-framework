<?php

namespace Rephp\Core;

use Rephp\Services\AjaxFallbackService;

/**
 * AJAX Controller
 * 
 * Handles AJAX requests for WebSocket fallback functionality.
 */
class AjaxController
{
    private AjaxFallbackService $ajaxService;
    
    public function __construct(AjaxFallbackService $ajaxService)
    {
        $this->ajaxService = $ajaxService;
    }
    
    /**
     * Handle AJAX poll request
     */
    public function handlePoll(): void
    {
        $this->setCorsHeaders();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->sendError('Method not allowed', 405);
            return;
        }
        
        $sessionId = $_GET['session_id'] ?? '';
        $clientId = $_GET['client_id'] ?? '';
        $lastMessageId = (int)($_GET['last_message_id'] ?? 0);
        
        if (empty($sessionId) || empty($clientId)) {
            $this->sendError('Missing required parameters', 400);
            return;
        }
        
        try {
            $response = $this->ajaxService->handlePoll($sessionId, $clientId, $lastMessageId);
            $this->sendJson($response);
            
        } catch (\Exception $e) {
            error_log("AJAX poll error: " . $e->getMessage());
            $this->sendError('Internal server error', 500);
        }
    }
    
    /**
     * Handle AJAX send request
     */
    public function handleSend(): void
    {
        $this->setCorsHeaders();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->sendError('Method not allowed', 405);
            return;
        }
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            $this->sendError('Invalid JSON', 400);
            return;
        }
        
        $sessionId = $input['session_id'] ?? '';
        $clientId = $input['client_id'] ?? '';
        $message = $input['message'] ?? [];
        
        if (empty($sessionId) || empty($clientId) || empty($message)) {
            $this->sendError('Missing required parameters', 400);
            return;
        }
        
        try {
            $response = $this->ajaxService->handleSend($sessionId, $clientId, $message);
            $this->sendJson($response);
            
        } catch (\Exception $e) {
            error_log("AJAX send error: " . $e->getMessage());
            $this->sendError('Internal server error', 500);
        }
    }
    
    /**
     * Handle AJAX status request
     */
    public function handleStatus(): void
    {
        $this->setCorsHeaders();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->sendError('Method not allowed', 405);
            return;
        }
        
        try {
            $stats = $this->ajaxService->getStats();
            $this->sendJson([
                'success' => true,
                'stats' => $stats,
                'timestamp' => time()
            ]);
            
        } catch (\Exception $e) {
            error_log("AJAX status error: " . $e->getMessage());
            $this->sendError('Internal server error', 500);
        }
    }
    
    /**
     * Set CORS headers
     */
    private function setCorsHeaders(): void
    {
        header('Content-Type: application/json');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
        
        // Handle preflight requests
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }
    
    /**
     * Send JSON response
     */
    private function sendJson(array $data): void
    {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
    
    /**
     * Send error response
     */
    private function sendError(string $message, int $code = 400): void
    {
        http_response_code($code);
        $this->sendJson([
            'success' => false,
            'error' => $message,
            'timestamp' => time()
        ]);
    }
}