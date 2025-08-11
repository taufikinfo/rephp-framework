/**
 * Jest setup file for JavaScript tests
 */

// Mock WebSocket constants
global.WebSocket = {
    CONNECTING: 0,
    OPEN: 1,
    CLOSING: 2,
    CLOSED: 3
};

// Mock global objects that might be used in tests
global.Date = Date;
global.Math = Math;
global.JSON = JSON;

// Store original setTimeout for use in tests
const originalSetTimeout = global.setTimeout;
const originalClearTimeout = global.clearTimeout;

// Mock setTimeout and clearTimeout for testing
global.setTimeout = jest.fn((callback, delay) => {
    // For testing, execute after a short delay to allow async operations
    if (typeof callback === 'function') {
        return originalSetTimeout(callback, Math.min(delay, 10));
    }
    return 1;
});

global.clearTimeout = jest.fn((id) => {
    return originalClearTimeout(id);
});

// Mock setInterval and clearInterval
global.setInterval = jest.fn((callback, delay) => {
    return 1;
});

global.clearInterval = jest.fn();

// Suppress console output during tests unless explicitly testing console
const originalConsole = global.console;
global.console = {
    ...originalConsole,
    log: jest.fn(),
    error: jest.fn(),
    warn: jest.fn(),
    info: jest.fn(),
    debug: jest.fn()
};

// Reset mocks before each test
beforeEach(() => {
    jest.clearAllMocks();
});

// Cleanup after each test
afterEach(() => {
    // Reset any global state if needed
});

// Export utilities for tests
global.testUtils = {
    createMockElement: (tagName, attributes = {}) => {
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
            dispatchEvent: jest.fn(),
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
            ...attributes
        };
        
        // Set initial attributes
        Object.keys(attributes).forEach(key => {
            if (key !== 'getAttribute' && key !== 'setAttribute' && key !== 'dispatchEvent') {
                element[key] = attributes[key];
            }
        });
        
        return element;
    },
    
    createMockEvent: (type, properties = {}) => {
        return {
            type,
            target: null,
            preventDefault: jest.fn(),
            stopPropagation: jest.fn(),
            bubbles: true,
            cancelable: true,
            ...properties
        };
    },
    
    waitFor: (condition, timeout = 1000) => {
        return new Promise((resolve, reject) => {
            const startTime = Date.now();
            const check = () => {
                if (condition()) {
                    resolve();
                } else if (Date.now() - startTime > timeout) {
                    reject(new Error('Timeout waiting for condition'));
                } else {
                    setTimeout(check, 10);
                }
            };
            check();
        });
    }
};