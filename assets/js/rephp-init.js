/**
 * Reactive PHP Framework - Initialization Helper
 * 
 * This module provides easy initialization and configuration
 * for the Reactive PHP Framework client.
 */

class RephpInit {
    constructor() {
        this.client = null;
        this.config = {
            autoConnect: true,
            debug: false,
            wsUrl: 'ws://localhost:8080',
            sessionId: null,
            clientId: null,
            reconnectAttempts: 5,
            reconnectDelay: 1000
        };
    }

    /**
     * Initialize the framework with configuration
     */
    init(options = {}) {
        // Merge configuration
        this.config = { ...this.config, ...options };

        // Extract session ID from meta tag or generate one
        if (!this.config.sessionId) {
            this.config.sessionId = this.getSessionIdFromMeta() || this.generateSessionId();
        }

        // Extract client ID from meta tag or generate one
        if (!this.config.clientId) {
            this.config.clientId = this.getClientIdFromMeta() || this.generateClientId();
        }

        // Create client instance
        this.client = new RephpClient(this.config);

        // Setup default event handlers
        this.setupDefaultHandlers();

        // Auto-connect if enabled (only in browser environment)
        if (this.config.autoConnect && typeof document !== 'undefined') {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => {
                    this.client.connect();
                });
            } else {
                this.client.connect();
            }
        }

        return this.client;
    }

    /**
     * Get session ID from meta tag
     */
    getSessionIdFromMeta() {
        const meta = document.querySelector('meta[name="rephp-session-id"]');
        return meta ? meta.getAttribute('content') : null;
    }

    /**
     * Get client ID from meta tag
     */
    getClientIdFromMeta() {
        const meta = document.querySelector('meta[name="rephp-client-id"]');
        return meta ? meta.getAttribute('content') : null;
    }

    /**
     * Generate session ID
     */
    generateSessionId() {
        return 'session_' + Math.random().toString(36).substr(2, 16) + '_' + Date.now();
    }

    /**
     * Generate client ID
     */
    generateClientId() {
        return 'client_' + Math.random().toString(36).substr(2, 16);
    }

    /**
     * Setup default event handlers
     */
    setupDefaultHandlers() {
        if (!this.client) return;

        // Handle connection status updates
        this.client.on('onConnect', () => {
            this.updateConnectionStatus('connected');
            this.showConnectionMessage('Connected to server', 'success');
        });

        this.client.on('onDisconnect', () => {
            this.updateConnectionStatus('disconnected');
            this.showConnectionMessage('Disconnected from server', 'warning');
        });

        this.client.on('onError', (error) => {
            this.updateConnectionStatus('error');
            this.showConnectionMessage('Connection error', 'error');
        });

        // Handle server errors
        document.addEventListener('rephp:server-error', (event) => {
            this.handleServerError(event.detail);
        });

        // Handle state updates
        document.addEventListener('rephp:state-update', (event) => {
            this.handleStateUpdate(event.detail);
        });

        // Handle DOM updates
        document.addEventListener('rephp:dom-update', (event) => {
            this.handleDOMUpdate(event.detail);
        });
    }

    /**
     * Update connection status indicator
     */
    updateConnectionStatus(status) {
        const indicators = document.querySelectorAll('[data-rephp-status]');
        indicators.forEach(indicator => {
            indicator.setAttribute('data-rephp-status', status);
            indicator.className = indicator.className.replace(/rephp-status-\w+/g, '');
            indicator.classList.add(`rephp-status-${status}`);
        });
    }

    /**
     * Show connection message
     */
    showConnectionMessage(message, type = 'info') {
        if (this.config.debug) {
            console.log(`[RephpInit] ${type.toUpperCase()}: ${message}`);
        }

        // Look for message container
        const container = document.querySelector('[data-rephp-messages]');
        if (container) {
            this.addMessageToContainer(container, message, type);
        }

        // Dispatch custom event
        document.dispatchEvent(new CustomEvent('rephp:connection-message', {
            detail: { message, type }
        }));
    }

    /**
     * Add message to container
     */
    addMessageToContainer(container, message, type) {
        const messageEl = document.createElement('div');
        messageEl.className = `rephp-message rephp-message-${type}`;
        messageEl.textContent = message;
        messageEl.setAttribute('data-timestamp', Date.now());

        container.appendChild(messageEl);

        // Auto-remove after 5 seconds (only in browser environment)
        if (typeof setTimeout !== 'undefined') {
            setTimeout(() => {
                if (messageEl.parentNode) {
                    messageEl.parentNode.removeChild(messageEl);
                }
            }, 5000);
        }
    }

    /**
     * Handle server errors
     */
    handleServerError(error) {
        console.error('[RephpInit] Server error:', error);
        
        // Show user-friendly error message
        const message = error.message || 'An error occurred on the server';
        this.showConnectionMessage(message, 'error');
    }

    /**
     * Handle state updates
     */
    handleStateUpdate(payload) {
        if (this.config.debug) {
            console.log('[RephpInit] State update:', payload);
        }

        // Update elements with data-rephp-bind attributes
        if (payload.component_id && payload.state) {
            this.updateBoundElements(payload.component_id, payload.state);
        }
    }

    /**
     * Handle DOM updates
     */
    handleDOMUpdate(payload) {
        if (this.config.debug) {
            console.log('[RephpInit] DOM update:', payload);
        }

        // The actual DOM update logic is handled by the RephpClient
        // This method can be used for additional processing or logging
        
        // Dispatch event for external handlers
        document.dispatchEvent(new CustomEvent('rephp:dom-updated', {
            detail: payload
        }));

        // Update bound elements if state is included
        if (payload.component_id && payload.state) {
            this.updateBoundElements(payload.component_id, payload.state);
        }
    }

    /**
     * Update elements bound to component state
     */
    updateBoundElements(componentId, state) {
        const selector = `[data-component-id="${componentId}"][data-rephp-bind]`;
        const elements = document.querySelectorAll(selector);

        elements.forEach(element => {
            const bindPath = element.getAttribute('data-rephp-bind');
            const value = this.getNestedValue(state, bindPath);
            
            if (value !== undefined) {
                this.updateElementValue(element, value);
            }
        });
    }

    /**
     * Get nested value from object using dot notation
     */
    getNestedValue(obj, path) {
        return path.split('.').reduce((current, key) => {
            return current && current[key] !== undefined ? current[key] : undefined;
        }, obj);
    }

    /**
     * Update element value based on its type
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

        // Dispatch change event
        element.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /**
     * Get the client instance
     */
    getClient() {
        return this.client;
    }

    /**
     * Send a custom message to the server
     */
    send(type, payload = {}) {
        if (this.client) {
            this.client.send({ type, payload });
        }
    }

    /**
     * Ping the server
     */
    ping() {
        if (this.client) {
            this.client.ping();
        }
    }

    /**
     * Disconnect from server
     */
    disconnect() {
        if (this.client) {
            this.client.disconnect();
        }
    }

    /**
     * Get connection status
     */
    getStatus() {
        return this.client ? this.client.getConnectionStatus() : null;
    }
}

// Create global instance
const rephp = new RephpInit();

// Auto-initialize if configuration is found (only in browser environment)
if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const configScript = document.querySelector('script[data-rephp-config]');
        if (configScript) {
            try {
                const config = JSON.parse(configScript.textContent);
                rephp.init(config);
            } catch (error) {
                console.error('[RephpInit] Failed to parse configuration:', error);
                rephp.init(); // Initialize with defaults
            }
        } else {
            // Check for meta tags indicating framework should be initialized
            const autoInit = document.querySelector('meta[name="rephp-auto-init"]');
            if (autoInit && autoInit.getAttribute('content') !== 'false') {
                rephp.init();
            }
        }
    });
}

// Export for use in modules or make globally available
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { RephpInit, rephp };
} else {
    window.RephpInit = RephpInit;
    window.rephp = rephp;
}