<?php

declare(strict_types=1);

namespace Tests\Services;

use PHPUnit\Framework\TestCase;
use Rephp\Services\DatabaseSecurityService;
use Rephp\Core\Exception\SecurityException;
use PDO;
use PDOStatement;

class DatabaseSecurityServiceTest extends TestCase
{
    private DatabaseSecurityService $dbSecurity;
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->dbSecurity = new DatabaseSecurityService();
        
        // Create in-memory SQLite database for testing
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Create test table
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT)');
        $this->pdo->exec("INSERT INTO users (name, email) VALUES ('John Doe', 'john@example.com')");
    }

    public function testValidateSqlQuery(): void
    {
        // Valid queries
        $validQueries = [
            'SELECT * FROM users WHERE id = ?',
            'INSERT INTO users (name, email) VALUES (?, ?)',
            'UPDATE users SET name = ? WHERE id = ?',
            'DELETE FROM users WHERE id = ?'
        ];

        foreach ($validQueries as $query) {
            try {
                $this->dbSecurity->validateSqlQuery($query);
                $this->assertTrue(true); // If no exception, test passes
            } catch (SecurityException $e) {
                $this->fail("Valid query should not throw exception: {$query}");
            }
        }

        // Invalid queries with SQL injection patterns
        $invalidQueries = [
            'SELECT * FROM users; DROP TABLE users; --',
            'SELECT * FROM users UNION SELECT * FROM admin_users',
            'SELECT * FROM users WHERE id = 1; EXEC xp_cmdshell("dir")',
            'SELECT * FROM information_schema.tables',
            'SELECT * FROM users WHERE name = "test" OR 1=1'
        ];

        foreach ($invalidQueries as $query) {
            $this->expectException(SecurityException::class);
            $this->dbSecurity->validateSqlQuery($query);
        }
    }

    public function testEscapeIdentifier(): void
    {
        // Valid identifiers
        $this->assertEquals('`users`', $this->dbSecurity->escapeIdentifier('users'));
        $this->assertEquals('`user_name`', $this->dbSecurity->escapeIdentifier('user_name'));
        $this->assertEquals('`_private`', $this->dbSecurity->escapeIdentifier('_private'));

        // Invalid identifiers
        $invalidIdentifiers = [
            '123invalid',
            'user-name',
            'user name',
            'user@name',
            'user`name'
        ];

        foreach ($invalidIdentifiers as $identifier) {
            $this->expectException(SecurityException::class);
            $this->dbSecurity->escapeIdentifier($identifier);
        }
    }

    public function testBuildSecureWhereClause(): void
    {
        $conditions = [
            'name' => 'John Doe',
            'age' => 30,
            'status' => null,
            'roles' => ['admin', 'user']
        ];

        $result = $this->dbSecurity->buildSecureWhereClause($conditions);
        
        $this->assertArrayHasKey('where', $result);
        $this->assertArrayHasKey('parameters', $result);
        
        $this->assertStringContainsString('`name` = :param_0', $result['where']);
        $this->assertStringContainsString('`age` = :param_1', $result['where']);
        $this->assertStringContainsString('`status` IS NULL', $result['where']);
        $this->assertStringContainsString('`roles` IN (', $result['where']);
        
        $this->assertArrayHasKey(':param_0', $result['parameters']);
        $this->assertEquals('John Doe', $result['parameters'][':param_0']);
    }

    public function testBuildSecureSelect(): void
    {
        // Simple select
        $result = $this->dbSecurity->buildSecureSelect('users');
        $this->assertEquals('SELECT * FROM `users`', $result['sql']);
        $this->assertEmpty($result['parameters']);

        // Select with conditions
        $result = $this->dbSecurity->buildSecureSelect(
            'users',
            ['name', 'email'],
            ['id' => 1],
            ['order_by' => 'name', 'limit' => 10]
        );
        
        $this->assertStringContainsString('SELECT `name`, `email` FROM `users`', $result['sql']);
        $this->assertStringContainsString('WHERE `id` = :param_0', $result['sql']);
        $this->assertStringContainsString('ORDER BY `name` ASC', $result['sql']);
        $this->assertStringContainsString('LIMIT 10', $result['sql']);
        $this->assertEquals(1, $result['parameters'][':param_0']);
    }

    public function testBuildSecureInsert(): void
    {
        $data = [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com'
        ];

        $result = $this->dbSecurity->buildSecureInsert('users', $data);
        
        $this->assertStringContainsString('INSERT INTO `users`', $result['sql']);
        $this->assertStringContainsString('(`name`, `email`)', $result['sql']);
        $this->assertStringContainsString('VALUES (:name, :email)', $result['sql']);
        $this->assertEquals('Jane Doe', $result['parameters'][':name']);
        $this->assertEquals('jane@example.com', $result['parameters'][':email']);

        // Test empty data
        $this->expectException(SecurityException::class);
        $this->dbSecurity->buildSecureInsert('users', []);
    }

    public function testBuildSecureUpdate(): void
    {
        $data = ['name' => 'John Smith'];
        $conditions = ['id' => 1];

        $result = $this->dbSecurity->buildSecureUpdate('users', $data, $conditions);
        
        $this->assertStringContainsString('UPDATE `users` SET', $result['sql']);
        $this->assertStringContainsString('`name` = :set_name', $result['sql']);
        $this->assertStringContainsString('WHERE `id` = :param_0', $result['sql']);
        $this->assertEquals('John Smith', $result['parameters'][':set_name']);
        $this->assertEquals(1, $result['parameters'][':param_0']);

        // Test empty data
        $this->expectException(SecurityException::class);
        $this->dbSecurity->buildSecureUpdate('users', [], $conditions);

        // Test empty conditions
        $this->expectException(SecurityException::class);
        $this->dbSecurity->buildSecureUpdate('users', $data, []);
    }

    public function testExecuteSecureQuery(): void
    {
        // Test successful query execution
        $result = $this->dbSecurity->executeSecureQuery(
            $this->pdo,
            'SELECT * FROM users WHERE name = :name',
            [':name' => 'John Doe']
        );
        
        $this->assertInstanceOf(PDOStatement::class, $result);
        $row = $result->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals('John Doe', $row['name']);
    }

    public function testPrepareSecureStatement(): void
    {
        $statement = $this->dbSecurity->prepareSecureStatement(
            $this->pdo,
            'SELECT * FROM users WHERE id = :id',
            [':id' => 1]
        );
        
        $this->assertInstanceOf(PDOStatement::class, $statement);
        
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals('John Doe', $row['name']);
    }

    public function testQueryLogging(): void
    {
        // Enable logging
        $this->dbSecurity->setQueryLogging(true);
        
        // Execute a query
        $this->dbSecurity->executeSecureQuery(
            $this->pdo,
            'SELECT * FROM users WHERE id = :id',
            [':id' => 1]
        );
        
        // Check log
        $log = $this->dbSecurity->getQueryLog();
        $this->assertCount(1, $log);
        $this->assertEquals('SELECT * FROM users WHERE id = :id', $log[0]['sql']);
        $this->assertEquals([':id' => 1], $log[0]['parameters']);
        
        // Clear log
        $this->dbSecurity->clearQueryLog();
        $this->assertEmpty($this->dbSecurity->getQueryLog());
    }

    public function testBindParameterSecurely(): void
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE id = :id');
        
        // Test valid parameter binding
        try {
            $this->dbSecurity->bindParameterSecurely($statement, ':id', 1);
            $this->assertTrue(true); // If no exception, test passes
        } catch (SecurityException $e) {
            $this->fail('Valid parameter should not throw exception');
        }
        
        // Test invalid parameter value (potential SQL injection)
        $this->expectException(SecurityException::class);
        $this->dbSecurity->bindParameterSecurely($statement, ':malicious', "'; DROP TABLE users; --");
    }

    public function testComplexDataTypeValidation(): void
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE id = :id');
        
        // Test array parameter (should fail)
        $this->expectException(SecurityException::class);
        $this->dbSecurity->bindParameterSecurely($statement, ':id', ['array', 'data']);
    }

    public function testLongParameterValue(): void
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE name = :name');
        
        // Test very long string (should fail)
        $longString = str_repeat('a', 70000);
        $this->expectException(SecurityException::class);
        $this->dbSecurity->bindParameterSecurely($statement, ':name', $longString);
    }

    public function testIntegrationWithSecurityService(): void
    {
        // Test that the database security service properly integrates with SecurityService
        $result = $this->dbSecurity->buildSecureSelect('users', ['*'], ['name' => 'John Doe']);
        
        // Execute the query to ensure it works
        $statement = $this->dbSecurity->executeSecureQuery(
            $this->pdo,
            $result['sql'],
            $result['parameters']
        );
        
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals('John Doe', $row['name']);
    }
}