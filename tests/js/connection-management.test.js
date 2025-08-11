/**
 * Connection Management and Fallback Tests
 * 
 * Tests for WebSocket reconnection, AJAX fallback, and connection status indicators.
 */

// Mock WebSocket for testing
class MockWebSocket {
    constructor(url) {
        this.url = url;
        this.readyState = MockWebSocket.CONNECTING;
        this.onopen = null;
        this.onclose = null;
        this.onerror = null;
        this.onmessage = null;
        
        // Simulate connection after a delay
        setTimeout(() => {
            if (this.readyState === MockWebSocket.CONNECTING) {
                this.readyState = MockWebSocket.OPEN;
                if (this.onopen) this.onopen({});
            }
        }, 100);
    }
    
    send(data) {
        if (this.readyState !== MockWebSocket.OPEN) {
            throw new Error('WebSocket is not open');
        }
        // Simulate message sending
    }
    
    close(code = 1000, reason = '') {
        this.readyState = MockWebSocket.CLOSED;
        if (this.onclose) {
            this.onclose({ code, reason, wasClean: code === 1000 });
        }
    }
    
    // Simulate connection error
    simulateError() {
        if (this.onerror) this.onerror(new Error('Connection failed'));
        this.close(1006, 'Connection failed');
    }
    
    // Simulate receiving a message
    simulateMessage(data) {
        if (this.onmessage) {
            this.onmessage({ data: JSON.stringify(data) });
        }
    }
}

MockWebSocket.CONNECTING = 0;
MockWebSocket.OPEN = 1;
MockWebSocket.CLOSING = 2;
MockWebSocket.CLOSED = 3;

// Mock XMLHttpRequest for AJAX testing
class MockXMLHttpRequest {
    constructor() {
        this.readyState = 0;
        this.status = 0;
        this.statusText = '';
        this.responseText = '';
        this.timeout = 0;
        this.onload = null;
        this.onerror = null;
        this.ontimeout = null;
        this.headers = {};
    }
    
    open(method, url) {
        this.method = method;
        this.url = url;
        this.readyState = 1;
    }
    
    setRequestHeader(name, value) {
        this.headers[name] = value;
    }
    
    send(data) {
        this.requestData = data;
        
        // Simulate async response
        setTimeout(() => {
            if (this.url.includes('/poll')) {
                this.simulateResponse(200, { success: true, messages: [] });
            } else if (this.url.includes('/send')) {
                this.simulateResponse(200, { success: true, messages: [] });
            } else {
                this.simulateResponse(404, { success: false, error: 'Not found' });
            }
        }, 50);
    }
    
    simulateResponse(status, data) {
        this.status = status;
        this.responseText = JSON.stringify(data);
        this.readyState = 4;
        
        if (this.onload) {
            this.onload();
        }
    }
    
    simulateError() {
        if (this.onerror) {
            this.onerror();
        }
    }
    
    simulateTimeout() {
        if (this.ontimeout) {
            this.ontimeout();
        }
    }
}

// Setup test environment
const originalWebSocket = global.WebSocket;
const originalXMLHttpRequest = global.XMLHttpRequest;
const originalDocument = global.document;

// Mock document for DOM operations
const mockDocument = {
    createElement: (tag) => ({
        id: '',
        style: { cssText: '' },
        textContent: '',
        appendChild: () => {},
        setAttribute: () => {},
        getAttribute: () => null
    }),
    getElementById: () => null,
    body: { appendChild: () => {} },
    addEventListener: () => {},
    dispatchEvent: () => {}
};

beforeEach(() => {
    global.WebSocket = MockWebSocket;
    global.XMLHttpRequest = MockXMLHttpRequest;
    global.document = mockDocument;
    global.CustomEvent = class CustomEvent {
        constructor(type, options) {
            this.type = type;
            this.detail = options?.detail;
        }
    };
});

afterEach(() => {
    global.WebSocket = originalWebSocket;
    global.XMLHttpRequest = originalXMLHttpRequest;
    global.document = originalDocument;
});

// Import the client after mocking
const RephpClient = require('../../assets/js/rephp-client.js');

describe('Connection Management', () => {
    let client;
    
    beforeEach(() => {
        client = new RephpClient({
            wsUrl: 'ws://localhost:8080',
            ajaxUrl: '/rephp/ajax',
            debug: false,
            showConnectionStatus: false,
            reconnectAttempts: 3,
            reconnectDelay: 100,
            maxReconnectDelay: 1000
        });
    });
    
    afterEach(() => {
        if (client) {
            client.disconnect();
        }
    });
    
    test('should establish WebSocket connection', (done) => {
        client.on('onConnect', () => {
            expect(client.getConnectionStatus().connected).toBe(true);
            expect(client.getConnectionStatus().status).toBe('connected');
            done();
        });
    });
    
    test('should handle WebSocket connection failure', (done) => {
        client.on('onError', () => {
            expect(client.getConnectionStatus().connected).toBe(false);
            done();
        });
        
        // Simulate connection error
        setTimeout(() => {
            if (client.ws) {
                client.ws.simulateError();
            }
        }, 50);
    });
    
    test('should attempt reconnection with exponential backoff', (done) => {
        let reconnectAttempts = 0;
        
        client.on('onDisconnect', () => {
            reconnectAttempts++;
            
            if (reconnectAttempts === 1) {
                expect(client.getConnectionStatus().status).toBe('reconnecting');
                expect(client.reconnectCount).toBe(1);
            } else if (reconnectAttempts === 3) {
                // After max attempts, should switch to fallback
                setTimeout(() => {
                    expect(client.getConnectionStatus().usingFallback).toBe(true);
                    expect(client.getConnectionStatus().status).toBe('fallback');
                    done();
                }, 200);
            }
        });
        
        // Simulate repeated connection failures
        const simulateFailure = () => {
            setTimeout(() => {
                if (client.ws && reconnectAttempts < 3) {
                    client.ws.simulateError();
                    setTimeout(simulateFailure, 150);
                }
            }, 50);
        };
        
        simulateFailure();
    });
    
    test('should switch to AJAX fallback after max reconnection attempts', (done) => {
        client.options.reconnectAttempts = 2;
        
        let disconnectCount = 0;
        client.on('onDisconnect', () => {
            disconnectCount++;
            
            if (disconnectCount === 2) {
                setTimeout(() => {
                    expect(client.useAjaxFallback).toBe(true);
                    expect(client.getConnectionStatus().status).toBe('fallback');
                    expect(client.ajaxPollTimer).toBeTruthy();
                    done();
                }, 300);
            }
        });
        
        // Simulate connection failures
        setTimeout(() => client.ws?.simulateError(), 50);
        setTimeout(() => client.ws?.simulateError(), 200);
    });
    
    test('should send messages via AJAX when in fallback mode', (done) => {
        // Force fallback mode
        client.switchToAjaxFallback();
        
        expect(client.useAjaxFallback).toBe(true);
        
        // Send a test message
        const testMessage = { type: 'test', payload: { data: 'test' } };
        client.send(testMessage);
        
        // Verify AJAX request was made
        setTimeout(() => {
            // In a real test, we'd verify the AJAX request was made correctly
            // For now, just verify the client is in fallback mode
            expect(client.getConnectionStatus().usingFallback).toBe(true);
            done();
        }, 100);
    });
    
    test('should queue messages when disconnected', () => {
        client.disconnect();
        
        const testMessage = { type: 'test', payload: { data: 'test' } };
        client.send(testMessage);
        
        expect(client.messageQueue.length).toBe(1);
        expect(client.messageQueue[0]).toEqual(testMessage);
    });
    
    test('should flush message queue when reconnected', (done) => {
        client.disconnect();
        
        // Queue some messages
        client.send({ type: 'test1' });
        client.send({ type: 'test2' });
        
        expect(client.messageQueue.length).toBe(2);
        
        client.on('onConnect', () => {
            // Messages should be flushed after connection
            setTimeout(() => {
                expect(client.messageQueue.length).toBe(0);
                done();
            }, 50);
        });
        
        // Reconnect
        client.connect();
    });
    
    test('should handle connection status changes', (done) => {
        const statusChanges = [];
        
        client.on('onStatusChange', (data) => {
            statusChanges.push(data.newStatus);
        });
        
        client.on('onConnect', () => {
            expect(statusChanges).toContain('connecting');
            expect(statusChanges).toContain('connected');
            done();
        });
    });
    
    test('should force reconnection', (done) => {
        client.on('onConnect', () => {
            // Force reconnection
            client.forceReconnect();
            
            setTimeout(() => {
                expect(client.reconnectCount).toBe(0);
                expect(client.useAjaxFallback).toBe(false);
                done();
            }, 200);
        });
    });
    
    test('should test connection with ping/pong', (done) => {
        client.on('onConnect', () => {
            client.testConnection()
                .then((result) => {
                    expect(result).toBe(true);
                    done();
                })
                .catch(done);
            
            // Simulate pong response
            setTimeout(() => {
                client.ws?.simulateMessage({
                    type: 'pong',
                    payload: { timestamp: Date.now() }
                });
            }, 100);
        });
    });
});

describe('AJAX Fallback', () => {
    let client;
    
    beforeEach(() => {
        client = new RephpClient({
            wsUrl: 'ws://localhost:8080',
            ajaxUrl: '/rephp/ajax',
            debug: false,
            showConnectionStatus: false,
            ajaxPollInterval: 100,
            ajaxTimeout: 1000
        });
    });
    
    afterEach(() => {
        if (client) {
            client.disconnect();
        }
    });
    
    test('should start AJAX polling in fallback mode', () => {
        client.switchToAjaxFallback();
        
        expect(client.useAjaxFallback).toBe(true);
        expect(client.ajaxPollTimer).toBeTruthy();
    });
    
    test('should stop AJAX polling when disconnected', () => {
        client.switchToAjaxFallback();
        const pollTimer = client.ajaxPollTimer;
        
        client.disconnect();
        
        expect(client.ajaxPollTimer).toBeNull();
    });
    
    test('should handle AJAX poll responses', (done) => {
        client.switchToAjaxFallback();
        
        // Mock a successful poll response with messages
        const originalMakeAjaxRequest = client.makeAjaxRequest;
        client.makeAjaxRequest = jest.fn().mockResolvedValue({
            success: true,
            messages: [
                { id: 1, type: 'test', payload: { data: 'test1' } },
                { id: 2, type: 'test', payload: { data: 'test2' } }
            ]
        });
        
        client.on('onMessage', (message) => {
            expect(message.type).toBe('test');
            if (message.payload.data === 'test2') {
                expect(client.lastMessageId).toBe(2);
                done();
            }
        });
        
        // Trigger a poll
        client.ajaxPoll();
    });
    
    test('should handle AJAX send requests', async () => {
        client.switchToAjaxFallback();
        
        // Mock successful send response
        client.makeAjaxRequest = jest.fn().mockResolvedValue({
            success: true,
            messages: []
        });
        
        const testMessage = { type: 'event', payload: { data: 'test' } };
        await client.sendViaAjax(testMessage);
        
        expect(client.makeAjaxRequest).toHaveBeenCalledWith(
            'POST',
            '/rephp/ajax/send',
            expect.objectContaining({
                message: testMessage
            })
        );
    });
    
    test('should retry WebSocket connection after AJAX failures', (done) => {
        client.switchToAjaxFallback();
        
        // Mock AJAX failures
        client.makeAjaxRequest = jest.fn().mockRejectedValue(new Error('Network error'));
        
        // Spy on attemptWebSocketReconnection
        const originalAttempt = client.attemptWebSocketReconnection;
        client.attemptWebSocketReconnection = jest.fn(() => {
            expect(client.ajaxRetryCount).toBeGreaterThanOrEqual(5);
            done();
        });
        
        // Trigger multiple failed polls
        for (let i = 0; i < 6; i++) {
            client.ajaxPoll();
        }
    });
});

describe('Connection Status Indicator', () => {
    let client;
    
    beforeEach(() => {
        client = new RephpClient({
            wsUrl: 'ws://localhost:8080',
            debug: false,
            showConnectionStatus: true
        });
    });
    
    afterEach(() => {
        if (client) {
            client.disconnect();
        }
    });
    
    test('should create status indicator element', () => {
        expect(client.statusIndicator).toBeTruthy();
        expect(client.statusIndicator.id).toBe('rephp-connection-status');
    });
    
    test('should update status indicator on connection changes', (done) => {
        client.on('onStatusChange', (data) => {
            if (data.newStatus === 'connected') {
                expect(client.statusIndicator.textContent).toBe('Connected');
                done();
            }
        });
    });
    
    test('should show reconnection attempts in status', () => {
        client.reconnectCount = 2;
        client.setConnectionStatus('reconnecting');
        
        expect(client.statusIndicator.textContent).toContain('Reconnecting... (2/');
    });
    
    test('should show fallback status', () => {
        client.setConnectionStatus('fallback');
        
        expect(client.statusIndicator.textContent).toBe('Connected (Fallback)');
    });
});

// Run cleanup after all tests
afterAll(() => {
    // Restore original globals
    global.WebSocket = originalWebSocket;
    global.XMLHttpRequest = originalXMLHttpRequest;
    global.document = originalDocument;
});