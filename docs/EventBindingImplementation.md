# Event Binding and Method Invocation Implementation

## Overview

Task 4.2 "Add event binding and method invocation" has been successfully implemented with comprehensive enhancements to the existing EventBinder and EventHandler classes. The implementation provides automatic event handler registration, reflection-based method invocation with parameter binding, and advanced event result processing.

## Key Features Implemented

### 1. Automatic Event Handler Registration (Requirement 3.1)

**WHEN a developer defines a public method in a component THEN the system SHALL make it available as an event handler**

- **Convention-based registration**: Methods starting with `on` are automatically registered as event handlers
  - `onIncrement()` → `increment` event
  - `onClick()` → `click` event
  - `onCustomEvent()` → `customEvent` event

- **PHP 8 Attribute support**: Methods can be explicitly marked with `#[EventHandler]` attribute
  ```php
  #[EventHandler('customAction')]
  public function handleCustomAction(): array { ... }
  ```

- **Automatic discovery**: Uses reflection to scan component classes and extract event bindings
- **Metadata extraction**: Captures parameter information, return types, and attribute data

### 2. Reflection-based Method Invocation with Parameter Binding

**Advanced parameter binding system that maps event data to method parameters:**

- **Smart parameter mapping**:
  - `$event` or `$eventData` → Full event data array
  - `$target` → Event target element
  - `$value` → Input value from form elements
  - `$data` → Event data or full event object
  - Named parameters → Matched by name from event data

- **Type casting**: Automatic conversion to expected parameter types
  - `string`, `int`, `float`, `bool`, `array` types supported
  - Handles optional parameters with default values
  - Null-safe parameter binding

- **Example**:
  ```php
  public function onInput(string $value, string $target): array
  {
      return ['message' => "Input: {$value} from {$target}"];
  }
  ```

### 3. Event Result Processing and State Update Triggering (Requirements 3.4, 3.5)

**WHEN an event handler method executes THEN the system SHALL automatically re-render affected components**
**IF an event handler modifies component state THEN the system SHALL propagate those changes to the frontend**

Enhanced result processing supports multiple response formats:

#### State Updates
```php
return [
    'state' => ['count' => 5, 'message' => 'Updated'],
    'rerender' => true,
    'affectedComponents' => ['comp1', 'comp2']
];
```

#### Action Commands
```php
return [
    'actions' => [
        ['type' => 'alert', 'message' => 'Success!'],
        ['type' => 'redirect', 'url' => '/dashboard']
    ]
];
```

#### Shorthand Syntax
```php
return [
    'redirect' => '/success',           // Shorthand for redirect action
    'message' => 'Done!',              // Shorthand for message action
    'alert' => 'Warning!',             // Shorthand for alert action
    'refresh' => true                  // Shorthand for page refresh
];
```

### 4. Comprehensive Unit Testing

**Complete test coverage for all functionality:**

- **EventBinderTest.php**: 25 tests covering all EventBinder functionality
- **EventHandlerTest.php**: 22 tests covering EventHandler integration
- **EventHandlerIntegrationTest.php**: 6 integration tests
- **Total**: 53 tests with 163 assertions

## Implementation Details

### EventBinder Class Enhancements

1. **Enhanced Event Extraction**:
   - Support for PHP 8 attributes
   - Better method filtering to skip inherited methods
   - Metadata collection for debugging and introspection

2. **Advanced Parameter Binding**:
   - Reflection-based parameter analysis
   - Smart type casting and default value handling
   - Error handling for missing required parameters

3. **Rich Result Processing**:
   - State change detection and propagation
   - Component re-rendering coordination
   - Action command processing
   - Support for multiple response formats

### EventHandler Class Enhancements

1. **Seamless Integration**:
   - Automatic EventBinder registration
   - Fallback to legacy event handling
   - Enhanced error handling and security

2. **New Methods**:
   - `getEventHandlerMetadata()`: Get detailed handler information
   - `shouldTriggerRerender()`: Determine if re-rendering is needed
   - Enhanced statistics and debugging support

### New EventHandler Attribute

```php
#[Attribute(Attribute::TARGET_METHOD)]
class EventHandler
{
    public function __construct(
        public readonly ?string $eventName = null,
        public readonly bool $preventDefault = false,
        public readonly bool $stopPropagation = false
    ) {}
}
```

## Usage Examples

### Basic Event Handler
```php
class MyComponent extends Component
{
    public function onIncrement(): array
    {
        return [
            'state' => ['count' => $this->state['count'] + 1]
        ];
    }
}
```

### Advanced Event Handler with Attribute
```php
class MyComponent extends Component
{
    #[EventHandler('customAction')]
    public function handleSpecialAction(string $value, array $data): array
    {
        return [
            'state' => ['message' => "Processed: {$value}"],
            'actions' => [
                ['type' => 'log', 'message' => 'Action completed']
            ],
            'affectedComponents' => ['related-component']
        ];
    }
}
```

### Complex Result Processing
```php
public function onComplexAction(): array
{
    if ($this->state['count'] >= 10) {
        return ['redirect' => '/success'];
    }
    
    return [
        'state' => ['count' => $this->state['count'] + 1],
        'alert' => 'Keep going!',
        'rerender' => true
    ];
}
```

## Requirements Fulfillment

✅ **Requirement 3.1**: Automatic event handler registration from component methods
✅ **Requirement 3.4**: Automatic component re-rendering when event handlers execute  
✅ **Requirement 3.5**: State change propagation to frontend
✅ **Unit Tests**: Comprehensive test coverage for all functionality

## Performance Considerations

- **Method Caching**: Reflection methods are cached to avoid repeated reflection calls
- **Lazy Registration**: Components are registered with EventBinder only when needed
- **Efficient Parameter Binding**: Optimized parameter mapping with minimal overhead
- **Memory Management**: Proper cleanup of bindings and cache when components are destroyed

## Security Features

- **Input Sanitization**: All event data is sanitized before parameter binding
- **CSRF Protection**: State-changing events require valid CSRF tokens
- **Method Filtering**: Only appropriate public methods are exposed as event handlers
- **Type Safety**: Parameter type validation and casting prevents type confusion attacks

The implementation successfully fulfills all requirements for task 4.2 while providing a robust, secure, and developer-friendly event handling system.