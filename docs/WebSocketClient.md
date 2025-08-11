# WebSocket Client Documentation

## Overview

The Reactive PHP Framework WebSocket client provides real-time communication between the browser and PHP server. It automatically handles DOM events, state synchronization, and connection management.

## Features

- **WebSocket Communication**: Real-time bidirectional communication with the server
- **Automatic Reconnection**: Exponential backoff reconnection strategy
- **DOM Event Handling**: Automatic capture and transmission of click, input, change, submit, and keydown events
- **Event Data Collection**: Comprehensive event data collection including form data, element properties, and user interaction details
- **Connection Status Management**: Visual connection status indicators and message notifications
- **State Synchronization**: Automatic DOM updates based on server-side state changes
- **Debug Mode**: Comprehensive logging and debugging capabilities

## Quick Start

### 1. Include the Framework Files

```html
<!DOCTYPE html>
<html>
<head>
    <!-- Framework CSS -->
    <link rel="stylesheet" href="assets/css/rephp-client.css">
    
    <!-- Configuration meta tags -->
    <meta name="rephp-session-id" content="your-session-id">
    <meta name="rephp-client-id" content="your-client-id">
    <meta name="rephp-auto-init" content="true">
</head>
<body>
    <!-- Your content here -->
    
    <!-- Framework JavaScript -->
    <script src="assets/js/rephp-client.js"></script>
    <script src="assets/js/rephp-init.js"></script>
</body>
</html>
```

### 2. Add Event Handlers to HTML Elements

```html
<!-- Click events -->
<button rephp-click="handleButtonClick" data-component-id="my-component">
    Click Me
</button>

<!-- Input events -->
<input type="text" 
       rephp-input="handleTextInput" 
       data-component-id="form-component"
       name="username">

<!-- Change events -->
<select rephp-change="handleSelectChange" data-component-id="form-component">
    <option value="option1">Option 1</option>
    <option value="option2">Option 2</option>
</select>

<!-- Form submission -->
<form rephp-submit="handleFormSubmit" data-component-id="form-component">
    <input type="text" name="email" required>
    <button type="submit">Submit</button>
</form>
```

### 3. Add Connection Status Indicator

```html
<!-- Connection status -->
<div data-rephp-status="disconnected">
    Connection Status: <span>Disconnected</span>
</div>

<!-- Message container -->
<div data-rephp-messages></div>
```

## Configuration

### Automatic Initialization

The framework can be configured using meta tags:

```html
<meta name="rephp-session-id" content="custom-session-id">
<meta name="rephp-client-id" content="custom-client-id">
<meta name="rephp-auto-init" content="true">
```

### Manual Initialization

```javascript
// Initialize with custom configuration
const client = rephp.init({
    wsUrl: 'ws://localhost:8080',
    debug: true,
    reconnectAttempts: 10,
    reconnectDelay: 2000,
    sessionId: 'custom-session',
    clientId: 'custom-client'
});
```

### Configuration Script

```html
<script data-rephp-config type="application/json">
{
    "wsUrl": "ws://localhost:8080",
    "debug": true,
    "reconnectAttempts": 5,
    "reconnectDelay": 1000
}
</script>
```

## Event Handling

### Supported Events

- **click**: Button clicks, link clicks, etc.
- **input**: Real-time text input changes
- **change**: Form element value changes
- **submit**: Form submissions
- **keydown**: Keyboard interactions

### Event Attributes

You can use either format for event handlers:

```html
<!-- Standard format -->
<button rephp-click="handleClick">Click</button>

<!-- Data attribute format -->
<button data-rephp-click="handleClick">Click</button>
```

### Event Data

The client automatically collects relevant event data:

```javascript
// Click event data
{
    event_type: 'click',
    handler: 'handleButtonClick',
    component_id: 'my-component',
    element_id: 'my-button',
    element_name: null,
    element_value: null,
    event_data: {
        element_tag: 'button',
        element_type: null,
        element_class: 'btn btn-primary',
        click_x: 150,
        click_y: 200,
        button: 0,
        ctrl_key: false,
        shift_key: false,
        alt_key: false
    }
}
```

## API Reference

### RephpClient Class

#### Constructor Options

```javascript
const client = new RephpClient({
    wsUrl: 'ws://localhost:8080',        // WebSocket server URL
    sessionId: 'session_123',            // Session identifier
    clientId: 'client_456',              // Client identifier
    reconnectAttempts: 5,                // Max reconnection attempts
    reconnectDelay: 1000,                // Initial reconnection delay (ms)
    debug: false                         // Enable debug logging
});
```

#### Methods

- `connect()`: Establish WebSocket connection
- `disconnect()`: Close WebSocket connection
- `send(message)`: Send message to server
- `ping()`: Send ping to server
- `on(event, callback)`: Register event callback
- `off(event, callback)`: Remove event callback
- `getConnectionStatus()`: Get current connection status

#### Events

- `onConnect`: WebSocket connection established
- `onDisconnect`: WebSocket connection closed
- `onMessage`: Message received from server
- `onError`: Connection or communication error

### RephpInit Class

#### Methods

- `init(options)`: Initialize the framework
- `getClient()`: Get the RephpClient instance
- `send(type, payload)`: Send message to server
- `ping()`: Send ping to server
- `disconnect()`: Disconnect from server
- `getStatus()`: Get connection status

## Message Format

### Client to Server

```javascript
{
    type: 'event',
    payload: {
        event_type: 'click',
        handler: 'handleButtonClick',
        component_id: 'my-component',
        element_id: 'my-button',
        element_name: 'submit',
        element_value: 'Submit',
        event_data: { /* event-specific data */ },
        timestamp: 1640995200000
    }
}
```

### Server to Client

```javascript
{
    type: 'state_update',
    payload: {
        component_id: 'my-component',
        state: { /* component state */ }
    },
    timestamp: 1640995200000
}
```

## Styling

### Connection Status

```css
/* Connection status indicators */
[data-rephp-status="connected"]::before {
    background-color: #28a745; /* Green */
}

[data-rephp-status="disconnected"]::before {
    background-color: #dc3545; /* Red */
}

[data-rephp-status="error"]::before {
    background-color: #fd7e14; /* Orange */
}
```

### Messages

```css
/* Message types */
.rephp-message-success { /* Success messages */ }
.rephp-message-error { /* Error messages */ }
.rephp-message-warning { /* Warning messages */ }
.rephp-message-info { /* Info messages */ }
```

### Debug Mode

```css
/* Add debug class to body to show event indicators */
.rephp-debug [rephp-click]::before {
    content: '🔗';
    /* Visual indicator for elements with event handlers */
}
```

## Examples

### Basic Button Click

```html
<button rephp-click="incrementCounter" 
        data-component-id="counter-component"
        id="increment-btn">
    Increment
</button>
```

### Form Input with Real-time Updates

```html
<input type="text" 
       rephp-input="updateUsername" 
       data-component-id="user-form"
       name="username"
       placeholder="Enter username">
```

### Form Submission

```html
<form rephp-submit="saveUser" data-component-id="user-form">
    <input type="text" name="name" required>
    <input type="email" name="email" required>
    <button type="submit">Save User</button>
</form>
```

### Custom Event Handling

```javascript
// Listen for custom events
document.addEventListener('rephp:dom-event', (event) => {
    console.log('DOM event captured:', event.detail);
});

document.addEventListener('rephp:state-update', (event) => {
    console.log('State updated:', event.detail);
});

document.addEventListener('rephp:server-error', (event) => {
    console.error('Server error:', event.detail);
});
```

## Testing

The framework includes comprehensive unit tests:

```bash
# Run all tests
npm test

# Run tests in watch mode
npm run test:watch

# Run tests with coverage
npm run test:coverage

# Run only JavaScript tests
npm run test:js
```

## Troubleshooting

### Connection Issues

1. **WebSocket connection fails**: Check if the WebSocket server is running on the correct port
2. **Frequent disconnections**: Check network stability and server configuration
3. **Events not being sent**: Ensure elements have proper `rephp-*` attributes and `data-component-id`

### Debug Mode

Enable debug mode to see detailed logging:

```javascript
rephp.init({ debug: true });
```

Or add debug class to body:

```html
<body class="rephp-debug">
```

### Common Issues

- **Events not captured**: Make sure elements have the correct event attributes
- **State not updating**: Check that the server is sending proper state update messages
- **Connection status not updating**: Ensure status elements have `data-rephp-status` attribute

## Browser Support

- Chrome 60+
- Firefox 55+
- Safari 11+
- Edge 79+

## Performance Considerations

- The client automatically batches DOM updates for better performance
- Connection pooling is handled automatically
- Message queuing prevents data loss during disconnections
- Exponential backoff prevents server overload during reconnection attempts