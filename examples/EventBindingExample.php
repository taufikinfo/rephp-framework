<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Rephp\Core\Component;
use Rephp\Core\EventBinder;
use Rephp\Core\Attributes\EventHandler;

/**
 * Example component demonstrating enhanced event binding and method invocation
 */
class CounterComponent extends Component
{
    protected array $state = [
        'count' => 0,
        'message' => 'Click the buttons to interact!',
        'history' => []
    ];

    public function render(): string
    {
        $count = $this->state['count'];
        $message = $this->state['message'];
        $history = implode(', ', array_slice($this->state['history'], -5));

        return "
        <div class='counter-component'>
            <h2>Enhanced Event Binding Example</h2>
            <p>Count: {$count}</p>
            <p>Message: {$message}</p>
            <p>Recent actions: {$history}</p>
            
            <button onclick='increment'>Increment</button>
            <button onclick='decrement'>Decrement</button>
            <button onclick='reset'>Reset</button>
            <button onclick='customAction'>Custom Action</button>
            
            <input type='text' oninput='updateMessage' placeholder='Type a message...' />
            <button onclick='complexAction'>Complex Action</button>
        </div>";
    }

    /**
     * Standard event handler - increments counter
     */
    public function onIncrement(): array
    {
        return [
            'state' => [
                'count' => $this->state['count'] + 1,
                'history' => [...$this->state['history'], 'increment']
            ],
            'message' => 'Counter incremented!'
        ];
    }

    /**
     * Event handler with parameter binding
     */
    public function onDecrement(array $eventData = []): array
    {
        $newCount = max(0, $this->state['count'] - 1);
        
        return [
            'state' => [
                'count' => $newCount,
                'history' => [...$this->state['history'], 'decrement']
            ],
            'alert' => $newCount === 0 ? 'Counter reached zero!' : null
        ];
    }

    /**
     * Event handler that triggers re-rendering of multiple components
     */
    public function onReset(): array
    {
        return [
            'state' => [
                'count' => 0,
                'message' => 'Counter reset!',
                'history' => [...$this->state['history'], 'reset']
            ],
            'rerender' => true,
            'affectedComponents' => ['related-component-1', 'related-component-2']
        ];
    }

    /**
     * Event handler using PHP 8 attribute for custom event name
     */
    #[EventHandler('customAction')]
    public function handleCustomAction(): array
    {
        return [
            'state' => [
                'count' => $this->state['count'] * 2,
                'message' => 'Custom action executed!',
                'history' => [...$this->state['history'], 'custom']
            ],
            'actions' => [
                ['type' => 'log', 'message' => 'Custom action logged'],
                ['type' => 'highlight', 'target' => 'counter-display']
            ]
        ];
    }

    /**
     * Event handler with input parameter binding
     */
    public function onUpdateMessage(string $value): array
    {
        return [
            'state' => [
                'message' => "You typed: {$value}",
                'history' => [...$this->state['history'], 'message']
            ]
        ];
    }

    /**
     * Complex event handler demonstrating multiple features
     */
    public function onComplexAction(array $eventData): array
    {
        $count = $this->state['count'];
        
        if ($count < 5) {
            return [
                'state' => [
                    'count' => $count + 5,
                    'message' => 'Boosted by 5!',
                    'history' => [...$this->state['history'], 'boost']
                ],
                'actions' => [
                    ['type' => 'animate', 'target' => 'counter', 'animation' => 'bounce']
                ]
            ];
        } elseif ($count >= 10) {
            return [
                'redirect' => '/success',
                'message' => 'Goal achieved! Redirecting...'
            ];
        } else {
            return [
                'state' => [
                    'message' => 'Keep going! You need ' . (10 - $count) . ' more.',
                    'history' => [...$this->state['history'], 'encourage']
                ],
                'alert' => 'Almost there!'
            ];
        }
    }
}

// Demonstration of the EventBinder functionality
function demonstrateEventBinding(): void
{
    echo "=== Enhanced Event Binding and Method Invocation Demo ===\n\n";

    // Create component and event binder
    $component = new CounterComponent();
    $eventBinder = new EventBinder();

    // Register the component
    $eventBinder->registerComponent($component);

    echo "1. Component Events:\n";
    $events = $eventBinder->getComponentEvents($component->getId());
    foreach ($events as $event) {
        echo "   - {$event}\n";
    }

    echo "\n2. Event Handler Metadata:\n";
    $metadata = $eventBinder->getEventHandlerMetadata($component->getId());
    foreach ($metadata as $event => $info) {
        echo "   - {$event}: {$info['method']} ({$info['parameterCount']} params, " . 
             ($info['hasAttribute'] ? 'has attribute' : 'no attribute') . ")\n";
    }

    echo "\n3. Simulating Events:\n";

    // Simulate increment event
    echo "   Increment event:\n";
    $result = $eventBinder->invokeEventHandler($component, 'increment', []);
    $processedResult = $eventBinder->processEventResult($result, $component);
    echo "     State changed: " . ($processedResult['stateChanged'] ? 'Yes' : 'No') . "\n";
    echo "     Should rerender: " . ($processedResult['shouldRerender'] ? 'Yes' : 'No') . "\n";
    echo "     New count: " . $component->getState()['count'] . "\n";

    // Simulate custom action event
    echo "\n   Custom action event:\n";
    $result = $eventBinder->invokeEventHandler($component, 'customAction', []);
    $processedResult = $eventBinder->processEventResult($result, $component);
    echo "     State changed: " . ($processedResult['stateChanged'] ? 'Yes' : 'No') . "\n";
    echo "     Actions count: " . count($processedResult['actions']) . "\n";
    echo "     New count: " . $component->getState()['count'] . "\n";

    // Simulate input event with parameter binding
    echo "\n   Update message event:\n";
    $result = $eventBinder->invokeEventHandler($component, 'updateMessage', ['value' => 'Hello World!']);
    $processedResult = $eventBinder->processEventResult($result, $component);
    echo "     New message: " . $component->getState()['message'] . "\n";

    // Simulate complex action
    echo "\n   Complex action event:\n";
    $result = $eventBinder->invokeEventHandler($component, 'complexAction', []);
    $processedResult = $eventBinder->processEventResult($result, $component);
    echo "     Actions: " . json_encode($processedResult['actions']) . "\n";
    echo "     Final count: " . $component->getState()['count'] . "\n";

    echo "\n4. Final Component State:\n";
    echo "   " . json_encode($component->getState(), JSON_PRETTY_PRINT) . "\n";

    echo "\n5. EventBinder Statistics:\n";
    $stats = $eventBinder->getStats();
    echo "   Total components: " . $stats['total_components'] . "\n";
    echo "   Total bindings: " . $stats['total_bindings'] . "\n";
    echo "   Cached methods: " . $stats['cached_methods'] . "\n";
}

// Run the demonstration
if (php_sapi_name() === 'cli') {
    demonstrateEventBinding();
}