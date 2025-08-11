# Navigation System

The Reactive PHP Framework includes a comprehensive navigation system that provides client-side navigation without full page reloads while preserving WebSocket connections and managing browser history.

## Features

- **Client-side Navigation**: Navigate between pages without full page reloads
- **WebSocket Connection Preservation**: Maintains WebSocket connections across route changes
- **Browser History Management**: Full support for back/forward navigation
- **State Preservation**: Preserves form data, scroll position, and component state
- **Loading Indicators**: Visual feedback during navigation
- **Error Handling**: Graceful fallback to full page reload on errors
- **Server-side Integration**: Seamless integration with PHP routing system

## Client-side Usage

### Basic Setup

```javascript
// Initialize the navigation system
const client = new RephpClient({
    wsUrl: 'ws://localhost:8080',
    debug: true
});

const navigation = new RephpNavigation(client, {
    debug: true,
    loadingIndicator: true,
    preserveScroll: true,
    interceptLinks: true
});
```

### Navigation Options

```javascript
const navigation = new RephpNavigation(client, {
    baseUrl: '',                    // Base URL for the application
    pushState: true,               // Use pushState for navigation
    interceptLinks: true,          // Automatically intercept link clicks
    preserveScroll: true,          // Preserve scroll position
    loadingIndicator: true,        // Show loading indicator
    debug: false                   // Enable debug logging
});
```

### Programmatic Navigation

```javascript
// Navigate to a URL
navigation.navigate('/about');

// Navigate with options
navigation.navigate('/user/123', {
    pushState: true,
    preserveState: true
});

// Replace current URL without adding to history
navigation.replace('/new-url');

// Reload current page
navigation.reload();

// Browser history navigation
navigation.back();
navigation.forward();
```

### Link Interception

Links are automatically intercepted for navigation. You can control this behavior:

```html
<!-- This link will be intercepted for client-side navigation -->
<a href="/about">About</a>

<!-- This link will be ignored (opens in new tab) -->
<a href="/external" target="_blank">External</a>

<!-- This link will be ignored (has data-rephp-ignore attribute) -->
<a href="/download" data-rephp-ignore>Download</a>

<!-- This link will be ignored (has download attribute) -->
<a href="/file.pdf" download>Download PDF</a>
```

### Form Handling

Forms can be configured for navigation:

```html
<!-- GET form - converts to navigation -->
<form action="/search" method="GET" data-rephp-navigate>
    <input name="q" placeholder="Search...">
    <button type="submit">Search</button>
</form>

<!-- POST form - sends data via WebSocket -->
<form action="/contact" method="POST" data-rephp-navigate>
    <input name="name" placeholder="Name">
    <input name="email" placeholder="Email">
    <button type="submit">Submit</button>
</form>
```

### State Preservation

Forms and elements can preserve their state across navigation:

```html
<!-- This form's state will be preserved -->
<form data-preserve-state id="my-form">
    <input name="username" value="john">
    <input name="email" value="john@example.com">
</form>
```

### Event Handling

Listen for navigation events:

```javascript
// Navigation completed
document.addEventListener('rephp:navigated', (event) => {
    console.log('Navigated to:', event.detail.url);
    console.log('Page title:', event.detail.title);
});

// Navigation error
document.addEventListener('rephp:navigation-error', (event) => {
    console.error('Navigation failed:', event.detail.error);
});

// Navigation progress
document.addEventListener('rephp:navigation-progress', (event) => {
    if (event.detail.inProgress) {
        console.log('Navigation in progress...');
    } else {
        console.log('Navigation completed');
    }
});
```

## Server-side Usage

### Basic Setup

```php
use Rephp\Core\Router;
use Rephp\Core\ComponentManager;
use Rephp\Core\StateManager;
use Rephp\Core\NavigationHandler;
use Rephp\Core\StateSynchronizer;
use Rephp\Services\NavigationService;

// Create core components
$router = new Router();
$componentManager = new ComponentManager();
$stateManager = new StateManager();
$stateSynchronizer = new StateSynchronizer($stateManager);

// Create navigation handler and service
$navigationHandler = new NavigationHandler($router, $componentManager, $stateManager);
$navigationService = new NavigationService($navigationHandler, $stateSynchronizer);
```

### Route Definition

```php
// Define routes
$router->get('/', HomeComponent::class);
$router->get('/about', AboutComponent::class);
$router->get('/user/{id}', UserComponent::class);
$router->post('/contact', ContactComponent::class);
```

### Handling Navigation Requests

Navigation requests are automatically handled by the `NavigationService` when integrated with the WebSocket server:

```php
// The service automatically registers message handlers for:
// - navigation_request
// - route_change  
// - form_submit
```

### Server-initiated Navigation

```php
// Redirect user to a different page
$navigationService->navigateTo($sessionId, '/user/123', [
    'title' => 'User Profile',
    'push_state' => true
]);

// Replace current URL without adding to history
$navigationService->replaceUrl($sessionId, '/updated-url', [
    'title' => 'Updated Page'
]);
```

### Navigation Statistics

```php
// Get navigation statistics for a session
$stats = $navigationService->getNavigationStats($sessionId);
// Returns: current_route, preserved_states_count, session_components

// Clear preserved states
$navigationService->clearNavigationStates($sessionId);
```

## Component Integration

Components can be designed to work seamlessly with navigation:

```php
class UserComponent extends Component
{
    public function render(): string
    {
        $userId = $this->getProp('id', 'unknown');
        return "<div>
            <h1>User Profile</h1>
            <p>User ID: {$userId}</p>
            <a href='/user/" . ($userId + 1) . "'>Next User</a>
        </div>";
    }
}
```

## Best Practices

1. **Use Semantic URLs**: Design URLs that are meaningful and bookmarkable
2. **Handle Errors Gracefully**: Always provide fallback behavior for navigation failures
3. **Preserve Important State**: Use `data-preserve-state` for forms that users shouldn't lose
4. **Provide Loading Feedback**: Enable loading indicators for better user experience
5. **Test Navigation Flows**: Ensure all navigation paths work correctly
6. **Consider SEO**: Ensure server-side rendering works for search engines

## Troubleshooting

### Navigation Not Working

1. Check that WebSocket connection is established
2. Verify that routes are properly defined on the server
3. Ensure components are registered with the ComponentManager
4. Check browser console for JavaScript errors

### State Not Preserved

1. Verify that forms have `data-preserve-state` attribute
2. Check that form elements have proper `name` or `id` attributes
3. Ensure navigation is using `preserve_state: true` option

### History Issues

1. Check that `pushState` is enabled in navigation options
2. Verify that popstate events are being handled
3. Ensure browser supports HTML5 History API

## Examples

See the following example files:
- `examples/NavigationExample.html` - Client-side navigation demo
- `examples/NavigationServerExample.php` - Server-side navigation demo
- `tests/Integration/NavigationIntegrationTest.php` - Integration tests