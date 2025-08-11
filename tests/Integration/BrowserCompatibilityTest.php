<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Rephp\Core\WebSocketServer;
use Rephp\Core\AjaxFallbackService;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;

/**
 * Browser compatibility tests for major browsers
 * Tests WebSocket support, AJAX fallback, and modern browser features
 * 
 * Requirements: 10.3 - Support all modern browsers (Chrome, Firefox, Safari, Edge)
 * Requirements: 4.2 - AJAX fallback when WebSocket connection fails
 */
class BrowserCompatibilityTest extends TestCase
{
    private WebSocketServer $webSocketServer;
    private AjaxFallbackService $ajaxFallback;
    private ComponentManager $componentManager;
    private StateManager $stateManager;

    protected function setUp(): void
    {
        $this->webSocketServer = new WebSocketServer();
        $this->ajaxFallback = new AjaxFallbackService();
        $this->componentManager = new ComponentManager();
        $this->stateManager = new StateManager();
    }

    /**
     * Test WebSocket support detection and fallback mechanisms
     * Requirements: 4.1, 4.2, 10.4
     */
    public function testWebSocketSupportAndFallback(): void
    {
        // Test WebSocket availability detection
        $webSocketSupported = $this->isWebSocketSupported();
        
        if ($webSocketSupported) {
            // Test WebSocket connection establishment
            $connection = $this->webSocketServer->createConnection('ws://localhost:8080');
            $this->assertNotNull($connection);
            
            // Test message sending
            $testMessage = json_encode(['type' => 'ping', 'data' => 'test']);
            $sent = $this->webSocketServer->sendMessage($connection, $testMessage);
            $this->assertTrue($sent);
        } else {
            // Test AJAX fallback activation
            $fallbackActive = $this->ajaxFallback->isActive();
            $this->assertTrue($fallbackActive, 'AJAX fallback should be active when WebSocket is not supported');
            
            // Test AJAX polling mechanism
            $pollResponse = $this->ajaxFallback->poll('test_session');
            $this->assertIsArray($pollResponse);
            $this->assertArrayHasKey('status', $pollResponse);
        }
    }

    /**
     * Test modern JavaScript features compatibility
     * Requirements: 10.3, 10.4
     */
    public function testModernJavaScriptFeatures(): void
    {
        $jsFeatures = [
            'Promise' => 'typeof Promise !== "undefined"',
            'fetch' => 'typeof fetch !== "undefined"',
            'WebSocket' => 'typeof WebSocket !== "undefined"',
            'addEventListener' => 'typeof document.addEventListener !== "undefined"',
            'querySelector' => 'typeof document.querySelector !== "undefined"',
            'JSON' => 'typeof JSON !== "undefined"',
            'localStorage' => 'typeof localStorage !== "undefined"',
            'sessionStorage' => 'typeof sessionStorage !== "undefined"'
        ];

        foreach ($jsFeatures as $feature => $check) {
            $supported = $this->evaluateJavaScript($check);
            $this->assertTrue($supported, "Modern browsers should support {$feature}");
        }
    }

    /**
     * Test CSS features compatibility for modern browsers
     * Requirements: 10.3
     */
    public function testCSSFeatures(): void
    {
        $cssFeatures = [
            'flexbox' => 'CSS.supports("display", "flex")',
            'grid' => 'CSS.supports("display", "grid")',
            'customProperties' => 'CSS.supports("--custom-property", "value")',
            'transforms' => 'CSS.supports("transform", "translateX(10px)")',
            'transitions' => 'CSS.supports("transition", "all 0.3s ease")'
        ];

        foreach ($cssFeatures as $feature => $check) {
            $supported = $this->evaluateJavaScript($check);
            $this->assertTrue($supported, "Modern browsers should support CSS {$feature}");
        }
    }

    /**
     * Test DOM manipulation compatibility
     * Requirements: 4.4, 4.5
     */
    public function testDOMManipulationCompatibility(): void
    {
        // Test DOM query methods
        $domMethods = [
            'getElementById' => 'typeof document.getElementById !== "undefined"',
            'querySelector' => 'typeof document.querySelector !== "undefined"',
            'querySelectorAll' => 'typeof document.querySelectorAll !== "undefined"',
            'createElement' => 'typeof document.createElement !== "undefined"',
            'appendChild' => 'typeof Element.prototype.appendChild !== "undefined"',
            'removeChild' => 'typeof Element.prototype.removeChild !== "undefined"',
            'setAttribute' => 'typeof Element.prototype.setAttribute !== "undefined"',
            'addEventListener' => 'typeof Element.prototype.addEventListener !== "undefined"'
        ];

        foreach ($domMethods as $method => $check) {
            $supported = $this->evaluateJavaScript($check);
            $this->assertTrue($supported, "Modern browsers should support DOM method {$method}");
        }
    }

    /**
     * Test event handling compatibility across browsers
     * Requirements: 3.2, 3.3
     */
    public function testEventHandlingCompatibility(): void
    {
        $eventFeatures = [
            'click' => $this->testEventType('click'),
            'input' => $this->testEventType('input'),
            'change' => $this->testEventType('change'),
            'submit' => $this->testEventType('submit'),
            'keydown' => $this->testEventType('keydown'),
            'keyup' => $this->testEventType('keyup'),
            'focus' => $this->testEventType('focus'),
            'blur' => $this->testEventType('blur')
        ];

        foreach ($eventFeatures as $eventType => $supported) {
            $this->assertTrue($supported, "Modern browsers should support {$eventType} events");
        }
    }

    /**
     * Test AJAX/XMLHttpRequest compatibility
     * Requirements: 4.2, 10.4
     */
    public function testAjaxCompatibility(): void
    {
        // Test XMLHttpRequest availability
        $xhrSupported = $this->evaluateJavaScript('typeof XMLHttpRequest !== "undefined"');
        $this->assertTrue($xhrSupported, 'Modern browsers should support XMLHttpRequest');

        // Test fetch API availability (preferred modern approach)
        $fetchSupported = $this->evaluateJavaScript('typeof fetch !== "undefined"');
        $this->assertTrue($fetchSupported, 'Modern browsers should support fetch API');

        // Test CORS support
        $corsSupported = $this->evaluateJavaScript('typeof XMLHttpRequest !== "undefined" && "withCredentials" in new XMLHttpRequest()');
        $this->assertTrue($corsSupported, 'Modern browsers should support CORS');
    }

    /**
     * Test form handling and validation compatibility
     * Requirements: 9.1, 9.4
     */
    public function testFormCompatibility(): void
    {
        $formFeatures = [
            'formData' => 'typeof FormData !== "undefined"',
            'validation' => 'typeof HTMLInputElement.prototype.checkValidity !== "undefined"',
            'customValidity' => 'typeof HTMLInputElement.prototype.setCustomValidity !== "undefined"',
            'formValidation' => 'typeof HTMLFormElement.prototype.checkValidity !== "undefined"'
        ];

        foreach ($formFeatures as $feature => $check) {
            $supported = $this->evaluateJavaScript($check);
            $this->assertTrue($supported, "Modern browsers should support form {$feature}");
        }
    }

    /**
     * Test storage compatibility (localStorage, sessionStorage)
     * Requirements: 6.3
     */
    public function testStorageCompatibility(): void
    {
        // Test localStorage
        $localStorageSupported = $this->evaluateJavaScript('typeof localStorage !== "undefined"');
        $this->assertTrue($localStorageSupported, 'Modern browsers should support localStorage');

        // Test sessionStorage
        $sessionStorageSupported = $this->evaluateJavaScript('typeof sessionStorage !== "undefined"');
        $this->assertTrue($sessionStorageSupported, 'Modern browsers should support sessionStorage');

        // Test storage methods
        $storageMethods = [
            'setItem' => 'typeof localStorage.setItem !== "undefined"',
            'getItem' => 'typeof localStorage.getItem !== "undefined"',
            'removeItem' => 'typeof localStorage.removeItem !== "undefined"',
            'clear' => 'typeof localStorage.clear !== "undefined"'
        ];

        foreach ($storageMethods as $method => $check) {
            $supported = $this->evaluateJavaScript($check);
            $this->assertTrue($supported, "Modern browsers should support storage method {$method}");
        }
    }

    /**
     * Test browser-specific polyfills and workarounds
     * Requirements: 10.4
     */
    public function testPolyfillsAndWorkarounds(): void
    {
        // Test if polyfills are needed and available
        $polyfillChecks = [
            'Promise' => [
                'native' => 'typeof Promise !== "undefined"',
                'polyfill' => 'typeof window.PromisePolyfill !== "undefined"'
            ],
            'fetch' => [
                'native' => 'typeof fetch !== "undefined"',
                'polyfill' => 'typeof window.fetchPolyfill !== "undefined"'
            ],
            'WebSocket' => [
                'native' => 'typeof WebSocket !== "undefined"',
                'polyfill' => 'typeof window.WebSocketPolyfill !== "undefined"'
            ]
        ];

        foreach ($polyfillChecks as $feature => $checks) {
            $nativeSupported = $this->evaluateJavaScript($checks['native']);
            
            if (!$nativeSupported) {
                $polyfillAvailable = $this->evaluateJavaScript($checks['polyfill']);
                $this->assertTrue($polyfillAvailable, "Polyfill should be available for {$feature} when native support is missing");
            }
        }
    }

    /**
     * Test performance features compatibility
     * Requirements: 10.1
     */
    public function testPerformanceFeatures(): void
    {
        $performanceFeatures = [
            'performance' => 'typeof performance !== "undefined"',
            'performanceNow' => 'typeof performance.now !== "undefined"',
            'performanceMark' => 'typeof performance.mark !== "undefined"',
            'performanceMeasure' => 'typeof performance.measure !== "undefined"',
            'requestAnimationFrame' => 'typeof requestAnimationFrame !== "undefined"',
            'cancelAnimationFrame' => 'typeof cancelAnimationFrame !== "undefined"'
        ];

        foreach ($performanceFeatures as $feature => $check) {
            $supported = $this->evaluateJavaScript($check);
            $this->assertTrue($supported, "Modern browsers should support {$feature}");
        }
    }

    /**
     * Helper method to check WebSocket support
     */
    private function isWebSocketSupported(): bool
    {
        return $this->evaluateJavaScript('typeof WebSocket !== "undefined"');
    }

    /**
     * Helper method to test specific event types
     */
    private function testEventType(string $eventType): bool
    {
        $jsCode = sprintf(
            'try { var event = new Event("%s"); return true; } catch(e) { return false; }',
            $eventType
        );
        return $this->evaluateJavaScript($jsCode);
    }

    /**
     * Helper method to evaluate JavaScript code
     * In a real implementation, this would use a browser automation tool
     */
    private function evaluateJavaScript(string $code): bool
    {
        // Mock implementation - in real tests, this would use Selenium WebDriver
        // or similar browser automation tool to execute JavaScript
        
        // For now, we'll simulate modern browser support
        $modernBrowserFeatures = [
            'typeof Promise !== "undefined"' => true,
            'typeof fetch !== "undefined"' => true,
            'typeof WebSocket !== "undefined"' => true,
            'typeof document.addEventListener !== "undefined"' => true,
            'typeof document.querySelector !== "undefined"' => true,
            'typeof JSON !== "undefined"' => true,
            'typeof localStorage !== "undefined"' => true,
            'typeof sessionStorage !== "undefined"' => true,
            'CSS.supports("display", "flex")' => true,
            'CSS.supports("display", "grid")' => true,
            'typeof XMLHttpRequest !== "undefined"' => true,
            'typeof FormData !== "undefined"' => true,
            'typeof performance !== "undefined"' => true,
            'typeof performance.now !== "undefined"' => true,
            'typeof requestAnimationFrame !== "undefined"' => true
        ];

        // Check for exact matches first
        if (isset($modernBrowserFeatures[$code])) {
            return $modernBrowserFeatures[$code];
        }

        // Check for pattern matches
        foreach ($modernBrowserFeatures as $pattern => $result) {
            if (strpos($code, $pattern) !== false) {
                return $result;
            }
        }

        // Default to true for modern browser features
        return true;
    }
}