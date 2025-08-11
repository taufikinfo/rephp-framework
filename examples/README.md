# RePHP Framework Examples

This directory contains sample applications demonstrating various features and patterns of the RePHP framework.

## Available Examples

### 1. Counter App
**Location**: `CounterApp/`
**Features Demonstrated**:
- Basic state management
- Event handling
- Simple reactive updates
- Component lifecycle
- History tracking and statistics

**Files**:
- `CounterComponent.php` - Main component with counter logic
- `counter-app.html` - HTML page with styling

**How to Run**:
```bash
php vendor/bin/rephp serve --port=8080
# Open: http://localhost:8080/examples/CounterApp/counter-app.html
```

### 2. Todo App
**Location**: `TodoApp/`
**Features Demonstrated**:
- Dynamic list rendering
- Form handling
- State filtering
- CRUD operations
- Local state management

**Files**:
- `TodoComponent.php` - Todo list component with full functionality
- `todo-app.html` - Complete todo application interface

**How to Run**:
```bash
php vendor/bin/rephp serve --port=8080
# Open: http://localhost:8080/examples/TodoApp/todo-app.html
```

### 3. Chat App
**Location**: `ChatApp/`
**Features Demonstrated**:
- Real-time communication
- Multi-user state synchronization
- WebSocket messaging
- User session management
- Dynamic user lists

**Files**:
- `ChatComponent.php` - Real-time chat component
- `chat-app.html` - Chat interface with responsive design

**How to Run**:
```bash
php vendor/bin/rephp serve --port=8080
# Open: http://localhost:8080/examples/ChatApp/chat-app.html
```

## Legacy Examples

The following examples were created during framework development and demonstrate specific features:

### WebSocket Examples
- `WebSocketServerExample.php` - Basic WebSocket server implementation
- `websocket-client-demo.html` - WebSocket client demonstration

### Event Handling Examples
- `EventBindingExample.php` - Event binding patterns
- `StateSynchronizationExample.php` - State sync mechanisms

### Navigation Examples
- `NavigationExample.html` - Client-side navigation
- `NavigationServerExample.php` - Server-side routing
- `RoutingExample.php` - Advanced routing patterns

### Development Tools Examples
- `DevelopmentServerExample.php` - Development server features
- `dev-server-demo.html` - Development tools interface
- `DebugConsoleExample.php` - Debug console implementation

### Fallback Examples
- `AjaxFallbackExample.php` - AJAX fallback implementation
- `ConnectionFallbackExample.php` - Connection fallback handling
- `client-fallback.html` - Client-side fallback demo
- `connection-fallback-demo.html` - Connection fallback demo

## Getting Started

### Prerequisites
1. PHP 8.1 or higher
2. Composer dependencies installed
3. RePHP development server running

### Running Examples

1. **Start the development server**:
   ```bash
   cd /path/to/rephp-project
   php vendor/bin/rephp serve --port=8080
   ```

2. **Open examples in your browser**:
   - Counter App: `http://localhost:8080/examples/CounterApp/counter-app.html`
   - Todo App: `http://localhost:8080/examples/TodoApp/todo-app.html`
   - Chat App: `http://localhost:8080/examples/ChatApp/chat-app.html`

### Customizing Examples

Each example is self-contained and can be modified to explore different features:

1. **Modify the PHP component** to change behavior
2. **Update the HTML/CSS** to change appearance
3. **Add new methods** to explore additional functionality

## Learning Path

We recommend exploring the examples in this order:

1. **Counter App** - Learn basic concepts
2. **Todo App** - Understand state management and forms
3. **Chat App** - Explore real-time features

## Example Code Patterns

### Basic Component Structure
```php
<?php
namespace App\Examples;
use Rephp\Core\Component;

class ExampleComponent extends Component
{
    protected array $state = [
        'property' => 'value'
    ];

    public function render(): string
    {
        return "<div>{$this->state['property']}</div>";
    }

    public function handleEvent(): void
    {
        // Event handling logic
    }
}
```

### Event Binding in Templates
```html
<button onclick='methodName()'>Click me</button>
<input oninput='updateValue(this.value)' />
<form onsubmit='handleSubmit(event)'>
```

### State Management
```php
// Update state
$this->state['key'] = 'new value';

// State automatically triggers re-render
public function updateCounter(): void
{
    $this->state['count']++; // Component re-renders automatically
}
```

## Contributing Examples

To contribute a new example:

1. Create a new directory under `examples/`
2. Include a PHP component file
3. Include an HTML demo file
4. Add documentation to this README
5. Follow the existing naming conventions

### Example Template

```php
<?php
namespace Rephp\Examples\YourExample;
use Rephp\Core\Component;

/**
 * Your Example Component
 * 
 * Demonstrates:
 * - Feature 1
 * - Feature 2
 * - Feature 3
 */
class YourExampleComponent extends Component
{
    protected array $state = [
        // Initial state
    ];

    public function render(): string
    {
        // Return HTML
    }

    // Event handlers and methods
}
```

## Troubleshooting

### Common Issues

1. **WebSocket connection fails**:
   - Ensure the development server is running on port 8080
   - Check firewall settings
   - Verify WebSocket support in your browser

2. **Component not rendering**:
   - Check PHP syntax errors in the browser console
   - Verify component class name matches the mount call
   - Ensure autoloading is working correctly

3. **Events not working**:
   - Check JavaScript console for errors
   - Verify event method names match component methods
   - Ensure WebSocket connection is established

### Getting Help

- Check the [API Documentation](../docs/API.md)
- Read the [Getting Started Guide](../docs/GettingStarted.md)
- Review the [Tutorials](../docs/Tutorials.md)
- Visit the project repository for issues and discussions

## License

These examples are part of the RePHP framework and are subject to the same license terms.