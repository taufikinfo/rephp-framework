<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\StateManager;
use Rephp\Core\ComponentState;
use InvalidArgumentException;

class StateManagerTest extends TestCase
{
    private StateManager $stateManager;

    protected function setUp(): void
    {
        $this->stateManager = new StateManager();
    }

    public function testSetAndGetState(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';
        $state = ['count' => 5, 'name' => 'test'];

        $this->stateManager->setState($sessionId, $componentId, $state);
        $retrievedState = $this->stateManager->getState($sessionId, $componentId);

        $this->assertEquals($state, $retrievedState);
    }

    public function testGetStateForNonExistentComponent(): void
    {
        $state = $this->stateManager->getState('nonexistent_session', 'nonexistent_component');
        $this->assertEquals([], $state);
    }

    public function testSetStateWithEmptySessionId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Session ID and Component ID cannot be empty');
        
        $this->stateManager->setState('', 'component_123', ['data' => 'test']);
    }

    public function testSetStateWithEmptyComponentId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Session ID and Component ID cannot be empty');
        
        $this->stateManager->setState('session_123', '', ['data' => 'test']);
    }

    public function testHasState(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';

        $this->assertFalse($this->stateManager->hasState($sessionId, $componentId));

        $this->stateManager->setState($sessionId, $componentId, ['test' => 'data']);

        $this->assertTrue($this->stateManager->hasState($sessionId, $componentId));
    }

    public function testGetSessionState(): void
    {
        $sessionId = 'session_123';
        $component1Id = 'component_1';
        $component2Id = 'component_2';
        
        $state1 = ['count' => 1];
        $state2 = ['count' => 2];

        $this->stateManager->setState($sessionId, $component1Id, $state1);
        $this->stateManager->setState($sessionId, $component2Id, $state2);

        $sessionState = $this->stateManager->getSessionState($sessionId);

        $this->assertEquals([
            $component1Id => $state1,
            $component2Id => $state2
        ], $sessionState);
    }

    public function testGetSessionStateForNonExistentSession(): void
    {
        $sessionState = $this->stateManager->getSessionState('nonexistent_session');
        $this->assertEquals([], $sessionState);
    }

    public function testClearSessionState(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';

        $this->stateManager->setState($sessionId, $componentId, ['test' => 'data']);
        $this->assertTrue($this->stateManager->hasState($sessionId, $componentId));

        $this->stateManager->clearSessionState($sessionId);
        $this->assertFalse($this->stateManager->hasState($sessionId, $componentId));
        $this->assertEquals([], $this->stateManager->getSessionState($sessionId));
    }

    public function testDiffState(): void
    {
        $oldState = ['a' => 1, 'b' => 2, 'c' => 3];
        $newState = ['a' => 1, 'b' => 20, 'd' => 4];

        $diff = $this->stateManager->diffState($oldState, $newState);

        $expected = [
            'added' => ['d' => 4],
            'modified' => ['b' => ['old' => 2, 'new' => 20]],
            'removed' => ['c' => 3]
        ];

        $this->assertEquals($expected, $diff);
    }

    public function testDiffStateWithNoChanges(): void
    {
        $state = ['a' => 1, 'b' => 2];
        $diff = $this->stateManager->diffState($state, $state);

        $expected = [
            'added' => [],
            'modified' => [],
            'removed' => []
        ];

        $this->assertEquals($expected, $diff);
    }

    public function testDiffStateWithEmptyStates(): void
    {
        $diff = $this->stateManager->diffState([], []);

        $expected = [
            'added' => [],
            'modified' => [],
            'removed' => []
        ];

        $this->assertEquals($expected, $diff);
    }

    public function testStateVersionTracking(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';

        // Initial state should have version 1
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);
        $this->assertEquals(1, $this->stateManager->getStateVersion($sessionId, $componentId));

        // Update should increment version
        $this->stateManager->setState($sessionId, $componentId, ['count' => 2]);
        $this->assertEquals(2, $this->stateManager->getStateVersion($sessionId, $componentId));

        // Another update should increment again
        $this->stateManager->setState($sessionId, $componentId, ['count' => 3]);
        $this->assertEquals(3, $this->stateManager->getStateVersion($sessionId, $componentId));
    }

    public function testGetStateVersionForNonExistentComponent(): void
    {
        $version = $this->stateManager->getStateVersion('nonexistent_session', 'nonexistent_component');
        $this->assertEquals(0, $version);
    }

    public function testSubscribeToChanges(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';
        $callbackCalled = false;
        $receivedData = null;

        $callback = function ($compId, $oldState, $newState, $diff) use (&$callbackCalled, &$receivedData) {
            $callbackCalled = true;
            $receivedData = [
                'componentId' => $compId,
                'oldState' => $oldState,
                'newState' => $newState,
                'diff' => $diff
            ];
        };

        $this->stateManager->subscribeToChanges($sessionId, $callback);

        // Set initial state
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);

        $this->assertTrue($callbackCalled);
        $this->assertEquals($componentId, $receivedData['componentId']);
        $this->assertEquals([], $receivedData['oldState']);
        $this->assertEquals(['count' => 1], $receivedData['newState']);
    }

    public function testSubscribeToChangesWithEmptySessionId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Session ID cannot be empty');
        
        $this->stateManager->subscribeToChanges('', function () {});
    }

    public function testSubscribeToChangesNotCalledForNoChanges(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';
        $callbackCallCount = 0;

        $callback = function () use (&$callbackCallCount) {
            $callbackCallCount++;
        };

        $this->stateManager->subscribeToChanges($sessionId, $callback);

        // Set initial state
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);
        $this->assertEquals(1, $callbackCallCount);

        // Set same state again - should not trigger callback
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);
        $this->assertEquals(1, $callbackCallCount);
    }

    public function testMultipleSubscribers(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';
        $callback1Called = false;
        $callback2Called = false;

        $callback1 = function () use (&$callback1Called) {
            $callback1Called = true;
        };

        $callback2 = function () use (&$callback2Called) {
            $callback2Called = true;
        };

        $this->stateManager->subscribeToChanges($sessionId, $callback1);
        $this->stateManager->subscribeToChanges($sessionId, $callback2);

        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);

        $this->assertTrue($callback1Called);
        $this->assertTrue($callback2Called);
    }

    public function testSerializeAndDeserializeSessionState(): void
    {
        $sessionId = 'session_123';
        $component1Id = 'component_1';
        $component2Id = 'component_2';
        
        $state1 = ['count' => 1, 'name' => 'test1'];
        $state2 = ['count' => 2, 'name' => 'test2'];

        $this->stateManager->setState($sessionId, $component1Id, $state1);
        $this->stateManager->setState($sessionId, $component2Id, $state2);

        // Serialize
        $serialized = $this->stateManager->serializeSessionState($sessionId);
        $this->assertIsString($serialized);

        // Clear state
        $this->stateManager->clearSessionState($sessionId);
        $this->assertEquals([], $this->stateManager->getSessionState($sessionId));

        // Deserialize
        $this->stateManager->deserializeSessionState($sessionId, $serialized);

        // Verify state is restored
        $this->assertEquals($state1, $this->stateManager->getState($sessionId, $component1Id));
        $this->assertEquals($state2, $this->stateManager->getState($sessionId, $component2Id));
    }

    public function testSerializeNonExistentSession(): void
    {
        $serialized = $this->stateManager->serializeSessionState('nonexistent_session');
        $this->assertEquals('[]', $serialized);
    }

    public function testDeserializeInvalidData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid serialized state data');
        
        $this->stateManager->deserializeSessionState('session_123', 'invalid json');
    }

    public function testGetStats(): void
    {
        $session1 = 'session_1';
        $session2 = 'session_2';

        // Add some state
        $this->stateManager->setState($session1, 'comp_1', ['data' => 1]);
        $this->stateManager->setState($session1, 'comp_2', ['data' => 2]);
        $this->stateManager->setState($session2, 'comp_3', ['data' => 3]);

        // Add subscribers
        $this->stateManager->subscribeToChanges($session1, function () {});
        $this->stateManager->subscribeToChanges($session1, function () {});
        $this->stateManager->subscribeToChanges($session2, function () {});

        $stats = $this->stateManager->getStats();

        $this->assertEquals(2, $stats['total_sessions']);
        $this->assertEquals(3, $stats['total_components']);
        $this->assertEquals(2, $stats['session_stats'][$session1]['components']);
        $this->assertEquals(2, $stats['session_stats'][$session1]['subscribers']);
        $this->assertEquals(1, $stats['session_stats'][$session2]['components']);
        $this->assertEquals(1, $stats['session_stats'][$session2]['subscribers']);
    }

    public function testGetSessionComponentStates(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';
        $state = ['count' => 5];

        $this->stateManager->setState($sessionId, $componentId, $state);
        $componentStates = $this->stateManager->getSessionComponentStates($sessionId);

        $this->assertCount(1, $componentStates);
        $this->assertInstanceOf(ComponentState::class, $componentStates[$componentId]);
        $this->assertEquals($state, $componentStates[$componentId]->getData());
    }

    public function testCallbackErrorHandling(): void
    {
        $sessionId = 'session_123';
        $componentId = 'component_456';
        $goodCallbackCalled = false;

        // Add a callback that throws an exception
        $badCallback = function () {
            throw new \Exception('Test exception');
        };

        // Add a good callback
        $goodCallback = function () use (&$goodCallbackCalled) {
            $goodCallbackCalled = true;
        };

        $this->stateManager->subscribeToChanges($sessionId, $badCallback);
        $this->stateManager->subscribeToChanges($sessionId, $goodCallback);

        // This should not throw an exception, and the good callback should still be called
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);

        $this->assertTrue($goodCallbackCalled);
    }
}