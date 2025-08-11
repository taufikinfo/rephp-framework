/**
 * Unit tests for RephpInit
 */

// Mock RephpClient
class MockRephpClient {
    constructor(options) {
        this.options = options;
        this.isConnected = false;
        this.callbacks = {};
        this.sentMessages = [];
    }
    
    connect() {
        this.isConnected = true;
        this.triggerCallback('onConnect');
    }
    
    disconnect() {
        this.isConnected = false;
        this.triggerCallback('onDisconnect');
    }
    
    send(message) {
        this.sentMessages.push(message);
    }
    
    ping() {
        this.send({ type: 'ping', payload: { timestamp: Date.now() } });
    }
    
    on(event, callback) {
        if (!this.callbacks[event]) {
            this.callbacks[event] = [];
        }
        this.callbacks[event].push(callback);
    }
    
    triggerCallback(event, data = {}) {
        if (this.callbacks[event]) {
            this.callbacks[event].forEach(callback => callback(data));
        }
    }
    
    getConnectionStatus() {
        return {
            connected: this.isConnected,
            readyState: this.isConnected ? 1 : 3,
            sessionId: this.options.sessionId,
            clientId: this.options.clientId,
            reconnectCount: 0
        };
    }
}

// Mock DOM environment
class MockDocument {
    constructor() {
        this.elements = new Map();
        this.events = [];
        this.readyState = 'complete';
    }
    
    querySelector(selector) {
        return this.elements.get(selector) || null;
    }
    
    querySelectorAll(selector) {
        const results = [];
        for (const [key, element] of this.elements) {
            if (key.includes(selector.replace(/[\[\]]/g, ''))) {
                results.push(element);
            }
        }
        return results;
    }
    
    createElement(tagName) {
        return {
            tagName: tagName.toUpperCase(),
            className: '',
            textContent: '',
            setAttribute: jest.fn(),
            getAttribute: jest.fn(),
            classList: {
                add: jest.fn(),
                remove: jest.fn()
            },
            appendChild: jest.fn(),
            parentNode: null,
            dispatchEvent: jest.fn()
        };
    }
    
    addEventListener(type, listener) {
        this.events.push({ type, listener });
    }
    
    dispatchEvent(event) {
        this.events.forEach(e => {
            if (e.type === event.type) {
                e.listener(event);
            }
        });
        return true;
    }
    
    addElement(selector, element) {
        this.elements.set(selector, element);
    }
}

// Test setup
let mockDocument;
let originalDocument;
let originalRephpClient;

function setupMocks() {
    // Mock document
    mockDocument = new MockDocument();
    originalDocument = global.document;
    global.document = mockDocument;
    
    // Mock RephpClient
    originalRephpClient = global.RephpClient;
    global.RephpClient = MockRephpClient;
    
    // Mock console
    global.console = {
        log: jest.fn(),
        error: jest.fn(),
        warn: jest.fn()
    };
    
    // Mock CustomEvent
    global.CustomEvent = class CustomEvent {
        constructor(type, options = {}) {
            this.type = type;
            this.detail = options.detail;
            this.bubbles = options.bubbles || false;
            this.cancelable = options.cancelable || false;
        }
    };
}

function teardownMocks() {
    global.document = originalDocument;
    global.RephpClient = originalRephpClient;
}

// Load the RephpInit class
const { RephpInit } = require('../../assets/js/rephp-init.js');

describe('RephpInit', () => {
    beforeEach(() => {
        setupMocks();
    });
    
    afterEach(() => {
        teardownMocks();
    });
    
    describe('Initialization', () => {
        test('should initialize with default configuration', () => {
            const init = new RephpInit();
            const client = init.init();
            
            expect(client).toBeInstanceOf(MockRephpClient);
            expect(client.options.wsUrl).toBe('ws://localhost:8080');
            expect(client.options.debug).toBe(false);
            expect(client.options.reconnectAttempts).toBe(5);
        });
        
        test('should initialize with custom configuration', () => {
            const init = new RephpInit();
            const config = {
                wsUrl: 'ws://example.com:9000',
                debug: true,
                sessionId: 'custom_session',
                clientId: 'custom_client'
            };
            
            const client = init.init(config);
            
            expect(client.options.wsUrl).toBe('ws://example.com:9000');
            expect(client.options.debug).toBe(true);
            expect(client.options.sessionId).toBe('custom_session');
            expect(client.options.clientId).toBe('custom_client');
        });
        
        test('should extract session ID from meta tag', () => {
            const metaElement = {
                getAttribute: jest.fn().mockReturnValue('meta_session_123')
            };
            mockDocument.addElement('meta[name="rephp-session-id"]', metaElement);
            
            const init = new RephpInit();
            const client = init.init();
            
            expect(client.options.sessionId).toBe('meta_session_123');
        });
        
        test('should extract client ID from meta tag', () => {
            const metaElement = {
                getAttribute: jest.fn().mockReturnValue('meta_client_456')
            };
            mockDocument.addElement('meta[name="rephp-client-id"]', metaElement);
            
            const init = new RephpInit();
            const client = init.init();
            
            expect(client.options.clientId).toBe('meta_client_456');
        });
    });
    
    describe('Connection Status Management', () => {
        test('should update connection status indicators', () => {
            const init = new RephpInit();
            const client = init.init();
            
            const statusElement = {
                setAttribute: jest.fn(),
                className: 'status-indicator',
                classList: {
                    add: jest.fn(),
                    remove: jest.fn()
                }
            };
            
            mockDocument.addElement('[data-rephp-status]', statusElement);
            
            init.updateConnectionStatus('connected');
            
            expect(statusElement.setAttribute).toHaveBeenCalledWith('data-rephp-status', 'connected');
            expect(statusElement.classList.add).toHaveBeenCalledWith('rephp-status-connected');
        });
        
        test('should show connection messages', () => {
            const init = new RephpInit();
            init.init({ debug: true });
            
            const messageContainer = {
                appendChild: jest.fn()
            };
            mockDocument.addElement('[data-rephp-messages]', messageContainer);
            
            init.showConnectionMessage('Test message', 'success');
            
            expect(console.log).toHaveBeenCalledWith('[RephpInit] SUCCESS: Test message');
            expect(messageContainer.appendChild).toHaveBeenCalled();
        });
    });
    
    describe('Event Handling', () => {
        test('should handle connection events', () => {
            const init = new RephpInit();
            const client = init.init();
            
            // Simulate connection
            client.triggerCallback('onConnect');
            
            // Check if client has callbacks registered
            expect(client.callbacks.onConnect).toBeDefined();
            expect(client.callbacks.onConnect.length).toBeGreaterThan(0);
        });
        
        test('should handle server errors', () => {
            const init = new RephpInit();
            init.init({ debug: true });
            
            const errorPayload = { message: 'Server error occurred' };
            init.handleServerError(errorPayload);
            
            expect(console.error).toHaveBeenCalledWith('[RephpInit] Server error:', errorPayload);
        });
    });
    
    describe('State Management', () => {
        test('should update bound elements', () => {
            const init = new RephpInit();
            init.init();
            
            const boundElement = {
                getAttribute: jest.fn((attr) => {
                    if (attr === 'data-component-id') return 'test-component';
                    if (attr === 'data-rephp-bind') return 'user.name';
                    return null;
                }),
                tagName: 'SPAN',
                textContent: '',
                dispatchEvent: jest.fn()
            };
            
            // Mock querySelectorAll to return our element
            mockDocument.querySelectorAll = jest.fn(() => [boundElement]);
            
            const state = { user: { name: 'John Doe' } };
            init.updateBoundElements('test-component', state);
            
            expect(boundElement.textContent).toBe('John Doe');
            expect(boundElement.dispatchEvent).toHaveBeenCalled();
        });
        
        test('should get nested values correctly', () => {
            const init = new RephpInit();
            init.init();
            
            const obj = {
                user: {
                    profile: {
                        name: 'Jane Doe',
                        age: 30
                    }
                }
            };
            
            expect(init.getNestedValue(obj, 'user.profile.name')).toBe('Jane Doe');
            expect(init.getNestedValue(obj, 'user.profile.age')).toBe(30);
            expect(init.getNestedValue(obj, 'user.profile.email')).toBeUndefined();
        });
        
        test('should update different element types correctly', () => {
            const init = new RephpInit();
            init.init();
            
            // Test input element
            const inputElement = {
                tagName: 'INPUT',
                type: 'text',
                value: '',
                dispatchEvent: jest.fn()
            };
            
            init.updateElementValue(inputElement, 'new value');
            expect(inputElement.value).toBe('new value');
            expect(inputElement.dispatchEvent).toHaveBeenCalled();
            
            // Test checkbox element
            const checkboxElement = {
                tagName: 'INPUT',
                type: 'checkbox',
                checked: false,
                dispatchEvent: jest.fn()
            };
            
            init.updateElementValue(checkboxElement, true);
            expect(checkboxElement.checked).toBe(true);
        });
    });
    
    describe('Utility Methods', () => {
        test('should generate session ID', () => {
            const init = new RephpInit();
            const sessionId = init.generateSessionId();
            
            expect(sessionId).toMatch(/^session_/);
            expect(sessionId.length).toBeGreaterThan(10);
        });
        
        test('should generate client ID', () => {
            const init = new RephpInit();
            const clientId = init.generateClientId();
            
            expect(clientId).toMatch(/^client_/);
            expect(clientId.length).toBeGreaterThan(10);
        });
        
        test('should send messages through client', () => {
            const init = new RephpInit();
            const client = init.init();
            
            init.send('test_message', { data: 'hello' });
            
            expect(client.sentMessages).toHaveLength(1);
            expect(client.sentMessages[0]).toEqual({
                type: 'test_message',
                payload: { data: 'hello' }
            });
        });
        
        test('should ping server', () => {
            const init = new RephpInit();
            const client = init.init();
            
            init.ping();
            
            expect(client.sentMessages).toHaveLength(1);
            expect(client.sentMessages[0].type).toBe('ping');
        });
        
        test('should get connection status', () => {
            const init = new RephpInit();
            const client = init.init();
            
            const status = init.getStatus();
            
            expect(status).toHaveProperty('connected');
            expect(status).toHaveProperty('sessionId');
            expect(status).toHaveProperty('clientId');
        });
    });
    
    describe('Message Container Management', () => {
        test('should add messages to container', () => {
            const init = new RephpInit();
            init.init();
            
            const container = {
                appendChild: jest.fn()
            };
            
            init.addMessageToContainer(container, 'Test message', 'info');
            
            expect(container.appendChild).toHaveBeenCalled();
            const messageElement = container.appendChild.mock.calls[0][0];
            expect(messageElement.className).toBe('rephp-message rephp-message-info');
            expect(messageElement.textContent).toBe('Test message');
        });
    });
});

// Export for Jest
module.exports = {};