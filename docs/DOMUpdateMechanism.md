# DOM Update Mechanism

The DOM Update Mechanism is a core feature of the Reactive PHP Framework that enables efficient, real-time updates to the client-side DOM based on server-side state changes.

## Overview

The DOM update system uses a morphing/patching approach to efficiently update the DOM while preserving user state such as focus position, scroll position, and form input selections.

## Key Features

### 1. DOM Morphing/Patching
- **Efficient Updates**: Instead of replacing entire DOM sections, the system morphs existing elements to match new content
- **Attribute Morphing**: Intelligently adds, updates, and removes element attributes
- **Child Node Morphing**: Recursively updates child elements while preserving structure where possible
- **Element Type Handling**: Replaces elements only when tag names differ

### 2. Focus and Scroll Preservation
- **Focus State**: Automatically preserves which element has focus during updates
- **Selection Range**: Maintains cursor position and text selection in input fields
- **Scroll Position**: Preserves scroll positions for all scrollable elements
- **Restoration**: Accurately restores all preserved state after DOM updates complete

### 3. Selective Updates
The system supports multiple update types:
- **Text Content**: Updates `textContent` of elements
- **HTML Content**: Updates `innerHTML` of elements
- **Form Values**: Updates values of form elements (input, select, textarea)
- **Attributes**: Adds, updates, or removes element attributes
- **Properties**: Updates JavaScript properties on DOM elements
- **CSS Classes**: Adds or removes CSS classes
- **Inline Styles**: Updates element styles

### 4. Performance Optimizations
- **Batch Processing**: Handles multiple updates efficiently in a single operation
- **Minimal DOM Manipulation**: Only changes what actually needs to be updated
- **Memory Management**: Avoids creating excessive temporary objects
- **Selector Caching**: Efficiently generates and reuses element selectors

## Usage

### Message Format

The DOM update mechanism responds to WebSocket messages with the following format:

```javascript
{
    type: 'dom_update',
    payload: {
        // Option 1: Component HTML replacement
        component_id: 'my-component',
        html: '<div data-component-id="my-component">New content</div>',
        
        // Option 2: Selective updates
        updates: [
            {
                selector: '#element-id',
                type: 'text',
                value: 'New text content'
            },
            {
                selector: '.my-class',
                type: 'attributes',
                attributes: {
                    'data-status': 'active',
                    'aria-label': 'Updated label'
                }
            },
            {
                selector: 'input[name="username"]',
                type: 'value',
                value: 'new_username'
            }
        ]
    }
}
```

### Update Types

#### Text Updates
```javascript
{
    selector: '#my-element',
    type: 'text',
    value: 'New text content'
}
```

#### HTML Updates
```javascript
{
    selector: '#container',
    type: 'html',
    value: '<p>New HTML content</p>'
}
```

#### Form Value Updates
```javascript
{
    selector: '#my-input',
    type: 'value',
    value: 'new value'
}
```

#### Attribute Updates
```javascript
{
    selector: '#my-element',
    type: 'attributes',
    attributes: {
        'data-status': 'active',
        'class': 'new-class',
        'disabled': null  // null removes the attribute
    }
}
```

#### Property Updates
```javascript
{
    selector: '#my-input',
    type: 'properties',
    properties: {
        disabled: true,
        readOnly: false
    }
}
```

#### Class Updates
```javascript
{
    selector: '#my-element',
    type: 'class',
    value: {
        'active': true,      // Add class
        'inactive': false,   // Remove class
        'highlight': true    // Add class
    }
}
```

#### Style Updates
```javascript
{
    selector: '#my-element',
    type: 'style',
    value: {
        color: 'red',
        fontSize: '16px',
        display: 'block'
    }
}
```

## Implementation Details

### Core Methods

#### `handleDOMUpdate(payload)`
Main entry point for processing DOM update messages from the server.

#### `applyDOMUpdates(payload)`
Orchestrates the application of DOM updates, handling both full HTML replacement and selective updates.

#### `morphElement(fromElement, toElement)`
Performs intelligent morphing of one element into another while preserving state.

#### `preserveFocusState(container)` / `restoreFocusState(focusState)`
Handles focus and selection preservation during updates.

#### `preserveScrollState(container)` / `restoreScrollState(scrollStates)`
Handles scroll position preservation during updates.

### Error Handling

The system includes comprehensive error handling:
- Gracefully handles malformed update payloads
- Continues processing other updates if one fails
- Dispatches error events for external error handling
- Logs detailed error information for debugging

### Events

The system dispatches custom events:
- `rephp:dom-update`: Fired when DOM updates are successfully applied
- `rephp:dom-update-error`: Fired when DOM update processing fails

## Testing

The DOM update mechanism includes comprehensive tests:

### Unit Tests (`tests/js/dom-update.test.js`)
- DOM morphing/patching functionality
- Focus and scroll preservation
- Selective update types
- Error handling
- Element selector generation

### Performance Tests (`tests/js/dom-performance.test.js`)
- Bulk update performance
- DOM morphing performance
- Focus/scroll preservation performance
- Memory usage optimization
- Concurrent update handling

### Integration Tests (`tests/js/dom-integration.test.js`)
- Complete message flow testing
- Real-world scenario testing
- Event dispatching verification
- Error case handling

## Browser Compatibility

The DOM update mechanism is designed to work in all modern browsers and includes:
- Feature detection for browser-specific APIs
- Graceful degradation for unsupported features
- Cross-browser event handling
- Consistent behavior across different DOM implementations

## Performance Characteristics

- **1000 text updates**: < 200ms
- **500 attribute updates**: < 100ms
- **200 class updates**: < 100ms
- **Large component morphing**: < 100ms
- **Focus preservation**: < 20ms
- **Memory usage**: Optimized to minimize temporary object creation

These benchmarks are based on test environment performance and may vary in production.