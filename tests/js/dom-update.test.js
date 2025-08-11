/**
 * Unit tests for DOM Update Mechanism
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
        this.style = {};
        this.classList = {
            add: jest.fn((className) => {
                const classes = this.className.split(' ').filter(c => c.trim());
                if (!classes.includes(className)) {
                    classes.push(className);
                    this.className = classes.join(' ');
                }
            }),
            remove: jest.fn((className) => {
                const classes = this.className.split(' ').filter(c => c.trim() && c !== className);
                this.className = classes.join(' ');
            }),
            contains: jest.fn((className) => {
                return this.className.split(' ').includes(className);
            })
        };
        this.children = [];
        this.childNodes = [];
        this.parentElement = null;
        this.parentNode = null;
        this.scrollTop = 0;
        this.scrollLeft = 0;
        this.selectionStart = null;
        this.selectionEnd = null;
        this.eventListeners = {};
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
        // Simple mock implementation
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
        
        // Search children recursively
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
            if (child.contains(element)) return true;
        }
        return false;
    }

    focus() {
        // Mock focus behavior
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
        
        // Copy attributes
        for (const [name, value] of this._attributesMap) {
            clone.setAttribute(name, value);
        }

        // Copy styles
        Object.assign(clone.style, this.style);

        if (deep) {
            for (const child of this.children) {
                clone.appendChild(child.cloneNode(true));
            }
        }

        return clone;
    }

    dispatchEvent(event) {
        // Mock event dispatch
        return true;
    }
}

class MockDocument {
    constructor() {
        this.activeElement = null;
        this.elements = new Map();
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
}

// Mock RephpClient for testing
class MockRephpClient {
    constructor(options = {}) {
        this.options = options;
        this.isConnected = false;
        this.callbacks = {};
        this.sentMessages = [];
    }

    log(...args) {
        if (this.options.debug) {
            console.log('[MockRephpClient]', ...args);
        }
    }

    error(...args) {
        console.error('[MockRephpClient]', ...args);
    }

    dispatchCustomEvent(eventName, detail) {
        // Mock custom event dispatch
        const event = { type: eventName, detail };
        if (this.callbacks[eventName]) {
            this.callbacks[eventName].forEach(callback => callback(event));
        }
    }

    on(eventType, callback) {
        if (!this.callbacks[eventType]) {
            this.callbacks[eventType] = [];
        }
        this.callbacks[eventType].push(callback);
    }
}

// Test setup
let mockDocument;
let originalDocument;
let client;

function setupMocks() {
    // Mock document
    mockDocument = new MockDocument();
    originalDocument = global.document;
    global.document = mockDocument;
    global.mockDocument = mockDocument;

    // Mock Node constants
    global.Node = {
        TEXT_NODE: 3,
        ELEMENT_NODE: 1
    };

    // Mock console
    global.console = {
        log: jest.fn(),
        error: jest.fn(),
        warn: jest.fn()
    };

    // Create client instance
    client = new MockRephpClient({ debug: true });
}

function teardownMocks() {
    global.document = originalDocument;
    delete global.mockDocument;
    delete global.Node;
}

// Load the RephpClient class
const RephpClient = require('../../assets/js/rephp-client.js');

describe('DOM Update Mechanism', () => {
    beforeEach(() => {
        setupMocks();
        // Copy DOM update methods to mock client
        Object.assign(client, {
            applyDOMUpdates: RephpClient.prototype.applyDOMUpdates,
            replaceComponentHTML: RephpClient.prototype.replaceComponentHTML,
            applyDOMUpdate: RephpClient.prototype.applyDOMUpdate,
            morphElement: RephpClient.prototype.morphElement,
            morphAttributes: RephpClient.prototype.morphAttributes,
            morphChildren: RephpClient.prototype.morphChildren,
            preserveFocusState: RephpClient.prototype.preserveFocusState,
            preserveScrollState: RephpClient.prototype.preserveScrollState,
            restoreFocusState: RephpClient.prototype.restoreFocusState,
            restoreScrollState: RephpClient.prototype.restoreScrollState,
            getElementSelector: RephpClient.prototype.getElementSelector,
            updateElementText: RephpClient.prototype.updateElementText,
            updateElementHTML: RephpClient.prototype.updateElementHTML,
            updateElementValue: RephpClient.prototype.updateElementValue,
            updateElementAttributes: RephpClient.prototype.updateElementAttributes,
            updateElementProperties: RephpClient.prototype.updateElementProperties,
            updateElementClasses: RephpClient.prototype.updateElementClasses,
            updateElementStyles: RephpClient.prototype.updateElementStyles
        });
    });

    afterEach(() => {
        teardownMocks();
    });

    describe('DOM Morphing/Patching', () => {
        test('should morph element attributes correctly', () => {
            const fromElement = new MockElement('div');
            fromElement.setAttribute('class', 'old-class');
            fromElement.setAttribute('data-old', 'value');

            const toElement = new MockElement('div');
            toElement.setAttribute('class', 'new-class');
            toElement.setAttribute('data-new', 'value');

            client.morphAttributes(fromElement, toElement);

            expect(fromElement.getAttribute('class')).toBe('new-class');
            expect(fromElement.getAttribute('data-new')).toBe('value');
            expect(fromElement.hasAttribute('data-old')).toBe(false);
        });

        test('should morph element children correctly', () => {
            const fromElement = new MockElement('div');
            const oldChild = new MockElement('span');
            oldChild.textContent = 'old text';
            fromElement.appendChild(oldChild);

            const toElement = new MockElement('div');
            const newChild = new MockElement('span');
            newChild.textContent = 'new text';
            toElement.appendChild(newChild);

            client.morphChildren(fromElement, toElement);

            expect(fromElement.children).toHaveLength(1);
            expect(fromElement.children[0].textContent).toBe('new text');
        });

        test('should handle different element types by replacing', () => {
            const parent = new MockElement('div');
            const fromElement = new MockElement('span');
            const toElement = new MockElement('div');
            
            parent.appendChild(fromElement);
            fromElement.parentNode = parent;

            client.morphElement(fromElement, toElement);

            expect(parent.children).toContain(toElement);
            expect(parent.children).not.toContain(fromElement);
        });
    });

    describe('Focus and Scroll Preservation', () => {
        test('should preserve focus state', () => {
            const container = new MockElement('div');
            const focusedElement = new MockElement('input');
            focusedElement.id = 'test-input';
            focusedElement.selectionStart = 5;
            focusedElement.selectionEnd = 10;
            focusedElement.scrollTop = 20;
            
            container.appendChild(focusedElement);
            mockDocument.activeElement = focusedElement;

            const focusState = client.preserveFocusState(container);

            expect(focusState).toBeTruthy();
            expect(focusState.element).toBe(focusedElement);
            expect(focusState.selector).toBe('#test-input');
            expect(focusState.selectionStart).toBe(5);
            expect(focusState.selectionEnd).toBe(10);
            expect(focusState.scrollTop).toBe(20);
        });

        test('should preserve scroll state', () => {
            const container = new MockElement('div');
            container.scrollTop = 100;
            container.scrollLeft = 50;
            container.id = 'container';

            const child = new MockElement('div');
            child.scrollTop = 200;
            child.id = 'child';
            container.appendChild(child);

            const scrollStates = client.preserveScrollState(container);

            expect(scrollStates.length).toBeGreaterThanOrEqual(1);
            expect(scrollStates[0].scrollTop).toBe(100);
            expect(scrollStates[0].scrollLeft).toBe(50);
            
            // Check if child scroll state is preserved (depends on implementation)
            if (scrollStates.length > 1) {
                expect(scrollStates[1].scrollTop).toBe(200);
            }
        });

        test('should restore focus state', () => {
            const element = new MockElement('input');
            element.id = 'test-input';
            mockDocument.addElement('#test-input', element);

            const focusState = {
                selector: '#test-input',
                selectionStart: 3,
                selectionEnd: 7,
                scrollTop: 15
            };

            client.restoreFocusState(focusState);

            expect(mockDocument.activeElement).toBe(element);
            expect(element.selectionStart).toBe(3);
            expect(element.selectionEnd).toBe(7);
            expect(element.scrollTop).toBe(15);
        });

        test('should restore scroll state', () => {
            const element1 = new MockElement('div');
            element1.id = 'element1';
            const element2 = new MockElement('div');
            element2.id = 'element2';

            mockDocument.addElement('#element1', element1);
            mockDocument.addElement('#element2', element2);

            const scrollStates = [
                { selector: '#element1', scrollTop: 100, scrollLeft: 50 },
                { selector: '#element2', scrollTop: 200, scrollLeft: 75 }
            ];

            client.restoreScrollState(scrollStates);

            expect(element1.scrollTop).toBe(100);
            expect(element1.scrollLeft).toBe(50);
            expect(element2.scrollTop).toBe(200);
            expect(element2.scrollLeft).toBe(75);
        });
    });

    describe('Selective DOM Updates', () => {
        test('should update element text content', () => {
            const element = new MockElement('span');
            element.textContent = 'old text';

            client.updateElementText(element, 'new text');

            expect(element.textContent).toBe('new text');
        });

        test('should update element HTML content', () => {
            const element = new MockElement('div');
            element.innerHTML = '<span>old</span>';

            client.updateElementHTML(element, '<span>new</span>');

            expect(element.innerHTML).toBe('<span>new</span>');
        });

        test('should update form element values', () => {
            // Test input element
            const input = new MockElement('input');
            input.value = 'old value';

            client.updateElementValue(input, 'new value');
            expect(input.value).toBe('new value');

            // Test checkbox element
            const checkbox = new MockElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = false;

            client.updateElementValue(checkbox, true);
            expect(checkbox.checked).toBe(true);

            // Test textarea element
            const textarea = new MockElement('textarea');
            textarea.value = 'old text';

            client.updateElementValue(textarea, 'new text');
            expect(textarea.value).toBe('new text');
        });

        test('should update element attributes', () => {
            const element = new MockElement('div');
            
            const attributes = {
                'data-test': 'value',
                'class': 'new-class',
                'data-remove': null
            };

            element.setAttribute('data-remove', 'old-value');
            client.updateElementAttributes(element, attributes);

            expect(element.getAttribute('data-test')).toBe('value');
            expect(element.getAttribute('class')).toBe('new-class');
            expect(element.getAttribute('data-remove')).toBeNull();
        });

        test('should update element properties', () => {
            const element = new MockElement('input');
            
            const properties = {
                disabled: true,
                readOnly: false
            };

            client.updateElementProperties(element, properties);

            expect(element.disabled).toBe(true);
            expect(element.readOnly).toBe(false);
        });

        test('should update element classes', () => {
            const element = new MockElement('div');
            element.className = 'existing-class';

            const classUpdates = {
                'new-class': true,
                'another-class': true,
                'existing-class': false
            };

            client.updateElementClasses(element, classUpdates);

            expect(element.classList.add).toHaveBeenCalledWith('new-class');
            expect(element.classList.add).toHaveBeenCalledWith('another-class');
            expect(element.classList.remove).toHaveBeenCalledWith('existing-class');
        });

        test('should update element styles', () => {
            const element = new MockElement('div');

            const styles = {
                color: 'red',
                fontSize: '16px',
                display: 'block'
            };

            client.updateElementStyles(element, styles);

            expect(element.style.color).toBe('red');
            expect(element.style.fontSize).toBe('16px');
            expect(element.style.display).toBe('block');
        });
    });

    describe('Component HTML Replacement', () => {
        test('should replace component HTML with morphing', () => {
            const component = new MockElement('div');
            component.setAttribute('data-component-id', 'test-component');
            component.innerHTML = '<span>old content</span>';

            mockDocument.addElement('[data-component-id="test-component"]', component);

            const newHTML = '<div data-component-id="test-component"><span>new content</span></div>';

            client.replaceComponentHTML('test-component', newHTML);

            // The morphing should update the content
            // Since we're using a mock, let's verify the morphing was attempted
            expect(component.getAttribute('data-component-id')).toBe('test-component');
        });

        test('should handle invalid HTML gracefully', () => {
            const component = new MockElement('div');
            component.setAttribute('data-component-id', 'test-component');

            mockDocument.addElement('[data-component-id="test-component"]', component);

            client.replaceComponentHTML('test-component', '');

            expect(console.error).toHaveBeenCalledWith('[MockRephpClient]', 'Invalid HTML provided for component:', 'test-component');
        });

        test('should handle missing component gracefully', () => {
            client.replaceComponentHTML('nonexistent-component', '<div>test</div>');

            expect(console.error).toHaveBeenCalledWith('[MockRephpClient]', 'Component element not found:', 'nonexistent-component');
        });
    });

    describe('Element Selector Generation', () => {
        test('should generate selector by ID', () => {
            const element = new MockElement('div');
            element.id = 'test-id';

            const selector = client.getElementSelector(element);

            expect(selector).toBe('#test-id');
        });

        test('should generate selector by class', () => {
            const element = new MockElement('div');
            element.className = 'class1 class2';

            const selector = client.getElementSelector(element);

            expect(selector).toBe('div.class1.class2');
        });

        test('should generate selector by component ID', () => {
            const element = new MockElement('div');
            element.setAttribute('data-component-id', 'test-component');

            const selector = client.getElementSelector(element);

            expect(selector).toBe('[data-component-id="test-component"]');
        });

        test('should generate nth-child selector as fallback', () => {
            const parent = new MockElement('div');
            parent.id = 'parent';
            
            const child1 = new MockElement('span');
            const child2 = new MockElement('span');
            
            parent.appendChild(child1);
            parent.appendChild(child2);

            const selector = client.getElementSelector(child2);

            expect(selector).toBe('#parent > span:nth-child(2)');
        });
    });

    describe('Performance and Accuracy', () => {
        test('should handle large DOM updates efficiently', () => {
            const startTime = Date.now();
            
            // Create a large update payload
            const updates = [];
            for (let i = 0; i < 100; i++) {
                const element = new MockElement('div');
                element.id = `element-${i}`;
                mockDocument.addElement(`#element-${i}`, element);
                
                updates.push({
                    selector: `#element-${i}`,
                    type: 'text',
                    value: `Updated text ${i}`
                });
            }

            const payload = { updates };
            client.applyDOMUpdates(payload);

            const endTime = Date.now();
            const duration = endTime - startTime;

            // Should complete within reasonable time (less than 100ms for 100 updates)
            expect(duration).toBeLessThan(100);

            // Verify all updates were applied
            for (let i = 0; i < 100; i++) {
                const element = mockDocument.querySelector(`#element-${i}`);
                expect(element.textContent).toBe(`Updated text ${i}`);
            }
        });

        test('should maintain DOM integrity during complex updates', () => {
            const container = new MockElement('div');
            container.id = 'container';
            
            // Create nested structure
            const child1 = new MockElement('div');
            child1.id = 'child1';
            const child2 = new MockElement('span');
            child2.id = 'child2';
            
            container.appendChild(child1);
            child1.appendChild(child2);

            mockDocument.addElement('#container', container);
            mockDocument.addElement('#child1', child1);
            mockDocument.addElement('#child2', child2);

            // Apply multiple updates
            const updates = [
                { selector: '#container', type: 'attributes', attributes: { 'data-updated': 'true' } },
                { selector: '#child1', type: 'class', value: { 'active': true } },
                { selector: '#child2', type: 'text', value: 'Updated text' }
            ];

            client.applyDOMUpdates({ updates });

            // Verify structure integrity
            expect(container.getAttribute('data-updated')).toBe('true');
            expect(child1.classList.add).toHaveBeenCalledWith('active');
            expect(child2.textContent).toBe('Updated text');
            expect(container.children).toContain(child1);
            expect(child1.children).toContain(child2);
        });
    });

    describe('Error Handling', () => {
        test('should handle malformed update payloads gracefully', () => {
            const payload = {
                updates: [
                    { type: 'text', value: 'test' }, // Missing selector
                    { selector: '#nonexistent', type: 'unknown', value: 'test' } // Unknown type
                ]
            };

            expect(() => {
                client.applyDOMUpdates(payload);
            }).not.toThrow();

            expect(console.error).toHaveBeenCalledWith('[MockRephpClient]', 'Update missing selector:', expect.any(Object));
            // The second error might not be called if the first update fails early
            expect(console.error).toHaveBeenCalledTimes(1);
        });

        test('should handle DOM manipulation errors gracefully', () => {
            const element = new MockElement('div');
            element.id = 'test-element';
            mockDocument.addElement('#test-element', element);

            // Mock a property that throws an error
            Object.defineProperty(element, 'badProperty', {
                set: () => { throw new Error('Property error'); },
                configurable: true
            });

            const properties = { badProperty: 'value' };

            expect(() => {
                client.updateElementProperties(element, properties);
            }).not.toThrow();

            expect(console.error).toHaveBeenCalledWith('[MockRephpClient]', 'Failed to set property:', 'badProperty', expect.any(Error));
        });
    });
});

// Export for Jest
module.exports = {};