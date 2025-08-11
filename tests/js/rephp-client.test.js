/**
 * Unit tests for RephpClient
 */

// Mock WebSocket for testing
class MockWebSocket {
    constructor(url) {
        this.url = url;
        this.readyState = WebSocket.CONNECTING;
        this.onopen = null;
        this.onmessage = null;
        this.onclose = null;
        this.onerror = null;
        this.sentMessages = [];
        
        // Simulate connection after a short delay
        process.nextTick(() => {
            this.readyState = WebSocket.OPEN;
            if (this.onopen) {
                this.onopen({ type: 'open' });
            }
        });
    }
    
    send(message) {
        this.sentMessages.push(message);
    }
    
    close(code, reason) {
        this.readyState = WebSocket.CLOSED;
        if (this.onclose) {
            this.onclose({ code, reason, wasClean: true });
        }
    }
    
    simulateMessage(data) {
        if (this.onmessage) {
            this.onmessage({ data: JSON.stringify(data) });
        }
    }
    
    simulateError(error) {
        if (this.onerror) {
            this.onerror(error);
        }
    }
}

// Mock DOM environment
class MockDOM {
    constructor() {
        this.events = [];
        this.customEvents = [];
        this.elements = new Map();
    }
    
    addEventListener(type, listener, options) {
        this.events.push({ type, listener, options });
    }
    
    dispatchEvent(event) {
        this.customEvents.push(event);
        return true;
    }
    
    createElement(tagName) {
        const element = {
            tagName: tagName.toUpperCase(),
            id: '',
            name: '',
            value: '',
            type: '',
            className: '',
            checked: false,
            attributes: new Map(),
            getAttribute: function(name) {
                return this.attributes.get(name) || null;
            },
            setAttribute: function(name, value) {
                this.attributes.set(name, value);
            },
            dispatchEvent: function(event) {
                return true;
            }
        };
        return element;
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
    
    addElement(selector, element) {
        this.elements.set(selector, element);
    }
}

// Test setup
let mockWebSocket;
let mockDOM;
let originalWebSocket;
let originalDocument;

function setupMocks() {
    // Mock WebSocket
    originalWebSocket = global.WebSocket;
    global.WebSocket = MockWebSocket;
    WebSocket.CONNECTING = 0;
    WebSocket.OPEN = 1;
    WebSocket.CLOSING = 2;
    WebSocket.CLOSED = 3;
    
    // Mock DOM
    mockDOM = new MockDOM();
    originalDocument = global.document;
    global.document = mockDOM;
    
    // Mock console for testing
    global.console = {
        log: jest.fn(),
        error: jest.fn(),
        warn: jest.fn()
    };
}

function teardownMocks() {
    global.WebSocket = originalWebSocket;
    global.document = originalDocument;
}

// Load the RephpClient class
const RephpClient = require('../../assets/js/rephp-client.js');

describe('RephpClient', () => {
    beforeEach(() => {
        setupMocks();
    });
    
    afterEach(() => {
        teardownMocks();
    });
    
    describe('Constructor', () => {
        test('should create instance with default options', () => {
            const client = new RephpClient();
            
            expect(client.options.wsUrl).toBe('ws://localhost:8080');
            expect(client.options.reconnectAttempts).toBe(5);
            expect(client.options.reconnectDelay).toBe(1000);
            expect(client.options.debug).toBe(false);
            expect(client.options.sessionId).toMatch(/^session_/);
            expect(client.options.clientId).toMatch(/^client_/);
        });
        
        test('should create instance with custom options', () => {
            const options = {
                wsUrl: 'ws://example.com:9000',
                sessionId: 'custom_session',
                clientId: 'custom_client',
                debug: true
            };
            
            const client = new RephpClient(options);
            
            expect(client.options.wsUrl).toBe('ws://example.com:9000');
            expect(client.options.sessionId).toBe('custom_session');
            expect(client.options.clientId).toBe('custom_client');
            expect(client.options.debug).toBe(true);
        });
    });
    
    describe('Connection Management', () => {
        test('should initialize WebSocket connection', () => {
            const client = new RephpClient({ debug: true });
            
            expect(client.ws).toBeDefined();
            expect(client.ws.url).toContain('ws://localhost:8080');
            expect(client.ws.url).toContain('session_id=');
            expect(client.ws.url).toContain('client_id=');
        });
        
        test('should handle connection state changes', () => {
            const client = new RephpClient();
            
            // Initially not connected
            expect(client.isConnected).toBe(false);
            
            // Simulate connection
            client.ws.readyState = WebSocket.OPEN;
            if (client.ws.onopen) {
                client.ws.onopen({ type: 'open' });
            }
            
            expect(client.isConnected).toBe(true);
        });
        
        test('should handle disconnection', () => {
            const client = new RephpClient();
            
            // Simulate connection first
            client.isConnected = true;
            
            // Simulate disconnection
            if (client.ws.onclose) {
                client.ws.onclose({ code: 1000, reason: 'Normal closure', wasClean: true });
            }
            
            expect(client.isConnected).toBe(false);
        });
    });
    
    describe('Message Handling', () => {
        test('should send messages when connected', () => {
            const client = new RephpClient();
            
            // Simulate connected state
            client.isConnected = true;
            client.ws.readyState = WebSocket.OPEN;
            
            const message = { type: 'test', payload: { data: 'hello' } };
            client.send(message);
            
            expect(client.ws.sentMessages).toHaveLength(1);
            expect(JSON.parse(client.ws.sentMessages[0])).toEqual(message);
        });
        
        test('should queue messages when disconnected', () => {
            const client = new RephpClient();
            const message = { type: 'test', payload: { data: 'hello' } };
            
            client.send(message);
            
            expect(client.messageQueue).toHaveLength(1);
            expect(client.messageQueue[0]).toEqual(message);
        });
        
        test('should handle incoming messages', () => {
            const client = new RephpClient();
            let receivedMessage = null;
            
            client.on('onMessage', (message) => {
                receivedMessage = message;
            });
            
            const testMessage = {
                type: 'test_response',
                payload: { data: 'response' }
            };
            
            client.ws.simulateMessage(testMessage);
            
            expect(receivedMessage).toEqual(testMessage);
        });
    });
    
    describe('DOM Event Handling', () => {
        test('should setup DOM event listeners', () => {
            const client = new RephpClient();
            
            const eventTypes = ['click', 'input', 'change', 'submit', 'keydown'];
            eventTypes.forEach(type => {
                const listener = mockDOM.events.find(e => e.type === type);
                expect(listener).toBeDefined();
                expect(typeof listener.listener).toBe('function');
            });
        });
        
        test('should collect event data for click events', () => {
            const client = new RephpClient();
            
            const element = mockDOM.createElement('button');
            element.setAttribute('rephp-click', 'handleClick');
            element.setAttribute('data-component-id', 'test-component');
            element.id = 'test-button';
            
            const mockEvent = {
                target: element,
                clientX: 100,
                clientY: 200,
                button: 0,
                ctrlKey: false,
                shiftKey: true,
                altKey: false,
                preventDefault: jest.fn()
            };
            
            client.handleDOMEvent('click', mockEvent);
            
            expect(client.messageQueue).toHaveLength(1);
            const message = client.messageQueue[0];
            
            expect(message.type).toBe('event');
            expect(message.payload.event_type).toBe('click');
            expect(message.payload.handler).toBe('handleClick');
            expect(message.payload.component_id).toBe('test-component');
            expect(message.payload.element_id).toBe('test-button');
            expect(message.payload.event_data.click_x).toBe(100);
            expect(message.payload.event_data.click_y).toBe(200);
            expect(message.payload.event_data.shift_key).toBe(true);
        });
        
        test('should collect event data for input events', () => {
            const client = new RephpClient();
            
            const element = mockDOM.createElement('input');
            element.type = 'text';
            element.value = 'test input';
            element.setAttribute('rephp-input', 'handleInput');
            element.setAttribute('data-component-id', 'form-component');
            element.name = 'username';
            
            const mockEvent = {
                target: element
            };
            
            client.handleDOMEvent('input', mockEvent);
            
            expect(client.messageQueue).toHaveLength(1);
            const message = client.messageQueue[0];
            
            expect(message.type).toBe('event');
            expect(message.payload.event_type).toBe('input');
            expect(message.payload.handler).toBe('handleInput');
            expect(message.payload.element_name).toBe('username');
            expect(message.payload.element_value).toBe('test input');
            expect(message.payload.event_data.value).toBe('test input');
        });
        
        test('should handle checkbox inputs correctly', () => {
            const client = new RephpClient();
            
            const element = mockDOM.createElement('input');
            element.type = 'checkbox';
            element.checked = true;
            element.value = 'agree';
            element.setAttribute('rephp-change', 'handleCheckbox');
            
            const mockEvent = {
                target: element
            };
            
            client.handleDOMEvent('change', mockEvent);
            
            const message = client.messageQueue[0];
            expect(message.payload.element_value).toBe(true);
            expect(message.payload.event_data.value).toBe(true);
        });
        
        test('should ignore events without handlers', () => {
            const client = new RephpClient();
            
            const element = mockDOM.createElement('button');
            // No rephp-click attribute
            
            const mockEvent = {
                target: element,
                preventDefault: jest.fn()
            };
            
            client.handleDOMEvent('click', mockEvent);
            
            expect(client.messageQueue).toHaveLength(0);
            expect(mockEvent.preventDefault).not.toHaveBeenCalled();
        });
    });
    
    describe('Utility Methods', () => {
        test('should generate unique session IDs', () => {
            const client1 = new RephpClient();
            const client2 = new RephpClient();
            
            expect(client1.options.sessionId).not.toBe(client2.options.sessionId);
            expect(client1.options.sessionId).toMatch(/^session_/);
        });
        
        test('should generate unique client IDs', () => {
            const client1 = new RephpClient();
            const client2 = new RephpClient();
            
            expect(client1.options.clientId).not.toBe(client2.options.clientId);
            expect(client1.options.clientId).toMatch(/^client_/);
        });
        
        test('should get element values correctly', () => {
            const client = new RephpClient();
            
            // Text input
            const textInput = mockDOM.createElement('input');
            textInput.type = 'text';
            textInput.value = 'hello';
            expect(client.getElementValue(textInput)).toBe('hello');
            
            // Checkbox
            const checkbox = mockDOM.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = true;
            expect(client.getElementValue(checkbox)).toBe(true);
            
            // Radio button
            const radio = mockDOM.createElement('input');
            radio.type = 'radio';
            radio.value = 'option1';
            radio.checked = true;
            expect(client.getElementValue(radio)).toBe('option1');
        });
        
        test('should get connection status', () => {
            const client = new RephpClient();
            const status = client.getConnectionStatus();
            
            expect(status).toHaveProperty('connected');
            expect(status).toHaveProperty('readyState');
            expect(status).toHaveProperty('sessionId');
            expect(status).toHaveProperty('clientId');
            expect(status).toHaveProperty('reconnectCount');
        });
    });
    
    describe('Event Callbacks', () => {
        test('should register and trigger callbacks', () => {
            const client = new RephpClient();
            const callback = jest.fn();
            
            client.on('onConnect', callback);
            client.triggerCallbacks('onConnect', { test: 'data' });
            
            expect(callback).toHaveBeenCalledWith({ test: 'data' });
        });
        
        test('should remove callbacks', () => {
            const client = new RephpClient();
            const callback = jest.fn();
            
            client.on('onConnect', callback);
            client.off('onConnect', callback);
            
            client.triggerCallbacks('onConnect', {});
            expect(callback).not.toHaveBeenCalled();
        });
    });
    
    describe('Custom Events', () => {
        test('should dispatch custom events', () => {
            const client = new RephpClient();
            
            client.dispatchCustomEvent('test-event', { data: 'test' });
            
            expect(mockDOM.customEvents).toHaveLength(1);
            expect(mockDOM.customEvents[0].type).toBe('test-event');
            expect(mockDOM.customEvents[0].detail).toEqual({ data: 'test' });
        });
    });
});

// Export for Jest
module.exports = {};