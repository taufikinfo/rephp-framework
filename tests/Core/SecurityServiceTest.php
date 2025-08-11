<?php

declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Rephp\Services\SecurityService;
use Rephp\Core\Exception\SecurityException;

class SecurityServiceTest extends TestCase
{
    private SecurityService $securityService;

    protected function setUp(): void
    {
        $this->securityService = new SecurityService();
    }

    public function testSanitizeString(): void
    {
        // Test XSS prevention
        $input = '<script>alert("xss")</script>';
        $result = $this->securityService->sanitizeString($input);
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;', $result);

        // Test null byte removal
        $input = "test\0null";
        $result = $this->securityService->sanitizeString($input);
        $this->assertStringNotContainsString("\0", $result);

        // Test length limiting
        $input = str_repeat('a', 20000);
        $result = $this->securityService->sanitizeString($input);
        $this->assertLessThanOrEqual(10000, strlen($result));
    }

    public function testSanitizeArray(): void
    {
        $input = [
            'name' => '<script>alert("xss")</script>',
            'nested' => [
                'value' => 'test\0null'
            ]
        ];

        $result = $this->securityService->sanitizeArray($input);
        
        $this->assertStringNotContainsString('<script>', $result['name']);
        $this->assertStringNotContainsString("\0", $result['nested']['value']);
    }

    public function testValidateSqlInjection(): void
    {
        // Test safe input
        $safeInput = "John Doe";
        $this->assertTrue($this->securityService->validateSqlInjection($safeInput));

        // Test SQL injection attempts
        $injectionAttempts = [
            "'; DROP TABLE users; --",
            "1' OR '1'='1",
            "UNION SELECT * FROM users",
            "'; EXEC xp_cmdshell('dir'); --",
            "1; DELETE FROM users WHERE 1=1; --"
        ];

        foreach ($injectionAttempts as $attempt) {
            $this->assertFalse(
                $this->securityService->validateSqlInjection($attempt),
                "Failed to detect SQL injection: {$attempt}"
            );
        }
    }

    public function testValidateEmail(): void
    {
        // Valid emails
        $validEmails = [
            'test@example.com',
            'user.name@domain.co.uk',
            'user+tag@example.org'
        ];

        foreach ($validEmails as $email) {
            $this->assertTrue($this->securityService->validateEmail($email));
        }

        // Invalid emails
        $invalidEmails = [
            'invalid-email',
            '@example.com',
            'test@',
            'test..test@example.com'
        ];

        foreach ($invalidEmails as $email) {
            $this->assertFalse($this->securityService->validateEmail($email));
        }
    }

    public function testValidateUrl(): void
    {
        // Valid URLs
        $validUrls = [
            'https://example.com',
            'http://subdomain.example.org/path',
            'https://example.com:8080/path?query=value'
        ];

        foreach ($validUrls as $url) {
            $this->assertTrue($this->securityService->validateUrl($url));
        }

        // Invalid URLs
        $invalidUrls = [
            'not-a-url',
            'javascript:alert(1)'
        ];

        foreach ($invalidUrls as $url) {
            $this->assertFalse($this->securityService->validateUrl($url));
        }
        
        // Note: ftp:// URLs are actually valid URLs according to filter_var
        // but may not be allowed in specific contexts
        $this->assertTrue($this->securityService->validateUrl('ftp://example.com'));
    }

    public function testValidateInteger(): void
    {
        // Valid integers
        $this->assertTrue($this->securityService->validateInteger(42));
        $this->assertTrue($this->securityService->validateInteger('123'));
        $this->assertTrue($this->securityService->validateInteger(10, 5, 15));

        // Invalid integers
        $this->assertFalse($this->securityService->validateInteger('not-a-number'));
        $this->assertFalse($this->securityService->validateInteger(3, 5, 15)); // Below min
        $this->assertFalse($this->securityService->validateInteger(20, 5, 15)); // Above max
    }

    public function testValidateStringLength(): void
    {
        $testString = "Hello World";
        
        // Valid lengths
        $this->assertTrue($this->securityService->validateStringLength($testString, 0, 20));
        $this->assertTrue($this->securityService->validateStringLength($testString, 5));

        // Invalid lengths
        $this->assertFalse($this->securityService->validateStringLength($testString, 15)); // Too short
        $this->assertFalse($this->securityService->validateStringLength($testString, 0, 5)); // Too long
    }

    public function testValidateArrayStructure(): void
    {
        // Valid array
        $validArray = ['a' => 1, 'b' => ['c' => 2]];
        try {
            $this->securityService->validateArrayStructure($validArray);
            $this->assertTrue(true); // If no exception, test passes
        } catch (SecurityException $e) {
            $this->fail('Valid array should not throw exception');
        }
    }

    public function testValidateArrayStructureThrowsExceptionForDeepArray(): void
    {
        // Array too deep
        $deepArray = ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => ['g' => ['h' => ['i' => ['j' => ['k' => 1]]]]]]]]]]];
        $this->expectException(SecurityException::class);
        $this->securityService->validateArrayStructure($deepArray);
    }

    public function testValidateComponentProperty(): void
    {
        // Valid property
        $this->assertTrue($this->securityService->validateComponentProperty(
            'validProperty',
            'test value',
            ['type' => 'string', 'max_length' => 20]
        ));

        // Invalid property name
        $this->assertFalse($this->securityService->validateComponentProperty(
            '123invalid',
            'value',
            []
        ));

        // Failed validation rule
        $this->assertFalse($this->securityService->validateComponentProperty(
            'property',
            'too long value for the limit',
            ['max_length' => 5]
        ));
    }

    public function testSanitizeHtml(): void
    {
        $html = '<p>Safe content</p><script>alert("xss")</script><b>Bold</b>';
        $result = $this->securityService->sanitizeHtml($html);
        
        $this->assertStringContainsString('<p>Safe content</p>', $result);
        $this->assertStringContainsString('<b>Bold</b>', $result);
        $this->assertStringNotContainsString('<script>', $result);
    }

    public function testGenerateSecureToken(): void
    {
        $token1 = $this->securityService->generateSecureToken();
        $token2 = $this->securityService->generateSecureToken();
        
        $this->assertNotEquals($token1, $token2);
        $this->assertEquals(64, strlen($token1)); // 32 bytes = 64 hex chars
        $this->assertMatchesRegularExpression('/^[a-f0-9]+$/', $token1);
    }

    public function testPasswordHashing(): void
    {
        $password = 'testPassword123!';
        $hash = $this->securityService->hashPassword($password);
        
        $this->assertNotEquals($password, $hash);
        $this->assertTrue($this->securityService->verifyPassword($password, $hash));
        $this->assertFalse($this->securityService->verifyPassword('wrongPassword', $hash));
    }

    public function testValidateFileUpload(): void
    {
        // Valid file
        $validFile = [
            'name' => 'test.jpg',
            'type' => 'image/jpeg',
            'size' => 1024,
            'tmp_name' => tempnam(sys_get_temp_dir(), 'test'),
            'error' => UPLOAD_ERR_OK
        ];

        // Create a temporary file for testing
        file_put_contents($validFile['tmp_name'], 'fake image content');

        // Test without MIME type checking (empty allowed types)
        $errors = $this->securityService->validateFileUpload($validFile, [], 2048);
        $this->assertEmpty($errors);

        // File too large
        $largeFile = $validFile;
        $largeFile['size'] = 10000000;
        $errors = $this->securityService->validateFileUpload($largeFile, [], 2048);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('size exceeds', $errors[0]);

        // Clean up
        unlink($validFile['tmp_name']);
    }

    public function testRateLimit(): void
    {
        $identifier = 'test_user';
        
        // Should allow requests within limit
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($this->securityService->checkRateLimit($identifier, 10, 3600));
        }
        
        // Should deny requests over limit
        for ($i = 0; $i < 10; $i++) {
            $this->securityService->checkRateLimit($identifier, 10, 3600);
        }
        $this->assertFalse($this->securityService->checkRateLimit($identifier, 10, 3600));
    }

    public function testEscapeForDatabase(): void
    {
        $input = "test'quote";
        $result = $this->securityService->escapeForDatabase($input);
        $this->assertEquals("test\\'quote", $result);
    }
}