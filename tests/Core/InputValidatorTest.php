<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Core\InputValidator;
use Rephp\Services\SecurityService;
use Rephp\Core\Exception\SecurityException;

class InputValidatorTest extends TestCase
{
    private InputValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new InputValidator();
    }

    public function testValidateComponentProperties(): void
    {
        // Add validation rules
        $this->validator->addPropertyRules('TestComponent', 'name', [
            'required' => true,
            'type' => 'string',
            'max_length' => 50
        ]);

        $this->validator->addPropertyRules('TestComponent', 'age', [
            'type' => 'int',
            'min' => 0,
            'max' => 120
        ]);

        // Valid properties
        $properties = [
            'name' => 'John Doe',
            'age' => 30
        ];

        $result = $this->validator->validateComponentProperties('TestComponent', $properties);
        $this->assertArrayHasKey('name', $result);
        $this->assertArrayHasKey('age', $result);
    }

    public function testValidateComponentPropertiesMissingRequired(): void
    {
        // Add validation rules
        $this->validator->addPropertyRules('TestComponent', 'name', [
            'required' => true,
            'type' => 'string',
            'max_length' => 50
        ]);

        // Invalid property - missing required
        $this->expectException(SecurityException::class);
        $this->validator->validateComponentProperties('TestComponent', ['age' => 30]);
    }

    public function testValidateEventData(): void
    {
        $eventData = [
            'target' => 'button1',
            'value' => 'Click me',
            'nested' => [
                'key' => 'value'
            ]
        ];

        $result = $this->validator->validateEventData($eventData);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('target', $result);
        $this->assertArrayHasKey('nested', $result);
    }

    public function testValidateEventDataWithSqlInjection(): void
    {
        $eventData = [
            'malicious' => "'; DROP TABLE users; --"
        ];

        $this->expectException(SecurityException::class);
        $this->expectExceptionMessage('Potential SQL injection detected');
        $this->validator->validateEventData($eventData);
    }

    public function testValidateUserInput(): void
    {
        // Valid email
        $email = $this->validator->validateUserInput('test@example.com', 'email');
        $this->assertEquals('test@example.com', $email);

        // Invalid email
        $this->expectException(SecurityException::class);
        $this->validator->validateUserInput('invalid-email', 'email');
    }

    public function testValidateUserInputInteger(): void
    {
        // Valid integer
        $result = $this->validator->validateUserInput('42', 'integer', ['min' => 0, 'max' => 100]);
        $this->assertEquals(42, $result);
        $this->assertIsInt($result);

        // Invalid integer - out of range
        $this->expectException(SecurityException::class);
        $this->validator->validateUserInput('150', 'integer', ['min' => 0, 'max' => 100]);
    }

    public function testValidateUserInputString(): void
    {
        // Valid string
        $result = $this->validator->validateUserInput('Hello World', 'string', ['min_length' => 5, 'max_length' => 20]);
        $this->assertEquals('Hello World', $result);

        // Invalid string - too short
        $this->expectException(SecurityException::class);
        $this->validator->validateUserInput('Hi', 'string', ['min_length' => 5]);
    }

    public function testValidateUserInputHtml(): void
    {
        $html = '<p>Safe content</p><script>alert("xss")</script><b>Bold text</b>';
        $result = $this->validator->validateUserInput($html, 'html');
        
        // The HTML should be sanitized, so script tags should be removed
        // but allowed tags like <p> and <b> should remain
        $this->assertStringContainsString('<p>Safe content</p>', $result);
        $this->assertStringContainsString('<b>Bold text</b>', $result);
        $this->assertStringNotContainsString('<script>', $result);
        // The script content might remain as text, but the script tag should be gone
    }

    public function testValidateUserInputPassword(): void
    {
        // Valid password
        $password = 'SecurePassword123!';
        $result = $this->validator->validateUserInput($password, 'password', ['min_length' => 8]);
        $this->assertEquals($password, $result); // Should not be sanitized

        // Invalid password - too short
        $this->expectException(SecurityException::class);
        $this->validator->validateUserInput('123', 'password', ['min_length' => 8]);
    }

    public function testValidateComponentPropertiesWithCustomRules(): void
    {
        // Add custom validation rules
        $this->validator->addPropertyRules('TestComponent', 'username', [
            'required' => true,
            'alphanumeric' => true,
            'min_length' => 3,
            'max_length' => 20
        ]);

        // Valid username
        $properties = ['username' => 'john123'];
        $result = $this->validator->validateComponentProperties('TestComponent', $properties);
        $this->assertEquals('john123', $result['username']);

        // Invalid username - contains special characters
        $this->expectException(SecurityException::class);
        $this->validator->validateComponentProperties('TestComponent', ['username' => 'john@123']);
    }

    public function testValidateComponentPropertiesWithSqlSafeRule(): void
    {
        $this->validator->addPropertyRules('TestComponent', 'comment', [
            'sql_safe' => true
        ]);

        // Safe comment
        $properties = ['comment' => 'This is a safe comment'];
        $result = $this->validator->validateComponentProperties('TestComponent', $properties);
        $this->assertArrayHasKey('comment', $result);

        // Unsafe comment with SQL injection
        $this->expectException(SecurityException::class);
        $this->validator->validateComponentProperties('TestComponent', [
            'comment' => "'; DROP TABLE comments; --"
        ]);
    }

    public function testValidateComponentPropertiesWithNoHtmlRule(): void
    {
        $this->validator->addPropertyRules('TestComponent', 'plainText', [
            'no_html' => true
        ]);

        // Plain text
        $properties = ['plainText' => 'Just plain text'];
        $result = $this->validator->validateComponentProperties('TestComponent', $properties);
        $this->assertArrayHasKey('plainText', $result);
    }

    public function testValidateComponentPropertiesWithNoHtmlRuleThrowsException(): void
    {
        $this->validator->addPropertyRules('TestComponent', 'plainText', [
            'no_html' => true
        ]);

        // Text with HTML
        $this->expectException(SecurityException::class);
        $this->validator->validateComponentProperties('TestComponent', [
            'plainText' => 'Text with <b>HTML</b>'
        ]);
    }

    public function testValidateComponentPropertiesWithNoSpecialCharsRule(): void
    {
        $this->validator->addPropertyRules('TestComponent', 'simpleName', [
            'no_special_chars' => true
        ]);

        // Simple name
        $properties = ['simpleName' => 'John Doe 123'];
        $result = $this->validator->validateComponentProperties('TestComponent', $properties);
        $this->assertArrayHasKey('simpleName', $result);

        // Name with special characters
        $this->expectException(SecurityException::class);
        $this->validator->validateComponentProperties('TestComponent', [
            'simpleName' => 'John@Doe!'
        ]);
    }

    public function testSanitizeOutput(): void
    {
        // String output
        $output = '<p>Safe content</p><script>alert("xss")</script>';
        $result = $this->validator->sanitizeOutput($output);
        $this->assertStringContainsString('Safe content', $result);
        $this->assertStringNotContainsString('<script>', $result);

        // Array output
        $arrayOutput = [
            'title' => '<h1>Title</h1>',
            'content' => '<p>Content</p><script>alert("xss")</script>'
        ];
        $result = $this->validator->sanitizeOutput($arrayOutput);
        $this->assertIsArray($result);
        $this->assertStringContainsString('Title', $result['title']);
        $this->assertStringNotContainsString('<script>', $result['content']);
    }

    public function testGetAndRemoveComponentRules(): void
    {
        // Add rules
        $rules = ['required' => true, 'type' => 'string'];
        $this->validator->addPropertyRules('TestComponent', 'name', $rules);

        // Get rules
        $componentRules = $this->validator->getComponentRules('TestComponent');
        $this->assertArrayHasKey('name', $componentRules);
        $this->assertEquals($rules, $componentRules['name']);

        // Remove rules
        $this->validator->removeComponentRules('TestComponent');
        $componentRules = $this->validator->getComponentRules('TestComponent');
        $this->assertEmpty($componentRules);
    }

    public function testValidateComponentState(): void
    {
        $this->validator->addPropertyRules('TestComponent', 'status', [
            'required' => true,
            'type' => 'string'
        ]);

        $state = ['status' => 'active'];
        $result = $this->validator->validateComponentState('TestComponent', $state);
        $this->assertArrayHasKey('status', $result);
        $this->assertEquals('active', $result['status']);
    }

    public function testValidateFileUpload(): void
    {
        $fileData = [
            'name' => 'test.jpg',
            'type' => 'image/jpeg',
            'size' => 1024,
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK
        ];

        // Create a temporary file for testing
        file_put_contents($fileData['tmp_name'], 'fake image content');

        // Valid file upload (no type restrictions)
        try {
            $this->validator->validateFileUpload($fileData, [], 2048);
            $this->assertTrue(true); // If no exception, test passes
        } catch (SecurityException $e) {
            $this->fail('Valid file should not throw exception: ' . $e->getMessage());
        }

        // Clean up
        unlink($fileData['tmp_name']);
    }

    public function testValidateFileUploadTooLarge(): void
    {
        $fileData = [
            'name' => 'test.jpg',
            'type' => 'image/jpeg',
            'size' => 10000000,
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK
        ];

        // Create a temporary file for testing
        file_put_contents($fileData['tmp_name'], 'fake image content');

        // Invalid file upload - too large
        $this->expectException(SecurityException::class);
        $this->validator->validateFileUpload($fileData, [], 2048);

        // Clean up
        unlink($fileData['tmp_name']);
    }

    public function testGetSecurityService(): void
    {
        $securityService = $this->validator->getSecurityService();
        $this->assertInstanceOf(SecurityService::class, $securityService);
    }
}