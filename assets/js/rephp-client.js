/**
 * Reactive PHP Framework - Client-side JavaScript Bridge
 * 
 * This module provides WebSocket communication and DOM event handling
 * for the Reactive PHP Framework.
 */

class RephpClient {
    constructor(options = {}) {
        this.options = {
            wsUrl: options.wsUrl || 'ws://localhost:8080',
            ajaxUrl: options.ajaxUrl || '/rephp/ajax',
            sessionId: options.sessionId || this.generateSessionId(),
            clientId: options.clientId || this.generateClientId(),
            reconnectAttempts: options.reconnectAttempts || 5,
            reconnectDelay: options.reconnectDelay || 1000,
            maxReconnectDelay: options.maxReconnectDelay || 30000,
            ajaxPollInterval: options.ajaxPollInterval || 1000,
            ajaxTimeout: options.ajaxTimeout || 5000,
            connectionTimeout: options.connectionTimeout || 10000,
            debug: options.debug || false,
            showConnectionStatus: options.showConnectionStatus !== false,
            ...options
        };

        this.ws = null;
        this.isConnected = false;
        this.reconnectCount = 0;
        this.eventListeners = new Map();
        this.messageQueue = [];
        this.connectionCallbacks = {
            onConnect: [],
            onDisconnect: [],
            onMessage: [],
            onError: [],
            onStatusChange: []
        };

        // AJAX fallback properties
        this.useAjaxFallback = false;
        this.ajaxPollTimer = null;
        this.lastMessageId = 0;
        this.ajaxRetryCount = 0;
        this.connectionStatus = 'disconnected'; // disconnected, connecting, connected, reconnecting, fallback
        this.statusIndicator = null;

        this.init();
    }

    /**
     * Initialize the client
     */
    init() {
        this.log('Initializing RephpClient', this.options);
        this.setupDOMEventListeners();
        this.createConnectionStatusIndicator();
        this.connect();
    }

    /**
     * Generate a unique session ID
     */
    generateSessionId() {
        return 'session_' + Math.random().toString(36).substr(2, 16) + '_' + Date.now();
    }

    /**
     * Generate a unique client ID
     */
    generateClientId() {
        return 'client_' + Math.random().toString(36).substr(2, 16);
    }

    /**
     * Log debug messages
     */
    log(...args) {
        if (this.options.debug) {
            console.log('[RephpClient]', ...args);
        }
    }

    /**
     * Log error messages
     */
    error(...args) {
        console.error('[RephpClient]', ...args);
    }

    /**
     * Connect to WebSocket server
     */
    connect() {
        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
            this.log('Already connected');
            return;
        }

        // If we've exceeded reconnection attempts, switch to AJAX fallback
        if (this.reconnectCount >= this.options.reconnectAttempts) {
            this.log('Max WebSocket reconnection attempts reached, switching to AJAX fallback');
            this.switchToAjaxFallback();
            return;
        }

        this.setConnectionStatus('connecting');
        
        const wsUrl = `${this.options.wsUrl}?session_id=${this.options.sessionId}&client_id=${this.options.clientId}`;
        this.log('Connecting to:', wsUrl);

        try {
            this.ws = new WebSocket(wsUrl);
            this.setupWebSocketEventHandlers();
            
            // Set connection timeout
            this.connectionTimeout = setTimeout(() => {
                if (this.ws && this.ws.readyState === WebSocket.CONNECTING) {
                    this.log('WebSocket connection timeout');
                    this.ws.close();
                    this.handleConnectionError(new Error('Connection timeout'));
                }
            }, this.options.connectionTimeout);
            
        } catch (error) {
            this.error('Failed to create WebSocket connection:', error);
            this.handleConnectionError(error);
        }
    }

    /**
     * Setup WebSocket event handlers
     */
    setupWebSocketEventHandlers() {
        this.ws.onopen = (event) => {
            this.log('WebSocket connected');
            this.isConnected = true;
            this.useAjaxFallback = false;
            this.reconnectCount = 0;
            this.ajaxRetryCount = 0;
            
            // Clear connection timeout
            if (this.connectionTimeout) {
                clearTimeout(this.connectionTimeout);
                this.connectionTimeout = null;
            }
            
            this.setConnectionStatus('connected');
            this.flushMessageQueue();
            this.triggerCallbacks('onConnect', event);
        };

        this.ws.onmessage = (event) => {
            this.log('Message received:', event.data);
            try {
                const message = JSON.parse(event.data);
                this.handleMessage(message);
                this.triggerCallbacks('onMessage', message);
            } catch (error) {
                this.error('Failed to parse message:', error, event.data);
            }
        };

        this.ws.onclose = (event) => {
            this.log('WebSocket disconnected:', event.code, event.reason);
            this.isConnected = false;
            
            // Clear connection timeout
            if (this.connectionTimeout) {
                clearTimeout(this.connectionTimeout);
                this.connectionTimeout = null;
            }
            
            this.triggerCallbacks('onDisconnect', event);
            
            if (!event.wasClean && this.reconnectCount < this.options.reconnectAttempts) {
                this.setConnectionStatus('reconnecting');
                this.scheduleReconnect();
            } else if (this.reconnectCount >= this.options.reconnectAttempts) {
                this.log('Max reconnection attempts reached, switching to AJAX fallback');
                this.switchToAjaxFallback();
            } else {
                this.setConnectionStatus('disconnected');
            }
        };

        this.ws.onerror = (error) => {
            this.error('WebSocket error:', error);
            this.handleConnectionError(error);
            this.triggerCallbacks('onError', error);
        };
    }

    /**
     * Handle connection errors
     */
    handleConnectionError(error) {
        this.isConnected = false;
        if (this.reconnectCount < this.options.reconnectAttempts) {
            this.scheduleReconnect();
        } else {
            this.error('Max reconnection attempts reached');
        }
    }

    /**
     * Schedule reconnection attempt
     */
    scheduleReconnect() {
        this.reconnectCount++;
        
        // Exponential backoff with maximum delay
        const baseDelay = this.options.reconnectDelay * Math.pow(2, this.reconnectCount - 1);
        const delay = Math.min(baseDelay, this.options.maxReconnectDelay);
        
        this.log(`Scheduling reconnection attempt ${this.reconnectCount}/${this.options.reconnectAttempts} in ${delay}ms`);
        
        this.reconnectTimer = setTimeout(() => {
            this.log(`Reconnection attempt ${this.reconnectCount}`);
            this.connect();
        }, delay);
    }

    /**
     * Switch to AJAX fallback mode
     */
    switchToAjaxFallback() {
        if (this.useAjaxFallback) {
            return; // Already in fallback mode
        }
        
        this.log('Switching to AJAX fallback mode');
        this.useAjaxFallback = true;
        this.isConnected = false;
        this.setConnectionStatus('fallback');
        
        // Close WebSocket if still open (without triggering onclose)
        if (this.ws) {
            this.ws.onclose = null; // Prevent recursive calls
            this.ws.close();
            this.ws = null;
        }
        
        // Clear any pending reconnection timers
        if (this.reconnectTimer) {
            clearTimeout(this.reconnectTimer);
            this.reconnectTimer = null;
        }
        
        // Start AJAX polling
        this.startAjaxPolling();
        
        // Flush message queue using AJAX
        this.flushMessageQueue();
    }

    /**
     * Start AJAX polling for messages
     */
    startAjaxPolling() {
        if (this.ajaxPollTimer) {
            clearInterval(this.ajaxPollTimer);
        }
        
        this.ajaxPollTimer = setInterval(() => {
            this.ajaxPoll();
        }, this.options.ajaxPollInterval);
        
        // Initial poll
        this.ajaxPoll();
    }

    /**
     * Stop AJAX polling
     */
    stopAjaxPolling() {
        if (this.ajaxPollTimer) {
            clearInterval(this.ajaxPollTimer);
            this.ajaxPollTimer = null;
        }
    }

    /**
     * Poll server for messages via AJAX
     */
    async ajaxPoll() {
        if (!this.useAjaxFallback) {
            return;
        }
        
        try {
            const response = await this.makeAjaxRequest('GET', this.options.ajaxUrl + '/poll', {
                session_id: this.options.sessionId,
                client_id: this.options.clientId,
                last_message_id: this.lastMessageId
            });
            
            if (response.messages && Array.isArray(response.messages)) {
                response.messages.forEach(message => {
                    this.handleMessage(message);
                    this.lastMessageId = Math.max(this.lastMessageId, message.id || 0);
                });
            }
            
            // Reset retry count on successful poll
            this.ajaxRetryCount = 0;
            
        } catch (error) {
            this.error('AJAX poll failed:', error);
            this.ajaxRetryCount++;
            
            // If too many AJAX failures, try to reconnect to WebSocket
            if (this.ajaxRetryCount >= 5) {
                this.log('Too many AJAX failures, attempting WebSocket reconnection');
                this.attemptWebSocketReconnection();
            }
        }
    }

    /**
     * Attempt to reconnect to WebSocket from AJAX fallback
     */
    attemptWebSocketReconnection() {
        this.useAjaxFallback = false;
        this.reconnectCount = 0;
        this.ajaxRetryCount = 0;
        this.stopAjaxPolling();
        this.connect();
    }

    /**
     * Make AJAX request
     */
    async makeAjaxRequest(method, url, data = null) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            const isGet = method.toUpperCase() === 'GET';
            
            let requestUrl = url;
            let requestBody = null;
            
            if (isGet && data) {
                const params = new URLSearchParams(data);
                requestUrl += '?' + params.toString();
            } else if (data) {
                requestBody = JSON.stringify(data);
            }
            
            xhr.open(method, requestUrl);
            xhr.setRequestHeader('Content-Type', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.timeout = this.options.ajaxTimeout;
            
            xhr.onload = () => {
                if (xhr.status >= 200 && xhr.status < 300) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        resolve(response);
                    } catch (error) {
                        reject(new Error('Invalid JSON response'));
                    }
                } else {
                    reject(new Error(`HTTP ${xhr.status}: ${xhr.statusText}`));
                }
            };
            
            xhr.onerror = () => {
                reject(new Error('Network error'));
            };
            
            xhr.ontimeout = () => {
                reject(new Error('Request timeout'));
            };
            
            xhr.send(requestBody);
        });
    }

    /**
     * Set connection status and update indicator
     */
    setConnectionStatus(status) {
        if (this.connectionStatus !== status) {
            const oldStatus = this.connectionStatus;
            this.connectionStatus = status;
            
            this.log('Connection status changed:', oldStatus, '->', status);
            this.updateConnectionStatusIndicator();
            this.triggerCallbacks('onStatusChange', { oldStatus, newStatus: status });
        }
    }

    /**
     * Create connection status indicator
     */
    createConnectionStatusIndicator() {
        if (!this.options.showConnectionStatus || typeof document === 'undefined') {
            return;
        }
        
        // Check if indicator already exists
        let indicator = document.getElementById('rephp-connection-status');
        if (indicator) {
            this.statusIndicator = indicator;
            return;
        }
        
        // Create status indicator element
        indicator = document.createElement('div');
        indicator.id = 'rephp-connection-status';
        indicator.style.cssText = `
            position: fixed;
            top: 10px;
            right: 10px;
            padding: 8px 12px;
            border-radius: 4px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 12px;
            font-weight: 500;
            color: white;
            z-index: 10000;
            transition: all 0.3s ease;
            opacity: 0;
            transform: translateY(-10px);
            pointer-events: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        `;
        
        document.body.appendChild(indicator);
        this.statusIndicator = indicator;
        
        // Update initial status
        this.updateConnectionStatusIndicator();
    }

    /**
     * Update connection status indicator
     */
    updateConnectionStatusIndicator() {
        if (!this.statusIndicator) {
            return;
        }
        
        const statusConfig = {
            disconnected: {
                text: 'Disconnected',
                color: '#dc3545',
                show: true
            },
            connecting: {
                text: 'Connecting...',
                color: '#ffc107',
                show: true
            },
            connected: {
                text: 'Connected',
                color: '#28a745',
                show: false // Hide when connected
            },
            reconnecting: {
                text: `Reconnecting... (${this.reconnectCount}/${this.options.reconnectAttempts})`,
                color: '#fd7e14',
                show: true
            },
            fallback: {
                text: 'Connected (Fallback)',
                color: '#17a2b8',
                show: true
            }
        };
        
        const config = statusConfig[this.connectionStatus] || statusConfig.disconnected;
        
        this.statusIndicator.textContent = config.text;
        this.statusIndicator.style.backgroundColor = config.color;
        
        if (config.show) {
            this.statusIndicator.style.opacity = '1';
            this.statusIndicator.style.transform = 'translateY(0)';
        } else {
            // Hide after a delay when connected
            setTimeout(() => {
                if (this.connectionStatus === 'connected') {
                    this.statusIndicator.style.opacity = '0';
                    this.statusIndicator.style.transform = 'translateY(-10px)';
                }
            }, 2000);
        }
    }

    /**
     * Send message to server
     */
    send(message) {
        if (this.useAjaxFallback) {
            this.sendViaAjax(message);
        } else if (this.isConnected && this.ws && this.ws.readyState === WebSocket.OPEN) {
            const messageStr = typeof message === 'string' ? message : JSON.stringify(message);
            this.log('Sending message via WebSocket:', messageStr);
            this.ws.send(messageStr);
        } else {
            this.log('Queueing message (not connected):', message);
            this.messageQueue.push(message);
        }
    }

    /**
     * Send message via AJAX
     */
    async sendViaAjax(message) {
        try {
            this.log('Sending message via AJAX:', message);
            
            const response = await this.makeAjaxRequest('POST', this.options.ajaxUrl + '/send', {
                session_id: this.options.sessionId,
                client_id: this.options.clientId,
                message: message
            });
            
            // Handle any immediate response messages
            if (response.messages && Array.isArray(response.messages)) {
                response.messages.forEach(msg => {
                    this.handleMessage(msg);
                });
            }
            
        } catch (error) {
            this.error('Failed to send message via AJAX:', error);
            // Queue the message for retry
            this.messageQueue.push(message);
        }
    }

    /**
     * Flush queued messages
     */
    flushMessageQueue() {
        if (this.messageQueue.length === 0) {
            return;
        }
        
        this.log(`Flushing ${this.messageQueue.length} queued messages`);
        
        // Create a copy of the queue and clear it to avoid infinite loops
        const messages = [...this.messageQueue];
        this.messageQueue = [];
        
        messages.forEach(message => {
            this.send(message);
        });
    }

    /**
     * Handle incoming messages from server
     */
    handleMessage(message) {
        switch (message.type) {
            case 'state_update':
                this.handleStateUpdate(message.payload);
                break;
            case 'dom_update':
                this.handleDOMUpdate(message.payload);
                break;
            case 'error':
                this.handleServerError(message.payload);
                break;
            case 'pong':
                this.handlePong(message.payload);
                break;
            default:
                this.log('Unknown message type:', message.type);
        }
    }

    /**
     * Handle state updates from server
     */
    handleStateUpdate(payload) {
        this.log('State update received:', payload);
        // This will be implemented in conjunction with DOM update handling
        // For now, just trigger a custom event
        this.dispatchCustomEvent('rephp:state-update', payload);
    }

    /**
     * Handle DOM updates from server
     */
    handleDOMUpdate(payload) {
        this.log('DOM update received:', payload);
        
        try {
            // Handle batched updates
            if (payload.type === 'batch_dom_update') {
                this.applyBatchedDOMUpdates(payload);
            } else {
                // Apply single DOM update using morphing/patching
                this.applyDOMUpdates(payload);
            }
            
            // Trigger custom event for external handlers
            this.dispatchCustomEvent('rephp:dom-update', payload);
        } catch (error) {
            this.error('Failed to apply DOM updates:', error);
            this.dispatchCustomEvent('rephp:dom-update-error', { error, payload });
        }
    }

    /**
     * Apply batched DOM updates efficiently
     */
    applyBatchedDOMUpdates(payload) {
        if (!payload.updates || !Array.isArray(payload.updates)) {
            return;
        }

        const startTime = performance.now();
        
        // Group updates by priority for efficient processing
        const updatesByPriority = this.groupUpdatesByPriority(payload.updates);
        
        // Process updates in priority order
        for (const priority of [1, 2, 3, 4]) { // Critical, High, Normal, Low
            if (updatesByPriority[priority]) {
                this.processPriorityGroup(updatesByPriority[priority]);
            }
        }
        
        const endTime = performance.now();
        this.log(`Processed ${payload.updates.length} batched updates in ${endTime - startTime}ms`);
    }

    /**
     * Group updates by priority
     */
    groupUpdatesByPriority(updates) {
        const grouped = {};
        
        updates.forEach(update => {
            const priority = update.priority || 3; // Default to normal priority
            if (!grouped[priority]) {
                grouped[priority] = [];
            }
            grouped[priority].push(update);
        });
        
        return grouped;
    }

    /**
     * Process a group of updates with the same priority
     */
    processPriorityGroup(updates) {
        // Use requestAnimationFrame for smooth updates
        requestAnimationFrame(() => {
            updates.forEach(update => {
                this.applyComponentUpdate(update);
            });
        });
    }

    /**
     * Apply update to a specific component
     */
    applyComponentUpdate(update) {
        const { component_id, operations } = update;
        
        if (!component_id || !operations) {
            return;
        }

        const element = document.querySelector(`[data-component-id="${component_id}"]`);
        if (!element) {
            this.log('Component element not found:', component_id);
            return;
        }

        // Preserve focus and scroll state
        const focusState = this.preserveFocusState(element);
        const scrollState = this.preserveScrollState(element);

        // Apply operations in optimized order
        this.applyOptimizedOperations(element, operations);

        // Restore focus and scroll state
        this.restoreFocusState(focusState);
        this.restoreScrollState(scrollState);
    }

    /**
     * Apply operations in optimized order
     */
    applyOptimizedOperations(element, operations) {
        // Process operations in order of impact (most impactful first)
        const operationOrder = ['html', 'text', 'value', 'attributes', 'properties', 'classes', 'styles'];
        
        operationOrder.forEach(opType => {
            if (operations[opType]) {
                this.applyOperation(element, opType, operations[opType]);
            }
        });
    }

    /**
     * Apply a single operation to an element
     */
    applyOperation(element, type, data) {
        switch (type) {
            case 'html':
                this.updateElementHTML(element, data);
                break;
            case 'text':
                this.updateElementText(element, data);
                break;
            case 'value':
                this.updateElementValue(element, data);
                break;
            case 'attributes':
                this.updateElementAttributes(element, data);
                break;
            case 'properties':
                this.updateElementProperties(element, data);
                break;
            case 'classes':
                this.updateElementClasses(element, data);
                break;
            case 'styles':
                this.updateElementStyles(element, data);
                break;
        }
    }

    /**
     * Apply DOM updates using efficient morphing/patching
     */
    applyDOMUpdates(payload) {
        if (!payload || typeof document === 'undefined') {
            return;
        }

        const { component_id, updates, html } = payload;

        // If full HTML is provided, replace entire component
        if (html && component_id) {
            this.replaceComponentHTML(component_id, html);
            return;
        }

        // Apply selective updates
        if (updates && Array.isArray(updates)) {
            updates.forEach(update => this.applyDOMUpdate(update));
        }
    }

    /**
     * Replace entire component HTML with morphing
     */
    replaceComponentHTML(componentId, newHTML) {
        const componentElement = document.querySelector(`[data-component-id="${componentId}"]`);
        if (!componentElement) {
            this.error('Component element not found:', componentId);
            return;
        }

        // Preserve focus and scroll position
        const focusState = this.preserveFocusState(componentElement);
        const scrollState = this.preserveScrollState(componentElement);

        // Create temporary container for new HTML
        const tempContainer = document.createElement('div');
        tempContainer.innerHTML = newHTML;
        const newElement = tempContainer.firstElementChild;

        if (!newElement) {
            this.error('Invalid HTML provided for component:', componentId);
            return;
        }

        // Morph the DOM instead of replacing entirely
        this.morphElement(componentElement, newElement);

        // Restore focus and scroll position
        this.restoreFocusState(focusState);
        this.restoreScrollState(scrollState);
    }

    /**
     * Apply a single DOM update
     */
    applyDOMUpdate(update) {
        const { selector, type, value, attributes, properties } = update;
        
        if (!selector) {
            this.error('Update missing selector:', update);
            return;
        }

        const elements = document.querySelectorAll(selector);
        if (elements.length === 0) {
            this.log('No elements found for selector:', selector);
            return;
        }

        elements.forEach(element => {
            // Preserve focus if this element is focused
            const wasFocused = document.activeElement === element;
            const selectionStart = element.selectionStart;
            const selectionEnd = element.selectionEnd;

            switch (type) {
                case 'text':
                    this.updateElementText(element, value);
                    break;
                case 'html':
                    this.updateElementHTML(element, value);
                    break;
                case 'value':
                    this.updateElementValue(element, value);
                    break;
                case 'attributes':
                    this.updateElementAttributes(element, attributes);
                    break;
                case 'properties':
                    this.updateElementProperties(element, properties);
                    break;
                case 'class':
                    this.updateElementClasses(element, value);
                    break;
                case 'style':
                    this.updateElementStyles(element, value);
                    break;
                default:
                    this.error('Unknown update type:', type);
            }

            // Restore focus if element was focused
            if (wasFocused) {
                element.focus();
                if (typeof selectionStart === 'number' && typeof selectionEnd === 'number') {
                    try {
                        element.setSelectionRange(selectionStart, selectionEnd);
                    } catch (e) {
                        // Ignore selection errors for non-input elements
                    }
                }
            }
        });
    }

    /**
     * Morph one element into another while preserving state
     */
    morphElement(fromElement, toElement) {
        // If elements are the same type, morph attributes and children
        if (fromElement.tagName === toElement.tagName) {
            this.morphAttributes(fromElement, toElement);
            this.morphChildren(fromElement, toElement);
        } else {
            // Different element types, replace entirely
            fromElement.parentNode.replaceChild(toElement, fromElement);
        }
    }

    /**
     * Morph element attributes
     */
    morphAttributes(fromElement, toElement) {
        // Remove attributes that don't exist in new element
        Array.from(fromElement.attributes).forEach(attr => {
            if (!toElement.hasAttribute(attr.name)) {
                fromElement.removeAttribute(attr.name);
            }
        });

        // Add/update attributes from new element
        Array.from(toElement.attributes).forEach(attr => {
            if (fromElement.getAttribute(attr.name) !== attr.value) {
                fromElement.setAttribute(attr.name, attr.value);
            }
        });
    }

    /**
     * Morph element children
     */
    morphChildren(fromElement, toElement) {
        const fromChildren = Array.from(fromElement.childNodes);
        const toChildren = Array.from(toElement.childNodes);

        // Simple algorithm: compare nodes and update/add/remove as needed
        const maxLength = Math.max(fromChildren.length, toChildren.length);

        for (let i = 0; i < maxLength; i++) {
            const fromChild = fromChildren[i];
            const toChild = toChildren[i];

            if (!fromChild && toChild) {
                // Add new child
                fromElement.appendChild(toChild.cloneNode(true));
            } else if (fromChild && !toChild) {
                // Remove old child
                fromElement.removeChild(fromChild);
            } else if (fromChild && toChild) {
                // Compare and update existing child
                if (fromChild.nodeType === Node.TEXT_NODE && toChild.nodeType === Node.TEXT_NODE) {
                    if (fromChild.textContent !== toChild.textContent) {
                        fromChild.textContent = toChild.textContent;
                    }
                } else if (fromChild.nodeType === Node.ELEMENT_NODE && toChild.nodeType === Node.ELEMENT_NODE) {
                    this.morphElement(fromChild, toChild);
                } else {
                    // Different node types, replace
                    fromElement.replaceChild(toChild.cloneNode(true), fromChild);
                }
            }
        }
    }

    /**
     * Preserve focus state before DOM updates
     */
    preserveFocusState(container) {
        const activeElement = document.activeElement;
        if (!container.contains(activeElement)) {
            return null;
        }

        return {
            element: activeElement,
            selector: this.getElementSelector(activeElement),
            selectionStart: activeElement.selectionStart,
            selectionEnd: activeElement.selectionEnd,
            scrollTop: activeElement.scrollTop,
            scrollLeft: activeElement.scrollLeft
        };
    }

    /**
     * Preserve scroll state before DOM updates
     */
    preserveScrollState(container) {
        const scrollableElements = container.querySelectorAll('*');
        const scrollStates = [];

        // Include the container itself
        if (container.scrollTop > 0 || container.scrollLeft > 0) {
            scrollStates.push({
                element: container,
                selector: this.getElementSelector(container),
                scrollTop: container.scrollTop,
                scrollLeft: container.scrollLeft
            });
        }

        // Check all child elements
        scrollableElements.forEach(element => {
            if (element.scrollTop > 0 || element.scrollLeft > 0) {
                scrollStates.push({
                    element: element,
                    selector: this.getElementSelector(element),
                    scrollTop: element.scrollTop,
                    scrollLeft: element.scrollLeft
                });
            }
        });

        return scrollStates;
    }

    /**
     * Restore focus state after DOM updates
     */
    restoreFocusState(focusState) {
        if (!focusState) return;

        // Try to find the element by selector
        const element = document.querySelector(focusState.selector);
        if (element) {
            element.focus();
            
            // Restore selection if applicable
            if (typeof focusState.selectionStart === 'number' && typeof focusState.selectionEnd === 'number') {
                try {
                    element.setSelectionRange(focusState.selectionStart, focusState.selectionEnd);
                } catch (e) {
                    // Ignore selection errors for non-input elements
                }
            }

            // Restore scroll position
            if (focusState.scrollTop > 0) element.scrollTop = focusState.scrollTop;
            if (focusState.scrollLeft > 0) element.scrollLeft = focusState.scrollLeft;
        }
    }

    /**
     * Restore scroll state after DOM updates
     */
    restoreScrollState(scrollStates) {
        if (!scrollStates || !Array.isArray(scrollStates)) return;

        scrollStates.forEach(state => {
            const element = document.querySelector(state.selector);
            if (element) {
                element.scrollTop = state.scrollTop;
                element.scrollLeft = state.scrollLeft;
            }
        });
    }

    /**
     * Generate a unique selector for an element
     */
    getElementSelector(element) {
        if (element.id) {
            return `#${element.id}`;
        }

        if (element.className) {
            const classes = element.className.split(' ').filter(c => c.trim()).join('.');
            if (classes) {
                return `${element.tagName.toLowerCase()}.${classes}`;
            }
        }

        // Use data attributes if available
        const componentId = element.getAttribute('data-component-id');
        if (componentId) {
            return `[data-component-id="${componentId}"]`;
        }

        // Fall back to nth-child selector
        const parent = element.parentElement;
        if (parent) {
            const siblings = Array.from(parent.children);
            const index = siblings.indexOf(element) + 1;
            return `${this.getElementSelector(parent)} > ${element.tagName.toLowerCase()}:nth-child(${index})`;
        }

        return element.tagName.toLowerCase();
    }

    /**
     * Update element text content
     */
    updateElementText(element, value) {
        if (element.textContent !== value) {
            element.textContent = value;
        }
    }

    /**
     * Update element HTML content
     */
    updateElementHTML(element, value) {
        if (element.innerHTML !== value) {
            element.innerHTML = value;
        }
    }

    /**
     * Update element value (for form elements)
     */
    updateElementValue(element, value) {
        switch (element.tagName.toLowerCase()) {
            case 'input':
                if (element.type === 'checkbox' || element.type === 'radio') {
                    element.checked = Boolean(value);
                } else {
                    element.value = value;
                }
                break;
            case 'select':
                element.value = value;
                break;
            case 'textarea':
                element.value = value;
                break;
            default:
                element.textContent = value;
                break;
        }
    }

    /**
     * Update element attributes
     */
    updateElementAttributes(element, attributes) {
        if (!attributes || typeof attributes !== 'object') return;

        Object.entries(attributes).forEach(([name, value]) => {
            if (value === null || value === undefined) {
                element.removeAttribute(name);
            } else {
                element.setAttribute(name, value);
            }
        });
    }

    /**
     * Update element properties
     */
    updateElementProperties(element, properties) {
        if (!properties || typeof properties !== 'object') return;

        Object.entries(properties).forEach(([name, value]) => {
            try {
                element[name] = value;
            } catch (error) {
                this.error('Failed to set property:', name, error);
            }
        });
    }

    /**
     * Update element classes
     */
    updateElementClasses(element, classUpdates) {
        if (!classUpdates || typeof classUpdates !== 'object') return;

        Object.entries(classUpdates).forEach(([className, shouldAdd]) => {
            if (shouldAdd) {
                element.classList.add(className);
            } else {
                element.classList.remove(className);
            }
        });
    }

    /**
     * Update element styles
     */
    updateElementStyles(element, styles) {
        if (!styles || typeof styles !== 'object') return;

        Object.entries(styles).forEach(([property, value]) => {
            try {
                element.style[property] = value;
            } catch (error) {
                this.error('Failed to set style property:', property, error);
            }
        });
    }

    /**
     * Handle server errors
     */
    handleServerError(payload) {
        this.error('Server error:', payload);
        this.dispatchCustomEvent('rephp:server-error', payload);
    }

    /**
     * Handle pong response
     */
    handlePong(payload) {
        this.log('Pong received:', payload);
        this.dispatchCustomEvent('rephp:pong', payload);
    }

    /**
     * Setup DOM event listeners
     */
    setupDOMEventListeners() {
        // Only setup DOM listeners in browser environment
        if (typeof document === 'undefined') {
            this.log('Skipping DOM event listeners (not in browser environment)');
            return;
        }

        this.log('Setting up DOM event listeners');

        // Listen for click events
        document.addEventListener('click', (event) => {
            this.handleDOMEvent('click', event);
        }, true);

        // Listen for input events
        document.addEventListener('input', (event) => {
            this.handleDOMEvent('input', event);
        }, true);

        // Listen for change events
        document.addEventListener('change', (event) => {
            this.handleDOMEvent('change', event);
        }, true);

        // Listen for form submit events
        document.addEventListener('submit', (event) => {
            this.handleDOMEvent('submit', event);
        }, true);

        // Listen for keydown events (for keyboard shortcuts)
        document.addEventListener('keydown', (event) => {
            this.handleDOMEvent('keydown', event);
        }, true);
    }

    /**
     * Handle DOM events and send to server
     */
    handleDOMEvent(eventType, event) {
        const element = event.target;
        
        // Check if element has a rephp event handler attribute
        const handlerAttr = element.getAttribute(`rephp-${eventType}`) || 
                           element.getAttribute(`data-rephp-${eventType}`);
        
        if (!handlerAttr) {
            return; // No handler defined for this element
        }

        // Prevent default behavior for handled events
        if (eventType === 'submit' || (eventType === 'click' && element.type === 'submit')) {
            event.preventDefault();
        }

        // Collect event data
        const eventData = this.collectEventData(element, event, eventType);
        
        // Create message for server
        const message = {
            type: 'event',
            payload: {
                event_type: eventType,
                handler: handlerAttr,
                component_id: element.getAttribute('data-component-id') || 'default',
                element_id: element.id || null,
                element_name: element.name || null,
                element_value: this.getElementValue(element),
                event_data: eventData,
                timestamp: Date.now()
            }
        };

        this.log('DOM event captured:', message);
        this.send(message);

        // Dispatch custom event for local handling
        this.dispatchCustomEvent('rephp:dom-event', {
            originalEvent: event,
            message: message
        });
    }

    /**
     * Collect relevant data from DOM event
     */
    collectEventData(element, event, eventType) {
        const data = {
            element_tag: element.tagName.toLowerCase(),
            element_type: element.type || null,
            element_class: element.className || null,
        };

        // Add event-specific data
        switch (eventType) {
            case 'click':
                data.click_x = event.clientX;
                data.click_y = event.clientY;
                data.button = event.button;
                data.ctrl_key = event.ctrlKey;
                data.shift_key = event.shiftKey;
                data.alt_key = event.altKey;
                break;

            case 'input':
            case 'change':
                data.value = this.getElementValue(element);
                data.selection_start = element.selectionStart || null;
                data.selection_end = element.selectionEnd || null;
                break;

            case 'keydown':
                data.key = event.key;
                data.key_code = event.keyCode;
                data.ctrl_key = event.ctrlKey;
                data.shift_key = event.shiftKey;
                data.alt_key = event.altKey;
                break;

            case 'submit':
                data.form_data = this.collectFormData(element);
                break;
        }

        return data;
    }

    /**
     * Get the value of an element
     */
    getElementValue(element) {
        switch (element.type) {
            case 'checkbox':
                return element.checked;
            case 'radio':
                return element.checked ? element.value : null;
            case 'select-multiple':
                return Array.from(element.selectedOptions).map(option => option.value);
            default:
                return element.value || null;
        }
    }

    /**
     * Collect form data
     */
    collectFormData(form) {
        const formData = new FormData(form);
        const data = {};
        
        for (const [key, value] of formData.entries()) {
            if (data[key]) {
                // Handle multiple values (like checkboxes with same name)
                if (Array.isArray(data[key])) {
                    data[key].push(value);
                } else {
                    data[key] = [data[key], value];
                }
            } else {
                data[key] = value;
            }
        }
        
        return data;
    }

    /**
     * Dispatch custom event
     */
    dispatchCustomEvent(eventName, detail) {
        // Only dispatch events in browser environment
        if (typeof document === 'undefined' || typeof CustomEvent === 'undefined') {
            this.log('Skipping custom event dispatch (not in browser environment)');
            return;
        }

        const customEvent = new CustomEvent(eventName, {
            detail: detail,
            bubbles: true,
            cancelable: true
        });
        document.dispatchEvent(customEvent);
    }

    /**
     * Add callback for connection events
     */
    on(eventType, callback) {
        if (this.connectionCallbacks[eventType]) {
            this.connectionCallbacks[eventType].push(callback);
        } else {
            this.error('Unknown event type:', eventType);
        }
    }

    /**
     * Remove callback for connection events
     */
    off(eventType, callback) {
        if (this.connectionCallbacks[eventType]) {
            const index = this.connectionCallbacks[eventType].indexOf(callback);
            if (index > -1) {
                this.connectionCallbacks[eventType].splice(index, 1);
            }
        }
    }

    /**
     * Trigger callbacks for connection events
     */
    triggerCallbacks(eventType, data) {
        if (this.connectionCallbacks[eventType]) {
            this.connectionCallbacks[eventType].forEach(callback => {
                try {
                    callback(data);
                } catch (error) {
                    this.error('Error in callback:', error);
                }
            });
        }
    }

    /**
     * Send ping to server
     */
    ping() {
        this.send({
            type: 'ping',
            payload: {
                timestamp: Date.now()
            }
        });
    }

    /**
     * Disconnect from server
     */
    disconnect() {
        this.log('Disconnecting client');
        
        // Clear timers
        if (this.reconnectTimer) {
            clearTimeout(this.reconnectTimer);
            this.reconnectTimer = null;
        }
        
        if (this.connectionTimeout) {
            clearTimeout(this.connectionTimeout);
            this.connectionTimeout = null;
        }
        
        // Stop AJAX polling
        this.stopAjaxPolling();
        
        // Close WebSocket
        if (this.ws) {
            this.ws.close(1000, 'Client disconnect');
            this.ws = null;
        }
        
        this.isConnected = false;
        this.useAjaxFallback = false;
        this.setConnectionStatus('disconnected');
    }

    /**
     * Get connection status
     */
    getConnectionStatus() {
        return {
            status: this.connectionStatus,
            connected: this.isConnected,
            usingFallback: this.useAjaxFallback,
            readyState: this.ws ? this.ws.readyState : WebSocket.CLOSED,
            sessionId: this.options.sessionId,
            clientId: this.options.clientId,
            reconnectCount: this.reconnectCount,
            ajaxRetryCount: this.ajaxRetryCount,
            queuedMessages: this.messageQueue.length
        };
    }

    /**
     * Force reconnection attempt
     */
    forceReconnect() {
        this.log('Forcing reconnection');
        this.disconnect();
        this.reconnectCount = 0;
        this.ajaxRetryCount = 0;
        this.useAjaxFallback = false;
        setTimeout(() => this.connect(), 100);
    }

    /**
     * Test connection by sending a ping
     */
    testConnection() {
        return new Promise((resolve, reject) => {
            const timeout = setTimeout(() => {
                reject(new Error('Connection test timeout'));
            }, 5000);
            
            const onPong = () => {
                clearTimeout(timeout);
                this.off('onMessage', onPong);
                resolve(true);
            };
            
            this.on('onMessage', onPong);
            this.ping();
        });
    }
}

// Export for use in modules or make globally available
if (typeof module !== 'undefined' && module.exports) {
    module.exports = RephpClient;
} else {
    window.RephpClient = RephpClient;
}