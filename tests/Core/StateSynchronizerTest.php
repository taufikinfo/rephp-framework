<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\StateSynchronizer;
use Rephp\Core\StateManager;
use Rephp\Core\MockClientConnection;
use Rephp\Core\SyncMessage;
use InvalidArgumentException;

class StateSynchronizerTest extends TestCase
{
    private StateSynchronizer $synchronizer;
    private StateManager $stateManager;

    protected function setUp(): void
    {
        $this->stateManager = new StateManager();
        $this->synchronizer = new StateSynchronizer($this->stateManager);
    }

    public function testRegisterClient(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        $this->assertTrue($this->synchronizer->isClientConnected($sessionId, $clientId));
        $this->assertEquals([$clientId], $this->synchronizer->getConnectedClients($sessionId));
    }

    public function testRegisterClientWithEmptySessionId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Session ID and Client ID cannot be empty');

        $connection = new MockClientConnection('client_123', 'session_456');
        $this->synchronizer->registerClient('', 'client_123', $connection);
    }

    public function testRegisterClientWithEmptyClientId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Session ID and Client ID cannot be empty');

        $connection = new MockClientConnection('client_123', 'session_456');
        $this->synchronizer->registerClient('session_456', '', $connection);
    }

    public function testUnregisterClient(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);
        $this->assertTrue($this->synchronizer->isClientConnected($sessionId, $clientId));

        $this->synchronizer->unregisterClient($sessionId, $clientId);
        $this->assertFalse($this->synchronizer->isClientConnected($sessionId, $clientId));
        $this->assertEquals([], $this->synchronizer->getConnectedClients($sessionId));
    }

    public function testHandleStateChange(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $componentId = 'component_789';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        // Set up state so the component can be found
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);
        $this->synchronizer->updateComponentMapping($componentId, $sessionId);

        // Clear any messages from initial state setting
        $connection->clearSentMessages();

        // Trigger state change
        $oldState = ['count' => 1];
        $newState = ['count' => 2];
        $diff = ['modified' => ['count' => ['old' => 1, 'new' => 2]]];

        $this->synchronizer->handleStateChange($componentId, $oldState, $newState, $diff);

        // Check that message was sent
        $this->assertEquals(1, $connection->getSentMessageCount());
        
        $sentMessage = $connection->getLastSentMessage();
        $this->assertNotNull($sentMessage);
        
        $message = SyncMessage::fromJson($sentMessage);
        $this->assertEquals('state_update', $message->getType());
        $this->assertEquals($componentId, $message->getPayloadProperty('componentId'));
        $this->assertEquals($oldState, $message->getPayloadProperty('oldState'));
        $this->assertEquals($newState, $message->getPayloadProperty('newState'));
        $this->assertEquals($diff, $message->getPayloadProperty('diff'));
    }

    public function testBroadcastToSession(): void
    {
        $sessionId = 'session_123';
        $client1Id = 'client_1';
        $client2Id = 'client_2';
        $connection1 = new MockClientConnection($client1Id, $sessionId);
        $connection2 = new MockClientConnection($client2Id, $sessionId);

        $this->synchronizer->registerClient($sessionId, $client1Id, $connection1);
        $this->synchronizer->registerClient($sessionId, $client2Id, $connection2);

        $message = new SyncMessage('test_broadcast', ['data' => 'test']);
        $this->synchronizer->broadcastToSession($sessionId, $message);

        $this->assertEquals(1, $connection1->getSentMessageCount());
        $this->assertEquals(1, $connection2->getSentMessageCount());
        $this->assertEquals($message->toJson(), $connection1->getLastSentMessage());
        $this->assertEquals($message->toJson(), $connection2->getLastSentMessage());
    }

    public function testSendToOfflineClient(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';

        // Don't register the client (simulate offline)
        $message = new SyncMessage('test_message', ['data' => 'test']);
        $this->synchronizer->sendToClient($sessionId, $clientId, $message);

        // Message should be queued
        $stats = $this->synchronizer->getStats();
        $this->assertEquals(1, $stats['total_queued_messages']);
    }

    public function testDeliverQueuedMessages(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);

        // Send message to offline client (gets queued)
        $message1 = new SyncMessage('test_message_1', ['data' => 'test1']);
        $message2 = new SyncMessage('test_message_2', ['data' => 'test2']);
        
        $this->synchronizer->sendToClient($sessionId, $clientId, $message1);
        $this->synchronizer->sendToClient($sessionId, $clientId, $message2);

        // Register client (should deliver queued messages)
        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        $this->assertEquals(2, $connection->getSentMessageCount());
        $sentMessages = $connection->getSentMessages();
        $this->assertEquals($message1->toJson(), $sentMessages[0]['message']);
        $this->assertEquals($message2->toJson(), $sentMessages[1]['message']);
    }

    public function testConnectionFailureHandling(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);
        $connection->setShouldFailSend(true);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        $message = new SyncMessage('test_message', ['data' => 'test']);
        $this->synchronizer->sendToClient($sessionId, $clientId, $message);

        // Message should be queued due to send failure
        $stats = $this->synchronizer->getStats();
        $this->assertEquals(1, $stats['total_queued_messages']);
    }

    public function testDisconnectedClientHandling(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);
        $connection->forceDisconnect();

        $message = new SyncMessage('test_message', ['data' => 'test']);
        $this->synchronizer->sendToClient($sessionId, $clientId, $message);

        // Client should be unregistered and message queued
        $this->assertFalse($this->synchronizer->isClientConnected($sessionId, $clientId));
        
        $stats = $this->synchronizer->getStats();
        $this->assertEquals(1, $stats['total_queued_messages']);
    }

    public function testGetStats(): void
    {
        $session1 = 'session_1';
        $session2 = 'session_2';
        $client1 = new MockClientConnection('client_1', $session1);
        $client2 = new MockClientConnection('client_2', $session1);
        $client3 = new MockClientConnection('client_3', $session2);

        $this->synchronizer->registerClient($session1, 'client_1', $client1);
        $this->synchronizer->registerClient($session1, 'client_2', $client2);
        $this->synchronizer->registerClient($session2, 'client_3', $client3);

        // Queue some messages
        $message = new SyncMessage('test', ['data' => 'test']);
        $this->synchronizer->queueMessage($session1, 'offline_client', $message);
        $this->synchronizer->queueMessage($session2, 'offline_client', $message);

        $stats = $this->synchronizer->getStats();

        $this->assertEquals(2, $stats['total_sessions']);
        $this->assertEquals(3, $stats['total_clients']);
        $this->assertEquals(2, $stats['total_queued_messages']);
        $this->assertEquals(2, $stats['session_stats'][$session1]['connected_clients']);
        $this->assertEquals(1, $stats['session_stats'][$session1]['queued_messages']);
        $this->assertEquals(1, $stats['session_stats'][$session2]['connected_clients']);
        $this->assertEquals(1, $stats['session_stats'][$session2]['queued_messages']);
    }

    public function testClearSession(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);
        $this->synchronizer->queueMessage($sessionId, 'offline_client', new SyncMessage('test', []));

        $this->synchronizer->clearSession($sessionId);

        $this->assertEquals([], $this->synchronizer->getConnectedClients($sessionId));
        $stats = $this->synchronizer->getStats();
        $this->assertEquals(0, $stats['total_sessions']);
        $this->assertEquals(0, $stats['total_queued_messages']);
    }

    public function testProcessClientMessage(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);
        $handlerCalled = false;
        $receivedData = null;

        // Register custom handler
        $this->synchronizer->registerMessageHandler('custom_message', function ($sId, $cId, $message) use (&$handlerCalled, &$receivedData) {
            $handlerCalled = true;
            $receivedData = [$sId, $cId, $message->getType(), $message->getPayload()];
        });

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        $message = new SyncMessage('custom_message', ['data' => 'test']);
        $this->synchronizer->processClientMessage($sessionId, $clientId, $message->toJson());

        $this->assertTrue($handlerCalled);
        $this->assertEquals([$sessionId, $clientId, 'custom_message', ['data' => 'test']], $receivedData);
    }

    public function testProcessInvalidClientMessage(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';

        // This should not throw an exception, just log an error
        $this->synchronizer->processClientMessage($sessionId, $clientId, 'invalid json');
        
        // Test passes if no exception is thrown
        $this->assertTrue(true);
    }

    public function testRequestFullSync(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $componentId = 'component_789';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        // Set up some state
        $this->stateManager->setState($sessionId, $componentId, ['count' => 5, 'name' => 'test']);

        // Clear messages from state setting
        $connection->clearSentMessages();

        $this->synchronizer->requestFullSync($sessionId, $clientId);

        $this->assertEquals(1, $connection->getSentMessageCount());
        
        $sentMessage = $connection->getLastSentMessage();
        $message = SyncMessage::fromJson($sentMessage);
        
        $this->assertEquals('full_sync', $message->getType());
        $sessionState = $message->getPayloadProperty('sessionState');
        $this->assertEquals(['count' => 5, 'name' => 'test'], $sessionState[$componentId]);
    }

    public function testDefaultPingHandler(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        $pingMessage = new SyncMessage('ping', []);
        $this->synchronizer->processClientMessage($sessionId, $clientId, $pingMessage->toJson());

        $this->assertEquals(1, $connection->getSentMessageCount());
        
        $sentMessage = $connection->getLastSentMessage();
        $message = SyncMessage::fromJson($sentMessage);
        
        $this->assertEquals('pong', $message->getType());
        $this->assertIsInt($message->getPayloadProperty('timestamp'));
    }

    public function testDefaultRequestSyncHandler(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $componentId = 'component_789';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        // Set up some state
        $this->stateManager->setState($sessionId, $componentId, ['data' => 'test']);

        // Clear messages from state setting
        $connection->clearSentMessages();

        $requestMessage = new SyncMessage('request_sync', []);
        $this->synchronizer->processClientMessage($sessionId, $clientId, $requestMessage->toJson());

        $this->assertEquals(1, $connection->getSentMessageCount());
        
        $sentMessage = $connection->getLastSentMessage();
        $message = SyncMessage::fromJson($sentMessage);
        
        $this->assertEquals('full_sync', $message->getType());
    }

    public function testQueueSizeLimit(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';

        // Queue more than the limit (100 messages)
        for ($i = 0; $i < 105; $i++) {
            $message = new SyncMessage('test', ['index' => $i]);
            $this->synchronizer->queueMessage($sessionId, $clientId, $message);
        }

        $stats = $this->synchronizer->getStats();
        
        // Should be limited to 100 messages
        $this->assertEquals(100, $stats['total_queued_messages']);
    }

    public function testIntegrationWithStateManager(): void
    {
        $sessionId = 'session_123';
        $clientId = 'client_456';
        $componentId = 'component_789';
        $connection = new MockClientConnection($clientId, $sessionId);

        $this->synchronizer->registerClient($sessionId, $clientId, $connection);

        // Setting state should automatically trigger synchronization
        $this->stateManager->setState($sessionId, $componentId, ['count' => 1]);
        $this->stateManager->setState($sessionId, $componentId, ['count' => 2]);

        // Should have received 2 state update messages
        $this->assertEquals(2, $connection->getSentMessageCount());
        
        $messages = $connection->getSentMessages();
        foreach ($messages as $messageData) {
            $message = SyncMessage::fromJson($messageData['message']);
            $this->assertEquals('state_update', $message->getType());
            $this->assertEquals($componentId, $message->getPayloadProperty('componentId'));
        }
    }
}