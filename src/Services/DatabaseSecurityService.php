<?php

declare(strict_types=1);

namespace Rephp\Services;

use PDO;
use PDOStatement;
use Rephp\Core\Exception\SecurityException;

/**
 * Database security service for SQL injection protection
 */
class DatabaseSecurityService
{
    private SecurityService $securityService;
    private array $queryLog = [];
    private bool $logQueries = false;

    public function __construct(?SecurityService $securityService = null)
    {
        $this->securityService = $securityService ?? new SecurityService();
    }

    /**
     * Create a secure prepared statement
     */
    public function prepareSecureStatement(PDO $pdo, string $sql, array $parameters = []): PDOStatement
    {
        // Validate SQL query for dangerous patterns
        $this->validateSqlQuery($sql);
        
        // Prepare the statement
        $statement = $pdo->prepare($sql);
        
        if ($statement === false) {
            throw new SecurityException('Failed to prepare SQL statement');
        }
        
        // Bind parameters securely
        foreach ($parameters as $param => $value) {
            $this->bindParameterSecurely($statement, $param, $value);
        }
        
        // Log query if enabled
        if ($this->logQueries) {
            $this->logQuery($sql, $parameters);
        }
        
        return $statement;
    }

    /**
     * Execute a secure query with parameters
     */
    public function executeSecureQuery(PDO $pdo, string $sql, array $parameters = []): PDOStatement
    {
        $statement = $this->prepareSecureStatement($pdo, $sql, $parameters);
        
        if (!$statement->execute()) {
            throw new SecurityException('Failed to execute SQL statement');
        }
        
        return $statement;
    }

    /**
     * Validate SQL query for security issues
     */
    public function validateSqlQuery(string $sql): void
    {
        // Remove comments and normalize whitespace
        $normalizedSql = $this->normalizeSql($sql);
        
        // Check for dangerous SQL patterns
        $dangerousPatterns = [
            // Multiple statements
            '/;\s*(select|insert|update|delete|drop|alter|create|exec|execute)/i',
            
            // Union-based injection
            '/\bunion\b.*\bselect\b/i',
            
            // Stacked queries
            '/;\s*\w+/i',
            
            // System functions
            '/\b(xp_|sp_|exec|execute|eval|system|shell_exec|passthru|proc_open)\b/i',
            
            // File operations
            '/\b(load_file|into\s+outfile|into\s+dumpfile)\b/i',
            
            // Information schema access
            '/\binformation_schema\b/i',
            
            // MySQL specific dangerous functions
            '/\b(benchmark|sleep|user|version|database|schema)\s*\(/i',
        ];
        
        foreach ($dangerousPatterns as $pattern) {
            if (preg_match($pattern, $normalizedSql)) {
                throw new SecurityException('Potentially dangerous SQL pattern detected');
            }
        }
        
        // Note: We don't use SecurityService's validateSqlInjection here because
        // it's designed for user input validation, not SQL query validation
        // The dangerous patterns above are sufficient for SQL query validation
    }

    /**
     * Bind parameter securely with type checking
     */
    public function bindParameterSecurely(PDOStatement $statement, string|int $param, mixed $value): void
    {
        // Determine PDO parameter type
        $pdoType = $this->getPdoType($value);
        
        // Validate parameter value
        $this->validateParameterValue($value);
        
        // Bind the parameter
        if (is_string($param)) {
            $statement->bindValue($param, $value, $pdoType);
        } else {
            $statement->bindValue($param, $value, $pdoType);
        }
    }

    /**
     * Escape identifier (table/column names) for dynamic queries
     */
    public function escapeIdentifier(string $identifier): string
    {
        // Validate identifier format
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier)) {
            throw new SecurityException('Invalid database identifier format');
        }
        
        // Escape with backticks (MySQL) or quotes (PostgreSQL/SQLite)
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    /**
     * Build secure WHERE clause with parameters
     */
    public function buildSecureWhereClause(array $conditions): array
    {
        $whereParts = [];
        $parameters = [];
        $paramCounter = 0;
        
        foreach ($conditions as $column => $value) {
            // Validate column name
            $escapedColumn = $this->escapeIdentifier($column);
            
            // Create parameter placeholder
            $paramName = ':param_' . $paramCounter++;
            
            // Add to WHERE clause
            if ($value === null) {
                $whereParts[] = "{$escapedColumn} IS NULL";
            } elseif (is_array($value)) {
                // Handle IN clause
                $inParams = [];
                foreach ($value as $inValue) {
                    $inParamName = ':param_' . $paramCounter++;
                    $inParams[] = $inParamName;
                    $parameters[$inParamName] = $inValue;
                }
                $whereParts[] = "{$escapedColumn} IN (" . implode(', ', $inParams) . ")";
            } else {
                $whereParts[] = "{$escapedColumn} = {$paramName}";
                $parameters[$paramName] = $value;
            }
        }
        
        return [
            'where' => implode(' AND ', $whereParts),
            'parameters' => $parameters
        ];
    }

    /**
     * Build secure SELECT query
     */
    public function buildSecureSelect(string $table, array $columns = ['*'], array $conditions = [], array $options = []): array
    {
        // Validate and escape table name
        $escapedTable = $this->escapeIdentifier($table);
        
        // Build column list
        $columnList = '*';
        if ($columns !== ['*']) {
            $escapedColumns = array_map([$this, 'escapeIdentifier'], $columns);
            $columnList = implode(', ', $escapedColumns);
        }
        
        // Build WHERE clause
        $whereClause = '';
        $parameters = [];
        if (!empty($conditions)) {
            $whereData = $this->buildSecureWhereClause($conditions);
            $whereClause = ' WHERE ' . $whereData['where'];
            $parameters = $whereData['parameters'];
        }
        
        // Build ORDER BY clause
        $orderClause = '';
        if (isset($options['order_by'])) {
            $orderColumn = $this->escapeIdentifier($options['order_by']);
            $orderDirection = isset($options['order_direction']) && 
                             strtoupper($options['order_direction']) === 'DESC' ? 'DESC' : 'ASC';
            $orderClause = " ORDER BY {$orderColumn} {$orderDirection}";
        }
        
        // Build LIMIT clause
        $limitClause = '';
        if (isset($options['limit'])) {
            $limit = (int) $options['limit'];
            $limitClause = " LIMIT {$limit}";
            
            if (isset($options['offset'])) {
                $offset = (int) $options['offset'];
                $limitClause .= " OFFSET {$offset}";
            }
        }
        
        $sql = "SELECT {$columnList} FROM {$escapedTable}{$whereClause}{$orderClause}{$limitClause}";
        
        return [
            'sql' => $sql,
            'parameters' => $parameters
        ];
    }

    /**
     * Build secure INSERT query
     */
    public function buildSecureInsert(string $table, array $data): array
    {
        if (empty($data)) {
            throw new SecurityException('No data provided for INSERT query');
        }
        
        // Validate and escape table name
        $escapedTable = $this->escapeIdentifier($table);
        
        // Build column and value lists
        $columns = [];
        $placeholders = [];
        $parameters = [];
        
        foreach ($data as $column => $value) {
            $columns[] = $this->escapeIdentifier($column);
            $placeholder = ':' . $column;
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $value;
        }
        
        $columnList = implode(', ', $columns);
        $placeholderList = implode(', ', $placeholders);
        
        $sql = "INSERT INTO {$escapedTable} ({$columnList}) VALUES ({$placeholderList})";
        
        return [
            'sql' => $sql,
            'parameters' => $parameters
        ];
    }

    /**
     * Build secure UPDATE query
     */
    public function buildSecureUpdate(string $table, array $data, array $conditions): array
    {
        if (empty($data)) {
            throw new SecurityException('No data provided for UPDATE query');
        }
        
        if (empty($conditions)) {
            throw new SecurityException('No conditions provided for UPDATE query - this would update all rows');
        }
        
        // Validate and escape table name
        $escapedTable = $this->escapeIdentifier($table);
        
        // Build SET clause
        $setParts = [];
        $parameters = [];
        
        foreach ($data as $column => $value) {
            $escapedColumn = $this->escapeIdentifier($column);
            $placeholder = ':set_' . $column;
            $setParts[] = "{$escapedColumn} = {$placeholder}";
            $parameters[$placeholder] = $value;
        }
        
        $setClause = implode(', ', $setParts);
        
        // Build WHERE clause
        $whereData = $this->buildSecureWhereClause($conditions);
        $whereClause = $whereData['where'];
        $parameters = array_merge($parameters, $whereData['parameters']);
        
        $sql = "UPDATE {$escapedTable} SET {$setClause} WHERE {$whereClause}";
        
        return [
            'sql' => $sql,
            'parameters' => $parameters
        ];
    }

    /**
     * Enable or disable query logging
     */
    public function setQueryLogging(bool $enabled): void
    {
        $this->logQueries = $enabled;
    }

    /**
     * Get query log
     */
    public function getQueryLog(): array
    {
        return $this->queryLog;
    }

    /**
     * Clear query log
     */
    public function clearQueryLog(): void
    {
        $this->queryLog = [];
    }

    /**
     * Get PDO parameter type for a value
     */
    private function getPdoType(mixed $value): int
    {
        return match (true) {
            is_bool($value) => PDO::PARAM_BOOL,
            is_int($value) => PDO::PARAM_INT,
            is_null($value) => PDO::PARAM_NULL,
            default => PDO::PARAM_STR
        };
    }

    /**
     * Validate parameter value
     */
    private function validateParameterValue(mixed $value): void
    {
        if (is_string($value)) {
            // Check for SQL injection patterns
            if (!$this->securityService->validateSqlInjection($value)) {
                throw new SecurityException('Potential SQL injection in parameter value');
            }
            
            // Check string length
            if (strlen($value) > 65535) {
                throw new SecurityException('Parameter value too long');
            }
        }
        
        if (is_array($value) || is_object($value)) {
            throw new SecurityException('Complex data types not allowed as parameters');
        }
    }

    /**
     * Normalize SQL for pattern matching
     */
    private function normalizeSql(string $sql): string
    {
        // Remove SQL comments
        $sql = preg_replace('/--.*$/m', '', $sql);
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
        
        // Normalize whitespace
        $sql = preg_replace('/\s+/', ' ', $sql);
        
        return trim($sql);
    }

    /**
     * Log a query
     */
    private function logQuery(string $sql, array $parameters): void
    {
        $this->queryLog[] = [
            'sql' => $sql,
            'parameters' => $parameters,
            'timestamp' => time()
        ];
        
        // Keep only last 100 queries
        if (count($this->queryLog) > 100) {
            $this->queryLog = array_slice($this->queryLog, -100);
        }
    }
}