<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\EventBinder;
use Rephp\Core\Component;
use Rephp\Core\Exception\EventException;

class EventBinderTest extends TestCase
{
    private EventBinder $eventBinder;

    protected function setUp(): void
    {
        $this->eventBinder = new EventBinder();
    }

    public function testRegisterComponent(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $events = $this->eventBinder->getComponentEvents($component->getId());
        
        $this->assertContains('click', $events);
        $this->assertContains('input', $events);
        $this->assertContains('customEvent', $events);
    }

    public function testInvokeEventHandlerWithSimpleMethod(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $result = $this->eventBinder->invokeEventHandler($component, 'click', ['target' => 'button']);

        $this->assertEquals('clicked button', $result);
    }

    public function testInvokeEventHandlerWithParameterBinding(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $result = $this->eventBinder->invokeEventHandler($component, 'input', [
            'value' => 'test input',
            'target' => 'input-field'
        ]);

        $this->assertEquals('input: test input from input-field', $result);
    }

    public function testInvokeEventHandlerWithEventDataParameter(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $eventData = ['key1' => 'value1', 'key2' => 'value2'];
        $result = $this->eventBinder->invokeEventHandler($component, 'customEvent', $eventData);

        $this->assertEquals($eventData, $result);
    }

    public function testInvokeEventHandlerWithOptionalParameters(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        // Call with optional parameter provided
        $result1 = $this->eventBinder->invokeEventHandler($component, 'optionalParam', [
            'required' => 'test',
            'optional' => 'provided'
        ]);
        $this->assertEquals('test-provided', $result1);

        // Call without optional parameter
        $result2 = $this->eventBinder->invokeEventHandler($component, 'optionalParam', [
            'required' => 'test'
        ]);
        $this->assertEquals('test-default', $result2);
    }

    public function testInvokeEventHandlerWithTypeCasting(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $result = $this->eventBinder->invokeEventHandler($component, 'typedParams', [
            'stringParam' => 123,
            'intParam' => '456',
            'boolParam' => 'true',
            'floatParam' => '3.14'
        ]);

        $expected = [
            'string' => '123',
            'int' => 456,
            'bool' => true,
            'float' => 3.14
        ];
        $this->assertEquals($expected, $result);
    }

    public function testInvokeNonExistentEventHandler(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $this->expectException(EventException::class);
        $this->expectExceptionMessage("No handler found for event 'nonExistent'");

        $this->eventBinder->invokeEventHandler($component, 'nonExistent', []);
    }

    public function testInvokeEventHandlerWithMissingRequiredParameter(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $this->expectException(EventException::class);
        $this->expectExceptionMessage("Required parameter 'required' not found in event data");

        $this->eventBinder->invokeEventHandler($component, 'optionalParam', []);
    }

    public function testHasEventHandler(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $componentId = $component->getId();
        
        $this->assertTrue($this->eventBinder->hasEventHandler($componentId, 'click'));
        $this->assertTrue($this->eventBinder->hasEventHandler($componentId, 'input'));
        $this->assertFalse($this->eventBinder->hasEventHandler($componentId, 'nonExistent'));
    }

    public function testGetEventHandlerInfo(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $componentId = $component->getId();
        $info = $this->eventBinder->getEventHandlerInfo($componentId, 'click');

        $this->assertIsArray($info);
        $this->assertEquals('onClick', $info['method']);
        $this->assertIsArray($info['parameters']);
        $this->assertFalse($info['isStatic']);
    }

    public function testProcessEventResultWithSimpleValue(): void
    {
        $component = new TestEventComponent();
        $result = $this->eventBinder->processEventResult('simple result', $component);

        $this->assertTrue($result['success']);
        $this->assertEquals('simple result', $result['result']);
        $this->assertFalse($result['stateChanged']);
    }

    public function testProcessEventResultWithStateUpdate(): void
    {
        $component = new TestEventComponent();
        $originalState = $component->getState();
        
        $eventResult = [
            'state' => ['count' => 5, 'message' => 'updated']
        ];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['stateChanged']);
        $this->assertEquals(['count' => 5, 'message' => 'updated'], $result['newState']);
        $this->assertEquals(['count' => 5, 'message' => 'updated'], $component->getState());
    }

    public function testProcessEventResultWithActions(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = [
            'actions' => [
                ['type' => 'alert', 'message' => 'Hello'],
                ['type' => 'redirect', 'url' => '/home']
            ]
        ];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['actions']);
        $this->assertEquals('alert', $result['actions'][0]['type']);
        $this->assertEquals('redirect', $result['actions'][1]['type']);
    }

    public function testProcessEventResultWithRedirectShorthand(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = ['redirect' => '/dashboard'];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['actions']);
        $this->assertEquals('redirect', $result['actions'][0]['type']);
        $this->assertEquals('/dashboard', $result['actions'][0]['url']);
    }

    public function testProcessEventResultWithMessageShorthand(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = ['message' => 'Operation completed'];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['actions']);
        $this->assertEquals('message', $result['actions'][0]['type']);
        $this->assertEquals('Operation completed', $result['actions'][0]['content']);
    }

    public function testProcessEventResultWithRerenderFlag(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = ['rerender' => true];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['shouldRerender']);
        $this->assertContains($component->getId(), $result['affectedComponents']);
    }

    public function testProcessEventResultWithAffectedComponents(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = [
            'affectedComponents' => ['comp1', 'comp2'],
            'state' => ['count' => 5]
        ];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['shouldRerender']);
        $this->assertTrue($result['stateChanged']);
        $this->assertContains('comp1', $result['affectedComponents']);
        $this->assertContains('comp2', $result['affectedComponents']);
        $this->assertContains($component->getId(), $result['affectedComponents']);
    }

    public function testProcessEventResultWithAlertShorthand(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = ['alert' => 'Warning message'];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['actions']);
        $this->assertEquals('alert', $result['actions'][0]['type']);
        $this->assertEquals('Warning message', $result['actions'][0]['content']);
    }

    public function testProcessEventResultWithRefreshShorthand(): void
    {
        $component = new TestEventComponent();
        
        $eventResult = ['refresh' => true];
        
        $result = $this->eventBinder->processEventResult($eventResult, $component);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['actions']);
        $this->assertEquals('refresh', $result['actions'][0]['type']);
    }

    public function testGetEventHandlerMetadata(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $componentId = $component->getId();
        $metadata = $this->eventBinder->getEventHandlerMetadata($componentId);

        $this->assertIsArray($metadata);
        $this->assertArrayHasKey('click', $metadata);
        
        $clickMetadata = $metadata['click'];
        $this->assertEquals('onClick', $clickMetadata['method']);
        $this->assertIsArray($clickMetadata['parameters']);
        $this->assertFalse($clickMetadata['isStatic']);
        $this->assertIsInt($clickMetadata['parameterCount']);
        $this->assertIsInt($clickMetadata['requiredParameterCount']);
    }

    public function testUnregisterComponent(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $componentId = $component->getId();
        $this->assertTrue($this->eventBinder->hasEventHandler($componentId, 'click'));

        $this->eventBinder->unregisterComponent($componentId);
        $this->assertFalse($this->eventBinder->hasEventHandler($componentId, 'click'));
    }

    public function testGetStats(): void
    {
        $component1 = new TestEventComponent();
        $component2 = new TestEventComponent();
        
        $this->eventBinder->registerComponent($component1);
        $this->eventBinder->registerComponent($component2);

        $stats = $this->eventBinder->getStats();

        $this->assertEquals(2, $stats['total_components']);
        $this->assertGreaterThan(0, $stats['total_bindings']);
        $this->assertIsArray($stats['bindings_per_component']);
    }

    public function testClear(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $this->assertGreaterThan(0, $this->eventBinder->getStats()['total_components']);

        $this->eventBinder->clear();

        $stats = $this->eventBinder->getStats();
        $this->assertEquals(0, $stats['total_components']);
        $this->assertEquals(0, $stats['total_bindings']);
    }

    public function testEventHandlerAttribute(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $componentId = $component->getId();
        $events = $this->eventBinder->getComponentEvents($componentId);
        
        // Should include the custom event from the attribute
        $this->assertContains('customAttributeEvent', $events);
        
        // Test invoking the attributed method
        $result = $this->eventBinder->invokeEventHandler($component, 'customAttributeEvent', ['test' => 'data']);
        
        $this->assertEquals('custom event handled', $result['result']);
        $this->assertEquals(['test' => 'data'], $result['data']);
    }

    public function testEventHandlerAttributeMetadata(): void
    {
        $component = new TestEventComponent();
        $this->eventBinder->registerComponent($component);

        $componentId = $component->getId();
        $metadata = $this->eventBinder->getEventHandlerMetadata($componentId);
        
        $this->assertArrayHasKey('customAttributeEvent', $metadata);
        $attributeMetadata = $metadata['customAttributeEvent'];
        $this->assertTrue($attributeMetadata['hasAttribute']);
        $this->assertEquals('handleCustomEvent', $attributeMetadata['method']);
    }
}

/**
 * Test component with various event handler methods
 */
class TestEventComponent extends Component
{
    protected array $state = ['count' => 0, 'message' => 'initial'];

    public function render(): string
    {
        return '<div>Test Component</div>';
    }

    public function onClick(string $target): string
    {
        return "clicked {$target}";
    }

    public function onInput(string $value, string $target): string
    {
        return "input: {$value} from {$target}";
    }

    public function onCustomEvent(array $eventData): array
    {
        return $eventData;
    }

    public function onOptionalParam(string $required, string $optional = 'default'): string
    {
        return "{$required}-{$optional}";
    }

    public function onTypedParams(string $stringParam, int $intParam, bool $boolParam, float $floatParam): array
    {
        return [
            'string' => $stringParam,
            'int' => $intParam,
            'bool' => $boolParam,
            'float' => $floatParam
        ];
    }

    // This method should be skipped (doesn't start with 'on')
    public function regularMethod(): string
    {
        return 'not an event handler';
    }

    // This method should be skipped (inherited from Component)
    public function handleEvent(string $event, array $data): void
    {
        parent::handleEvent($event, $data);
    }

    // Method with EventHandler attribute
    #[\Rephp\Core\Attributes\EventHandler('customAttributeEvent')]
    public function handleCustomEvent(array $data): array
    {
        return ['result' => 'custom event handled', 'data' => $data];
    }
}