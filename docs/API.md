# RePHP Framework API Documentation

## Table of Contents

1. [Core Classes](#core-classes)
2. [Component System](#component-system)
3. [State Management](#state-management)
4. [Event Handling](#event-handling)
5. [WebSocket Communication](#websocket-communication)
6. [Routing](#routing)
7. [Template Engine](#template-engine)
8. [Development Tools](#development-tools)

## Core Classes

### Component

The base class for all RePHP components.

```php
abstract class Component
{
    protected array $state = [];
    protected string $id;
    protected array $children = [];
    
    abstract public function render(): string;
    public function setState(array $newState): void;
    public function getState(): array;
    public function handleEvent(string $event, array $data): void;
}
```

#### Methods

##### `render(): string`
**Abstract method** that must be implemented by all components. Returns the HTML representation of the component.

```php
public function render(): string
{
    return "<div>Hello, {$this->state['name']}!</div>";
}
```

##### `setState(array $newState): void`
Updates the component's state and triggers a re-render.

```php
$this->setState(['count' => 10, 'message' => 'Updated']);
```

##### `getState(): array`
Returns the current state of the component.

```php
$currentState = $this->getState();
```

##### `handleEvent(string $event, array $data): void`
Processes events sent from the frontend. Override this method for custom event handling.

```php
public function handleEvent(string $event, array $data): void
{
    switch ($event) {
        case 'click':
            $this->handleClick($data);
            break;
        case 'input':
            $this->handleInput($data);
            break;
    }
}
```

#### Properties

##### `$state`
Protected array containing the component's state data.

##### `$id`
Unique identifier for the component instance.

##### `$children`
Array of child components.

## Component System

### ComponentManager

Manages component lifecycle and coordination.

```php
interface ComponentManagerInterface
{
    public function createComponent(string $className, array $props = []): Component;
    public function updateComponent(string $componentId, array $state): void;
    public function destroyComponent(string $componentId): void;
    public function getComponent(string $componentId): ?Component;
}
```

#### Methods

##### `createComponent(string $className, array $props = []): Component`
Creates a new component instance.

```php
$component = $componentManager->createComponent(
    'App\\Components\\TodoComponent',
    ['initialTodos' => []]
);
```

##### `updateComponent(string $componentId, array $state): void`
Updates an existing component's state.

```php
$componentManager->updateComponent('todo-123', ['completed' => true]);
```

##### `destroyComponent(string $componentId): void`
Removes a component and cleans up resources.

```php
$componentManager->destroyComponent('todo-123');
```

##### `getComponent(string $componentId): ?Component`
Retrieves a component by its ID.

```php
$component = $componentManager->getComponent('todo-123');
```

## State Management

### StateManager

Handles state persistence and synchronization.

```php
interface StateManagerInterface
{
    public function getState(string $sessionId, string $componentId): array;
    public function setState(string $sessionId, string $componentId, array $state): void;
    public function subscribeToChanges(string $sessionId, callable $callback): void;
    public function diffState(array $oldState, array $newState): array;
}
```

#### Methods

##### `getState(string $sessionId, string $componentId): array`
Retrieves state for a specific component and session.

```php
$state = $stateManager->getState('session-123', 'component-456');
```

##### `setState(string $sessionId, string $componentId, array $state): void`
Persists state for a component.

```php
$stateManager->setState('session-123', 'component-456', ['count' => 5]);
```

##### `subscribeToChanges(string $sessionId, callable $callback): void`
Subscribes to state changes for real-time updates.

```php
$stateManager->subscribeToChanges('session-123', function($changes) {
    // Handle state changes
});
```

##### `diffState(array $oldState, array $newState): array`
Computes the difference between two state objects.

```php
$diff = $stateManager->diffState($oldState, $newState);
```

## Event Handling

### EventHandler

Processes frontend events and routes them to components.

```php
interface EventHandlerInterface
{
    public function handleEvent(string $sessionId, string $componentId, string $event, array $data): void;
    public function registerEventListener(string $event, callable $handler): void;
    public function validateEvent(string $event, array $data): bool;
}
```

#### Methods

##### `handleEvent(string $sessionId, string $componentId, string $event, array $data): void`
Processes an event from the frontend.

```php
$eventHandler->handleEvent('session-123', 'component-456', 'click', ['x' => 100, 'y' => 200]);
```

##### `registerEventListener(string $event, callable $handler): void`
Registers a global event listener.

```php
$eventHandler->registerEventListener('user_login', function($data) {
    // Handle user login
});
```

##### `validateEvent(string $event, array $data): bool`
Validates event data for security.

```php
$isValid = $eventHandler->validateEvent('click', $eventData);
```

### Event Binding in Templates

Events are bound using special attributes in your HTML:

```php
public function render(): string
{
    return "
        <button onclick='handleClick()'>Click me</button>
        <input oninput='handleInput(this.value)' />
        <form onsubmit='handleSubmit(event)'>
            <input type='text' name='message' />
            <button type='submit'>Send</button>
        </form>
    ";
}
```

## WebSocket Communication

### WebSocketServer

Manages real-time communication between server and clients.

```php
interface WebSocketServerInterface
{
    public function start(string $host, int $port): void;
    public function broadcast(string $message, array $sessionIds = []): void;
    public function sendToSession(string $sessionId, string $message): void;
    public function onConnect(callable $callback): void;
    public function onMessage(callable $callback): void;
    public function onDisconnect(callable $callback): void;
}
```

#### Methods

##### `start(string $host, int $port): void`
Starts the WebSocket server.

```php
$server->start('localhost', 8080);
```

##### `broadcast(string $message, array $sessionIds = []): void`
Broadcasts a message to all or specific sessions.

```php
$server->broadcast('{"type": "update", "data": {...}}');
$server->broadcast('{"type": "notification"}', ['session-1', 'session-2']);
```

##### `sendToSession(string $sessionId, string $message): void`
Sends a message to a specific session.

```php
$server->sendToSession('session-123', '{"type": "state_update", "data": {...}}');
```

##### Event Callbacks

```php
$server->onConnect(function($connection, $sessionId) {
    echo "Client connected: {$sessionId}";
});

$server->onMessage(function($connection, $message, $sessionId) {
    // Process incoming message
});

$server->onDisconnect(function($connection, $sessionId) {
    echo "Client disconnected: {$sessionId}";
});
```

### Message Types

#### State Update
```json
{
    "type": "state_update",
    "componentId": "component-123",
    "state": {
        "count": 5,
        "message": "Hello"
    }
}
```

#### Event
```json
{
    "type": "event",
    "componentId": "component-123",
    "event": "click",
    "data": {
        "x": 100,
        "y": 200
    }
}
```

#### Error
```json
{
    "type": "error",
    "message": "Component not found",
    "code": "COMPONENT_NOT_FOUND"
}
```

## Routing

### Router

Handles URL routing and component instantiation.

```php
class Router
{
    public function addRoute(string $pattern, string $componentClass): void;
    public function match(string $url): ?RouteMatch;
    public function generate(string $name, array $params = []): string;
}
```

#### Usage

```php
$router = new Router();

// Add routes
$router->addRoute('/', 'App\\Components\\HomeComponent');
$router->addRoute('/user/{id}', 'App\\Components\\UserComponent');
$router->addRoute('/posts/{slug}', 'App\\Components\\PostComponent');

// Match URL
$match = $router->match('/user/123');
if ($match) {
    $component = new $match->componentClass($match->params);
}
```

#### Route Parameters

Routes can include parameters that are passed to components:

```php
// Route: /user/{id}/posts/{postId}
// URL: /user/123/posts/456
// Params: ['id' => '123', 'postId' => '456']
```

## Template Engine

### TemplateEngine

Renders components and handles data binding.

```php
interface TemplateEngineInterface
{
    public function render(Component $component): string;
    public function bindData(string $template, array $data): string;
    public function extractBindings(string $template): array;
}
```

#### Data Binding

Variables are bound using curly braces:

```php
public function render(): string
{
    return "
        <div>
            <h1>{$this->state['title']}</h1>
            <p>Count: {$this->state['count']}</p>
            <p>User: {$this->state['user']['name']}</p>
        </div>
    ";
}
```

#### Conditional Rendering

```php
public function render(): string
{
    $content = $this->state['isLoggedIn'] 
        ? "<p>Welcome, {$this->state['username']}!</p>"
        : "<p>Please log in.</p>";
        
    return "<div>{$content}</div>";
}
```

#### Loop Rendering

```php
public function render(): string
{
    $items = '';
    foreach ($this->state['items'] as $item) {
        $items .= "<li>{$item['name']}</li>";
    }
    
    return "<ul>{$items}</ul>";
}
```

## Development Tools

### Development Server

```php
class DevServer
{
    public function start(int $port = 8080): void;
    public function enableHotReload(): void;
    public function watchFiles(array $paths): void;
}
```

#### Usage

```php
$devServer = new DevServer();
$devServer->enableHotReload();
$devServer->watchFiles(['src/', 'templates/']);
$devServer->start(8080);
```

### Debug Console

Access debug information in development mode:

```javascript
// Client-side debug console
RephpDebug.logState();
RephpDebug.logEvents();
RephpDebug.inspectComponent('component-123');
```

### CLI Commands

```bash
# Create new project
rephp create-project my-app

# Generate component
rephp make:component TodoComponent

# Start development server
rephp serve --port=8080

# Build for production
rephp build --optimize
```

## Error Handling

### Error Types

#### ComponentError
Thrown when component operations fail.

```php
try {
    $component->render();
} catch (ComponentError $e) {
    // Handle component error
}
```

#### StateError
Thrown when state operations fail.

```php
try {
    $stateManager->setState($sessionId, $componentId, $state);
} catch (StateError $e) {
    // Handle state error
}
```

#### CommunicationError
Thrown when WebSocket communication fails.

```php
try {
    $server->sendToSession($sessionId, $message);
} catch (CommunicationError $e) {
    // Handle communication error
}
```

### Error Recovery

The framework provides automatic error recovery:

- **Graceful Degradation**: Falls back to AJAX when WebSocket fails
- **State Recovery**: Restores state from session storage
- **Automatic Retry**: Retries failed operations with exponential backoff
- **Error Boundaries**: Isolates component errors

## Security

### Input Sanitization

All user input is automatically sanitized:

```php
// Input is automatically sanitized
public function handleInput(string $value): void
{
    // $value is already sanitized
    $this->state['userInput'] = $value;
}
```

### CSRF Protection

CSRF tokens are automatically handled:

```php
// CSRF tokens are automatically validated for state-changing operations
public function handleFormSubmit(array $formData): void
{
    // This method is protected by CSRF validation
    $this->processForm($formData);
}
```

### Session Security

Sessions are managed securely with proper expiration and cleanup.

## Performance

### Optimization Tips

1. **Minimize State Changes**: Only update state when necessary
2. **Use Efficient Rendering**: Avoid complex computations in render methods
3. **Batch Updates**: Group multiple state changes together
4. **Component Splitting**: Break large components into smaller ones

### Monitoring

```php
// Performance monitoring
$profiler = new PerformanceProfiler();
$profiler->startTimer('component_render');
$html = $component->render();
$profiler->endTimer('component_render');
```

## Browser Compatibility

RePHP supports all modern browsers:

- Chrome 60+
- Firefox 55+
- Safari 11+
- Edge 79+

For older browsers, polyfills are automatically included when needed.