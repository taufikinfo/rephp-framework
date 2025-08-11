/**
 * Reactive PHP Framework - Navigation Module
 * 
 * This module provides client-side navigation without full page reloads,
 * preserving WebSocket connections and managing browser history.
 */

class RephpNavigation {
    constructor(client, options = {}) {
        this.client = client;
        this.options = {
            baseUrl: options.baseUrl || '',
            pushState: options.pushState !== false,
            interceptLinks: options.interceptLinks !== false,
            preserveScroll: options.preserveScroll !== false,
            loadingIndicator: options.loadingIndicator !== false,
            debug: options.debug || false,
            ...options
        };

        this.currentRoute = null;
        this.navigationInProgress = false;
        this.scrollPositions = new Map();
        this.loadingIndicator = null;

        this.init();
    }

    /**
     * Initialize navigation system
     */
    init() {
        this.log('Initializing navigation system');
        
        // Set up event listeners
        this.setupEventListeners();
        
        // Create loading indicator
        if (this.options.loadingIndicator) {
            this.createLoadingIndicator();
        }
        
        // Store initial route
        this.currentRoute = {
            url: window.location.pathname + window.location.search,
            title: document.title,
            state: this.getCurrentPageState()
        };
        
        // Handle initial page load
        this.handleRouteChange(this.currentRoute.url, false);
    }

    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Handle browser back/forward navigation
        window.addEventListener('popstate', (event) => {
            this.log('Popstate event:', event.state);
            const url = window.location.pathname + window.location.search;
            this.handleRouteChange(url, false, event.state);
        });

        // Intercept link clicks if enabled
        if (this.options.interceptLinks) {
            document.addEventListener('click', (event) => {
                this.handleLinkClick(event);
            });
        }

        // Handle form submissions for navigation
        document.addEventListener('submit', (event) => {
            this.handleFormSubmit(event);
        });

        // Listen for navigation messages from server
        this.client.on('onMessage', (message) => {
            if (message.type === 'navigation') {
                this.handleServerNavigation(message.payload);
            }
        });

        // Handle navigation events from other parts of the application
        document.addEventListener('rephp:navigate', (event) => {
            this.navigate(event.detail.url, event.detail.options);
        });
    }

    /**
     * Handle link clicks for navigation interception
     */
    handleLinkClick(event) {
        const link = event.target.closest('a[href]');
        
        if (!link || this.shouldIgnoreLink(link)) {
            return;
        }

        const href = link.getAttribute('href');
        
        // Only handle relative URLs and same-origin absolute URLs
        if (this.isNavigableUrl(href)) {
            event.preventDefault();
            this.navigate(href);
        }
    }

    /**
     * Handle form submissions that should trigger navigation
     */
    handleFormSubmit(event) {
        const form = event.target;
        
        // Only handle forms with data-rephp-navigate attribute
        if (!form.hasAttribute('data-rephp-navigate')) {
            return;
        }

        event.preventDefault();
        
        const formData = new FormData(form);
        const method = form.method.toUpperCase() || 'GET';
        const action = form.action || window.location.pathname;
        
        if (method === 'GET') {
            // Convert form data to query string and navigate
            const params = new URLSearchParams(formData);
            const url = action + (params.toString() ? '?' + params.toString() : '');
            this.navigate(url);
        } else {
            // Send form data via WebSocket/AJAX and handle navigation response
            this.submitForm(form, formData);
        }
    }

    /**
     * Submit form data and handle navigation response
     */
    async submitForm(form, formData) {
        try {
            this.setNavigationInProgress(true);
            
            const formObject = {};
            for (const [key, value] of formData.entries()) {
                formObject[key] = value;
            }
            
            // Send form submission message to server
            this.client.send({
                type: 'form_submit',
                payload: {
                    action: form.action || window.location.pathname,
                    method: form.method || 'POST',
                    data: formObject,
                    component_id: form.getAttribute('data-component-id')
                }
            });
            
        } catch (error) {
            this.error('Form submission failed:', error);
            this.setNavigationInProgress(false);
        }
    }

    /**
     * Check if a link should be ignored for navigation
     */
    shouldIgnoreLink(link) {
        // Ignore links with target="_blank" or external targets
        if (link.target && link.target !== '_self') {
            return true;
        }
        
        // Ignore links with data-rephp-ignore attribute
        if (link.hasAttribute('data-rephp-ignore')) {
            return true;
        }
        
        // Ignore links with download attribute
        if (link.hasAttribute('download')) {
            return true;
        }
        
        return false;
    }

    /**
     * Check if a URL is navigable (internal)
     */
    isNavigableUrl(url) {
        // Handle relative URLs
        if (url.startsWith('/') || url.startsWith('./') || url.startsWith('../')) {
            return true;
        }
        
        // Handle absolute URLs - only same origin
        try {
            const urlObj = new URL(url, window.location.origin);
            return urlObj.origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    /**
     * Navigate to a new URL
     */
    async navigate(url, options = {}) {
        if (this.navigationInProgress) {
            this.log('Navigation already in progress, ignoring');
            return;
        }

        const normalizedUrl = this.normalizeUrl(url);
        
        // Don't navigate if we're already on this URL
        if (normalizedUrl === this.currentRoute?.url && !options.force) {
            this.log('Already on target URL:', normalizedUrl);
            return;
        }

        try {
            this.setNavigationInProgress(true);
            
            // Store current scroll position
            if (this.options.preserveScroll) {
                this.storeScrollPosition(this.currentRoute?.url);
            }
            
            // Send navigation request to server
            const response = await this.requestNavigation(normalizedUrl, options);
            
            if (response.success) {
                // Update browser history
                if (this.options.pushState && options.pushState !== false) {
                    const state = {
                        url: normalizedUrl,
                        timestamp: Date.now(),
                        scrollPosition: options.scrollPosition || null
                    };
                    
                    history.pushState(state, response.title || '', normalizedUrl);
                }
                
                // Update current route
                this.currentRoute = {
                    url: normalizedUrl,
                    title: response.title || document.title,
                    state: response.state || {}
                };
                
                // Update page title
                if (response.title) {
                    document.title = response.title;
                }
                
                // Restore scroll position or scroll to top
                if (options.scrollPosition) {
                    this.restoreScrollPosition(options.scrollPosition);
                } else if (this.options.preserveScroll && this.scrollPositions.has(normalizedUrl)) {
                    this.restoreScrollPosition(this.scrollPositions.get(normalizedUrl));
                } else {
                    window.scrollTo(0, 0);
                }
                
                // Emit navigation event
                this.emitNavigationEvent('navigated', {
                    url: normalizedUrl,
                    title: response.title,
                    state: response.state
                });
                
            } else {
                throw new Error(response.error || 'Navigation failed');
            }
            
        } catch (error) {
            this.error('Navigation failed:', error);
            this.emitNavigationEvent('navigation-error', { url: normalizedUrl, error });
            
            // Fallback to full page reload if navigation fails
            if (options.fallbackToReload !== false) {
                window.location.href = normalizedUrl;
            }
            
        } finally {
            this.setNavigationInProgress(false);
        }
    }

    /**
     * Request navigation from server
     */
    async requestNavigation(url, options = {}) {
        return new Promise((resolve, reject) => {
            const timeout = setTimeout(() => {
                reject(new Error('Navigation request timeout'));
            }, 10000);

            // Listen for navigation response
            const handleResponse = (message) => {
                if (message.type === 'navigation_response' && message.payload.url === url) {
                    clearTimeout(timeout);
                    this.client.off('onMessage', handleResponse);
                    resolve(message.payload);
                }
            };

            this.client.on('onMessage', handleResponse);

            // Send navigation request
            this.client.send({
                type: 'navigation_request',
                payload: {
                    url: url,
                    method: options.method || 'GET',
                    data: options.data || {},
                    preserve_state: options.preserveState !== false
                }
            });
        });
    }

    /**
     * Handle route change (from popstate or programmatic navigation)
     */
    async handleRouteChange(url, pushState = true, state = null) {
        if (this.navigationInProgress) {
            return;
        }

        const normalizedUrl = this.normalizeUrl(url);
        
        try {
            this.setNavigationInProgress(true);
            
            // Send route change notification to server
            this.client.send({
                type: 'route_change',
                payload: {
                    url: normalizedUrl,
                    state: state,
                    is_popstate: !pushState
                }
            });
            
        } catch (error) {
            this.error('Route change handling failed:', error);
        } finally {
            this.setNavigationInProgress(false);
        }
    }

    /**
     * Handle server-initiated navigation
     */
    handleServerNavigation(payload) {
        if (payload.redirect) {
            // Server wants us to redirect
            this.navigate(payload.url, { 
                pushState: payload.push_state !== false,
                preserveState: payload.preserve_state !== false
            });
        } else if (payload.replace) {
            // Server wants us to replace current URL
            history.replaceState(
                { url: payload.url, timestamp: Date.now() },
                payload.title || document.title,
                payload.url
            );
            
            this.currentRoute = {
                url: payload.url,
                title: payload.title || document.title,
                state: payload.state || {}
            };
            
            if (payload.title) {
                document.title = payload.title;
            }
        }
    }

    /**
     * Normalize URL for consistent handling
     */
    normalizeUrl(url) {
        // Remove base URL if present
        if (this.options.baseUrl && url.startsWith(this.options.baseUrl)) {
            url = url.substring(this.options.baseUrl.length);
        }
        
        // Ensure URL starts with /
        if (!url.startsWith('/')) {
            url = '/' + url;
        }
        
        return url;
    }

    /**
     * Set navigation in progress state
     */
    setNavigationInProgress(inProgress) {
        this.navigationInProgress = inProgress;
        
        if (this.loadingIndicator) {
            if (inProgress) {
                this.loadingIndicator.style.display = 'block';
            } else {
                this.loadingIndicator.style.display = 'none';
            }
        }
        
        // Add/remove loading class to body
        if (inProgress) {
            document.body.classList.add('rephp-navigating');
        } else {
            document.body.classList.remove('rephp-navigating');
        }
        
        this.emitNavigationEvent('navigation-progress', { inProgress });
    }

    /**
     * Create loading indicator
     */
    createLoadingIndicator() {
        this.loadingIndicator = document.createElement('div');
        this.loadingIndicator.className = 'rephp-loading-indicator';
        this.loadingIndicator.innerHTML = '<div class="rephp-loading-spinner"></div>';
        this.loadingIndicator.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #007cba 0%, #00a0d2 100%);
            z-index: 9999;
            display: none;
            animation: rephp-loading 1s ease-in-out infinite;
        `;
        
        // Add CSS animation
        if (!document.getElementById('rephp-loading-styles')) {
            const style = document.createElement('style');
            style.id = 'rephp-loading-styles';
            style.textContent = `
                @keyframes rephp-loading {
                    0% { transform: translateX(-100%); }
                    50% { transform: translateX(0%); }
                    100% { transform: translateX(100%); }
                }
                .rephp-navigating {
                    cursor: wait;
                }
            `;
            document.head.appendChild(style);
        }
        
        document.body.appendChild(this.loadingIndicator);
    }

    /**
     * Store current scroll position
     */
    storeScrollPosition(url) {
        if (url) {
            this.scrollPositions.set(url, {
                x: window.scrollX,
                y: window.scrollY
            });
        }
    }

    /**
     * Restore scroll position
     */
    restoreScrollPosition(position) {
        if (position && typeof position === 'object') {
            window.scrollTo(position.x || 0, position.y || 0);
        }
    }

    /**
     * Get current page state for preservation
     */
    getCurrentPageState() {
        // Collect form data and other stateful elements
        const state = {
            forms: {},
            focus: null,
            scroll: {
                x: window.scrollX,
                y: window.scrollY
            }
        };
        
        // Store form values
        document.querySelectorAll('form[data-preserve-state]').forEach(form => {
            const formData = new FormData(form);
            const formState = {};
            for (const [key, value] of formData.entries()) {
                formState[key] = value;
            }
            state.forms[form.id || form.name || 'unnamed'] = formState;
        });
        
        // Store focused element
        if (document.activeElement && document.activeElement !== document.body) {
            const focused = document.activeElement;
            if (focused.id) {
                state.focus = { id: focused.id };
            } else if (focused.name) {
                state.focus = { name: focused.name };
            }
        }
        
        return state;
    }

    /**
     * Restore page state
     */
    restorePageState(state) {
        if (!state) return;
        
        // Restore form values
        if (state.forms) {
            Object.entries(state.forms).forEach(([formId, formData]) => {
                const form = document.getElementById(formId) || 
                           document.querySelector(`form[name="${formId}"]`);
                if (form) {
                    Object.entries(formData).forEach(([name, value]) => {
                        const input = form.querySelector(`[name="${name}"]`);
                        if (input) {
                            input.value = value;
                        }
                    });
                }
            });
        }
        
        // Restore focus
        if (state.focus) {
            let element = null;
            if (state.focus.id) {
                element = document.getElementById(state.focus.id);
            } else if (state.focus.name) {
                element = document.querySelector(`[name="${state.focus.name}"]`);
            }
            
            if (element) {
                setTimeout(() => element.focus(), 100);
            }
        }
        
        // Restore scroll position
        if (state.scroll) {
            setTimeout(() => {
                window.scrollTo(state.scroll.x, state.scroll.y);
            }, 100);
        }
    }

    /**
     * Emit navigation event
     */
    emitNavigationEvent(eventName, detail) {
        const event = new CustomEvent(`rephp:${eventName}`, { detail });
        document.dispatchEvent(event);
    }

    /**
     * Go back in history
     */
    back() {
        history.back();
    }

    /**
     * Go forward in history
     */
    forward() {
        history.forward();
    }

    /**
     * Replace current URL without adding to history
     */
    replace(url, options = {}) {
        return this.navigate(url, { ...options, pushState: false });
    }

    /**
     * Reload current page
     */
    reload() {
        return this.navigate(this.currentRoute?.url || window.location.pathname, { force: true });
    }

    /**
     * Get current route information
     */
    getCurrentRoute() {
        return this.currentRoute;
    }

    /**
     * Check if navigation is in progress
     */
    isNavigating() {
        return this.navigationInProgress;
    }

    /**
     * Log debug messages
     */
    log(...args) {
        if (this.options.debug) {
            console.log('[RephpNavigation]', ...args);
        }
    }

    /**
     * Log error messages
     */
    error(...args) {
        console.error('[RephpNavigation]', ...args);
    }

    /**
     * Destroy navigation instance
     */
    destroy() {
        // Remove event listeners
        window.removeEventListener('popstate', this.handlePopState);
        document.removeEventListener('click', this.handleLinkClick);
        document.removeEventListener('submit', this.handleFormSubmit);
        document.removeEventListener('rephp:navigate', this.handleNavigateEvent);
        
        // Remove loading indicator
        if (this.loadingIndicator && this.loadingIndicator.parentNode) {
            this.loadingIndicator.parentNode.removeChild(this.loadingIndicator);
        }
        
        // Clear stored data
        this.scrollPositions.clear();
        this.currentRoute = null;
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = RephpNavigation;
} else if (typeof window !== 'undefined') {
    window.RephpNavigation = RephpNavigation;
}