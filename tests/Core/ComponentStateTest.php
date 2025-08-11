<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\ComponentState;
use DateTime;
use InvalidArgumentException;

class ComponentStateTest extends TestCase
{
    public function testConstructor(): void
    {
        $componentId = 'component_123';
        $sessionId = 'session_456';
        $data = ['count' => 5, 'name' => 'test'];
        $version = 2;

        $state = new ComponentState($componentId, $sessionId, $data, $version);

        $this->assertEquals($componentId, $state->getComponentId());
        $this->assertEquals($sessionId, $state->getSessionId());
        $this->assertEquals($data, $state->getData());
        $this->assertEquals($version, $state->getVersion());
        $this->assertInstanceOf(DateTime::class, $state->getLastModified());
    }

    public function testConstructorWithDefaultVersion(): void
    {
        $state = new ComponentState('comp_123', 'session_456', ['data' => 'test']);
        $this->assertEquals(1, $state->getVersion());
    }

    public function testConstructorWithEmptyComponentId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Component ID cannot be empty');
        
        new ComponentState('', 'session_456', ['data' => 'test']);
    }

    public function testConstructorWithEmptySessionId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Session ID cannot be empty');
        
        new ComponentState('comp_123', '', ['data' => 'test']);
    }

    public function testConstructorWithInvalidVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Version must be greater than 0');
        
        new ComponentState('comp_123', 'session_456', ['data' => 'test'], 0);
    }

    public function testUpdateData(): void
    {
        $state = new ComponentState('comp_123', 'session_456', ['count' => 1], 1);
        $originalModified = $state->getLastModified();
        
        // Wait a tiny bit to ensure timestamp difference
        usleep(1000);
        
        $newData = ['count' => 2, 'name' => 'updated'];
        $state->updateData($newData);

        $this->assertEquals($newData, $state->getData());
        $this->assertEquals(2, $state->getVersion());
        $this->assertGreaterThan($originalModified, $state->getLastModified());
    }

    public function testToArray(): void
    {
        $componentId = 'comp_123';
        $sessionId = 'session_456';
        $data = ['count' => 5];
        $version = 3;

        $state = new ComponentState($componentId, $sessionId, $data, $version);
        $array = $state->toArray();

        $this->assertEquals($componentId, $array['componentId']);
        $this->assertEquals($sessionId, $array['sessionId']);
        $this->assertEquals($data, $array['data']);
        $this->assertEquals($version, $array['version']);
        $this->assertIsString($array['lastModified']);
    }

    public function testFromArray(): void
    {
        $data = [
            'componentId' => 'comp_123',
            'sessionId' => 'session_456',
            'data' => ['count' => 5],
            'version' => 3,
            'lastModified' => '2023-01-01 12:00:00.000000'
        ];

        $state = ComponentState::fromArray($data);

        $this->assertEquals($data['componentId'], $state->getComponentId());
        $this->assertEquals($data['sessionId'], $state->getSessionId());
        $this->assertEquals($data['data'], $state->getData());
        $this->assertEquals($data['version'], $state->getVersion());
        $this->assertInstanceOf(DateTime::class, $state->getLastModified());
    }

    public function testFromArrayWithMissingFields(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing required fields in state data');
        
        ComponentState::fromArray(['componentId' => 'comp_123']);
    }

    public function testFromArrayWithInvalidTimestamp(): void
    {
        $data = [
            'componentId' => 'comp_123',
            'sessionId' => 'session_456',
            'data' => ['count' => 5],
            'version' => 3,
            'lastModified' => 'invalid timestamp'
        ];

        $state = ComponentState::fromArray($data);
        
        // Should create a new DateTime if parsing fails
        $this->assertInstanceOf(DateTime::class, $state->getLastModified());
    }

    public function testDiff(): void
    {
        $state1 = new ComponentState('comp_123', 'session_456', ['a' => 1, 'b' => 2, 'c' => 3], 1);
        $state2 = new ComponentState('comp_123', 'session_456', ['a' => 1, 'b' => 20, 'd' => 4], 2);

        $diff = $state1->diff($state2);

        $expected = [
            'added' => ['d' => 4],
            'modified' => ['b' => ['old' => 2, 'new' => 20]],
            'removed' => ['c' => 3]
        ];

        $this->assertEquals($expected, $diff);
    }

    public function testDiffWithDifferentComponents(): void
    {
        $state1 = new ComponentState('comp_123', 'session_456', ['data' => 1], 1);
        $state2 = new ComponentState('comp_456', 'session_456', ['data' => 2], 1);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot diff states from different components');
        
        $state1->diff($state2);
    }

    public function testIsNewerThan(): void
    {
        $state1 = new ComponentState('comp_123', 'session_456', ['data' => 1], 1);
        $state2 = new ComponentState('comp_123', 'session_456', ['data' => 2], 2);
        $state3 = new ComponentState('comp_123', 'session_456', ['data' => 3], 1);

        $this->assertTrue($state2->isNewerThan($state1));
        $this->assertFalse($state1->isNewerThan($state2));
        $this->assertFalse($state1->isNewerThan($state3));
        $this->assertFalse($state3->isNewerThan($state1));
    }

    public function testIsNewerThanWithDifferentComponents(): void
    {
        $state1 = new ComponentState('comp_123', 'session_456', ['data' => 1], 1);
        $state2 = new ComponentState('comp_456', 'session_456', ['data' => 2], 2);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot compare states from different components');
        
        $state1->isNewerThan($state2);
    }

    public function testWithData(): void
    {
        $originalState = new ComponentState('comp_123', 'session_456', ['count' => 1], 2);
        $newData = ['count' => 5, 'name' => 'test'];
        
        $newState = $originalState->withData($newData);

        // Original state should be unchanged
        $this->assertEquals(['count' => 1], $originalState->getData());
        $this->assertEquals(2, $originalState->getVersion());

        // New state should have updated data and incremented version
        $this->assertEquals($newData, $newState->getData());
        $this->assertEquals(3, $newState->getVersion());
        $this->assertEquals($originalState->getComponentId(), $newState->getComponentId());
        $this->assertEquals($originalState->getSessionId(), $newState->getSessionId());
    }

    public function testGetDataProperty(): void
    {
        $data = ['count' => 5, 'name' => 'test', 'active' => true];
        $state = new ComponentState('comp_123', 'session_456', $data);

        $this->assertEquals(5, $state->getDataProperty('count'));
        $this->assertEquals('test', $state->getDataProperty('name'));
        $this->assertTrue($state->getDataProperty('active'));
        $this->assertNull($state->getDataProperty('nonexistent'));
        $this->assertEquals('default', $state->getDataProperty('nonexistent', 'default'));
    }

    public function testHasDataProperty(): void
    {
        $data = ['count' => 5, 'name' => null];
        $state = new ComponentState('comp_123', 'session_456', $data);

        $this->assertTrue($state->hasDataProperty('count'));
        $this->assertTrue($state->hasDataProperty('name')); // null values still exist
        $this->assertFalse($state->hasDataProperty('nonexistent'));
    }

    public function testGetDataSize(): void
    {
        $smallData = ['a' => 1];
        $largeData = ['a' => str_repeat('x', 1000), 'b' => range(1, 100)];

        $smallState = new ComponentState('comp_123', 'session_456', $smallData);
        $largeState = new ComponentState('comp_123', 'session_456', $largeData);

        $smallSize = $smallState->getDataSize();
        $largeSize = $largeState->getDataSize();

        $this->assertIsInt($smallSize);
        $this->assertIsInt($largeSize);
        $this->assertGreaterThan($smallSize, $largeSize);
        $this->assertGreaterThan(0, $smallSize);
    }

    public function testRoundTripSerialization(): void
    {
        $originalState = new ComponentState(
            'comp_123',
            'session_456',
            ['count' => 5, 'name' => 'test', 'items' => [1, 2, 3]],
            3
        );

        $array = $originalState->toArray();
        $restoredState = ComponentState::fromArray($array);

        $this->assertEquals($originalState->getComponentId(), $restoredState->getComponentId());
        $this->assertEquals($originalState->getSessionId(), $restoredState->getSessionId());
        $this->assertEquals($originalState->getData(), $restoredState->getData());
        $this->assertEquals($originalState->getVersion(), $restoredState->getVersion());
    }
}