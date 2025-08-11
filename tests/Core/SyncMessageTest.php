<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\SyncMessage;
use InvalidArgumentException;

class SyncMessageTest extends TestCase
{
    public function testConstructor(): void
    {
        $type = 'test_message';
        $payload = ['data' => 'test', 'count' => 5];
        
        $message = new SyncMessage($type, $payload);
        
        $this->assertEquals($type, $message->getType());
        $this->assertEquals($payload, $message->getPayload());
        $this->assertIsInt($message->getTimestamp());
        $this->assertGreaterThan(0, $message->getTimestamp());
    }

    public function testConstructorWithEmptyType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Message type cannot be empty');
        
        new SyncMessage('', ['data' => 'test']);
    }

    public function testConstructorWithEmptyPayload(): void
    {
        $message = new SyncMessage('test_type');
        
        $this->assertEquals('test_type', $message->getType());
        $this->assertEquals([], $message->getPayload());
    }

    public function testGetPayloadProperty(): void
    {
        $payload = ['name' => 'test', 'count' => 5, 'active' => true];
        $message = new SyncMessage('test', $payload);
        
        $this->assertEquals('test', $message->getPayloadProperty('name'));
        $this->assertEquals(5, $message->getPayloadProperty('count'));
        $this->assertTrue($message->getPayloadProperty('active'));
        $this->assertNull($message->getPayloadProperty('nonexistent'));
        $this->assertEquals('default', $message->getPayloadProperty('nonexistent', 'default'));
    }

    public function testSetPayloadProperty(): void
    {
        $message = new SyncMessage('test', ['existing' => 'value']);
        
        $message->setPayloadProperty('new_key', 'new_value');
        $message->setPayloadProperty('existing', 'updated_value');
        
        $this->assertEquals('new_value', $message->getPayloadProperty('new_key'));
        $this->assertEquals('updated_value', $message->getPayloadProperty('existing'));
    }

    public function testHasPayloadProperty(): void
    {
        $message = new SyncMessage('test', ['existing' => 'value', 'null_value' => null]);
        
        $this->assertTrue($message->hasPayloadProperty('existing'));
        $this->assertTrue($message->hasPayloadProperty('null_value'));
        $this->assertFalse($message->hasPayloadProperty('nonexistent'));
    }

    public function testToJson(): void
    {
        $type = 'test_message';
        $payload = ['data' => 'test', 'count' => 5];
        $message = new SyncMessage($type, $payload);
        
        $json = $message->toJson();
        $this->assertIsString($json);
        
        $decoded = json_decode($json, true);
        $this->assertEquals($type, $decoded['type']);
        $this->assertEquals($payload, $decoded['payload']);
        $this->assertEquals($message->getTimestamp(), $decoded['timestamp']);
    }

    public function testFromJson(): void
    {
        $originalMessage = new SyncMessage('test_type', ['data' => 'test']);
        $json = $originalMessage->toJson();
        
        $restoredMessage = SyncMessage::fromJson($json);
        
        $this->assertEquals($originalMessage->getType(), $restoredMessage->getType());
        $this->assertEquals($originalMessage->getPayload(), $restoredMessage->getPayload());
        $this->assertEquals($originalMessage->getTimestamp(), $restoredMessage->getTimestamp());
    }

    public function testFromJsonWithInvalidJson(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid JSON message');
        
        SyncMessage::fromJson('invalid json');
    }

    public function testFromJsonWithMissingType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid message format: missing type');
        
        SyncMessage::fromJson('{"payload": {"data": "test"}}');
    }

    public function testFromJsonWithMinimalData(): void
    {
        $json = '{"type": "test_type"}';
        $message = SyncMessage::fromJson($json);
        
        $this->assertEquals('test_type', $message->getType());
        $this->assertEquals([], $message->getPayload());
        $this->assertIsInt($message->getTimestamp());
    }

    public function testToArray(): void
    {
        $type = 'test_message';
        $payload = ['data' => 'test'];
        $message = new SyncMessage($type, $payload);
        
        $array = $message->toArray();
        
        $this->assertEquals($type, $array['type']);
        $this->assertEquals($payload, $array['payload']);
        $this->assertEquals($message->getTimestamp(), $array['timestamp']);
    }

    public function testFromArray(): void
    {
        $data = [
            'type' => 'test_type',
            'payload' => ['data' => 'test'],
            'timestamp' => 1234567890
        ];
        
        $message = SyncMessage::fromArray($data);
        
        $this->assertEquals($data['type'], $message->getType());
        $this->assertEquals($data['payload'], $message->getPayload());
        $this->assertEquals($data['timestamp'], $message->getTimestamp());
    }

    public function testFromArrayWithMissingType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid message format: missing type');
        
        SyncMessage::fromArray(['payload' => ['data' => 'test']]);
    }

    public function testIsType(): void
    {
        $message = new SyncMessage('test_type', []);
        
        $this->assertTrue($message->isType('test_type'));
        $this->assertFalse($message->isType('other_type'));
    }

    public function testCreateResponse(): void
    {
        $originalMessage = new SyncMessage('request', ['data' => 'test']);
        $responsePayload = ['result' => 'success'];
        
        $response = $originalMessage->createResponse('response', $responsePayload);
        
        $this->assertEquals('response', $response->getType());
        $this->assertEquals('success', $response->getPayloadProperty('result'));
        $this->assertEquals('request', $response->getPayloadProperty('in_response_to'));
        $this->assertEquals($originalMessage->getTimestamp(), $response->getPayloadProperty('original_timestamp'));
    }

    public function testGetSize(): void
    {
        $smallMessage = new SyncMessage('test', ['data' => 'x']);
        $largeMessage = new SyncMessage('test', ['data' => str_repeat('x', 1000)]);
        
        $smallSize = $smallMessage->getSize();
        $largeSize = $largeMessage->getSize();
        
        $this->assertIsInt($smallSize);
        $this->assertIsInt($largeSize);
        $this->assertGreaterThan($smallSize, $largeSize);
        $this->assertGreaterThan(0, $smallSize);
    }

    public function testWithPayload(): void
    {
        $originalMessage = new SyncMessage('test', ['old' => 'data']);
        $newPayload = ['new' => 'data'];
        
        $newMessage = $originalMessage->withPayload($newPayload);
        
        // Original message should be unchanged
        $this->assertEquals(['old' => 'data'], $originalMessage->getPayload());
        
        // New message should have new payload but same type and timestamp
        $this->assertEquals($newPayload, $newMessage->getPayload());
        $this->assertEquals($originalMessage->getType(), $newMessage->getType());
        $this->assertEquals($originalMessage->getTimestamp(), $newMessage->getTimestamp());
    }

    public function testWithAdditionalPayload(): void
    {
        $originalMessage = new SyncMessage('test', ['existing' => 'data']);
        $additionalPayload = ['new' => 'data', 'existing' => 'updated'];
        
        $newMessage = $originalMessage->withAdditionalPayload($additionalPayload);
        
        // Original message should be unchanged
        $this->assertEquals(['existing' => 'data'], $originalMessage->getPayload());
        
        // New message should have merged payload
        $expectedPayload = ['existing' => 'updated', 'new' => 'data'];
        $this->assertEquals($expectedPayload, $newMessage->getPayload());
    }

    public function testRoundTripSerialization(): void
    {
        $originalMessage = new SyncMessage('complex_message', [
            'string' => 'test',
            'number' => 42,
            'boolean' => true,
            'array' => [1, 2, 3],
            'nested' => ['key' => 'value']
        ]);
        
        // JSON round trip
        $json = $originalMessage->toJson();
        $fromJson = SyncMessage::fromJson($json);
        
        $this->assertEquals($originalMessage->getType(), $fromJson->getType());
        $this->assertEquals($originalMessage->getPayload(), $fromJson->getPayload());
        $this->assertEquals($originalMessage->getTimestamp(), $fromJson->getTimestamp());
        
        // Array round trip
        $array = $originalMessage->toArray();
        $fromArray = SyncMessage::fromArray($array);
        
        $this->assertEquals($originalMessage->getType(), $fromArray->getType());
        $this->assertEquals($originalMessage->getPayload(), $fromArray->getPayload());
        $this->assertEquals($originalMessage->getTimestamp(), $fromArray->getTimestamp());
    }

    public function testJsonEncodingError(): void
    {
        // Create a message with non-encodable data (resource)
        $message = new SyncMessage('test', []);
        $message->setPayloadProperty('resource', fopen('php://memory', 'r'));
        
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Failed to encode message to JSON');
        
        $message->toJson();
    }
}