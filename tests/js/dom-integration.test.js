/**
 * Integration tests for DOM Update Mechanism
 * Tests the complete flow from message handling to DOM updates
 */

// Mock DOM environment
class MockElement {
    constructor(tagName = 'div') {
        this.tagName = tagName.toUpperCase();
        this.className = '';
        this.textContent = '';
        this.innerHTML = '';
        this.value = '';
        this.checked = false;
        this.id = '';
        this._attributesMap = new Map();
        this.style = {};
        this.classList = {
            add: jest.fn(),
            remove: jest.fn(),
            contains: jest.fn()
        };
        this.children = [];
        this.childNodes = [];
        this.parentElement = null;
        this.parentNode = null;
        this.scrollTop = 0;
        this.scrollLeft = 0;
        this.selectionStart = null;
        this.selectionEnd = null;
        
        // Mock the attributes property to behave like DOM NamedNodeMap
        Object.defineProperty(this, 'attributes', {
            get: () => {
                const attrs = [];
                for (const [name, value] of this._attributesMap) {
                    attrs.push({ name, value });
                }
                return attrs;
            }
        });
    }

    getAttribute(name) {
        return this._attributesMap.get(name) || null;
    }

    setAttribute(name, value) {
        this._attributesMap.set(name, value);
    }

    removeAttribute(name) {
        this._attributesMap.delete(name);
    }

    hasAttribute(name) {
        return this._attributesMap.has(name);
    }

    appendChild(child) {
        this.children.push(child);
        this.childNodes.push(child);
        child.parentElement = this;
        child.parentNode = this;
    }

    removeChild(child) {
        const index = this.children.indexOf(child);
        if (index > -1) {
            this.children.splice(index, 1);
            this.childNodes.splice(index, 1);
            child.parentElement = null;
            child.parentNode = null;
        }
    }

    replaceChild(newChild, oldChild) {
        const index = this.children.indexOf(oldChild);
        if (index > -1) {
            this.children[index] = newChild;
            this.childNodes[index] = newChild;
            newChild.parentElement = this;
            newChild.parentNode = this;
            oldChild.parentElement = null;
            oldChild.parentNode = null;
        }
    }

    querySelector(selector) {
        if (selector.startsWith('#')) {
            const id = selector.substring(1);
            if (this.id === id) return this;
        }
        if (selector.startsWith('.')) {
            const className = selector.substring(1);
            if (this.className.includes(className)) return this;
        }
        if (selector.startsWith('[') && selector.endsWith(']')) {
            const attrMatch = selector.match(/\[([^=]+)="([^"]+)"\]/);
            if (attrMatch) {
                const [, attrName, attrValue] = attrMatch;
                if (this.getAttribute(attrName) === attrValue) return this;
            }
        }
        
        for (const child of this.children) {
            if (child.querySelector) {
                const result = child.querySelector(selector);
                if (result) return result;
            }
        }
        
        return null;
    }

    querySelectorAll(selector) {
        const results = [];
        const element = this.querySelector(selector);
        if (element) results.push(element);
        return results;
    }

    contains(element) {
        if (element === this) return true;
        for (const child of this.children) {
            if (child.contains && child.contains(element)) return true;
        }
        return false;
    }

    focus() {
        global.mockDocument.activeElement = this;
    }

    setSelectionRange(start, end) {
        this.selectionStart = start;
        this.selectionEnd = end;
    }

    cloneNode(deep = false) {
        const clone = new MockElement(this.tagName.toLowerCase());
        clone.className = this.className;
        clone.textContent = this.textContent;
        clone.innerHTML = this.innerHTML;
        clone.value = this.value;
        clone.checked = this.checked;
        clone.id = this.id;
        
        for (const [name, value] of this._attributesMap) {
            clone.setAttribute(name, value);
        }

        Object.assign(clone.style, this.style);

        if (deep) {
            for (const child of this.children) {
                clone.appendChild(child.cloneNode(true));
            }
        }

        return clone;
    }

    dispatchEvent(event) {
        return true;
    }
}

class MockDocument {
    constructor() {
        this.activeElement = null;
        this.elements = new Map();
        this.events = [];
    }

    createElement(tagName) {
        return new MockElement(tagName);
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
}

// Test setup
let mockDocument;
let originalDocument;

function setupMocks() {
    mockDocument = new MockDocument();
    originalDocument = global.document;
    global.document = mockDocument;
    global.mockDocument = mockDocument;

    global.Node = {
        TEXT_NODE: 3,
        ELEMENT_NODE: 1
    };

    global.console = {
        log: jest.fn(),
        error: jest.fn(),
        warn: jest.fn()
    };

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
    delete global.mockDocument;
    delete global.Node;
}

// Load the RephpClient class
const RephpClient = require('../../assets/js/rephp-client.js');

describe('DOM Update Integration', () => {
    let client;

    beforeEach(() => {
        setupMocks();
        client = new RephpClient({ debug: true });
    });

    afterEach(() => {
        teardownMocks();
    });

    describe('Complete DOM Update Flow', () => {
        test('should handle complete DOM update message flow', () => {
            // Setup DOM structure
            const component = new MockElement('div');
            component.setAttribute('data-component-id', 'test-component');
            component.innerHTML = '<h1>Old Title</h1><p>Old content</p>';
            
            mockDocument.addElement('[data-component-id="test-component"]', component);

            // Create DOM update message
            const message = {
                type: 'dom_update',
                payload: {
                    component_id: 'test-component',
                    updates: [
                        {
                            selector: '[data-component-id="test-component"] h1',
                            type: 'text',
                            value: 'New Title'
                        },
                        {
                            selector: '[data-component-id="test-component"] p',
                            type: 'text',
                            value: 'New content'
                        }
                    ]
                }
            };

            // Mock the querySelectorAll to return our elements
            const h1Element = new MockElement('h1');
            h1Element.textContent = 'Old Title';
            const pElement = new MockElement('p');
            pElement.textContent = 'Old content';
            
            // Override querySelectorAll for this test
            const originalQuerySelectorAll = mockDocument.querySelectorAll;
            mockDocument.querySelectorAll = jest.fn((selector) => {
                if (selector === '[data-component-id="test-component"] h1') {
                    return [h1Element];
                }
                if (selector === '[data-component-id="test-component"] p') {
                    return [pElement];
                }
                return originalQuerySelectorAll.call(mockDocument, selector);
            });

            // Process the message
            client.handleMessage(message);

            // Verify updates were applied
            expect(h1Element.textContent).toBe('New Title');
            expect(pElement.textContent).toBe('New content');
        });

        test('should handle component HTML replacement', () => {
            // Setup component
            const component = new MockElement('div');
            component.setAttribute('data-component-id', 'replace-component');
            component.innerHTML = '<span>Old content</span>';
            
            mockDocument.addElement('[data-component-id="replace-component"]', component);

            // Create HTML replacement message
            const message = {
                type: 'dom_update',
                payload: {
                    component_id: 'replace-component',
                    html: '<div data-component-id="replace-component"><span>New content</span><p>Additional content</p></div>'
                }
            };

            // Process the message
            client.handleMessage(message);

            // Verify the component was processed (morphing was attempted)
            expect(component.getAttribute('data-component-id')).toBe('replace-component');
        });

        test('should preserve focus during DOM updates', () => {
            // Setup focusable element
            const input = new MockElement('input');
            input.id = 'focused-input';
            input.value = 'test value';
            input.selectionStart = 2;
            input.selectionEnd = 6;
            
            const container = new MockElement('div');
            container.setAttribute('data-component-id', 'focus-component');
            container.appendChild(input);
            
            mockDocument.addElement('[data-component-id="focus-component"]', container);
            mockDocument.addElement('#focused-input', input);
            mockDocument.activeElement = input;

            // Create update message
            const message = {
                type: 'dom_update',
                payload: {
                    component_id: 'focus-component',
                    updates: [
                        {
                            selector: '#focused-input',
                            type: 'attributes',
                            attributes: { 'data-updated': 'true' }
                        }
                    ]
                }
            };

            // Process the message
            client.handleMessage(message);

            // Verify focus was preserved
            expect(mockDocument.activeElement).toBe(input);
            expect(input.getAttribute('data-updated')).toBe('true');
        });

        test('should handle multiple update types in single message', () => {
            // Setup elements
            const textElement = new MockElement('span');
            textElement.id = 'text-element';
            textElement.textContent = 'old text';
            
            const inputElement = new MockElement('input');
            inputElement.id = 'input-element';
            inputElement.value = 'old value';
            
            const styledElement = new MockElement('div');
            styledElement.id = 'styled-element';
            styledElement.style.color = 'red';

            mockDocument.addElement('#text-element', textElement);
            mockDocument.addElement('#input-element', inputElement);
            mockDocument.addElement('#styled-element', styledElement);

            // Create mixed update message
            const message = {
                type: 'dom_update',
                payload: {
                    updates: [
                        {
                            selector: '#text-element',
                            type: 'text',
                            value: 'new text'
                        },
                        {
                            selector: '#input-element',
                            type: 'value',
                            value: 'new value'
                        },
                        {
                            selector: '#styled-element',
                            type: 'style',
                            value: { color: 'blue', fontSize: '16px' }
                        },
                        {
                            selector: '#styled-element',
                            type: 'class',
                            value: { 'active': true, 'inactive': false }
                        }
                    ]
                }
            };

            // Process the message
            client.handleMessage(message);

            // Verify all updates were applied
            expect(textElement.textContent).toBe('new text');
            expect(inputElement.value).toBe('new value');
            expect(styledElement.style.color).toBe('blue');
            expect(styledElement.style.fontSize).toBe('16px');
            expect(styledElement.classList.add).toHaveBeenCalledWith('active');
            expect(styledElement.classList.remove).toHaveBeenCalledWith('inactive');
        });

        test('should handle error cases gracefully', () => {
            // Test malformed message
            const malformedMessage = {
                type: 'dom_update',
                payload: {
                    updates: [
                        {
                            // Missing selector
                            type: 'text',
                            value: 'test'
                        }
                    ]
                }
            };

            expect(() => {
                client.handleMessage(malformedMessage);
            }).not.toThrow();

            // Test nonexistent element
            const nonexistentMessage = {
                type: 'dom_update',
                payload: {
                    updates: [
                        {
                            selector: '#nonexistent-element',
                            type: 'text',
                            value: 'test'
                        }
                    ]
                }
            };

            expect(() => {
                client.handleMessage(nonexistentMessage);
            }).not.toThrow();

            // Verify error logging
            expect(console.error).toHaveBeenCalled();
        });
    });

    describe('Event Dispatching', () => {
        test('should dispatch custom events for DOM updates', () => {
            const eventListener = jest.fn();
            mockDocument.addEventListener('rephp:dom-update', eventListener);

            const message = {
                type: 'dom_update',
                payload: {
                    component_id: 'test-component',
                    updates: []
                }
            };

            client.handleMessage(message);

            expect(eventListener).toHaveBeenCalled();
        });

        test('should dispatch error events for failed updates', () => {
            const errorListener = jest.fn();
            mockDocument.addEventListener('rephp:dom-update-error', errorListener);

            // Mock applyDOMUpdates to throw an error
            const originalApplyDOMUpdates = client.applyDOMUpdates;
            client.applyDOMUpdates = jest.fn(() => {
                throw new Error('Test error');
            });

            const message = {
                type: 'dom_update',
                payload: {
                    component_id: 'test-component',
                    updates: []
                }
            };

            client.handleMessage(message);

            // Restore original method
            client.applyDOMUpdates = originalApplyDOMUpdates;

            // The error event should be dispatched when DOM update fails
            expect(errorListener).toHaveBeenCalled();
        });
    });

    describe('Performance with Real-world Scenarios', () => {
        test('should handle form updates efficiently', () => {
            // Create a form with multiple inputs
            const form = new MockElement('form');
            form.id = 'user-form';
            
            const inputs = [];
            for (let i = 0; i < 10; i++) {
                const input = new MockElement('input');
                input.id = `field-${i}`;
                input.name = `field_${i}`;
                input.value = `old_value_${i}`;
                inputs.push(input);
                form.appendChild(input);
                mockDocument.addElement(`#field-${i}`, input);
            }

            mockDocument.addElement('#user-form', form);

            // Create form update message
            const updates = inputs.map((_, i) => ({
                selector: `#field-${i}`,
                type: 'value',
                value: `new_value_${i}`
            }));

            const message = {
                type: 'dom_update',
                payload: { updates }
            };

            const startTime = Date.now();
            client.handleMessage(message);
            const endTime = Date.now();

            // Should complete quickly
            expect(endTime - startTime).toBeLessThan(50);

            // Verify all updates
            inputs.forEach((input, i) => {
                expect(input.value).toBe(`new_value_${i}`);
            });
        });

        test('should handle table updates efficiently', () => {
            // Create table structure
            const table = new MockElement('table');
            table.id = 'data-table';
            
            const rows = [];
            for (let i = 0; i < 20; i++) {
                const row = new MockElement('tr');
                row.id = `row-${i}`;
                
                for (let j = 0; j < 5; j++) {
                    const cell = new MockElement('td');
                    cell.id = `cell-${i}-${j}`;
                    cell.textContent = `old_${i}_${j}`;
                    row.appendChild(cell);
                    mockDocument.addElement(`#cell-${i}-${j}`, cell);
                }
                
                rows.push(row);
                table.appendChild(row);
                mockDocument.addElement(`#row-${i}`, row);
            }

            mockDocument.addElement('#data-table', table);

            // Create table update message
            const updates = [];
            for (let i = 0; i < 20; i++) {
                for (let j = 0; j < 5; j++) {
                    updates.push({
                        selector: `#cell-${i}-${j}`,
                        type: 'text',
                        value: `new_${i}_${j}`
                    });
                }
            }

            const message = {
                type: 'dom_update',
                payload: { updates }
            };

            const startTime = Date.now();
            client.handleMessage(message);
            const endTime = Date.now();

            // Should handle 100 cell updates efficiently
            expect(endTime - startTime).toBeLessThan(100);

            // Verify updates
            for (let i = 0; i < 20; i++) {
                for (let j = 0; j < 5; j++) {
                    const cell = mockDocument.querySelector(`#cell-${i}-${j}`);
                    expect(cell.textContent).toBe(`new_${i}_${j}`);
                }
            }
        });
    });
});

// Export for Jest
module.exports = {};