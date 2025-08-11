<?php

declare(strict_types=1);

namespace Rephp\Services;

use Rephp\Core\Exception\SecurityException;

/**
 * Comprehensive security service for input sanitization and validation
 */
class SecurityService
{
    private const MAX_STRING_LENGTH = 10000;
    private const MAX_ARRAY_DEPTH = 10;
    private const MAX_ARRAY_SIZE = 1000;
    
    private array $allowedHtmlTags = ['b', 'i', 'em', 'strong', 'u', 'br', 'p'];
    private array $sqlInjectionPatterns = [
        '/(\bunion\b.*\bselect\b)/i',
        '/(\bselect\b.*\bfrom\b)/i',
        '/(\binsert\b.*\binto\b)/i',
        '/(\bupdate\b.*\bset\b)/i',
        '/(\bdelete\b.*\bfrom\b)/i',
        '/(\bdrop\b.*\btable\b)/i',
        '/(\balter\b.*\btable\b)/i',
        '/(\bcreate\b.*\btable\b)/i',
        '/(\bexec\b|\bexecute\b)/i',
        '/(\bsp_\w+)/i',
        '/(\bxp_\w+)/i',
        '/(\'.*\'.*\bor\b.*\'.*\')/i',
        '/(\".*\".*\bor\b.*\".*\")/i',
        '/(\bor\b.*=.*)/i',
        '/(\band\b.*=.*)/i',
        '/(\/\*.*\*\/)/i',
        '/(\-\-)/i',
        '/(;)/i'
    ];

    /**
     * Sanitize input data for XSS prevention
     */
    public function sanitizeInput(mixed $input): mixed
    {
        if (is_string($input)) {
            return $this->sanitizeString($input);
        }
        
        if (is_array($input)) {
            return $this->sanitizeArray($input);
        }
        
        if (is_numeric($input) || is_bool($input) || $input === null) {
            return $input;
        }
        
        // Convert other types to string and sanitize
        return $this->sanitizeString((string) $input);
    }

    /**
     * Sanitize string input
     */
    public function sanitizeString(string $input): string
    {
        // Remove null bytes
        $input = str_replace("\0", '', $input);
        
        // Trim whitespace
        $input = trim($input);
        
        // Limit length to prevent DoS
        if (strlen($input) > self::MAX_STRING_LENGTH) {
            $input = substr($input, 0, self::MAX_STRING_LENGTH);
        }

        // HTML encode to prevent XSS
        return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Sanitize array input recursively
     */
    public function sanitizeArray(array $input): array
    {
        // Check array depth and size
        $this->validateArrayStructure($input);
        
        $sanitized = [];
        
        foreach ($input as $key => $value) {
            // Sanitize key
            $sanitizedKey = $this->sanitizeString((string) $key);
            
            // Sanitize value recursively
            $sanitized[$sanitizedKey] = $this->sanitizeInput($value);
        }

        return $sanitized;
    }

    /**
     * Sanitize HTML content allowing specific tags
     */
    public function sanitizeHtml(string $html, array $allowedTags = null): string
    {
        $allowedTags = $allowedTags ?? $this->allowedHtmlTags;
        
        // Create allowed tags string for strip_tags
        $allowedTagsString = '<' . implode('><', $allowedTags) . '>';
        
        // Strip disallowed tags
        $html = strip_tags($html, $allowedTagsString);
        
        // Additional XSS protection
        $html = preg_replace('/on\w+="[^"]*"/i', '', $html); // Remove event handlers
        $html = preg_replace('/javascript:/i', '', $html); // Remove javascript: URLs
        $html = preg_replace('/vbscript:/i', '', $html); // Remove vbscript: URLs
        $html = preg_replace('/data:/i', '', $html); // Remove data: URLs
        
        return $html;
    }

    /**
     * Validate input against SQL injection patterns
     */
    public function validateSqlInjection(string $input): bool
    {
        foreach ($this->sqlInjectionPatterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return false;
            }
        }
        
        return true;
    }

    /**
     * Validate email format
     */
    public function validateEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validate URL format
     */
    public function validateUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Validate integer within range
     */
    public function validateInteger(mixed $value, int $min = null, int $max = null): bool
    {
        if (!is_numeric($value)) {
            return false;
        }
        
        $intValue = (int) $value;
        
        if ($min !== null && $intValue < $min) {
            return false;
        }
        
        if ($max !== null && $intValue > $max) {
            return false;
        }
        
        return true;
    }

    /**
     * Validate string length
     */
    public function validateStringLength(string $value, int $min = 0, int $max = null): bool
    {
        $length = strlen($value);
        
        if ($length < $min) {
            return false;
        }
        
        if ($max !== null && $length > $max) {
            return false;
        }
        
        return true;
    }

    /**
     * Validate array structure (depth and size)
     */
    public function validateArrayStructure(array $array): void
    {
        if ($this->getArrayDepth($array) > self::MAX_ARRAY_DEPTH) {
            throw new SecurityException('Array depth exceeds maximum allowed depth');
        }
        
        if ($this->getArraySize($array) > self::MAX_ARRAY_SIZE) {
            throw new SecurityException('Array size exceeds maximum allowed size');
        }
    }

    /**
     * Validate component property data
     */
    public function validateComponentProperty(string $propertyName, mixed $value, array $rules = []): bool
    {
        // Validate property name
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $propertyName)) {
            return false;
        }
        
        // Apply validation rules
        foreach ($rules as $rule => $params) {
            switch ($rule) {
                case 'required':
                    if ($params && ($value === null || $value === '')) {
                        return false;
                    }
                    break;
                    
                case 'type':
                    if (!$this->validateType($value, $params)) {
                        return false;
                    }
                    break;
                    
                case 'min_length':
                    if (is_string($value) && strlen($value) < $params) {
                        return false;
                    }
                    break;
                    
                case 'max_length':
                    if (is_string($value) && strlen($value) > $params) {
                        return false;
                    }
                    break;
                    
                case 'min':
                    if (is_numeric($value) && $value < $params) {
                        return false;
                    }
                    break;
                    
                case 'max':
                    if (is_numeric($value) && $value > $params) {
                        return false;
                    }
                    break;
                    
                case 'pattern':
                    if (is_string($value) && !preg_match($params, $value)) {
                        return false;
                    }
                    break;
                    
                case 'email':
                    if ($params && !$this->validateEmail((string) $value)) {
                        return false;
                    }
                    break;
                    
                case 'url':
                    if ($params && !$this->validateUrl((string) $value)) {
                        return false;
                    }
                    break;
            }
        }
        
        return true;
    }

    /**
     * Validate data type
     */
    private function validateType(mixed $value, string $expectedType): bool
    {
        return match ($expectedType) {
            'string' => is_string($value),
            'int', 'integer' => is_int($value),
            'float', 'double' => is_float($value),
            'bool', 'boolean' => is_bool($value),
            'array' => is_array($value),
            'null' => $value === null,
            'numeric' => is_numeric($value),
            default => false
        };
    }

    /**
     * Get the depth of a nested array
     */
    private function getArrayDepth(array $array): int
    {
        $maxDepth = 1;
        
        foreach ($array as $value) {
            if (is_array($value)) {
                $depth = $this->getArrayDepth($value) + 1;
                if ($depth > $maxDepth) {
                    $maxDepth = $depth;
                }
            }
        }

        return $maxDepth;
    }

    /**
     * Get the total size of an array (number of elements recursively)
     */
    private function getArraySize(array $array): int
    {
        $size = count($array);
        
        foreach ($array as $value) {
            if (is_array($value)) {
                $size += $this->getArraySize($value);
            }
        }

        return $size;
    }

    /**
     * Generate secure random token
     */
    public function generateSecureToken(int $length = 32): string
    {
        return bin2hex(random_bytes($length));
    }

    /**
     * Hash password securely
     */
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    /**
     * Verify password against hash
     */
    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Escape data for database queries (basic protection)
     */
    public function escapeForDatabase(string $value): string
    {
        // This is a basic implementation - in production, use prepared statements
        return addslashes($value);
    }

    /**
     * Validate and sanitize file upload
     */
    public function validateFileUpload(array $file, array $allowedTypes = [], int $maxSize = 5242880): array
    {
        $errors = [];
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'File upload error: ' . $file['error'];
            return $errors;
        }
        
        // Check file size
        if ($file['size'] > $maxSize) {
            $errors[] = 'File size exceeds maximum allowed size';
        }
        
        // Check file type
        if (!empty($allowedTypes)) {
            $fileType = mime_content_type($file['tmp_name']);
            if (!in_array($fileType, $allowedTypes, true)) {
                $errors[] = 'File type not allowed';
            }
        }
        
        // Check for malicious file names
        $fileName = basename($file['name']);
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $fileName)) {
            $errors[] = 'Invalid file name';
        }
        
        return $errors;
    }

    /**
     * Rate limiting check (basic implementation)
     */
    public function checkRateLimit(string $identifier, int $maxRequests = 100, int $timeWindow = 3600): bool
    {
        // This is a basic implementation - in production, use Redis or similar
        static $requests = [];
        
        $now = time();
        $windowStart = $now - $timeWindow;
        
        // Clean old requests
        if (isset($requests[$identifier])) {
            $requests[$identifier] = array_filter(
                $requests[$identifier],
                fn($timestamp) => $timestamp > $windowStart
            );
        } else {
            $requests[$identifier] = [];
        }
        
        // Check if limit exceeded
        if (count($requests[$identifier]) >= $maxRequests) {
            return false;
        }
        
        // Add current request
        $requests[$identifier][] = $now;
        
        return true;
    }
}