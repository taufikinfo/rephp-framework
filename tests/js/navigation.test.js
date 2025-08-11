/**
 * Navigation module tests
 */

// Mock DOM environment
const { JSDOM } = require('jsdom');
const dom = new JSDOM('<!DOCTYPE html><html><body></body></html>', {
    url: 'http://localhost:3000',
    pretendToBeVisual: true,
    resources: 'usable'
});

global.window = dom.window;
global.document = dom.window.document;
global.history = dom.window.history;
global.location = dom.window.location;
global.WebSocket = require('ws');
global.CustomEvent = dom.window.CustomEvent;

// Import the navigation module - using eval to work around module loading issues
const fs = require('fs');
const navigationCode = fs.readFileSync('./assets/js/rephp-navigation.js', 'utf8');
eval(navigationCode);
// RephpNavigation should now be available in global scope

describe('RephpNavigation', () => {
    let mockClient;
    let navigation;

    beforeEach(() => {
        // Reset DOM
        document.body.innerHTML = '';
        document.head.innerHTML = '';
        
        // Mock client
        mockClient = {
            send: jest.fn(),
            on: jest.fn(),
            off: jest.fn()
        };

        // Create navigation instance
        navigation = new RephpNavigation(mockClient, {
            debug: false,
            loadingIndicator: false
        });
    });

    afterEach(() => {
        if (navigation) {
            navigation.destroy();
        }
    });

    describe('Initialization', () => {
        test('should initialize with default options', () => {
            expect(navigation.options.baseUrl).toBe('');
            expect(navigation.options.pushState).toBe(true);
            expect(navigation.options.interceptLinks).toBe(true);
            expect(navigation.options.preserveScroll).toBe(true);
        });

        test('should set up event listeners', () => {
            expect(mockClient.on).toHaveBeenCalledWith('onMessage', expect.any(Function));
        });

        test('should store initial route', () => {
            expect(navigation.getCurrentRoute()).toEqual({
                url: '/',
                title: '',
                state: expect.any(Object)
            });
        });
    });

    describe('Link Interception', () => {
        test('should intercept internal links', () => {
            document.body.innerHTML = '<a href="/about" id="test-link">About</a>';
            const link = document.getElementById('test-link');
            
            const navigateSpy = jest.spyOn(navigation, 'navigate').mockImplementation(() => {});
            
            const event = new dom.window.MouseEvent('click', { bubbles: true });
            link.dispatchEvent(event);
            
            expect(navigateSpy).toHaveBeenCalledWith('/about');
        });

        test('should ignore external links', () => {
            document.body.innerHTML = '<a href="https://example.com" id="external-link">External</a>';
            const link = document.getElementById('external-link');
            
            const navigateSpy = jest.spyOn(navigation, 'navigate').mockImplementation(() => {});
            
            const event = new dom.window.MouseEvent('click', { bubbles: true });
            link.dispatchEvent(event);
            
            expect(navigateSpy).not.toHaveBeenCalled();
        });

        test('should ignore links with target="_blank"', () => {
            document.body.innerHTML = '<a href="/about" target="_blank" id="blank-link">About</a>';
            const link = document.getElementById('blank-link');
            
            const navigateSpy = jest.spyOn(navigation, 'navigate').mockImplementation(() => {});
            
            const event = new dom.window.MouseEvent('click', { bubbles: true });
            link.dispatchEvent(event);
            
            expect(navigateSpy).not.toHaveBeenCalled();
        });

        test('should ignore links with data-rephp-ignore', () => {
            document.body.innerHTML = '<a href="/about" data-rephp-ignore id="ignore-link">About</a>';
            const link = document.getElementById('ignore-link');
            
            const navigateSpy = jest.spyOn(navigation, 'navigate').mockImplementation(() => {});
            
            const event = new dom.window.MouseEvent('click', { bubbles: true });
            link.dispatchEvent(event);
            
            expect(navigateSpy).not.toHaveBeenCalled();
        });
    });

    describe('Form Handling', () => {
        test('should handle GET form submissions', () => {
            document.body.innerHTML = `
                <form action="/search" method="GET" data-rephp-navigate>
                    <input name="q" value="test">
                    <button type="submit">Search</button>
                </form>
            `;
            
            const form = document.querySelector('form');
            const navigateSpy = jest.spyOn(navigation, 'navigate').mockImplementation(() => {});
            
            const event = new dom.window.Event('submit', { bubbles: true });
            form.dispatchEvent(event);
            
            expect(navigateSpy).toHaveBeenCalledWith('/search?q=test');
        });

        test('should handle POST form submissions', () => {
            document.body.innerHTML = `
                <form action="/contact" method="POST" data-rephp-navigate>
                    <input name="name" value="John">
                    <input name="email" value="john@example.com">
                    <button type="submit">Submit</button>
                </form>
            `;
            
            const form = document.querySelector('form');
            const submitSpy = jest.spyOn(navigation, 'submitForm').mockImplementation(() => {});
            
            const event = new dom.window.Event('submit', { bubbles: true });
            form.dispatchEvent(event);
            
            expect(submitSpy).toHaveBeenCalledWith(form, expect.any(FormData));
        });

        test('should ignore forms without data-rephp-navigate', () => {
            document.body.innerHTML = `
                <form action="/contact" method="POST">
                    <input name="name" value="John">
                    <button type="submit">Submit</button>
                </form>
            `;
            
            const form = document.querySelector('form');
            const submitSpy = jest.spyOn(navigation, 'submitForm').mockImplementation(() => {});
            
            const event = new dom.window.Event('submit', { bubbles: true });
            form.dispatchEvent(event);
            
            expect(submitSpy).not.toHaveBeenCalled();
        });
    });

    describe('Navigation', () => {
        test('should send navigation request to server', async () => {
            const mockResponse = {
                success: true,
                url: '/about',
                title: 'About Page',
                html: '<div>About content</div>',
                state: {}
            };

            // Mock the request navigation method
            jest.spyOn(navigation, 'requestNavigation').mockResolvedValue(mockResponse);
            
            await navigation.navigate('/about');
            
            expect(navigation.requestNavigation).toHaveBeenCalledWith('/about', {});
        });

        test('should update browser history on successful navigation', async () => {
            const mockResponse = {
                success: true,
                url: '/about',
                title: 'About Page',
                html: '<div>About content</div>',
                state: {}
            };

            jest.spyOn(navigation, 'requestNavigation').mockResolvedValue(mockResponse);
            const pushStateSpy = jest.spyOn(history, 'pushState');
            
            await navigation.navigate('/about');
            
            expect(pushStateSpy).toHaveBeenCalledWith(
                expect.objectContaining({ url: '/about' }),
                'About Page',
                '/about'
            );
        });

        test('should update page title on successful navigation', async () => {
            const mockResponse = {
                success: true,
                url: '/about',
                title: 'About Page',
                html: '<div>About content</div>',
                state: {}
            };

            jest.spyOn(navigation, 'requestNavigation').mockResolvedValue(mockResponse);
            
            await navigation.navigate('/about');
            
            expect(document.title).toBe('About Page');
        });

        test('should not navigate to same URL', async () => {
            navigation.currentRoute = { url: '/about', title: 'About', state: {} };
            
            const requestSpy = jest.spyOn(navigation, 'requestNavigation');
            
            await navigation.navigate('/about');
            
            expect(requestSpy).not.toHaveBeenCalled();
        });

        test('should handle navigation errors gracefully', async () => {
            jest.spyOn(navigation, 'requestNavigation').mockRejectedValue(new Error('Network error'));
            
            // Should not throw
            await expect(navigation.navigate('/about')).resolves.toBeUndefined();
        });
    });

    describe('Browser History', () => {
        test('should handle popstate events', () => {
            const handleRouteChangeSpy = jest.spyOn(navigation, 'handleRouteChange').mockImplementation(() => {});
            
            const popstateEvent = new dom.window.PopStateEvent('popstate', {
                state: { url: '/about', timestamp: Date.now() }
            });
            
            window.dispatchEvent(popstateEvent);
            
            expect(handleRouteChangeSpy).toHaveBeenCalledWith('/', false, expect.any(Object));
        });

        test('should provide back() method', () => {
            const backSpy = jest.spyOn(history, 'back');
            
            navigation.back();
            
            expect(backSpy).toHaveBeenCalled();
        });

        test('should provide forward() method', () => {
            const forwardSpy = jest.spyOn(history, 'forward');
            
            navigation.forward();
            
            expect(forwardSpy).toHaveBeenCalled();
        });
    });

    describe('Scroll Position Management', () => {
        test('should store scroll position before navigation', () => {
            // Mock scroll position
            Object.defineProperty(window, 'scrollX', { value: 100, writable: true });
            Object.defineProperty(window, 'scrollY', { value: 200, writable: true });
            
            navigation.storeScrollPosition('/current');
            
            expect(navigation.scrollPositions.get('/current')).toEqual({ x: 100, y: 200 });
        });

        test('should restore scroll position', () => {
            const scrollToSpy = jest.spyOn(window, 'scrollTo');
            
            navigation.restoreScrollPosition({ x: 100, y: 200 });
            
            expect(scrollToSpy).toHaveBeenCalledWith(100, 200);
        });

        test('should preserve scroll position during navigation', async () => {
            navigation.options.preserveScroll = true;
            navigation.scrollPositions.set('/about', { x: 50, y: 100 });
            
            const mockResponse = {
                success: true,
                url: '/about',
                title: 'About Page',
                html: '<div>About content</div>',
                state: {}
            };

            jest.spyOn(navigation, 'requestNavigation').mockResolvedValue(mockResponse);
            const restoreSpy = jest.spyOn(navigation, 'restoreScrollPosition');
            
            await navigation.navigate('/about');
            
            expect(restoreSpy).toHaveBeenCalledWith({ x: 50, y: 100 });
        });
    });

    describe('State Preservation', () => {
        test('should collect current page state', () => {
            document.body.innerHTML = `
                <form data-preserve-state id="test-form">
                    <input name="username" value="john">
                    <input name="email" value="john@example.com">
                </form>
            `;
            
            const state = navigation.getCurrentPageState();
            
            expect(state.forms.test-form).toEqual({
                username: 'john',
                email: 'john@example.com'
            });
        });

        test('should restore page state', () => {
            document.body.innerHTML = `
                <form data-preserve-state id="test-form">
                    <input name="username" value="">
                    <input name="email" value="">
                </form>
            `;
            
            const state = {
                forms: {
                    'test-form': {
                        username: 'john',
                        email: 'john@example.com'
                    }
                }
            };
            
            navigation.restorePageState(state);
            
            expect(document.querySelector('[name="username"]').value).toBe('john');
            expect(document.querySelector('[name="email"]').value).toBe('john@example.com');
        });

        test('should store focused element', () => {
            document.body.innerHTML = '<input id="test-input">';
            const input = document.getElementById('test-input');
            input.focus();
            
            const state = navigation.getCurrentPageState();
            
            expect(state.focus).toEqual({ id: 'test-input' });
        });
    });

    describe('Loading Indicator', () => {
        test('should show loading indicator during navigation', () => {
            navigation.options.loadingIndicator = true;
            navigation.createLoadingIndicator();
            
            navigation.setNavigationInProgress(true);
            
            expect(navigation.loadingIndicator.style.display).toBe('block');
            expect(document.body.classList.contains('rephp-navigating')).toBe(true);
        });

        test('should hide loading indicator after navigation', () => {
            navigation.options.loadingIndicator = true;
            navigation.createLoadingIndicator();
            
            navigation.setNavigationInProgress(false);
            
            expect(navigation.loadingIndicator.style.display).toBe('none');
            expect(document.body.classList.contains('rephp-navigating')).toBe(false);
        });
    });

    describe('URL Normalization', () => {
        test('should normalize relative URLs', () => {
            expect(navigation.normalizeUrl('about')).toBe('/about');
            expect(navigation.normalizeUrl('/about')).toBe('/about');
            expect(navigation.normalizeUrl('./about')).toBe('/./about');
        });

        test('should handle base URL', () => {
            navigation.options.baseUrl = '/app';
            expect(navigation.normalizeUrl('/app/about')).toBe('/about');
        });
    });

    describe('Server Communication', () => {
        test('should send navigation request message', () => {
            const promise = navigation.requestNavigation('/about', { method: 'GET' });
            
            expect(mockClient.send).toHaveBeenCalledWith({
                type: 'navigation_request',
                payload: {
                    url: '/about',
                    method: 'GET',
                    data: {},
                    preserve_state: true
                }
            });
        });

        test('should handle server navigation messages', () => {
            const navigateSpy = jest.spyOn(navigation, 'navigate').mockImplementation(() => {});
            
            const serverMessage = {
                type: 'navigation',
                payload: {
                    redirect: true,
                    url: '/redirect-target',
                    push_state: true,
                    preserve_state: true
                }
            };
            
            navigation.handleServerNavigation(serverMessage.payload);
            
            expect(navigateSpy).toHaveBeenCalledWith('/redirect-target', {
                pushState: true,
                preserveState: true
            });
        });
    });

    describe('Event Emission', () => {
        test('should emit navigation events', () => {
            const eventListener = jest.fn();
            document.addEventListener('rephp:navigated', eventListener);
            
            navigation.emitNavigationEvent('navigated', { url: '/about' });
            
            expect(eventListener).toHaveBeenCalledWith(
                expect.objectContaining({
                    type: 'rephp:navigated',
                    detail: { url: '/about' }
                })
            );
        });
    });

    describe('Cleanup', () => {
        test('should clean up resources on destroy', () => {
            navigation.options.loadingIndicator = true;
            navigation.createLoadingIndicator();
            
            navigation.destroy();
            
            expect(navigation.loadingIndicator.parentNode).toBeNull();
            expect(navigation.scrollPositions.size).toBe(0);
            expect(navigation.currentRoute).toBeNull();
        });
    });
});